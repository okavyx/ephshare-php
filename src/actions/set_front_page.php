<?php
// --- START: Set / Clear Front Page ---
declare(strict_types=1);

/**
 * Points the site's home page at one public HTML page, or clears it back to the
 * Grey Man 503. One action for both directions, dispatching on `mode`.
 *
 * One file and not two because the ~25-line security preamble (auth, method
 * guard, redirect URL, CSRF) is identical for both, and this project has
 * already been bitten by duplicated security preamble drifting apart --
 * rename_item.php once had no extension check at all while every other action
 * did. The modes diverge by six lines.
 *
 * See src/frontpage.php for the pointer's format and why it lives where it does.
 */

require_once __DIR__ . '/../helpers.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../frontpage.php';
authenticateAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('/' . ADMIN_DASHBOARD_FILE, "Invalid request method.", "error");
}

$dir   = $_POST['dir']  ?? '';
$page  = $_POST['page'] ?? '1';
$mode  = $_POST['mode'] ?? '';
$space = requestSpace();

// Built before the CSRF check, because every failure path below redirects to it.
$redirectUrl = '/' . ADMIN_DASHBOARD_FILE
             . '?dir=' . urlencode($dir)
             . '&page=' . $page
             . '&space=' . urlencode($space);

if (!validateCsrfToken($_POST['csrf_token'] ?? '')) {
    redirectWithMessage($redirectUrl, "Invalid security token.", "error");
}

// --- CLEAR -------------------------------------------------------------------
// Deliberately validates nothing about the target. Clearing has to work when
// the file has already been deleted, renamed or moved to private -- that is
// precisely when someone most needs it.
if ($mode === 'clear') {
    if (clearFrontPagePointer()) {
        redirectWithMessage($redirectUrl, "Front page cleared. The home page is back to the Service Unavailable page.");
    }
    redirectWithMessage($redirectUrl, "Could not clear the front page. Check permissions on the data folder.", "error");
}

if ($mode !== 'set') {
    redirectWithMessage($redirectUrl, "Unknown front-page mode.", "error");
}

// --- SET ---------------------------------------------------------------------


$fileName = $_POST['file'] ?? '';
if ($fileName === '' || str_contains($fileName, "\0")) {
    redirectWithMessage($redirectUrl, "File name not specified.", "error");
}

$relativePath = ($dir ? rtrim($dir, '/') . '/' : '') . $fileName;

$ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));
if (!in_array($ext, ['html', 'htm'], true)) {
    redirectWithMessage($redirectUrl, "Only HTML pages can be the front page.", "error");
}

// 'public' hardcoded rather than $space: belt and braces over the check above.
$absPath = validateAndResolvePath($relativePath, true, 'file', 'public');
if ($absPath === false) {
    redirectWithMessage($redirectUrl, "File not found or invalid path.", "error");
}

// Recompute the stored path from the RESOLVED absolute path, so what gets
// persisted is what was actually validated rather than what was posted. A
// symlink or a doubled slash in the input cannot put a surprising string in
// the pointer file.
$canonical = ltrim(str_replace('\\', '/', substr($absPath, strlen(APP_WEB_ROOT_PATH))), '/');

if (!writeFrontPagePointer($canonical)) {
    redirectWithMessage($redirectUrl, "Could not write the front-page pointer. Check permissions on the data folder.", "error");
}

redirectWithMessage($redirectUrl, "The home page now shows " . $canonical . ".");
// --- END: Set / Clear Front Page ---
