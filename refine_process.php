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
    if (!isset($_FILES['mask']) || !isset($_POST['image'])) {
        throw new Exception('Keine Maske oder Bild erhalten');
    }
    
    $originalImagePath = $_POST['image'];
    $maskFile = $_FILES['mask'];
    
    // Validierung
    if (!file_exists($originalImagePath)) {
        throw new Exception('Original-Bild nicht gefunden');
    }
    
    if (strpos(realpath($originalImagePath), realpath(UPLOAD_DIR)) !== 0) {
        throw new Exception('Ungültiger Bildpfad');
    }
    
    // Maske speichern
    $maskFilename = uniqid() . '_mask.png';
    $maskPath = UPLOAD_DIR . $maskFilename;
    
    if (!move_uploaded_file($maskFile['tmp_name'], $maskPath)) {
        throw new Exception('Fehler beim Speichern der Maske');
    }
    
    // Automatische Erkennung: Lokal oder Online
    $isLocal = in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost']);
    
    if ($isLocal) {
        // LOKAL: Base64
        $imageData = base64_encode(file_get_contents($originalImagePath));
        $imageExt = strtolower(pathinfo($originalImagePath, PATHINFO_EXTENSION));
        $mimeTypes = ['jpg' => 'jpeg', 'jpeg' => 'jpeg', 'png' => 'png', 'webp' => 'webp'];
        $mimeType = $mimeTypes[$imageExt] ?? 'jpeg';
        $imageUrl = 'data:image/' . $mimeType . ';base64,' . $imageData;
        
        $maskData = base64_encode(file_get_contents($maskPath));
        $maskUrl = 'data:image/png;base64,' . $maskData;
    } else {
        // ONLINE: URLs
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $baseUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/';
        $imageUrl = $baseUrl . $originalImagePath;
        $maskUrl = $baseUrl . $maskPath;
    }
    
    // Fal.ai BiRefNet für präzises Background Matting
    $ch = curl_init('https://fal.run/fal-ai/birefnet');
    
    $postData = json_encode([
        'image_url' => $imageUrl,
        'model' => 'General',
        'operating_resolution' => '1024',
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
        throw new Exception('Kein Bild in der API-Antwort');
    }
    
    // Ergebnis herunterladen
    $resultImageUrl = $result['image']['url'];
    $resultFilename = 'refined_' . basename($originalImagePath);
    $resultPath = UPLOAD_DIR . $resultFilename;
    
    $imageData = @file_get_contents($resultImageUrl);
    if ($imageData === false) {
        throw new Exception('Fehler beim Herunterladen des Ergebnisses');
    }
    
    if (@file_put_contents($resultPath, $imageData) === false) {
        throw new Exception('Fehler beim Speichern des Ergebnisses');
    }
    
    // Maske löschen (nicht mehr benötigt)
    @unlink($maskPath);
    
    echo json_encode([
        'success' => true,
        'result_url' => $resultPath
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>