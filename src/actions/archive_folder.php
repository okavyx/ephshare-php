<?php
// --- START: Archive Folder Action ---
declare(strict_types=1);

/**
 * This script creates a ZIP archive of a specified folder and streams it to the user for download.
 * Note: This script does not redirect on success; it outputs a file.
 */

// 1. Core Includes & Authentication
require_once __DIR__ . '/../helpers.php';
authenticateAdmin();

// 2. Check for ZipArchive Extension
if (!class_exists('ZipArchive')) {
    http_response_code(500);
    die('Error: The ZipArchive PHP extension is required but not installed or enabled.');
}

// 3. Input Validation
$dir_relative = $_GET['dir'] ?? '';
$folder_name = $_GET['folder'] ?? '';
$space = requestSpace();
if (empty($folder_name)) {
    http_response_code(400);
    die('Error: Folder name not specified for archiving.');
}

// 4. Path Validation
$folderToArchiveRelativePath = ($dir_relative ? rtrim($dir_relative, '/') . '/' : '') . $folder_name;
$folderToArchiveAbsPath = validateAndResolvePath($folderToArchiveRelativePath, true, 'dir', $space);
// Never the uploads folder itself (that would take its .htaccess with it).
if (isUploadsRoot($folderToArchiveAbsPath)) { $folderToArchiveAbsPath = false; }
if ($folderToArchiveAbsPath === false) {
    http_response_code(404);
    die('Error: Folder not found or path is invalid.');
}

// 5. Create and Populate ZIP Archive
$zipFileName = basename($folder_name) . '.zip';
$tmpBase = tempnam(sys_get_temp_dir(), 'ephshare_archive_');
@unlink($tmpBase); // only its unique name is wanted
$tmpZipPath = $tmpBase . '.zip';
$zip = new ZipArchive();
if ($zip->open($tmpZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== TRUE) {
    http_response_code(500);
    die("Error: Could not create temporary ZIP file.");
}

$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folderToArchiveAbsPath, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
foreach ($files as $name => $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($folderToArchiveAbsPath) + 1);
        $zip->addFile($filePath, $relativePath);
    }
}
$zip->close();

// 6. Stream the Archive for Download
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipFileName . '"');
header('Content-Length: ' . filesize($tmpZipPath));
header('Pragma: no-cache');
ob_clean();
flush();
readfile($tmpZipPath);

// 7. Clean Up
unlink($tmpZipPath);
exit;