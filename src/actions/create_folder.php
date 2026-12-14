<?php
// --- START: Create Folder Action ---
declare(strict_types=1);

/**
 * This script handles the creation of a new directory.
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

// 3. Input Sanitization
$folder_name = trim(preg_replace('/[^A-Za-z0-9-_ ]/', '', $_POST['folder_name'] ?? ''));

if (empty($folder_name)) {
    redirectWithMessage($redirectUrl, "Folder name cannot be empty.", "error");
}

// 4. Path Validation and Folder Creation
$safeParentDirAbsPath = validateAndResolvePath($target_dir, true, 'dir', $space);
if ($safeParentDirAbsPath === false) {
    redirectWithMessage($redirectUrl, "Invalid target directory.", "error");
}

$newFolderPath = $safeParentDirAbsPath . DIRECTORY_SEPARATOR . $folder_name;

if (file_exists($newFolderPath)) {
    redirectWithMessage($redirectUrl, "Folder '" . htmlspecialchars($folder_name) . "' already exists.", "error");
}

// 5. Execute and Redirect
if (mkdir($newFolderPath, 0755)) {
    redirectWithMessage($redirectUrl, "Folder '" . htmlspecialchars($folder_name) . "' created successfully.");
} else {
    redirectWithMessage($redirectUrl, "Unable to create folder.", "error");
}
exit;