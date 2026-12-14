<?php
// =============================================================================
// ACTION: Save File
// =============================================================================
// This script handles writing the content from the editor back to the file.
// It interprets the context variables (page, from_search) to ensure the user
// is redirected back to their previous location upon success or failure.
// =============================================================================
declare(strict_types=1);

// 1. Core Includes & Authentication
// -----------------------------------------------------------------------------
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();


// 2. Request Validation & Input Capture
// -----------------------------------------------------------------------------
// Ensure this is a POST request.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

// Capture standard form data.
$posted_filename = $_POST['file'] ?? '';
$posted_dir_context = $_POST['dir'] ?? '';
$file_content = $_POST['file_content'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';
$space = requestSpace();

// CAPTURE CONTEXT: Get the page number and search query.
$page = $_POST['page'] ?? '1';
$from_search_query = $_POST['from_search'] ?? '';


// 3. Determine Redirect Logic
// -----------------------------------------------------------------------------
// We decide where to send the user BEFORE we attempt the save, so we can use
// this URL for both success and error messages.

if (!empty($from_search_query)) {
    // Case A: The user came from a Search Result.
    // Redirect back to the search view with the query.
    $redirectUrl = '/view.php?type=search&q=' . urlencode($from_search_query) . '&space=' . urlencode($space);
} else {
    // Case B: The user came from the Dashboard (Directory View).
    // Redirect back to the specific directory AND the specific pagination page.
    $redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($posted_dir_context) . '&page=' . $page . '&space=' . urlencode($space);
}


// 4. Security & Path Validation
// -----------------------------------------------------------------------------
// Verify CSRF token.
if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
}

// Ensure a filename was provided.
if (empty($posted_filename)) {
    redirectWithMessage($redirectUrl, "File name not specified.", "error");
}

// Construct and validate the absolute path.
$relative_file_path = ($posted_dir_context ? rtrim($posted_dir_context, '/') . '/' : '') . $posted_filename;
$safeAbsFilePath = validateAndResolvePath($relative_file_path, true, 'file', $space);

// Ensure the file actually exists and is safe to write to.
if ($safeAbsFilePath === false) {
    redirectWithMessage($redirectUrl, "File not found.", "error");
}


// 5. Execution (Write to Disk)
// -----------------------------------------------------------------------------
// Attempt to write the new content to the file.
// file_put_contents returns the number of bytes written, or FALSE on failure.
if (file_put_contents($safeAbsFilePath, $file_content) !== false) {
    // Success: Redirect to the calculated URL with a success message.
    redirectWithMessage($redirectUrl, "File '" . htmlspecialchars($posted_filename) . "' saved successfully.");
} else {
    // Failure: Redirect to the calculated URL with an error message.
    redirectWithMessage($redirectUrl, "Unable to save file. Check permissions.", "error");
}
