<?php
// --- START: Download Front Controller ---
declare(strict_types=1);

/**
 * This script acts as a single, secure entry point for download requests.
 * It routes requests to the appropriate script in 'src/actions/'.
 */

// 0. Authenticate up front (defence in depth) — see action.php.
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';
authenticateAdmin();

// 1. Determine the requested download type.
$downloadType = $_GET['type'] ?? '';

// 2. Whitelist of allowed download types.
// --- ADDED 'download_file' ---
$allowedDownloads = [
    'archive_folder',
    'download_file'
];

// 3. Validate and Route the Request.
if (in_array($downloadType, $allowedDownloads)) {
    $downloadFile = __DIR__ . '/../src/actions/' . $downloadType . '.php';

    if (file_exists($downloadFile)) {
        require_once $downloadFile;
    } else {
        die("Error: Download script not found for '{$downloadType}'.");
    }
} else {
    die("Error: Invalid or missing download type specified.");
}
exit;
// --- END: Download Front Controller ---
