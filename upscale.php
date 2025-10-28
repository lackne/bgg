<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once 'config.php';

// Sicherheit: Nur eingeloggte Nutzer
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Nicht authentifiziert']);
    exit;
}

header('Content-Type: application/json');

try {
    // JSON Input lesen
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['image_path'])) {
        throw new Exception('Kein Bildpfad angegeben');
    }
    
    $imagePath = $input['image_path'];
    
    // Sicherheit: Pfad validieren
    if (!file_exists($imagePath) || strpos(realpath($imagePath), realpath(UPLOAD_DIR)) !== 0) {
        throw new Exception('Ungültiger Bildpfad');
    }
    
    // Automatische Erkennung: Lokal oder Online?
    $isLocal = in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost']);
    
    if ($isLocal) {
        // LOKAL: Bild als Base64 Data URI
        $imageData = base64_encode(file_get_contents($imagePath));
        $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
        
        $mimeTypes = [
            'jpg' => 'jpeg',
            'jpeg' => 'jpeg',
            'png' => 'png',
            'webp' => 'webp'
        ];
        $mimeType = isset($mimeTypes[$extension]) ? $mimeTypes[$extension] : 'jpeg';
        
        $imageUrl = 'data:image/' . $mimeType . ';base64,' . $imageData;
    } else {
        // ONLINE: Bild-URL
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $imageUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/' . $imagePath;
    }
    
    // SeedVR2 Upscaler API Call
    $ch = curl_init('https://fal.run/fal-ai/seedvr/upscale/image');
    
    $postData = json_encode([
        'image_url' => $imageUrl,
        'upscale_mode' => 'factor',
        'upscale_factor' => 2,
        'noise_scale' => 0.1,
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
        CURLOPT_TIMEOUT => 180, // 3 Minuten für Upscaling
        CURLOPT_SSL_VERIFYPEER => true
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    
    curl_close($ch);
    
    if ($curlError) {
        throw new Exception('cURL Error: ' . $curlError);
    }
    
    if ($httpCode !== 200) {
        $errorDetails = json_decode($response, true);
        $errorMsg = isset($errorDetails['detail']) ? $errorDetails['detail'] : $response;
        throw new Exception('API Error (HTTP ' . $httpCode . '): ' . substr($errorMsg, 0, 300));
    }
    
    $result = json_decode($response, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Ungültige JSON-Antwort: ' . json_last_error_msg());
    }
    
    if (!isset($result['image']) || !isset($result['image']['url'])) {
        throw new Exception('Kein Bild in der API-Antwort: ' . json_encode($result));
    }
    
    // Upscaled Bild herunterladen
    $upscaledImageUrl = $result['image']['url'];
    $originalFilename = pathinfo($imagePath, PATHINFO_FILENAME);
    $upscaledFilename = $originalFilename . '_upscaled_2x.png';
    $upscaledFilepath = UPLOAD_DIR . $upscaledFilename;
    
    $imageData = @file_get_contents($upscaledImageUrl);
    if ($imageData === false) {
        throw new Exception('Fehler beim Herunterladen des upscaled Bildes');
    }
    
    if (@file_put_contents($upscaledFilepath, $imageData) === false) {
        throw new Exception('Fehler beim Speichern des upscaled Bildes');
    }
    
    // Erfolg!
    echo json_encode([
        'success' => true,
        'upscaled_url' => $upscaledFilepath,
        'original_size' => [
            'width' => $result['image']['width'] ?? 0,
            'height' => $result['image']['height'] ?? 0
        ],
        'seed' => $result['seed'] ?? null
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>