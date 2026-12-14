<?php
// --- START: Create File Action ---
declare(strict_types=1);

/**
 * This script handles the creation of a new text-based file.
 */

// 1. Core Includes & Authentication
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();

// 2. Request Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

$target_dir = $_POST['target_dir'] ?? '';
// --- FIX: Capture current page ---
$page = $_POST['page'] ?? '1';
$space = requestSpace();
$redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($target_dir) . '&page=' . $page . '&space=' . urlencode($space);

$submittedToken = $_POST['csrf_token'] ?? '';
// --- FIX: Append page to redirect ---
if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
}

// 3. Input Sanitization and Validation
$base_file_name = $_POST['base_file_name'] ?? '';
$sanitized_base_name = preg_replace('/[^A-Za-z0-9_-]/', '_', $base_file_name);
if (empty($sanitized_base_name)) {
    redirectWithMessage($redirectUrl, "Invalid base file name.", "error");
}

$allowed_extensions = ['html', 'css', 'js', 'txt', 'md', 'json', 'xml', 'csv'];
$selected_extension = $_POST['file_extension'] ?? '';
if (!in_array($selected_extension, $allowed_extensions)) {
    redirectWithMessage($redirectUrl, "Invalid file extension.", "error");
}

$full_file_name = $sanitized_base_name . '.' . $selected_extension;
$file_content = $_POST['file_content'] ?? '';

// 4. Path Validation and File Creation
$safeParentDirAbsPath = validateAndResolvePath($target_dir, true, 'dir', $space);
if ($safeParentDirAbsPath === false) {
    redirectWithMessage($redirectUrl, "Invalid target directory.", "error");
}

$newFilePath = $safeParentDirAbsPath . DIRECTORY_SEPARATOR . $full_file_name;

if (file_exists($newFilePath)) {
    redirectWithMessage($redirectUrl, "File '" . htmlspecialchars($full_file_name) . "' already exists.", "error");
}

// 5. Execute and Redirect
if (file_put_contents($newFilePath, $file_content) !== false) {
    redirectWithMessage($redirectUrl, "File '" . htmlspecialchars($full_file_name) . "' created successfully.");
} else {
    redirectWithMessage($redirectUrl, "Unable to create file.", "error");
}
exit;