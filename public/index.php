<?php
// --- START: Main Public Gateway ---
declare(strict_types=1);

/**
 * This is the primary entry point for all public visitors.
 * It displays a generic, uninteresting gateway page to deter casual visitors.
 *
 * This path is deliberately PUBLIC and never links to the sign-in page.
 * Admins go straight to /admin.php (or /login.php). Keeping `/` bland is the
 * "Grey Man" cover: a login form on the home page would advertise that
 * something is here.
 */

// Include core functions and the configuration file to get the dashboard constant.
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';
require_once __DIR__ . '/../src/frontpage.php';

/**
 * THE OPTIONAL FRONT PAGE
 *
 * An admin can put one public HTML page on the apex from the dashboard. When
 * they have, it renders here inside a thin ephShare frame. When they have not,
 * or when anything at all about that pointer is wrong, execution falls through
 * to the Grey Man 503 below -- which is the DEFAULT and stays untouched. Every
 * bad state lands there by construction rather than by an else branch.
 *
 * ROOT ONLY. If the web server is ever set to hand unmatched paths to this
 * script (a FallbackResource), /anything would render here too.
 * Without this check a front page would answer for every 404 on the site.
 * REQUEST_URI is the original URI; try_files rewrites SCRIPT_NAME, not this.
 * /index.php counts as the root because it is a genuine URL for this same
 * page, and because it is how the root gets tested locally.
 */
$requestPath   = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$isRootRequest = ($requestPath === '' || $requestPath === '/' || $requestPath === '/index.php');

$frontPage = $isRootRequest ? activeFrontPage() : null;

if ($frontPage !== null) {
    http_response_code(200);
    header('Content-Type: text/html; charset=utf-8');
    // The apex must never be indexed, even while it is showing something. This
    // does NOT stop a crawler following the iframe's src to the page's own
    // /uploads/ URL, which stays indexable by design -- so putting a page here
    // publicises that URL. It is not a way to show something semi-privately.
    header('X-Robots-Tag: noindex, nofollow');
    header('X-Content-Type-Options: nosniff');
    // Cache-Control: no-store is already set for us by session_start() in
    // helpers.php (PHP's default session.cache_limiter). That is what keeps `/`
    // uncached at the edge, and therefore what makes toggling off an immediate
    // takedown rather than a four-hour wait. If the session is ever removed
    // from this file, send no-store explicitly instead.
    require __DIR__ . '/../src/templates/frontpage_wrapper.php';
    exit;
}

// Present a generic, uninteresting error page.
// We send a "503 Service Unavailable" header to be technically correct and deter bots.
http_response_code(503);
header('X-Robots-Tag: noindex, nofollow');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Service Unavailable</title>
  <link rel="stylesheet" href="/assets/styles.css">
  <link rel="icon" href="/assets/favicon.ico" type="image/x-icon">
</head>
<body>
  <div class="login-card" style="text-align: center;">
    <h1>Service Unavailable</h1>
    <p style="margin-bottom: 2rem;">The requested service is not available.</p>

    <!-- The "escape hatch" button -->
    <a href="https://www.google.com" class="btn" style="padding: 12px 24px; font-size: 1.1rem;">Google works. Go there.</a>

    <!-- There is no link to the admin login page for security through obscurity. -->
  </div>
</body>
</html>
