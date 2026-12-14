<?php
// --- START: Action Front Controller ---
declare(strict_types=1);

/**
 * This script acts as a single, secure entry point for all form submissions (actions).
 * It uses a 'front controller' pattern to route requests to the appropriate script
 * in the protected 'src/actions/' directory.
 *
 * This prevents direct web access to any of the action scripts.
 */

// 0. Authenticate up front (defence in depth). Every script in src/actions/
// also calls authenticateAdmin() itself; gating here as well means a future
// action that forgets to is not silently exposed.
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';
authenticateAdmin();

// 1. Determine the requested action.
// We expect a hidden <input name="action" value="some_action"> in every form.
$action = $_POST['action'] ?? '';

// 2. Create a whitelist of allowed actions.
// This is a critical security step. It prevents a user from trying to trick the
// controller into including an arbitrary file.
$allowedActions = [
    'create_folder',
    'create_file',
    'upload_file',
    'rename_item',
    'move_item',
    'delete_file',
    'delete_folder',
    'duplicate_item',
    'save_file',
    'extract_zip',
    'set_front_page',
    // Add other actions here as they are created.
];

// 3. Validate and Route the Request.
//
// Note on the failure paths below: they redirect rather than die().
// This URL ends up in browser history (a form POST lands here before its
// redirect), so pressing Back re-requests it as a GET with no action field.
// A bare die() then leaves the user on a dead-end error page with no way
// out, which on 2026-08-03 was mistaken for the app being broken. Failing
// back to the dashboard with a message costs nothing and rejects exactly the
// same requests -- the whitelist above is still the security control.
if (in_array($action, $allowedActions)) {
    // Construct the full, secure path to the action script.
    $actionFile = __DIR__ . '/../src/actions/' . $action . '.php';

    // Double-check that the file actually exists before including it.
    if (file_exists($actionFile)) {
        // The action file is responsible for all further logic, including
        // authentication, CSRF checks, and redirection.
        require_once $actionFile;
    } else {
        // A whitelisted action with no file behind it is a deploy fault, not a
        // bad request. Log it loudly, because the redirect makes it quiet.
        error_log("ephshare: whitelisted action '{$action}' has no file at {$actionFile}");
        redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "That action is unavailable. Check the server logs.", "error");
    }
} else {
    // Either a bad request, or -- far more often -- a Back-button GET onto this
    // URL with no POST body at all. Say nothing about which.
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "That request could not be processed.", "error");
}

exit;
// --- END: Action Front Controller ---