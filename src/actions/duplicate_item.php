<?php
// --- START: Duplicate Item Action ---
declare(strict_types=1);

/**
 * This script handles duplicating a file or a folder (recursively).
 */

// 1. Core Includes & Authentication
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php'; // Needed for ADMIN_DASHBOARD_FILE constant
authenticateAdmin();

// 2. Request Validation
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
    exit;
}

$target_dir_relative = $_POST['target_dir'] ?? '';
$item_name = $_POST['item_name'] ?? '';
$space = requestSpace();
$submittedToken = $_POST['csrf_token'] ?? '';
$redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($target_dir_relative) . '&space=' . urlencode($space);

if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
    exit;
}
if (empty($item_name)) {
    redirectWithMessage($redirectUrl, "Item name not specified.", "error");
    exit;
}

// 3. Path Validation
$sourceItemRelativePath = ($target_dir_relative ? rtrim($target_dir_relative, '/') . '/' : '') . $item_name;
$sourceItemAbsPath = validateAndResolvePath($sourceItemRelativePath, true, null, $space);
// Never the uploads folder itself (that would take its .htaccess with it).
if (isUploadsRoot($sourceItemAbsPath)) { $sourceItemAbsPath = false; }
if ($sourceItemAbsPath === false) {
    redirectWithMessage($redirectUrl, "Source item not found.", "error");
    exit;
}
$sourceParentDirAbsPath = dirname($sourceItemAbsPath);

// 4. Determine a Unique Name for the Copy
$sourceInfo = pathinfo($sourceItemAbsPath);
$originalBaseName = $sourceInfo['filename'];
$originalExtension = isset($sourceInfo['extension']) ? '.' . $sourceInfo['extension'] : '';
$copyNum = 1;
do {
    $suffix = ($copyNum == 1) ? ' (copy)' : " (copy {$copyNum})";
    $newItemAbsPath = $sourceParentDirAbsPath . DIRECTORY_SEPARATOR . $originalBaseName . $suffix . $originalExtension;
    $copyNum++;
} while (file_exists($newItemAbsPath) && $copyNum < 100);

if (file_exists($newItemAbsPath)) {
    redirectWithMessage($redirectUrl, "Could not create a unique name for the duplicate.", "error");
    exit;
}

// 5. Perform Duplication
try {
    if (is_file($sourceItemAbsPath)) {
        if (!copy($sourceItemAbsPath, $newItemAbsPath)) {
            throw new Exception("Failed to copy file.");
        }
    } elseif (is_dir($sourceItemAbsPath)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceItemAbsPath, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $destination = $newItemAbsPath . DIRECTORY_SEPARATOR . $iterator->getSubPathName();
            if ($item->isDir()) {
                mkdir($destination);
            } else {
                copy($item, $destination);
            }
        }
    }
    $newFullName = basename($newItemAbsPath);
    redirectWithMessage($redirectUrl, "Item duplicated as '" . htmlspecialchars($newFullName) . "'.");
} catch (Exception $e) {
    if (is_dir($newItemAbsPath)) { @rmdir($newItemAbsPath); }
    redirectWithMessage($redirectUrl, "Error during duplication: " . $e->getMessage(), "error");
}
exit;