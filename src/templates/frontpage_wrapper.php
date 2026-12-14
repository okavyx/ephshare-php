<?php
// --- START: Front Page Wrapper ---
declare(strict_types=1);

/**
 * The thin ephShare frame around an admin-chosen public HTML page.
 *
 * Rendered ONLY by public/index.php, only for an exact-root request, and only
 * after activeFrontPage() has re-validated the target. Expects $frontPage.
 *
 * WHY AN IFRAME AND NOT THE PAGE'S OWN BYTES
 * Serving the HTML inline at `/` would break every relative reference it has:
 * a page that asks for `report.css` next to itself would have the browser
 * request `/report.css`, which is not the file. Fixing that means injecting a
 * <base> tag or rewriting the author's HTML, and root-absolute references
 * (`/assets/x.png`) stay broken regardless. In a frame the document keeps its
 * real /uploads/ URL, so images, stylesheets, fonts and links resolve exactly
 * as they do when the page is opened directly. Nothing is rewritten.
 */

if (!isset($frontPage) || !is_array($frontPage)) {
    // Defensive: this template must never render on its own.
    http_response_code(503);
    exit;
}

$src   = htmlspecialchars($frontPage['url'], ENT_QUOTES, 'UTF-8');
$title = frontPageTitle($frontPage['abs']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title><?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?></title>
<link rel="icon" href="/assets/favicon.ico" type="image/x-icon">
<style>
  /*
   * Deliberately inline, and deliberately NOT /assets/styles.css: that is the
   * admin stylesheet, and a regression in it should
   * never be able to take the public apex with it.
   */
  html, body { margin: 0; padding: 0; height: 100%; overflow: hidden; }

  body {
    display: flex;
    flex-direction: column;
    height: 100vh;
    height: 100dvh;   /* dvh where supported: without it, mobile Safari's
                         collapsing URL bar leaves a dark strip at the bottom */
    background: #121828;
    font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  }

  .ephbar {
    flex: 0 0 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 34px;
    padding-top: env(safe-area-inset-top, 0px);   /* notched iPhones */
    background: #121828;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    letter-spacing: 0.06em;
    user-select: none;
    -webkit-user-select: none;
  }
  .ephbar img { width: 16px; height: 16px; display: block; }

  .ephframe {
    flex: 1 1 auto;
    min-height: 0;    /* load-bearing: without it a tall framed document pushes
                         past the flex container and scrolls the bar off screen */
    width: 100%;
    border: 0;
    display: block;
    background: #fff;
  }
</style>
</head>
<body>
  <!-- Branding only. Nothing clickable, so there is nothing here to probe and
       nothing that advertises an admin surface. -->
  <div class="ephbar" role="presentation">
    <img src="/assets/favicon-32x32.png" alt="" aria-hidden="true">
    <span>ephShare</span>
  </div>

  <?php
  /*
   * THE SANDBOX IS DELIBERATE, AND allow-same-origin IS DELIBERATELY ABSENT.
   *
   * Without it the framed page is same-origin with this site: it could
   * navigate the top window to a phishing clone of the apex, and if a signed-in
   * admin ever viewed it, fetch /admin.php for a CSRF token and drive
   * /action.php as them. Omitting allow-same-origin gives the frame an opaque
   * origin and all of that goes away.
   *
   * The cost: the framed page cannot use localStorage, document.cookie, or
   * same-origin fetch. Static pages do not. If a future page genuinely needs
   * them, that is a deliberate per-page decision, not a default to relax here.
   *
   * allow-top-navigation is also absent on purpose: it is what stops a
   * compromised published page redirecting the site away from itself.
   *
   * src is HOST-RELATIVE and must stay that way. The site sends
   * X-Frame-Options: SAMEORIGIN, so an absolute URL on another hostname (www.
   * versus bare, say) would be cross-origin and the browser would refuse it.
   */
  ?>
  <iframe class="ephframe"
          src="<?= $src ?>"
          title="<?= htmlspecialchars($title, ENT_QUOTES, 'UTF-8') ?>"
          sandbox="allow-scripts allow-forms allow-popups allow-popups-to-escape-sandbox"
          referrerpolicy="no-referrer"
          loading="eager"></iframe>
</body>
</html>
<?php // --- END: Front Page Wrapper --- ?>
