<?php
// --- START: Toggle All Folders Controller ---
declare(strict_types=1);

/**
 * This is an AJAX endpoint that toggles the session variable for showing/hiding
 * all folders.
 * It responds with the new state in JSON format.
 */

// 1. Core Includes
require_once __DIR__ . '/../helpers.php';

// 2. Logic
// Initialize the session variable if it's not already set.
if (!isset($_SESSION['show_all_folders'])) {
    $_SESSION['show_all_folders'] = true;
}

// Toggle the boolean state.
$_SESSION['show_all_folders'] = !$_SESSION['show_all_folders'];

// 3. JSON Response
header('Content-Type: application/json');
echo json_encode(['showAllFolders' => $_SESSION['show_all_folders']]);
exit;
// --- END: Toggle All Folders Controller ---