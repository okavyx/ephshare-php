<?php
// --- START: Delete Folder Action ---
declare(strict_types=1);
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

$dir_relative = $_POST['dir'] ?? '';
$page = $_POST['page'] ?? '1';
$space = requestSpace();
$from_search = $_POST['from_search'] ?? '';
$folder_name = $_POST['folder'] ?? '';
$recursive = isset($_POST['recursive']); // Check if checkbox was ticked

// Determine redirect
if (!empty($from_search)) {
    $redirectUrl = '/view.php?type=search&q=' . urlencode($from_search) . '&space=' . urlencode($space);
} else {
    $redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($dir_relative) . '&page=' . $page . '&space=' . urlencode($space);
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
}

if (empty($folder_name)) {
    redirectWithMessage($redirectUrl, "Folder name not specified.", "error");
}

$folderToDeleteRelativePath = ($dir_relative ? rtrim($dir_relative, '/') . '/' : '') . $folder_name;
$folderToDeleteAbsPath = validateAndResolvePath($folderToDeleteRelativePath, true, 'dir', $space);
// Never the uploads folder itself (that would take its .htaccess with it).
if (isUploadsRoot($folderToDeleteAbsPath)) { $folderToDeleteAbsPath = false; }

if ($folderToDeleteAbsPath === false) {
    redirectWithMessage($redirectUrl, "Folder not found.", "error");
}

// --- LOGIC: Recursive Delete ---
if ($recursive) {
    try {
        $it = new RecursiveDirectoryIterator($folderToDeleteAbsPath, RecursiveDirectoryIterator::SKIP_DOTS);
        $files = new RecursiveIteratorIterator($it, RecursiveIteratorIterator::CHILD_FIRST);
        foreach($files as $file) {
            if ($file->isDir()){
                rmdir($file->getRealPath());
            } else {
                unlink($file->getRealPath());
            }
        }
        if (rmdir($folderToDeleteAbsPath)) {
            redirectWithMessage($redirectUrl, "Folder and all contents deleted successfully.");
        }
    } catch (Exception $e) {
        redirectWithMessage($redirectUrl, "Error deleting folder: " . $e->getMessage(), "error");
    }
} else {
    // Standard Empty Check
    if (count(scandir($folderToDeleteAbsPath)) > 2) {
        redirectWithMessage($redirectUrl, "Folder is not empty. Check the box to delete contents.", "error");
    }
    if (rmdir($folderToDeleteAbsPath)) {
        redirectWithMessage($redirectUrl, "Folder deleted successfully.");
    }
}

redirectWithMessage($redirectUrl, "Unable to delete folder.", "error");
// --- END: Delete Folder Action ---