<?php
// --- START: Social Share Wrapper ---
declare(strict_types=1);

/**
 * This script acts as a public wrapper for social sharing.
 * It outputs Open Graph meta tags for rich previews on social platforms,
 * then redirects to the actual file.
 *
 * Security: Uses validateAndResolvePath to ensure files are within public/uploads/
 */

// Load helpers for path validation
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';

// Get the file parameter
$fileParam = $_GET['f'] ?? '';

if (empty($fileParam)) {
    // No file specified, redirect to admin or show error
    http_response_code(404);
    die('File not specified.');
}

// Validate the path - must exist and be a file within uploads
$safePath = validateAndResolvePath($fileParam, true, 'file');

if ($safePath === false) {
    // Invalid path or file doesn't exist
    http_response_code(404);
    die('File not found or invalid path.');
}

// Extract file information
$basename = basename($safePath);
$dirname = dirname($safePath);
$fileExtension = strtolower(pathinfo($basename, PATHINFO_EXTENSION));
$fileBaseName = pathinfo($basename, PATHINFO_BASENAME);
$nameWithoutExt = pathinfo($basename, PATHINFO_FILENAME);

// Build relative path for URL construction
$relativePath = str_replace(APP_WEB_ROOT_PATH . DIRECTORY_SEPARATOR, '', $safePath);
$relativePath = str_replace('\\', '/', $relativePath); // Normalize for URLs

// Look for sibling image (same basename, different extension)
$siblingExtensions = ['png', 'jpg', 'jpeg'];
$ogImagePath = null;
$ogImageUrl = null;

foreach ($siblingExtensions as $ext) {
    $siblingPath = $dirname . DIRECTORY_SEPARATOR . $nameWithoutExt . '.' . $ext;
    if (file_exists($siblingPath)) {
        // Found a sibling image
        $siblingRelative = str_replace(APP_WEB_ROOT_PATH . DIRECTORY_SEPARATOR, '', $siblingPath);
        $siblingRelative = str_replace('\\', '/', $siblingRelative);
        $ogImagePath = $siblingRelative;
        break;
    }
}

// Build the full URL for the OG image
// Use the current protocol and host
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$baseUrl = $protocol . '://' . $host;

if ($ogImagePath !== null) {
    // Use sibling image
    $ogImageUrl = $baseUrl . '/uploads/' . $ogImagePath;
} else {
    // Fallback to default share image
    $ogImageUrl = $baseUrl . '/uploads/share-image.jpg';
}

// Build the full share URL (this page)
$shareUrl = $baseUrl . $_SERVER['REQUEST_URI'];

// Extract title from filename (without extension)
$ogTitle = $nameWithoutExt;

// Optional: Try to extract description from HTML meta tags if it's an HTML file
$ogDescription = '';
if (in_array($fileExtension, ['html', 'htm'])) {
    // The <title> and meta tags are near the top; never read a whole big file.
    $content = (string)file_get_contents($safePath, false, null, 0, 16384);
    // Look for meta description tag
    if (preg_match('/<meta\s+name=["\']description["\']\s+content=["\']([^"\']+)["\']/i', $content, $matches)) {
        $ogDescription = htmlspecialchars($matches[1], ENT_QUOTES, 'UTF-8');
    } elseif (preg_match('/<meta\s+property=["\']og:description["\']\s+content=["\']([^"\']+)["\']/i', $content, $matches)) {
        $ogDescription = htmlspecialchars($matches[1], ENT_QUOTES, 'UTF-8');
    }
}

// Output HTML with Open Graph meta tags
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <!-- Open Graph Meta Tags -->
    <meta property="og:title" content="<?= htmlspecialchars($ogTitle, ENT_QUOTES, 'UTF-8') ?>">
    <?php if (!empty($ogDescription)): ?>
    <meta property="og:description" content="<?= $ogDescription ?>">
    <?php endif; ?>
    <meta property="og:image" content="<?= htmlspecialchars($ogImageUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="<?= htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:type" content="website">

    <!-- Twitter Card Meta Tags -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($ogTitle, ENT_QUOTES, 'UTF-8') ?>">
    <?php if (!empty($ogDescription)): ?>
    <meta name="twitter:description" content="<?= $ogDescription ?>">
    <?php endif; ?>
    <meta name="twitter:image" content="<?= htmlspecialchars($ogImageUrl, ENT_QUOTES, 'UTF-8') ?>">

    <title><?= htmlspecialchars($ogTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <!-- Redirect to actual file after meta tags are sent -->
    <!-- Social media crawlers will read the meta tags above, then follow the redirect -->
    <meta http-equiv="refresh" content="0;url=/uploads/<?= htmlspecialchars($relativePath, ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
    <p>Redirecting to <a href="/uploads/<?= htmlspecialchars($relativePath, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($basename, ENT_QUOTES, 'UTF-8') ?></a>...</p>
    <script>
        // JavaScript redirect as fallback (immediate redirect for regular browsers)
        window.location.href = '/uploads/<?= htmlspecialchars($relativePath, ENT_QUOTES, 'UTF-8') ?>';
    </script>
</body>
</html>
<?php
// --- END: Social Share Wrapper ---
