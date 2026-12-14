<?php
// --- START: Image Viewer ---
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();

$relative_file_path = $_GET['file'] ?? '';
$page = $_GET['page'] ?? '1'; // Capture Page
$from_search = $_GET['from_search'] ?? ''; // Capture Search
$space = requestSpace();

if (empty($relative_file_path)) { redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "No file.", "error"); }
$safeImageAbsPath = validateAndResolvePath($relative_file_path, true, 'file', $space);
if ($safeImageAbsPath === false) { redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Image not found.", "error"); }

$allowed = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];
$ext = strtolower(pathinfo($safeImageAbsPath, PATHINFO_EXTENSION));
if (!in_array($ext, $allowed)) { redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid type.", "error"); }

// Images are served straight from uploads/.
$imageUrl = contentUrl($relative_file_path);
$imageBasename = htmlspecialchars(basename($relative_file_path));
$pageTitle = 'View: ' . $imageBasename;

// --- LOGIC: Smart Back Button ---
if (!empty($from_search)) {
    $backLink = "/view.php?type=search&q=" . urlencode($from_search) . '&space=' . urlencode($space);
    $backLabel = "← Back to Search";
} else {
    $backLink = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode(dirname($relative_file_path)) . '&page=' . $page . '&space=' . urlencode($space);
    $backLabel = "← Back to Dashboard";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?></title>
    <?php // Cache-bust by mtime, matching templates/header.php -- see view_file.php. ?>
    <link rel="stylesheet" href="/assets/styles.css?v=<?= @filemtime(__DIR__ . '/../../public/assets/styles.css') ?: '1' ?>">
    <link rel="icon" href="/assets/favicon.ico" type="image/x-icon">
</head>
<?php // has-fixed-header: this view renders its own <header> rather than using
      // templates/header.php, so it needs the offset class in its own right. ?>
<body class="has-fixed-header <?php echo spaceBodyClass(); ?>">
    <header>
      <nav class="main-nav">
        <div class="nav-left">
            <a href="<?= htmlspecialchars($backLink) ?>" class="btn"><?= $backLabel ?></a>
            <?php echo spaceBadge(); ?>
        </div>
        <div class="nav-right"><form action="/logout.php" method="POST" class="logout-form"><?php csrfInput(); ?><button type="submit" class="logout-button">Logout</button></form></div>
      </nav>
    </header>
    <main class="image-view">
        <div class="image-container">
            <h2><?= $imageBasename ?></h2>
            <img src="<?= htmlspecialchars($imageUrl) ?>" alt="<?= $imageBasename ?>">
            <div class="image-actions">
                <a href="<?= htmlspecialchars($imageUrl) ?>" download="<?= $imageBasename ?>" class="btn">Download</a>
                <a href="<?= htmlspecialchars($imageUrl) ?>" target="_blank" class="btn">Open in New Tab</a>
            </div>
        </div>
    </main>
</body>
</html>