<?php
session_start();

// Deine Zugangsdaten - ÄNDERE DIESE!
define('APP_USERNAME', 'admin');
define('APP_PASSWORD', 'deinSicheresPasswort123'); // ÄNDERN!

// Dein fal.ai API Key
define('FAL_API_KEY', '7842e0cc-ee62-4dbd-9a31-f808f211721d:73cac5b3cfae5de4ad888434e59a4085');

// Upload Ordner
define('UPLOAD_DIR', 'uploads/');

// Prüfen ob Upload-Ordner existiert
if (!file_exists(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}
?>
