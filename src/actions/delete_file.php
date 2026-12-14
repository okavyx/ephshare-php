<?php
// =============================================================================
// ACTION: Delete File
// =============================================================================
// This script handles the secure deletion of a single file.
// It includes context awareness to return the user to search results if applicable.
// =============================================================================
declare(strict_types=1);

// 1. Core Includes & Authentication
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();

// 2. Request Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

// 3. Context & Redirect Logic
// Get standard parameters
$dir_relative = $_POST['dir'] ?? '';
$page = $_POST['page'] ?? '1';
$space = requestSpace();
// Check if this request originated from a search result
$from_search = $_POST['from_search'] ?? '';

// Determine the redirect destination
if (!empty($from_search)) {
    // If from search, go back to the search results for that query
    $redirectUrl = '/view.php?type=search&q=' . urlencode($from_search) . '&space=' . urlencode($space);
} else {
    // Otherwise, go back to the dashboard page the user was on
    $redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($dir_relative) . '&page=' . $page . '&space=' . urlencode($space);
}

// 4. Security Validation
$submittedToken = $_POST['csrf_token'] ?? '';
if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
}

// 5. Input Validation
if (empty($file_name = $_POST['file'] ?? '')) {
    redirectWithMessage($redirectUrl, "File name not specified.", "error");
}

// 6. Path Validation
// Construct path from the provided directory and filename
$fileToDeleteRelativePath = ($dir_relative ? rtrim($dir_relative, '/') . '/' : '') . $file_name;
// Validate that the path is safe and exists
$fileToDeleteAbsPath = validateAndResolvePath($fileToDeleteRelativePath, true, 'file', $space);

if ($fileToDeleteAbsPath === false) {
    redirectWithMessage($redirectUrl, "File not found or invalid path.", "error");
}

// 7. Execution
if (unlink($fileToDeleteAbsPath)) {
    redirectWithMessage($redirectUrl, "File deleted successfully.");
} else {
    redirectWithMessage($redirectUrl, "Unable to delete file. Check permissions.", "error");
}