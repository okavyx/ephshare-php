<?php
// --- START: Front Page Pointer ---
declare(strict_types=1);

/**
 * THE OPTIONAL FRONT PAGE
 *
 * By default `/` serves the "Grey Man" 503 in public/index.php, which is a
 * security posture and not a placeholder: it makes the apex look like a dead
 * host. This module lets an admin temporarily put ONE public HTML page there
 * instead, shown inside a thin ephShare-branded iframe.
 *
 * The whole feature is one file on disk. Present means on, absent means off,
 * and EVERY failure lands on the Grey Man page rather than on an error.
 *
 * WHY THE POINTER LIVES IN data/
 * data/ sits outside the document root and has no URL, so the pointer is not
 * world-readable the way /uploads/.frontpage would be.
 *
 * WHY THE .ini EXTENSION, ON A FILE CONTAINING JSON
 * Both properties are load-bearing, not cosmetic:
 *   1. `ini` is already in admin.php's $hidden_extensions, so the pointer is
 *      hidden from listings with no new listing code. A file
 *      the admin can see is a file they can delete by accident, and a stray
 *      delete here silently changes what the public internet sees.
 *   2. `ini` is NOT in ALLOWED_UPLOAD_EXTENSIONS (src/config.php), and is
 *      refused by upload_file.php, create_file.php and rename_item.php. So no
 *      write path in the UI can create, forge or rename onto this name.
 * A `.json` name would have neither property. Do not "tidy" the extension.
 *
 * WHAT THE FILE MAY CONTAIN
 * One line of JSON: a path relative to the PUBLIC uploads root, and a
 * timestamp. Nothing else: index.php reads this on unauthenticated requests.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/config.php';

/** The pointer's absolute path. Fixed name, no user input anywhere in it. */
function frontPagePointerPath(): string
{
    return APP_DATA_PATH . DIRECTORY_SEPARATOR . FRONT_PAGE_POINTER_NAME;
}

/**
 * The raw path the pointer CLAIMS, with no validation at all.
 *
 * Only for the dashboard, which needs to tell "nothing is set" apart from
 * "something is set but broken". Never use this to decide what to serve --
 * that is activeFrontPage()'s job.
 */
function readFrontPagePointerPath(): ?string
{
    $p = frontPagePointerPath();
    clearstatcache(true, $p);
    if (!is_file($p) || !is_readable($p)) {
        return null;
    }
    $raw = @file_get_contents($p);
    if (!is_string($raw)) {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['path']) || !is_string($data['path']) || $data['path'] === '') {
        return null;
    }
    return $data['path'];
}

/**
 * The front page to actually serve, or null for "show the Grey Man page".
 *
 * The pointer is a file sitting on a volume, so its contents are treated as
 * UNTRUSTED INPUT on every single read, not merely validated once at write
 * time. Someone with access to the server's files could hand-edit it; nothing they can
 * write in there may produce a traversal, an arbitrary file read, or a private
 * file on the public apex.
 *
 * @return array{relative:string,abs:string,url:string}|null
 */
function activeFrontPage(): ?array
{
    $p = frontPagePointerPath();

    // php-fpm caches realpath() results for 120s by default. Without this, a
    // target deleted a moment ago can keep resolving -- and "I took it down"
    // must mean it is down.
    clearstatcache(true, $p);

    if (!is_file($p) || !is_readable($p)) {
        return null;                                    // not set, or unreadable
    }

    $size = @filesize($p);
    if ($size === false || $size <= 0 || $size > 4096) {
        return null;                                    // empty or implausible
    }

    $raw = @file_get_contents($p);
    if (!is_string($raw)) {
        return null;
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return null;                                    // corrupt
    }

    $rel = $data['path'] ?? null;
    if (!is_string($rel) || $rel === '' || strlen($rel) > 512) {
        return null;
    }
    if (str_contains($rel, "\0") || str_contains($rel, '..')) {
        return null;                                    // traversal attempt
    }

    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    if (!in_array($ext, ['html', 'htm'], true)) {
        return null;                                    // no longer an HTML page
    }

    // 'public' is HARDCODED, never taken from the file. validateAndResolvePath
    // resolves only inside the space root it is given, so this reader is
    // structurally incapable of reaching private content whatever the pointer
    // says. It also realpath()s and re-checks containment, which is what
    // catches a deleted, renamed or moved-to-private target.
    $abs = validateAndResolvePath($rel, true, 'file', 'public');
    if ($abs === false) {
        return null;
    }

    return [
        'relative' => $rel,
        'abs'      => $abs,
        'url'      => contentUrl($rel, 'public'),
    ];
}

/**
 * Point the front page at $relativePath (relative to the PUBLIC uploads root).
 *
 * Returns false rather than throwing, because the realistic failure is a
 * permissions problem on the volume and the caller must SAY so. A silent
 * failure here is the worst outcome available: the dashboard would report
 * success while `/` kept serving the 503, with nothing explaining why.
 */
function writeFrontPagePointer(string $relativePath): bool
{
    $target = frontPagePointerPath();
    $dir    = dirname($target);

    if (!is_dir($dir) || !is_writable($dir)) {
        return false;
    }

    $json = json_encode(
        ['path' => $relativePath, 'set_at' => time()],
        JSON_UNESCAPED_SLASHES
    );
    if ($json === false) {
        return false;
    }

    // Write-then-rename, so a reader never sees a half-written pointer. The
    // temp file MUST be in the same directory, or rename() can fail across
    // filesystems (EXDEV).
    $tmp = $dir . DIRECTORY_SEPARATOR . '.frontpage.' . bin2hex(random_bytes(6)) . '.tmp';
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    @chmod($tmp, 0600);

    if (!rename($tmp, $target)) {
        @unlink($tmp);
        return false;
    }

    clearstatcache(true, $target);
    return true;
}

/**
 * Clear the front page. Absence of the file IS the "off" state -- there is
 * deliberately no "disabled" flag, because fewer states means fewer ways to
 * end up serving something nobody meant to serve.
 */
function clearFrontPagePointer(): bool
{
    $target = frontPagePointerPath();
    clearstatcache(true, $target);
    if (!file_exists($target)) {
        return true;                                    // already off
    }
    $ok = @unlink($target);
    clearstatcache(true, $target);
    return $ok;
}

/**
 * The framed page's own <title>, for the wrapper's tab and link previews.
 * Without it every front page is titled "ephShare".
 *
 * Bounded read, stripped and truncated; the content is admin-authored, but it
 * is still escaped at the point of output.
 */
function frontPageTitle(string $absPath): string
{
    $fallback = 'ephShare';
    $fh = @fopen($absPath, 'rb');
    if ($fh === false) {
        return $fallback;
    }
    $head = (string)fread($fh, 8192);
    fclose($fh);

    if (!preg_match('#<title[^>]*>(.*?)</title>#is', $head, $m)) {
        return $fallback;
    }
    $title = trim(strip_tags(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if ($title === '') {
        return $fallback;
    }
    return mb_substr($title, 0, 120);
}
// --- END: Front Page Pointer ---
