<?php
require_once 'config.php';

// Sicherheit
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

// Bild-Parameter aus URL
$imagePath = isset($_GET['image']) ? $_GET['image'] : '';

if (empty($imagePath) || !file_exists($imagePath)) {
    die('Ungültiger Bildpfad');
}

// Sicherheit: Nur Bilder aus Upload-Ordner
if (strpos(realpath($imagePath), realpath(UPLOAD_DIR)) !== 0) {
    die('Ungültiger Pfad');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Refine Background - Nano Banana Editor</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #2b2d31;
            color: #fff;
            overflow: hidden;
            height: 100vh;
        }
        
        /* Header */
        .header {
            background: #1e1f22;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #3a3d42;
        }
        .header h1 {
            font-size: 18px;
            color: #fff;
        }
        .close-btn {
            padding: 8px 20px;
            background: #5865f2;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
        }
        .close-btn:hover {
            background: #4752c4;
        }
        
        /* Toolbar */
        .toolbar {
            background: #1e1f22;
            padding: 15px 20px;
            display: flex;
            gap: 10px;
            align-items: center;
            border-bottom: 1px solid #3a3d42;
            flex-wrap: wrap;
        }
        .tool-group {
            display: flex;
            gap: 5px;
            padding-right: 15px;
            border-right: 1px solid #3a3d42;
        }
        .tool-group:last-child {
            border-right: none;
        }
        .tool-btn {
            padding: 8px 15px;
            background: #2b2d31;
            color: #b5bac1;
            border: 2px solid #3a3d42;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .tool-btn:hover {
            background: #35373c;
            border-color: #4e5058;
        }
        .tool-btn.active {
            background: #5865f2;
            color: white;
            border-color: #5865f2;
        }
        .tool-btn.keep.active {
            background: #23a559;
            border-color: #23a559;
        }
        .tool-btn.remove.active {
            background: #f23f42;
            border-color: #f23f42;
        }
        
        /* Brush Size Slider */
        .brush-size {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .brush-size input {
            width: 120px;
        }
        .brush-size-value {
            min-width: 40px;
            color: #b5bac1;
            font-size: 14px;
        }
        
        /* Zoom Controls */
        .zoom-controls {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .zoom-btn {
            width: 32px;
            height: 32px;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }
        .zoom-level {
            min-width: 60px;
            text-align: center;
            color: #b5bac1;
            font-size: 14px;
        }
        
        /* Canvas Container */
        .canvas-container {
            position: relative;
            flex: 1;
            background: #313338;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .canvas-wrapper {
            position: relative;
            background: 
                linear-gradient(45deg, #2b2d31 25%, transparent 25%),
                linear-gradient(-45deg, #2b2d31 25%, transparent 25%),
                linear-gradient(45deg, transparent 75%, #2b2d31 75%),
                linear-gradient(-45deg, transparent 75%, #2b2d31 75%);
            background-size: 20px 20px;
            background-position: 0 0, 0 10px, 10px -10px, -10px 0px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.5);
        }
        #imageCanvas, #maskCanvas {
            position: absolute;
            top: 0;
            left: 0;
        }
        #maskCanvas {
            cursor: crosshair;
        }
        #maskCanvas.pan-mode {
            cursor: grab;
        }
        #maskCanvas.pan-mode:active {
            cursor: grabbing;
        }
        
        /* Action Bar */
        .action-bar {
            background: #1e1f22;
            padding: 20px;
            display: flex;
            gap: 15px;
            justify-content: center;
            border-top: 1px solid #3a3d42;
        }
        .action-btn {
            padding: 12px 30px;
            font-size: 16px;
            font-weight: 600;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            transition: all 0.2s;
        }
        .action-btn.primary {
            background: #5865f2;
            color: white;
        }
        .action-btn.primary:hover {
            background: #4752c4;
        }
        .action-btn.secondary {
            background: #2b2d31;
            color: #b5bac1;
            border: 2px solid #3a3d42;
        }
        .action-btn.secondary:hover {
            background: #35373c;
        }
        
        /* Loading Overlay */
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.8);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        .loading-content {
            text-align: center;
        }
        .spinner {
            border: 4px solid #3a3d42;
            border-top: 4px solid #5865f2;
            border-radius: 50%;
            width: 60px;
            height: 60px;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Layout */
        .main-container {
            display: flex;
            flex-direction: column;
            height: 100vh;
        }
        
        /* Cursor Preview */
        .brush-cursor {
            position: absolute;
            border: 2px solid white;
            border-radius: 50%;
            pointer-events: none;
            display: none;
            mix-blend-mode: difference;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <!-- Header -->
        <div class="header">
            <h1>🎨 Background Refine Tool</h1>
            <button class="close-btn" onclick="window.close()">Zurück</button>
        </div>
        
        <!-- Toolbar -->
        <div class="toolbar">
            <!-- Brush Modes -->
            <div class="tool-group">
                <button class="tool-btn keep active" id="keepBtn" onclick="setBrushMode('keep')">
                    🟢 Keep
                </button>
                <button class="tool-btn remove" id="removeBtn" onclick="setBrushMode('remove')">
                    🔴 Remove
                </button>
            </div>
            
            <!-- Brush Size -->
            <div class="tool-group brush-size">
                <span>Brush:</span>
                <input type="range" id="brushSize" min="1" max="100" value="20" oninput="updateBrushSize(this.value)">
                <span class="brush-size-value" id="brushSizeValue">20px</span>
            </div>
            
            <!-- Navigation -->
            <div class="tool-group">
                <button class="tool-btn" id="panBtn" onclick="togglePanMode()">
                    👆 Pan
                </button>
            </div>
            
            <!-- Zoom -->
            <div class="tool-group zoom-controls">
                <button class="tool-btn zoom-btn" onclick="zoomOut()">−</button>
                <span class="zoom-level" id="zoomLevel">100%</span>
                <button class="tool-btn zoom-btn" onclick="zoomIn()">+</button>
                <button class="tool-btn" onclick="resetZoom()">Reset</button>
            </div>
            
            <!-- History -->
            <div class="tool-group">
                <button class="tool-btn" onclick="undo()">↶ Undo</button>
                <button class="tool-btn" onclick="clearMask()">🗑️ Clear</button>
            </div>
        </div>
        
        <!-- Canvas -->
        <div class="canvas-container" id="canvasContainer">
            <div class="canvas-wrapper" id="canvasWrapper">
                <canvas id="imageCanvas"></canvas>
                <canvas id="maskCanvas"></canvas>
            </div>
        </div>
        
        <!-- Action Bar -->
        <div class="action-bar">
            <button class="action-btn secondary" onclick="window.close()">Abbrechen</button>
            <button class="action-btn primary" onclick="processRefine()">✨ Refine Background</button>
        </div>
    </div>
    
    <!-- Loading Overlay -->
    <div class="loading-overlay" id="loadingOverlay">
        <div class="loading-content">
            <div class="spinner"></div>
            <h2>Background wird verfeinert...</h2>
            <p>Dies kann 30-60 Sekunden dauern</p>
        </div>
    </div>
    
    <!-- Brush Cursor -->
    <div class="brush-cursor" id="brushCursor"></div>

    <script>
        // Canvas Setup
        const imageCanvas = document.getElementById('imageCanvas');
        const maskCanvas = document.getElementById('maskCanvas');
        const imageCtx = imageCanvas.getContext('2d');
        const maskCtx = maskCanvas.getContext('2d');
        const canvasWrapper = document.getElementById('canvasWrapper');
        const brushCursor = document.getElementById('brushCursor');
        
        // State
        let img = new Image();
        let brushMode = 'remove'; // 'keep' oder 'remove'
        let brushSize = 20;
        let isDrawing = false;
        let isPanMode = false;
        let scale = 1;
        let translateX = 0;
        let translateY = 0;
        let lastX = 0;
        let lastY = 0;
        let history = [];
        let historyStep = -1;
        
        // Load Image
        img.src = '<?php echo $imagePath; ?>';
        img.onload = function() {
            // Set canvas size
            const maxWidth = window.innerWidth - 100;
            const maxHeight = window.innerHeight - 300;
            let width = img.width;
            let height = img.height;
            
            // Scale to fit
            if (width > maxWidth || height > maxHeight) {
                const ratio = Math.min(maxWidth / width, maxHeight / height);
                width *= ratio;
                height *= ratio;
            }
            
            imageCanvas.width = width;
            imageCanvas.height = height;
            maskCanvas.width = width;
            maskCanvas.height = height;
            
            canvasWrapper.style.width = width + 'px';
            canvasWrapper.style.height = height + 'px';
            
            // Draw image
            imageCtx.drawImage(img, 0, 0, width, height);
            
            // Initialize mask as transparent
            maskCtx.clearRect(0, 0, width, height);
            
            saveHistory();
        };
        
        // Brush Mode
        function setBrushMode(mode) {
            brushMode = mode;
            document.getElementById('keepBtn').classList.toggle('active', mode === 'keep');
            document.getElementById('removeBtn').classList.toggle('active', mode === 'remove');
            isPanMode = false;
            document.getElementById('panBtn').classList.remove('active');
            maskCanvas.classList.remove('pan-mode');
        }
        
        // Pan Mode
        function togglePanMode() {
            isPanMode = !isPanMode;
            document.getElementById('panBtn').classList.toggle('active', isPanMode);
            maskCanvas.classList.toggle('pan-mode', isPanMode);
        }
        
        // Brush Size
        function updateBrushSize(value) {
            brushSize = parseInt(value);
            document.getElementById('brushSizeValue').textContent = brushSize + 'px';
            brushCursor.style.width = brushSize * scale + 'px';
            brushCursor.style.height = brushSize * scale + 'px';
        }
        
        // Zoom
        function zoomIn() {
            scale = Math.min(scale * 1.2, 5);
            updateTransform();
        }
        
        function zoomOut() {
            scale = Math.max(scale / 1.2, 0.1);
            updateTransform();
        }
        
        function resetZoom() {
            scale = 1;
            translateX = 0;
            translateY = 0;
            updateTransform();
        }
        
        function updateTransform() {
            canvasWrapper.style.transform = `translate(${translateX}px, ${translateY}px) scale(${scale})`;
            document.getElementById('zoomLevel').textContent = Math.round(scale * 100) + '%';
            brushCursor.style.width = brushSize * scale + 'px';
            brushCursor.style.height = brushSize * scale + 'px';
        }
        
        // Drawing
        maskCanvas.addEventListener('mousedown', (e) => {
            if (isPanMode) {
                isDrawing = false;
                lastX = e.clientX;
                lastY = e.clientY;
            } else {
                isDrawing = true;
                draw(e);
            }
        });
        
        maskCanvas.addEventListener('mousemove', (e) => {
            // Update brush cursor
            const rect = maskCanvas.getBoundingClientRect();
            brushCursor.style.left = e.clientX + 'px';
            brushCursor.style.top = e.clientY + 'px';
            brushCursor.style.display = 'block';
            
            if (isPanMode && isDrawing === false && e.buttons === 1) {
                // Pan
                const dx = e.clientX - lastX;
                const dy = e.clientY - lastY;
                translateX += dx;
                translateY += dy;
                lastX = e.clientX;
                lastY = e.clientY;
                updateTransform();
            } else if (isDrawing) {
                draw(e);
            }
        });
        
        maskCanvas.addEventListener('mouseup', () => {
            if (isDrawing) {
                saveHistory();
            }
            isDrawing = false;
        });
        
        maskCanvas.addEventListener('mouseleave', () => {
            brushCursor.style.display = 'none';
            isDrawing = false;
        });
        
        maskCanvas.addEventListener('mouseenter', () => {
            brushCursor.style.display = 'block';
        });
        
        function draw(e) {
            const rect = maskCanvas.getBoundingClientRect();
            const x = (e.clientX - rect.left - translateX) / scale;
            const y = (e.clientY - rect.top - translateY) / scale;
            
            maskCtx.save();
            maskCtx.globalCompositeOperation = brushMode === 'remove' ? 'source-over' : 'destination-out';
            maskCtx.beginPath();
            maskCtx.arc(x, y, brushSize / 2, 0, Math.PI * 2);
            maskCtx.fillStyle = brushMode === 'remove' ? 'rgba(255, 0, 0, 0.5)' : 'rgba(0, 255, 0, 0.5)';
            maskCtx.fill();
            maskCtx.restore();
        }
        
        // History
        function saveHistory() {
            historyStep++;
            history = history.slice(0, historyStep);
            history.push(maskCtx.getImageData(0, 0, maskCanvas.width, maskCanvas.height));
        }
        
        function undo() {
            if (historyStep > 0) {
                historyStep--;
                maskCtx.putImageData(history[historyStep], 0, 0);
            }
        }
        
        function clearMask() {
            maskCtx.clearRect(0, 0, maskCanvas.width, maskCanvas.height);
            saveHistory();
        }
        
        // Process
        async function processRefine() {
            const loadingOverlay = document.getElementById('loadingOverlay');
            loadingOverlay.style.display = 'flex';
            
            try {
                // Convert mask to binary (black/white)
                const maskData = maskCtx.getImageData(0, 0, maskCanvas.width, maskCanvas.height);
                const binaryMask = document.createElement('canvas');
                binaryMask.width = maskCanvas.width;
                binaryMask.height = maskCanvas.height;
                const binaryCtx = binaryMask.getContext('2d');
                const binaryData = binaryCtx.createImageData(maskCanvas.width, maskCanvas.height);
                
                // Convert colored mask to binary
                for (let i = 0; i < maskData.data.length; i += 4) {
                    const alpha = maskData.data[i + 3];
                    if (alpha > 0) {
                        // Red = remove (black in mask)
                        binaryData.data[i] = 0;
                        binaryData.data[i + 1] = 0;
                        binaryData.data[i + 2] = 0;
                        binaryData.data[i + 3] = 255;
                    } else {
                        // Transparent = keep (white in mask)
                        binaryData.data[i] = 255;
                        binaryData.data[i + 1] = 255;
                        binaryData.data[i + 2] = 255;
                        binaryData.data[i + 3] = 255;
                    }
                }
                
                binaryCtx.putImageData(binaryData, 0, 0);
                
                // Convert to blob
                const maskBlob = await new Promise(resolve => binaryMask.toBlob(resolve, 'image/png'));
                
                // Send to backend
                const formData = new FormData();
                formData.append('image', '<?php echo $imagePath; ?>');
                formData.append('mask', maskBlob, 'mask.png');
                
                const response = await fetch('refine_process.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    // Redirect back with success
                    window.opener.postMessage({
                        type: 'refine_complete',
                        resultUrl: result.result_url
                    }, '*');
                    window.close();
                } else {
                    alert('Fehler: ' + result.error);
                }
            } catch (error) {
                alert('Fehler: ' + error.message);
            }
            
            loadingOverlay.style.display = 'none';
        }
        
        // Keyboard shortcuts
        document.addEventListener('keydown', (e) => {
            if (e.key === 'z' && (e.ctrlKey || e.metaKey)) {
                e.preventDefault();
                undo();
            }
            if (e.key === ' ') {
                e.preventDefault();
                togglePanMode();
            }
            if (e.key === 'k') {
                setBrushMode('keep');
            }
            if (e.key === 'r') {
                setBrushMode('remove');
            }
        });
    </script>
</body>
</html>