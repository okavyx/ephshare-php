<?php
// --- START: Site Configuration ---
declare(strict_types=1);

/**
 * This file contains sensitive application constants and should be stored
 * in a directory that is NOT directly accessible via a web browser.
 */

// --- The Single Source of Truth for Your Admin Filename ---
// To change the name of your admin dashboard, simply change the value below
// and then rename the corresponding file in your /public/ directory.
define('ADMIN_DASHBOARD_FILE', 'admin.php'); // <-- REVERTED TO admin.php

// Sign-in: one admin password, set on first visit to /login.php. See the
// Authentication section of src/helpers.php.

/**
 * The ONLY file extensions that may ever exist inside public/uploads/.
 *
 * This is the single source of truth. Every path that can put a name on a file
 * (upload, create, rename, zip extraction) must check against it. Previously
 * each action carried its own list and rename_item.php had none at all, which
 * let an allowed .txt be renamed to .php. public/uploads/.htaccess also stops
 * the web server executing anything under uploads/, so this is the second of
 * two independent controls, not the only one.
 */
define('ALLOWED_UPLOAD_EXTENSIONS', [
    'html', 'css', 'js', 'txt', 'md', 'json', 'xml', 'csv',
    'jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'ico',
    'pdf', 'zip',
]);

/**
 * The optional front page's pointer file, inside data/.
 *
 * The `.ini` extension is deliberate on a file containing JSON: `ini` is in
 * admin.php's $hidden_extensions (so the pointer never shows in a listing) and
 * is absent from ALLOWED_UPLOAD_EXTENSIONS above (so no upload, create or
 * rename can forge this name). See the header of src/frontpage.php.
 */
define('FRONT_PAGE_POINTER_NAME', '.frontpage.ini');

/**
 * Returns true if $name carries an extension we permit inside uploads/.
 * Rejects anything with no extension, and is deliberately case-insensitive
 * (".PHP" is still PHP to the filesystem).
 */
function isAllowedUploadFilename(string $name): bool {
    // No dotfiles (.htaccess, .user.ini) and nothing PHP-like ANYWHERE in the
    // name: some Apache setups run "x.php.txt" as PHP.
    if ($name === '' || $name[0] === '.' || preg_match('/\.(php\d?|phtml|pht|phar|phps|inc|cgi|fcgi|pl|py|sh|shtml?|stm|asis|htaccess)(\.|$)/i', $name)) {
        return false;
    }
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    return $ext !== '' && in_array($ext, ALLOWED_UPLOAD_EXTENSIONS, true);
}

// --- END: Site Configuration ---