<?php
// --- START: Sign-in Page ---
declare(strict_types=1);

/**
 * Sign-in, and first-run setup.
 *
 * With no password set yet, this page asks for the setup code (from
 * data/setup-code.txt, readable only through the hosting account's files) and
 * a new password. Once a password exists it is a plain sign-in form. Both are
 * CSRF-protected and share one lockout (see the Authentication section of
 * src/helpers.php).
 */

require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/config.php';

header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');

$dashboard = '/' . ADMIN_DASHBOARD_FILE;

if (isSignedIn()) {
    header('Location: ' . $dashboard);
    exit;
}

$setupMode = !isPasswordSet();
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // Counts as a failure from here on unless it succeeds.
    $wait = authBeginAttempt();
    if ($wait > 0) {
        $error = 'Too many wrong attempts. Try again in ' . max(1, (int)ceil($wait / 60)) . ' minute(s).';
    } elseif (!validateCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Your session expired. Please try again.';
    } elseif ($setupMode) {
        $code     = strtoupper(preg_replace('/\s+/', '', (string)($_POST['setup_code'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        $confirm  = (string)($_POST['password_confirm'] ?? '');
        $expected = authSetupCode();
        if ($expected === null) {
            $error = 'The app cannot write to its data folder. Check that the data folder exists and is writable.';
        } elseif (!hash_equals($expected, $code)) {
            authFailedAttempt();
            $error = 'That setup code is not right.';
        } else {
            // The code was right, so this was not a guess: forget the attempt.
            authClearFailures();
            if (strlen($password) < AUTH_MIN_PASSWORD_LEN) {
                $error = 'Use a password of at least ' . AUTH_MIN_PASSWORD_LEN . ' characters.';
            } elseif (!hash_equals($password, $confirm)) {
                $error = 'The two passwords do not match.';
            } elseif (!authSetPassword($password)) {
                $error = 'Could not save the password. Check that the data folder is writable.';
            } else {
                authSignIn();
                redirectWithMessage($dashboard, 'Password set. You are signed in.');
            }
        }
    } else {
        $password = (string)($_POST['password'] ?? '');
        $hash = authStoredHash();
        if ($hash !== null && password_verify($password, $hash)) {
            if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
                authSetPassword($password);
            }
            authClearFailures();
            authSignIn();
            header('Location: ' . $dashboard);
            exit;
        }
        authFailedAttempt();
        $error = 'Wrong password.';
    }
    regenerateCsrfToken();
}

if ($setupMode) {
    // Make sure the code exists on disk before we ask for it.
    authSetupCode();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= $setupMode ? 'Set up ephShare' : 'Sign in' ?></title>
  <link rel="stylesheet" href="/assets/styles.css?v=<?= @filemtime(__DIR__ . '/assets/styles.css') ?: '1' ?>">
  <link rel="icon" href="/assets/favicon.ico" type="image/x-icon">
</head>
<body>
  <div class="login-card">
    <h1><?= $setupMode ? 'Set up ephShare' : 'ephShare' ?></h1>
    <?php if ($error !== ''): ?>
      <div class="flash-message error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <?php displayFlashMessages(); ?>

    <form method="POST" action="/login.php" autocomplete="off">
      <?php csrfInput(); ?>
      <?php if ($setupMode): ?>
        <p>No password has been set yet. Open <code>data/setup-code.txt</code> in your hosting file
           manager and paste the code below, then choose a password.</p>
        <label for="setup_code">Setup code</label>
        <input type="text" id="setup_code" name="setup_code" required autocapitalize="characters" spellcheck="false">
        <label for="password">New password (at least <?= AUTH_MIN_PASSWORD_LEN ?> characters)</label>
        <input type="password" id="password" name="password" required minlength="<?= AUTH_MIN_PASSWORD_LEN ?>" autocomplete="new-password">
        <label for="password_confirm">Type it again</label>
        <input type="password" id="password_confirm" name="password_confirm" required minlength="<?= AUTH_MIN_PASSWORD_LEN ?>" autocomplete="new-password">
        <button type="submit" class="btn">Set password</button>
      <?php else: ?>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" required autofocus autocomplete="current-password">
        <button type="submit" class="btn">Sign in</button>
      <?php endif; ?>
    </form>
  </div>
</body>
</html>
<?php // --- END: Sign-in Page --- ?>
