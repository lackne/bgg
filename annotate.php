<?php
require_once 'config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Location: index.php');
    exit;
}

$imagePath = isset($_GET['image']) ? $_GET['image'] : '';

if (empty($imagePath) || !file_exists($imagePath)) {
    die('Ungültiger Bildpfad');
}

if (strpos(realpath($imagePath), realpath(UPLOAD_DIR)) !== 0) {
    die('Ungültiger Pfad');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Annotate & Edit - Nano Banana</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #1a1a2e;
            color: #fff;
            overflow: hidden;
            height: 100vh;
        }
        
        .header {
            background: #16213e;
            padding: 15px 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 2px solid #0f3460;
        }
        .header h1 {
            font-size: 18px;
            color: #e94560;
        }
        .close-btn {
            padding: 8px 20px;
            background: #e94560;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
        }
        
        .toolbar {
            background: #16213e;
            padding: 15px 20px;
            display: flex;
            gap: 15px;
            align-items: center;
            border-bottom: 2px solid #0f3460;
        }
        .tool-btn {
            padding: 10px 20px;
            background: #0f3460;
            color: #fff;
            border: 2px solid #0f3460;
            border-radius: 5px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s;
        }
        .tool-btn:hover {
            background: #1a5490;
            border-color: #1a5490;
        }
        .tool-btn.active {
            background: #e94560;
            border-color: #e94560;
        }
        
        .main-container {
            display: flex;
            height: calc(100vh - 220px);
        }
        
        .canvas-area {
            flex: 1;
            background: #0f3460;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: auto;
            position: relative;
        }
        .canvas-wrapper {
            position: relative;
            max-width: 100%;
            max-height: 100%;
        }
        #imageCanvas {
            display: block;
            max-width: 100%;
            max-height: calc(100vh - 200px);
            box-shadow: 0 10px 40px rgba(0,0,0,0.5);
        }
        
        .sidebar {
            width: 350px;
            background: #16213e;
            border-left: 2px solid #0f3460;
            overflow-y: auto;
            padding: 20px;
        }
        .sidebar h3 {
            color: #e94560;
            margin-bottom: 15px;
            font-size: 16px;
        }
        
        .annotation-item {
            background: #0f3460;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            border: 2px solid #0f3460;
            transition: border-color 0.2s;
        }
        .annotation-item:hover {
            border-color: #e94560;
        }
        .annotation-number {
            color: #e94560;
            font-weight: 600;
            margin-bottom: 8px;
        }
        .annotation-input {
            width: 100%;
            padding: 10px;
            background: #1a1a2e;
            border: 1px solid #0f3460;
            border-radius: 5px;
            color: #fff;
            font-size: 14px;
            resize: vertical;
            min-height: 60px;
        }
        .annotation-input:focus {
            outline: none;
            border-color: #e94560;
        }
        .delete-btn {
            margin-top: 8px;
            padding: 5px 10px;
            background: #c0392b;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
            font-size: 12px;
        }
        
        .action-bar {
            background: #16213e;
            padding: 15px 20px;
            display: flex;
            gap: 15px;
            justify-content: center;
            border-top: 2px solid #0f3460;
        }
        .action-btn {
            padding: 12px 30px;
            font-size: 16px;
            font-weight: 600;
            border: none;
            border-radius: 5px;
            cursor: pointer;
        }
        .action-btn.primary {
            background: #e94560;
            color: white;
        }
        .action-btn.secondary {
            background: #0f3460;
            color: white;
        }
        
        .loading-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.9);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 1000;
        }
        .spinner {
            border: 4px solid #0f3460;
            border-top: 4px solid #e94560;
            border-radius: 50%;
            width: 60px;
            height: 60px;
            animation: spin 1s linear infinite;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        .annotation-marker {
            position: absolute;
            border: 3px solid #e94560;
            border-radius: 50%;
            pointer-events: none;
            background: rgba(233, 69, 96, 0.2);
        }
        .annotation-label {
            position: absolute;
            background: #e94560;
            color: white;
            padding: 4px 8px;
            border-radius: 3px;
            font-size: 12px;
            font-weight: 600;
            pointer-events: none;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>✏️ Annotate & Edit Tool</h1>
        <button class="close-btn" onclick="window.close()">Zurück</button>
    </div>
    
    <div class="toolbar">
        <button class="tool-btn active" id="annotateBtn">🎯 Bereich markieren</button>
        <span style="color: #888; margin-left: 10px;">Klicke auf das Bild um Bereiche zu markieren</span>
    </div>
    
    <div class="main-container">
        <div class="canvas-area" id="canvasArea">
            <div class="canvas-wrapper" id="canvasWrapper">
                <img id="imageCanvas" src="<?php echo $imagePath; ?>" alt="Image">
            </div>
        </div>
        
        <div class="sidebar">
            <h3>📝 Deine Annotations (0)</h3>
            <div id="annotationsList"></div>
            
            <div style="margin-top: 20px; padding: 15px; background: #0f3460; border-radius: 8px; font-size: 13px; color: #aaa;">
                <strong style="color: #e94560;">💡 Tipp:</strong><br>
                Klicke auf Bereiche die du ändern möchtest und beschreibe die Änderung. Z.B. "Sand statt Erde" oder "Flecken entfernen"
            </div>
        </div>
    </div>
    
    <div class="action-bar">
        <button class="action-btn secondary" onclick="window.close()">Abbrechen</button>
        <button class="action-btn primary" onclick="processAnnotations()">✨ Änderungen anwenden</button>
    </div>
    
    <div class="loading-overlay" id="loadingOverlay">
        <div>
            <div class="spinner"></div>
            <p style="margin-top: 20px; text-align: center;">Annotations werden verarbeitet...</p>
        </div>
    </div>

    <script>
        const canvas = document.getElementById('imageCanvas');
        const canvasWrapper = document.getElementById('canvasWrapper');
        const annotationsList = document.getElementById('annotationsList');
        let annotations = [];
        let annotationCounter = 0;
        
        canvas.addEventListener('click', (e) => {
            const rect = canvas.getBoundingClientRect();
            const x = e.clientX - rect.left;
            const y = e.clientY - rect.top;
            
            // Relative coordinates (0-1)
            const relX = x / canvas.offsetWidth;
            const relY = y / canvas.offsetHeight;
            
            addAnnotation(x, y, relX, relY);
        });
        
        function addAnnotation(x, y, relX, relY) {
            const id = ++annotationCounter;
            const annotation = {
                id: id,
                x: x,
                y: y,
                relX: relX,
                relY: relY,
                text: '',
                radius: 80
            };
            
            annotations.push(annotation);
            
            // Visual marker
            const marker = document.createElement('div');
            marker.className = 'annotation-marker';
            marker.id = `marker-${id}`;
            marker.style.left = (x - 40) + 'px';
            marker.style.top = (y - 40) + 'px';
            marker.style.width = '80px';
            marker.style.height = '80px';
            canvasWrapper.appendChild(marker);
            
            const label = document.createElement('div');
            label.className = 'annotation-label';
            label.id = `label-${id}`;
            label.textContent = id;
            label.style.left = (x - 10) + 'px';
            label.style.top = (y - 50) + 'px';
            canvasWrapper.appendChild(label);
            
            // Sidebar entry
            renderAnnotationsList();
        }
        
        function renderAnnotationsList() {
            annotationsList.innerHTML = '';
            
            document.querySelector('.sidebar h3').textContent = `📝 Deine Annotations (${annotations.length})`;
            
            annotations.forEach(ann => {
                const item = document.createElement('div');
                item.className = 'annotation-item';
                item.innerHTML = `
                    <div class="annotation-number">Annotation #${ann.id}</div>
                    <textarea 
                        class="annotation-input" 
                        placeholder="Beschreibe die gewünschte Änderung..."
                        oninput="updateAnnotationText(${ann.id}, this.value)"
                    >${ann.text}</textarea>
                    <button class="delete-btn" onclick="deleteAnnotation(${ann.id})">🗑️ Löschen</button>
                `;
                annotationsList.appendChild(item);
            });
        }
        
        window.updateAnnotationText = function(id, text) {
            const ann = annotations.find(a => a.id === id);
            if (ann) ann.text = text;
        };
        
        window.deleteAnnotation = function(id) {
            annotations = annotations.filter(a => a.id !== id);
            document.getElementById(`marker-${id}`)?.remove();
            document.getElementById(`label-${id}`)?.remove();
            renderAnnotationsList();
        };
        
        async function processAnnotations() {
            if (annotations.length === 0) {
                alert('Bitte füge mindestens eine Annotation hinzu!');
                return;
            }
            
            const emptyAnnotations = annotations.filter(a => !a.text.trim());
            if (emptyAnnotations.length > 0) {
                alert('Bitte beschreibe alle Annotations!');
                return;
            }
            
            document.getElementById('loadingOverlay').style.display = 'flex';
            
            try {
                const response = await fetch('annotate_process.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        image_path: '<?php echo $imagePath; ?>',
                        annotations: annotations.map(a => ({
                            x: a.relX,
                            y: a.relY,
                            radius: a.radius,
                            text: a.text
                        }))
                    })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    window.opener.postMessage({
                        type: 'annotate_complete',
                        resultUrl: result.result_url
                    }, '*');
                    window.close();
                } else {
                    alert('Fehler: ' + result.error);
                }
            } catch (error) {
                alert('Fehler: ' + error.message);
            }
            
            document.getElementById('loadingOverlay').style.display = 'none';
        }
    </script>
</body>
</html>