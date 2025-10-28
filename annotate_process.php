<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once 'config.php';

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Nicht authentifiziert']);
    exit;
}

header('Content-Type: application/json');

try {
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['image_path']) || !isset($input['annotations'])) {
        throw new Exception('Fehlende Daten');
    }
    
    $imagePath = $input['image_path'];
    $annotations = $input['annotations'];
    
    if (!file_exists($imagePath)) {
        throw new Exception('Bild nicht gefunden');
    }
    
    if (strpos(realpath($imagePath), realpath(UPLOAD_DIR)) !== 0) {
        throw new Exception('Ungültiger Pfad');
    }
    
    if (empty($annotations)) {
        throw new Exception('Keine Annotations vorhanden');
    }
    
    // Get image dimensions
    $imageInfo = getimagesize($imagePath);
    $width = $imageInfo[0];
    $height = $imageInfo[1];
    
    // Process each annotation sequentially
    $currentImage = $imagePath;
    
    foreach ($annotations as $index => $annotation) {
        $prompt = $annotation['text'];
        $x = $annotation['x'] * $width;
        $y = $annotation['y'] * $height;
        $radius = $annotation['radius'] ?? 80;
        
        // Create mask for this annotation
        $maskPath = createCircularMask($width, $height, $x, $y, $radius);
        
        // Process with fal.ai
        $result = processRegionalEdit($currentImage, $maskPath, $prompt);
        
        if (!$result['success']) {
            @unlink($maskPath);
            throw new Exception('Fehler bei Annotation ' . ($index + 1) . ': ' . $result['error']);
        }
        
        // Use result as input for next iteration
        $currentImage = $result['output'];
        
        // Clean up mask
        @unlink($maskPath);
    }
    
    // Final result
    $finalFilename = 'annotated_' . basename($imagePath);
    $finalPath = UPLOAD_DIR . $finalFilename;
    
    if ($currentImage !== $imagePath) {
        rename($currentImage, $finalPath);
    }
    
    echo json_encode([
        'success' => true,
        'result_url' => $finalPath
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

function createCircularMask($width, $height, $centerX, $centerY, $radius) {
    $mask = imagecreatetruecolor($width, $height);
    
    // Fill with white (keep everything)
    $white = imagecolorallocate($mask, 255, 255, 255);
    imagefill($mask, 0, 0, $white);
    
    // Draw black circle (edit this area)
    $black = imagecolorallocate($mask, 0, 0, 0);
    imagefilledellipse($mask, $centerX, $centerY, $radius * 2, $radius * 2, $black);
    
    $maskFilename = uniqid() . '_mask.png';
    $maskPath = UPLOAD_DIR . $maskFilename;
    imagepng($mask, $maskPath);
    imagedestroy($mask);
    
    return $maskPath;
}

function processRegionalEdit($imagePath, $maskPath, $prompt) {
    // Combine image + mask visually (like in the video!)
    $combinedPath = combineImageWithMask($imagePath, $maskPath);
    
    $isLocal = in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost']);
    
    if ($isLocal) {
        $imageData = base64_encode(file_get_contents($combinedPath));
        $imageUrl = 'data:image/png;base64,' . $imageData;
    } else {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $baseUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/';
        $imageUrl = $baseUrl . $combinedPath;
    }
    
    // Use the exact same approach as the video
    $enhancedPrompt = "In-paint this image using the prompt '{$prompt}' in the marked red circular area. Keep everything else exactly the same.";
    
    $ch = curl_init('https://fal.run/fal-ai/nano-banana/edit');
    
    $postData = json_encode([
        'prompt' => $enhancedPrompt,
        'image_urls' => [$imageUrl],
        'num_images' => 1,
        'output_format' => 'png'
    ]);
    
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postData,
        CURLOPT_HTTPHEADER => [
            'Authorization: Key ' . FAL_API_KEY,
            'Content-Type: application/json'
        ],
        CURLOPT_TIMEOUT => 120,
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode !== 200) {
        @unlink($combinedPath);
        return ['success' => false, 'error' => 'API Error: ' . $httpCode];
    }
    
    $result = json_decode($response, true);
    
    if (!isset($result['images']) || empty($result['images'])) {
        @unlink($combinedPath);
        return ['success' => false, 'error' => 'Keine Bilder in Antwort'];
    }
    
    $resultUrl = $result['images'][0]['url'];
    $tempFilename = uniqid() . '_result.png';
    $tempPath = UPLOAD_DIR . $tempFilename;
    
    $imageData = @file_get_contents($resultUrl);
    if ($imageData === false) {
        @unlink($combinedPath);
        return ['success' => false, 'error' => 'Download fehlgeschlagen'];
    }
    
    file_put_contents($tempPath, $imageData);
    @unlink($combinedPath);
    
    return [
        'success' => true,
        'output' => $tempPath
    ];
}

function combineImageWithMask($imagePath, $maskPath) {
    // Load images
    $original = @imagecreatefrompng($imagePath);
    if (!$original) $original = @imagecreatefromjpeg($imagePath);
    if (!$original) $original = @imagecreatefromwebp($imagePath);
    
    if (!$original) {
        throw new Exception('Kann Bild nicht laden');
    }
    
    $width = imagesx($original);
    $height = imagesy($original);
    
    // Create new image for combined result
    $combined = imagecreatetruecolor($width, $height);
    imagealphablending($combined, false);
    imagesavealpha($combined, true);
    
    // Copy original as base
    imagecopy($combined, $original, 0, 0, 0, 0, $width, $height);
    
    // Load and process mask
    $mask = imagecreatefrompng($maskPath);
    
    // Draw red circles on the combined image where mask is black
    for ($x = 0; $x < $width; $x++) {
        for ($y = 0; $y < $height; $y++) {
            $color = imagecolorat($mask, $x, $y);
            $colors = imagecolorsforindex($mask, $color);
            
            // If mask is black (marked area)
            if ($colors['red'] < 128) {
                // Get original pixel
                $origColor = imagecolorat($original, $x, $y);
                $origRGB = imagecolorsforindex($original, $origColor);
                
                // Blend with red (30% red overlay)
                $newR = min(255, $origRGB['red'] * 0.7 + 255 * 0.3);
                $newG = $origRGB['green'] * 0.7;
                $newB = $origRGB['blue'] * 0.7;
                
                $blended = imagecolorallocate($combined, $newR, $newG, $newB);
                imagesetpixel($combined, $x, $y, $blended);
            }
        }
    }
    
    // Save combined image
    $combinedFilename = uniqid() . '_combined.png';
    $combinedPath = UPLOAD_DIR . $combinedFilename;
    imagepng($combined, $combinedPath);
    
    imagedestroy($original);
    imagedestroy($mask);
    imagedestroy($combined);
    
    return $combinedPath;
}
?>