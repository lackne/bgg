<?php
// Error Reporting für Debugging (später auskommentieren)
error_reporting(E_ALL);
ini_set('display_errors', 0); // Errors nicht direkt ausgeben
ini_set('log_errors', 1);

require_once 'config.php';

// Sicherheit: Nur eingeloggte Nutzer
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'error' => 'Nicht authentifiziert']);
    exit;
}

// JSON Header setzen (WICHTIG: Vor jeder Ausgabe!)
header('Content-Type: application/json');

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_FILES['image']) || !isset($_POST['prompt'])) {
        throw new Exception('Keine Datei oder Prompt erhalten');
    }

    $file = $_FILES['image'];
    $prompt = trim($_POST['prompt']);

    // Validierung
    $allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('Nur JPG, PNG und WEBP erlaubt');
    }

    if (empty($prompt)) {
        throw new Exception('Prompt darf nicht leer sein');
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('Upload-Fehler: ' . $file['error']);
    }

    // Datei speichern
    $filename = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', basename($file['name']));
    $filepath = UPLOAD_DIR . $filename;

    if (!move_uploaded_file($file['tmp_name'], $filepath)) {
        throw new Exception('Fehler beim Speichern der Datei');
    }

    // Automatische Erkennung: Lokal oder Online?
    $isLocal = in_array($_SERVER['REMOTE_ADDR'], ['127.0.0.1', '::1', 'localhost']);
    
    if ($isLocal) {
        // LOKAL: Bild als Base64 Data URI
        $imageData = base64_encode(file_get_contents($filepath));
        $extension = strtolower(pathinfo($filepath, PATHINFO_EXTENSION));
        
        // MIME Type korrekt setzen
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
        $imageUrl = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['REQUEST_URI']) . '/' . $filepath;
    }
    
    // fal.ai API Request
    $ch = curl_init('https://fal.run/fal-ai/nano-banana/edit');
    
    $postData = json_encode([
        'prompt' => $prompt,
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
    $curlError = curl_error($ch);
    
    curl_close($ch);
    
    if ($curlError) {
        throw new Exception('cURL Error: ' . $curlError);
    }
    
    if ($httpCode !== 200) {
        // API Fehler Details loggen
        $errorDetails = json_decode($response, true);
        $errorMsg = isset($errorDetails['detail']) ? $errorDetails['detail'] : $response;
        throw new Exception('API Error (HTTP ' . $httpCode . '): ' . substr($errorMsg, 0, 200));
    }
    
    $result = json_decode($response, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Ungültige JSON-Antwort von API: ' . json_last_error_msg());
    }
    
    if (!isset($result['images']) || empty($result['images'])) {
        throw new Exception('Keine Bilder in der API-Antwort: ' . json_encode($result));
    }
    
    // Erstes Ergebnisbild herunterladen
    $resultImageUrl = $result['images'][0]['url'];
    $resultFilename = 'result_' . $filename;
    $resultFilepath = UPLOAD_DIR . $resultFilename;
    
    $imageData = @file_get_contents($resultImageUrl);
    if ($imageData === false) {
        throw new Exception('Fehler beim Herunterladen des Ergebnisbilds von: ' . $resultImageUrl);
    }
    
    if (@file_put_contents($resultFilepath, $imageData) === false) {
        throw new Exception('Fehler beim Speichern des Ergebnisbilds');
    }
    
    // Erfolgreiche Antwort
    echo json_encode([
        'success' => true,
        'original' => $filepath,
        'result' => $resultFilepath,
        'description' => isset($result['description']) ? $result['description'] : ''
    ]);
    
} catch (Exception $e) {
    // Fehler als JSON zurückgeben
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>