<?php
// --- START: View Front Controller ---
declare(strict_types=1);

/**
 * This script acts as a single, secure entry point for all viewing requests.
 * It routes requests to the appropriate script in the protected 'src/views/' directory.
 */

// 0. Authenticate up front (defence in depth) — see action.php.
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';
authenticateAdmin();

// 1. Determine the requested view type and file.
$viewType = $_GET['type'] ?? '';
$file = $_GET['file'] ?? '';
$dir = $_GET['dir'] ?? ''; // For context

// 2. Whitelist of allowed view types.
$allowedViews = [
    'file',
    'image',
    'edit',
    'search'
];

// 3. Validate and Route the Request.
if (in_array($viewType, $allowedViews)) {
    // Map the simple 'type' to the actual filename.
    $viewFileMap = [
        'file' => 'view_file.php',
        'image' => 'view_image.php',
        'edit' => 'edit_file.php',
        'search' => 'search.php'
    ];
    $viewFile = __DIR__ . '/../src/views/' . $viewFileMap[$viewType];

    if (file_exists($viewFile)) {
        // The view script is responsible for all further logic.
        require_once $viewFile;
    } else {
        die("Error: View file not found for '{$viewType}'.");
    }
} else {
    die("Error: Invalid or missing view type specified.");
}

exit;
// --- END: View Front Controller ---