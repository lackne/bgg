<?php
require_once 'config.php';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

if (isset($_POST['login'])) {
    if ($_POST['username'] === APP_USERNAME && $_POST['password'] === APP_PASSWORD) {
        $_SESSION['logged_in'] = true;
    } else {
        $error = 'Falscher Benutzername oder Passwort!';
    }
}

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    ?>
    <!DOCTYPE html>
    <html lang="de">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Login - Nano Banana Editor</title>
        <link rel="stylesheet" href="styles.css">
    </head>
    <body>
        <div class="login-container">
            <h1>🌟 Nano Banana Editor</h1>
            <?php if (isset($error)): ?>
                <div class="error"><?php echo $error; ?></div>
            <?php endif; ?>
            <form method="POST">
                <div class="form-group">
                    <label>Benutzername:</label>
                    <input type="text" name="username" required>
                </div>
                <div class="form-group">
                    <label>Passwort:</label>
                    <input type="password" name="password" required>
                </div>
                <button type="submit" name="login">Anmelden</button>
            </form>
        </div>
    </body>
    </html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nano Banana Image Editor</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🌟 Nano Banana Image Editor</h1>
            <a href="?logout" class="logout-btn">Abmelden</a>
        </div>

        <div id="originalSection" class="original-section hidden">
            <h2>📸 Original-Bild</h2>
            <img id="originalImage" src="" alt="Original">
            <p id="originalFilename"></p>
        </div>

        <div class="upload-section" id="uploadSection">
            <div class="upload-area" id="uploadArea">
                <h2>📁 Bild hochladen</h2>
                <p>Klicken oder Bild hierher ziehen</p>
                <input type="file" id="fileInput" accept="image/*">
            </div>
        </div>

        <div id="firstPromptSection" class="iteration-section hidden">
            <div class="iteration-header">
                <span class="iteration-number">⚡ Erste Bearbeitung</span>
            </div>
            <div class="prompt-section">
                <label for="firstPrompt">✏️ Prompt eingeben:</label>
                <textarea 
                    id="firstPrompt" 
                    class="prompt-input" 
                    placeholder="z.B. 'remove background' oder 'make the sky blue'"
                ></textarea>
            </div>
            <button class="send-btn" id="firstSendBtn">🚀 Send</button>
        </div>

        <div class="loading" id="loading">
            <div class="spinner"></div>
            <p>Bild wird bearbeitet...</p>
        </div>

        <div class="error-message" id="errorMessage"></div>
        <div class="success-message" id="successMessage"></div>

        <div id="iterationsContainer"></div>

        <button class="new-edit-btn hidden" id="newEditBtn">🔄 Neue Bearbeitung starten</button>
    </div>

    <script src="app.js"></script>
</body>
</html>