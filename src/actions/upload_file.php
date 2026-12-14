<?php
// --- START: Upload File Action ---
declare(strict_types=1);

/**
 * This script handles file uploads from the user.
 * It now includes logic to redirect the user back to the correct pagination page.
 */

// 1. Core Includes & Authentication
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();

// 2. Request and CSRF Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}
$target_dir_relative = $_POST['target_dir'] ?? '';
$page = $_POST['page'] ?? '1'; // Get the page number from the form, default to 1.
$space = requestSpace();

// Construct the base redirect URL with the page parameter.
$redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($target_dir_relative) . '&page=' . $page . '&space=' . urlencode($space);

$submittedToken = $_POST['csrf_token'] ?? '';
if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
}

// 3. Validate Target Directory
$safeTargetDirAbsPath = validateAndResolvePath($target_dir_relative, true, 'dir', $space);
if ($safeTargetDirAbsPath === false || !is_writable($safeTargetDirAbsPath)) {
    redirectWithMessage($redirectUrl, "Invalid or non-writable target directory.", "error");
}

// 4. Check for Upload Existence and Errors
if (!isset($_FILES['uploaded_file']) || !is_uploaded_file($_FILES['uploaded_file']['tmp_name'])) {
    redirectWithMessage($redirectUrl, "No file selected.", "error");
}
if ($_FILES['uploaded_file']['error'] !== UPLOAD_ERR_OK) {
    redirectWithMessage($redirectUrl, "An error occurred during upload.", "error");
}

// 5. File Type and Name Validation
$allowedExtensions = ['html', 'css', 'js', 'txt', 'md', 'jpg', 'jpeg', 'png', 'gif', 'svg', 'pdf', 'zip'];
$originalFileName = $_FILES['uploaded_file']['name'];
$fileExtension = strtolower(pathinfo($originalFileName, PATHINFO_EXTENSION));
if (!in_array($fileExtension, $allowedExtensions)) {
    redirectWithMessage($redirectUrl, "Invalid file type.", "error");
}

// 6. Sanitize Filename
$sanitizedFileName = preg_replace('/[^A-Za-z0-9_.-]+/', '_', $originalFileName);
if (strpos($sanitizedFileName, '.') === 0) {
    $sanitizedFileName = '_' . ltrim($sanitizedFileName, '.');
}

// The shared rule in src/config.php as well: it also refuses PHP-like names
// such as "x.php.txt", which some Apache setups would run as PHP.
if (!isAllowedUploadFilename($sanitizedFileName)) {
    redirectWithMessage($redirectUrl, "Invalid file type.", "error");
}

// 7. Construct Destination Path and Prevent Overwriting
$destinationPath = $safeTargetDirAbsPath . DIRECTORY_SEPARATOR . $sanitizedFileName;
if (file_exists($destinationPath)) {
    redirectWithMessage($redirectUrl, "File '{$sanitizedFileName}' already exists.", "error");
}

// 8. Move the Uploaded File and Redirect
if (move_uploaded_file($_FILES['uploaded_file']['tmp_name'], $destinationPath)) {
    redirectWithMessage($redirectUrl, "File '{$sanitizedFileName}' uploaded successfully.");
} else {
    redirectWithMessage($redirectUrl, "Failed to move uploaded file.", "error");
}