<?php
// --- START: Extract ZIP Action ---
declare(strict_types=1);

/**
 * This script handles extracting the contents of a ZIP archive.
 * It validates the path to the ZIP file and unzips its contents into the
 * same directory where the archive is located.
 */

// 1. Core Includes & Authentication
// -----------------------------------------------------------------------------
require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
authenticateAdmin();


// 2. Request and CSRF Validation
// -----------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

$target_dir = $_POST['dir'] ?? '';
$page = $_POST['page'] ?? '1';
$space = requestSpace();
$zip_filename = $_POST['file'] ?? '';
$submittedToken = $_POST['csrf_token'] ?? '';

// Construct the base redirect URL with the page parameter for all responses.
$redirectUrl = '/' . ADMIN_DASHBOARD_FILE . '?dir=' . urlencode($target_dir) . '&page=' . $page . '&space=' . urlencode($space);

if (!validateCsrfToken($submittedToken)) {
    redirectWithMessage($redirectUrl, "Invalid security token. Extraction aborted.", "error");
}

// The zip extension is not on every PHP install. Without this check
// `new ZipArchive` is an uncaught fatal -- a blank 500 with no clue why.
if (!class_exists('ZipArchive')) {
    error_log('ephshare: extract_zip called but the zip extension is missing');
    redirectWithMessage($redirectUrl, "Extraction is unavailable: the server is missing the ZIP extension.", "error");
}

if (empty($zip_filename)) {
    redirectWithMessage($redirectUrl, "No ZIP file specified for extraction.", "error");
}


// 3. Path and File Type Validation
// -----------------------------------------------------------------------------
// Ensure the file has a .zip extension.
if (strtolower(pathinfo($zip_filename, PATHINFO_EXTENSION)) !== 'zip') {
    redirectWithMessage($redirectUrl, "The specified file is not a ZIP archive.", "error");
}

// Validate the path to the ZIP file itself.
$relativeZipPath = ($target_dir ? rtrim($target_dir, '/') . '/' : '') . $zip_filename;
$zipAbsPath = validateAndResolvePath($relativeZipPath, true, 'file', $space);

if ($zipAbsPath === false) {
    redirectWithMessage($redirectUrl, "ZIP file not found or path is invalid.", "error");
}


// 4. Perform Extraction
// -----------------------------------------------------------------------------
// The destination for the extracted files is the directory containing the ZIP file.
$extractionPath = dirname($zipAbsPath);

// Create a new ZipArchive object.
$zip = new ZipArchive;
// Try to open the ZIP file.
if ($zip->open($zipAbsPath) !== TRUE) {
    redirectWithMessage($redirectUrl, "Failed to open archive '" . htmlspecialchars($zip_filename) . "'.", "error");
}

// --- Entry vetting (do this BEFORE extracting anything) ---
// See vetZipEntries() in helpers.php for why.
[$safeEntries, $rejected] = vetZipEntries($zip);

if ($safeEntries === []) {
    $zip->close();
    redirectWithMessage($redirectUrl, "Archive contained no extractable files ({$rejected} entries rejected).", "error");
}

// Extract ONLY the vetted entries.
$ok = $zip->extractTo($extractionPath, $safeEntries);
$zip->close();

if (!$ok) {
    redirectWithMessage($redirectUrl, "Failed to extract archive '" . htmlspecialchars($zip_filename) . "'.", "error");
}

$msg = "Archive '" . htmlspecialchars($zip_filename) . "' extracted (" . count($safeEntries) . " items";
$msg .= $rejected > 0 ? ", {$rejected} unsafe entries skipped)." : ").";
redirectWithMessage($redirectUrl, $msg);