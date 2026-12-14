<?php
// --- START: Logout Controller ---
declare(strict_types=1);

// This script securely terminates the user's session.

// Include the core helper functions which will start the session.
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';

// Signing out is a POST with the CSRF token, so another site cannot sign you
// out by linking here.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !validateCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
    header('Location: /' . ADMIN_DASHBOARD_FILE);
    exit;
}

// 1. Regenerate the CSRF token before destroying the session.
// This invalidates any CSRF token associated with the logged-in session.
regenerateCsrfToken();

// 2. Unset all of the session variables.
$_SESSION = [];

// 3. If it's desired to kill the session, also delete the session cookie.
// Note: This will destroy the session, and not just the session data!
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 4. Finally, destroy the session.
session_destroy();

// 5. Back to the sign-in page.
header('Location: /login.php');
exit;
// --- END: Logout Controller ---