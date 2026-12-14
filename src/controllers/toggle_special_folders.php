<?php
// --- START: Toggle Special Folders Controller ---
declare(strict_types=1);

/**
 * This is an AJAX endpoint that toggles the session variable for showing/hiding
 * special folders (those starting with an underscore).
 * It responds with the new state in JSON format.
 */

// 1. Core Includes
// This starts the session and provides access to session variables.
require_once __DIR__ . '/../helpers.php';

// 2. Logic
// Initialize the session variable if it's not already set.
if (!isset($_SESSION['show_special_folders'])) {
    $_SESSION['show_special_folders'] = true;
}

// Toggle the boolean state.
$_SESSION['show_special_folders'] = !$_SESSION['show_special_folders'];

// 3. JSON Response
// Respond with the new state so the client-side script can confirm the change.
header('Content-Type: application/json');
echo json_encode(['showSpecialFolders' => $_SESSION['show_special_folders']]);
exit;
// --- END: Toggle Special Folders Controller ---
