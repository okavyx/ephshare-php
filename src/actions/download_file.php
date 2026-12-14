<?php
// --- START: Download File Action ---
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
authenticateAdmin();

$relative_file_path = $_GET['file'] ?? '';
$space = requestSpace();

if (empty($relative_file_path)) {
    die("Error: No file specified.");
}

$safeFilePath = validateAndResolvePath($relative_file_path, true, 'file', $space);

if ($safeFilePath === false) {
    die("Error: File not found or invalid path.");
}

$fileName = basename($safeFilePath);
$fileSize = filesize($safeFilePath);

// Always a download (attachment), never rendered inline.
$inline = false;

header('Content-Description: File Transfer');
if ($inline) {
    $inlineExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $mime = match ($inlineExt) {
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
        'html', 'htm' => 'text/html; charset=utf-8',
        default => 'application/octet-stream',
    };

    // Anything served inline is rendered BY the browser ON this site's
    // origin, so without this header a script inside an .html (or .svg) could
    // drive /action.php and /admin.php using the admin's own session cookie.
    //
    // `sandbox` drops the response into an opaque origin: it still renders,
    // but it has no access to this site's cookies, storage or DOM, and cannot
    // make same-origin requests. HTML additionally gets allow-scripts/-forms
    // /-popups so ordinary pages behave normally; note that allow-same-origin
    // is deliberately NOT granted, and adding it would defeat the whole thing.
    $sandbox = in_array($inlineExt, ['html', 'htm'], true)
        ? 'sandbox allow-scripts allow-forms allow-popups allow-modals'
        : 'sandbox';
    header('Content-Security-Policy: ' . $sandbox);
    header('X-Content-Type-Options: nosniff');

    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . $fileName . '"');
} else {
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
}
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . $fileSize);

// Clear buffers
while (ob_get_level()) { ob_end_clean(); }
flush();

readfile($safeFilePath);
exit;
// --- END: Download File Action ---