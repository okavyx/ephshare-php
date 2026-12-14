<?php
// =============================================================================
// ACTION: Move Item
// =============================================================================
// This script handles moving a file or folder to a new destination directory.
// It includes critical logic to prevent:
// 1. Overwriting existing files.
// 2. Recursive loops (moving a parent folder into its own child).
// 3. Losing the user's place (Context Awareness).
// =============================================================================
declare(strict_types=1);

// 1. Core Includes & Authentication
// -----------------------------------------------------------------------------
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();


// 2. Request Validation
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

// Capture standard inputs
$currentDirOfItem = $_POST['target_dir'] ?? '';
$page = $_POST['page'] ?? '1';
$space = requestSpace();
$itemName = $_POST['old_name'] ?? '';
$newParentPath = $_POST['new_parent'] ?? null;
$submittedToken = $_POST['csrf_token'] ?? '';

// --- CONTEXT AWARE REDIRECT LOGIC ---
// We check if 'from_search' was passed. If so, the user initiated this move
// from the search results, and we must return them there to preserve flow.
$from_search = $_POST['from_search'] ?? '';

if (!empty($from_search)) {
    // Return to search results with the original query.
    $redirectUrl = '/view.php?type=search&q=' . urlencode($from_search) . '&space=' . urlencode($space);
} else {
    // Return to the standard dashboard, preserving directory and page number.
    $redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($currentDirOfItem) . '&page=' . $page . '&space=' . urlencode($space);
}

// 3. Security & Input Validation
// -----------------------------------------------------------------------------
if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token. Move aborted.", "error");
}

if (empty($itemName) || $newParentPath === null) {
    redirectWithMessage($redirectUrl, "Missing item name or destination folder.", "error");
}


// 4. Path Validation (Source & Destination)
// -----------------------------------------------------------------------------
// Validate the Source: Does the item we want to move actually exist?
$sourceItemRelativePath = ($currentDirOfItem ? rtrim($currentDirOfItem, '/') . '/' : '') . $itemName;
$sourceItemAbsPath = validateAndResolvePath($sourceItemRelativePath, true, null, $space);
// Never the uploads folder itself (that would take its .htaccess with it).
if (isUploadsRoot($sourceItemAbsPath)) { $sourceItemAbsPath = false; }

if ($sourceItemAbsPath === false) {
    redirectWithMessage($redirectUrl, "Source item not found or invalid path.", "error");
}

// Validate the Destination: Is the target folder valid and writable?
$destinationDirAbsPath = validateAndResolvePath($newParentPath, true, 'dir', $space);

if ($destinationDirAbsPath === false) {
    redirectWithMessage($redirectUrl, "Invalid destination directory.", "error");
}


// 5. Business Logic Checks (The Safety Rails)
// -----------------------------------------------------------------------------
$destinationItemAbsPath = $destinationDirAbsPath . DIRECTORY_SEPARATOR . basename($itemName);

// Check A: Same Location
// If the source path equals the destination path, the user is moving the file to where it already is.
if ($sourceItemAbsPath === $destinationItemAbsPath) {
    redirectWithMessage($redirectUrl, "Source and destination are the same. No action taken.", "msg");
}

// Check B: Recursive Move (The "Black Hole" Check)
// We must prevent moving a folder *into* one of its own subfolders.
// Doing so would create an infinite loop in the filesystem or make the folder vanish.
if (is_dir($sourceItemAbsPath)) {
    // We verify this by checking if the Destination Path *starts with* the Source Path.
    // We normalize slashes to forward slashes for consistent comparison.
    $sourceNormalized = str_replace('\\', '/', $sourceItemAbsPath);
    $destNormalized = str_replace('\\', '/', $destinationDirAbsPath);

    if (strpos($destNormalized, $sourceNormalized) === 0) {
        redirectWithMessage($redirectUrl, "Cannot move a directory into itself or its own sub-folder.", "error");
    }
}

// Check C: Collision Detection
// We do not overwrite files during a move. This prevents accidental data loss.
if (file_exists($destinationItemAbsPath)) {
    redirectWithMessage($redirectUrl, "An item with the name '" . htmlspecialchars($itemName) . "' already exists in the destination.", "error");
}


// 6. Execution
// -----------------------------------------------------------------------------
// PHP's rename() function handles both renaming and moving files across directories.
if (rename($sourceItemAbsPath, $destinationItemAbsPath)) {
    redirectWithMessage($redirectUrl, "Item moved successfully.");
} else {
    redirectWithMessage($redirectUrl, "Failed to move item. Check server permissions.", "error");
}
