<?php
// --- START: File Viewer ---
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();

$relative_file_path = $_GET['file'] ?? '';
$page = $_GET['page'] ?? '1'; // Capture Page
$from_search = $_GET['from_search'] ?? ''; // Capture Search
$space = requestSpace();

if (empty($relative_file_path)) { redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "No file.", "error"); }
$safeFilePath = validateAndResolvePath($relative_file_path, true, 'file', $space);
if ($safeFilePath === false) { redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "File not found.", "error"); }

$allowed = ['html', 'htm', 'txt', 'md', 'css', 'js', 'json', 'xml', 'csv'];
$ext = strtolower(pathinfo($safeFilePath, PATHINFO_EXTENSION));
if (!in_array($ext, $allowed)) { redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid type.", "error"); }

$content = file_get_contents($safeFilePath);
$lang = 'language-' . ($ext === 'js' ? 'javascript' : $ext);
$pageTitle = 'View: ' . htmlspecialchars(basename($relative_file_path));

// --- LOGIC: Smart Back Button ---
if (!empty($from_search)) {
    $backLink = "/view.php?type=search&q=" . urlencode($from_search) . '&space=' . urlencode($space);
    $backLabel = "Back to Search"; // Shorter text
} else {
    $backLink = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode(dirname($relative_file_path)) . '&page=' . $page . '&space=' . urlencode($space);
    $backLabel = "Back";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <?php // Cache-bust by mtime, matching templates/header.php. Without this the
          // browser can keep a stale stylesheet after an update. ?>
    <link rel="stylesheet" href="/assets/styles.css?v=<?= @filemtime(__DIR__ . '/../../public/assets/styles.css') ?: '1' ?>">
    <link rel="stylesheet" href="/assets/prism.css">
    <link rel="icon" href="/assets/favicon.ico" type="image/x-icon">
</head>
<body class="<?php echo spaceBodyClass(); ?>">
    <div class="login-card" style="max-width: 90%; width: 1200px;">
        <h1>Viewing: <?php echo htmlspecialchars(basename($relative_file_path)); ?></h1>
        <div class="code-container" style="max-height: 70vh;">
            <pre><code class="<?= $lang ?>"><?php echo htmlspecialchars($content); ?></code></pre>
        </div>
        <a href="<?= htmlspecialchars($backLink) ?>" class="btn" style="margin-top: 1rem;"><?= $backLabel ?></a>
    </div>
    <script src="/assets/prism.js"></script>
</body>
</html>