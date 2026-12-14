<?php
// =============================================================================
// ACTION: Rename Item
// =============================================================================
// This script handles renaming files or folders.
// Features:
// 1. Context Aware: Returns to search results if applicable.
// 2. Smart Rename: Automatically appends original extension if user omits it.
// =============================================================================
declare(strict_types=1);

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();

// Request Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

// Context & Redirect Logic
$targetDir = $_POST['target_dir'] ?? '';
$page = $_POST['page'] ?? '1';
$space = requestSpace();
$from_search = $_POST['from_search'] ?? '';

// Determine redirect URL
if (!empty($from_search)) {
    $redirectUrl = '/view.php?type=search&q=' . urlencode($from_search) . '&space=' . urlencode($space);
} else {
    $redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($targetDir) . '&page=' . $page . '&space=' . urlencode($space);
}

// Security Validation
$submittedToken = $_POST['csrf_token'] ?? '';
if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
}

// Input Sanitization
$oldName = $_POST['old_name'] ?? '';
$newNameInput = $_POST['new_name'] ?? '';
// Sanitize: allow letters, digits, spaces, dots, hyphens, underscores. No
// tabs, newlines or other control characters.
$newNameSanitized = trim(preg_replace('/[^A-Za-z0-9 ._-]/', '', $newNameInput));

if (empty($oldName) || empty($newNameSanitized)) {
    redirectWithMessage($redirectUrl, "Old or new name cannot be empty.", "error");
}

// Path Validation (Old Name)
$relativeOldPath = ($targetDir ? rtrim($targetDir, '/') . '/' : '') . $oldName;
$oldPathAbs = validateAndResolvePath($relativeOldPath, true, null, $space);
// Never the uploads folder itself (that would take its .htaccess with it).
if (isUploadsRoot($oldPathAbs)) { $oldPathAbs = false; }
if ($oldPathAbs === false) {
    redirectWithMessage($redirectUrl, "Item to rename not found.", "error");
}

// Smart Rename Logic (Extension Preservation)
$finalNewName = $newNameSanitized;
// Only apply this logic to files, not folders
if (is_file($oldPathAbs)) {
    $originalExtension = pathinfo($oldName, PATHINFO_EXTENSION);
    $newExtension = pathinfo($newNameSanitized, PATHINFO_EXTENSION);

    // If original had an extension, but the new input doesn't, append the original.
    if (!empty($originalExtension) && empty($newExtension)) {
        $finalNewName = $newNameSanitized . '.' . $originalExtension;
    }
}

// Extension Whitelist (files only)
// The sanitiser above keeps dots, so without this check an allowed .txt could
// be renamed to .php. Folders are exempt: a directory name is never executed.
if (is_file($oldPathAbs) && !isAllowedUploadFilename($finalNewName)) {
    redirectWithMessage($redirectUrl, "That file type is not permitted.", "error");
}

// No dot-names for files or folders: a folder called .htaccess, say, would
// break that part of the site, and dotfiles are server config.
if ($finalNewName[0] === '.') {
    redirectWithMessage($redirectUrl, "Names cannot start with a dot.", "error");
}

// Path Validation (New Name)
$safeParentDirAbsPath = dirname($oldPathAbs);
$newPathAbs = $safeParentDirAbsPath . DIRECTORY_SEPARATOR . $finalNewName;

// Prevent overwriting existing items
if (file_exists($newPathAbs)) {
    redirectWithMessage($redirectUrl, "An item named '" . htmlspecialchars($finalNewName) . "' already exists.", "error");
}

// Execution
if (rename($oldPathAbs, $newPathAbs)) {
    redirectWithMessage($redirectUrl, "Item renamed to '" . htmlspecialchars($finalNewName) . "' successfully.");
} else {
    redirectWithMessage($redirectUrl, "Unable to rename item.", "error");
}
