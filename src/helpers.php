<?php
// --- START: Session and Security Configuration ---
declare(strict_types=1);

// This script MUST be included by ALL other PHP scripts.
// It initiates secure session parameters and defines core application constants.

// Application paths. Defined before the session starts, because sessions are
// stored in the data folder (see below).
//
// APP_ROOT_PATH is the folder that holds public/, src/ and data/. Only public/
// is the web server's document root; src/ and data/ have no URL at all.
if (!defined('APP_ROOT_PATH')) {
    define('APP_ROOT_PATH', realpath(__DIR__ . '/..'));
}
// User content, served to anyone by URL. All file operations are confined here.
if (!defined('APP_WEB_ROOT_PATH')) {
    define('APP_WEB_ROOT_PATH', APP_ROOT_PATH . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads');
}
// App state that must never be served: the password hash, the setup code, the
// login-attempt log, sessions and the front-page pointer. Outside the document
// root, so no URL can reach it.
if (!defined('APP_DATA_PATH')) {
    define('APP_DATA_PATH', APP_ROOT_PATH . DIRECTORY_SEPARATOR . 'data');
}

// The password hash, setup code and sessions live in data/. If the web
// server's document root has been set so that data/ is inside it, they could
// be downloaded, so refuse to run at all until that is fixed.
$docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
$dataReal = realpath(APP_DATA_PATH) ?: APP_DATA_PATH;
if ($docRoot !== false && $docRoot !== '' && PHP_SAPI !== 'cli'
    && str_starts_with(rtrim($dataReal, '/') . '/', rtrim($docRoot, '/') . '/')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "ephShare is not set up safely: the website's document root must be the 'public' folder, not the folder above it.\n";
    exit;
}

if (session_status() == PHP_SESSION_NONE) {
    // On shared hosting the default session folder can be shared with other
    // sites on the server. Keep ours in data/sessions when we can.
    $sessionDir = APP_DATA_PATH . DIRECTORY_SEPARATOR . 'sessions';
    if (!is_dir($sessionDir)) {
        @mkdir($sessionDir, 0700, true);
    }
    if (is_dir($sessionDir) && is_writable($sessionDir)) {
        session_save_path($sessionDir);
        // Our own folder means nothing else will clean it, so PHP must.
        ini_set('session.gc_probability', '1');
        ini_set('session.gc_divisor', '100');
    } else {
        error_log('ephshare: data/sessions is not writable; using the server default session folder');
    }
    // Server-side session lifetime, matched to the sign-in lifetime.
    ini_set('session.gc_maxlifetime', (string)(12 * 3600));

    // HttpOnly: client-side JavaScript cannot read the session cookie.
    ini_set('session.cookie_httponly', '1');

    // Secure: only send the cookie over HTTPS when the request is HTTPS.
    // X-Forwarded-Proto is deliberately NOT trusted: on shared hosting anyone
    // can send that header straight to the server.
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }

    // SameSite=Lax: the browser does not send the cookie on cross-site POSTs.
    session_set_cookie_params([
        'samesite' => 'Lax'
    ]);

    // Only ever accept a session ID we issued, never one supplied in a URL.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_name('ephshare_session');
    session_start();
}
// --- END: Session and Security Configuration ---

// --- START: Content Space ---
// This edition has one content space, public/uploads. The functions below are
// kept so the actions and views can keep passing a space around; they always
// answer 'public', whatever a request says.

/** The content root. There is only one. */
function spaceRoot(string $space): string {
    return APP_WEB_ROOT_PATH;
}

/** Always 'public'. Request parameters cannot change it. */
function requestSpace(): string {
    return 'public';
}

/** The <body> class for the space; kept for the stylesheet. */
function spaceBodyClass(): string {
    return 'space-public';
}

/** No space badge in this edition: there is only one space. */
function spaceBadge(): string {
    return '';
}

/**
 * Builds the browser-facing URL for a file in uploads/.
 * Each segment is encoded individually so that '/' stays a separator.
 */
function contentUrl(string $relativePath, string $space = 'public'): string {
    $encoded = implode('/', array_map('rawurlencode', explode('/', trim($relativePath, '/'))));
    return '/uploads/' . $encoded;
}
// --- END: Content Space ---


// --- START: CSRF Token Management Functions ---
/**
 * Generates a CSRF token and stores it in the session.
 * If a token already exists in the session, it returns the existing one.
 * @return string The current or newly generated CSRF token (cryptographically secure).
 */
function generateCsrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        // Use cryptographically secure random bytes to generate a unique token.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validates a submitted CSRF token against the one stored in the session.
 * Uses hash_equals for timing attack safe string comparison.
 * @param string $submittedToken The token received from the form.
 * @return bool True if valid, false otherwise.
 */
function validateCsrfToken(string $submittedToken): bool {
    // Return false if either token is missing to prevent comparison.
    if (empty($_SESSION['csrf_token']) || empty($submittedToken)) {
        return false;
    }
    // hash_equals prevents timing attacks by always taking the same amount of time to compare strings.
    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}

/**
 * Outputs a hidden HTML input field containing the current CSRF token.
 * This is used to protect POST requests from Cross-Site Request Forgery attacks.
 */
function csrfInput(): void {
    echo '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCsrfToken()) . '">';
}

/**
 * Regenerates the CSRF token.
 * This should be called after successful login, logout, or on token validation failure.
 */
function regenerateCsrfToken(): void {
    // Ensure session is active before trying to write to it.
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
// --- END: CSRF Token Management Functions ---


// --- START: Authentication and Redirection Functions ---
/*
 * SIGN-IN
 *
 * One admin, one password. The password is stored only as a password_hash()
 * in data/admin-password.hash, outside the document root.
 *
 * FIRST RUN. With no password file, /login.php asks for a setup code and a new
 * password. The setup code is generated by the app into data/setup-code.txt,
 * which only someone with access to the hosting account's files can read. That
 * is what stops a stranger who finds a fresh install from claiming it first.
 * The code is deleted once the password is set.
 *
 * FORGOTTEN PASSWORD. Delete data/admin-password.hash in the hosting file
 * manager. The app goes back to first-run setup with a new code, and every
 * existing sign-in ends (see authPasswordFingerprint()).
 *
 * GUESSING. Five wrong attempts from one address (an IPv6 address counts by
 * its /64) lock that address out for 15 minutes. There is deliberately no
 * site-wide lock: a stranger could use one to keep the owner out. Instead
 * every wrong attempt is slowed down. The setup code is counted the same way.
 */

const AUTH_PASSWORD_FILE     = 'admin-password.hash';
const AUTH_SETUP_CODE_FILE   = 'setup-code.txt';
const AUTH_ATTEMPTS_FILE     = 'login-attempts.json';
const AUTH_MIN_PASSWORD_LEN  = 12;
const AUTH_IDLE_SECONDS      = 2 * 3600;   // signed out after 2 hours idle
const AUTH_ABSOLUTE_SECONDS  = 12 * 3600;  // and after 12 hours regardless
const AUTH_IP_MAX_FAILURES   = 5;
const AUTH_IP_WINDOW         = 15 * 60;

function authDataFile(string $name): string {
    return APP_DATA_PATH . DIRECTORY_SEPARATOR . $name;
}

/** The stored password hash, or null when no password has been set yet. */
function authStoredHash(): ?string {
    $file = authDataFile(AUTH_PASSWORD_FILE);
    clearstatcache(true, $file);
    if (!is_file($file)) {
        return null;
    }
    $hash = trim((string)@file_get_contents($file));
    return $hash === '' ? null : $hash;
}

function isPasswordSet(): bool {
    return authStoredHash() !== null;
}

/**
 * Identifies the current password without revealing it. Stored in the session
 * at sign-in and compared on every request, so setting a new password (or
 * deleting the password file) ends every existing sign-in.
 */
function authPasswordFingerprint(): string {
    return hash('sha256', (string)authStoredHash());
}

/** Writes a file in data/ atomically, readable by the owner only. */
function authWriteDataFile(string $name, string $contents): bool {
    if (!is_dir(APP_DATA_PATH) && !@mkdir(APP_DATA_PATH, 0700, true)) {
        return false;
    }
    $target = authDataFile($name);
    $tmp = $target . '.tmp-' . bin2hex(random_bytes(6));
    if (@file_put_contents($tmp, $contents, LOCK_EX) === false) {
        return false;
    }
    @chmod($tmp, 0600);
    if (!@rename($tmp, $target)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/**
 * The first-run setup code, created on first need. Null if it cannot be
 * written, in which case setup cannot proceed (fails closed).
 */
function authSetupCode(): ?string {
    $file = authDataFile(AUTH_SETUP_CODE_FILE);
    clearstatcache(true, $file);
    if (is_file($file)) {
        $code = trim((string)@file_get_contents($file));
        if ($code !== '') {
            return $code;
        }
    }
    // 16 characters from an alphabet with no look-alikes (no 0/O, 1/I/L).
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 16; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return authWriteDataFile(AUTH_SETUP_CODE_FILE, $code . "\n") ? $code : null;
}

/** Sets the admin password and removes the setup code. */
function authSetPassword(string $password): bool {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    if (!authWriteDataFile(AUTH_PASSWORD_FILE, $hash . "\n")) {
        return false;
    }
    @unlink(authDataFile(AUTH_SETUP_CODE_FILE));
    return true;
}

/**
 * The client's address for lockout purposes. REMOTE_ADDR only (forwarded
 * headers can be forged). IPv6 is grouped by /64, since one connection
 * usually owns a whole /64.
 */
function authClientIp(): string {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $bin = inet_pton($ip);
        if ($bin !== false) {
            return inet_ntop(substr($bin, 0, 8) . str_repeat("\0", 8)) . '/64';
        }
    }
    return $ip;
}

/**
 * Runs $fn over the login-attempt log under an exclusive lock, and saves what
 * it returns as the new log. The log is a list of [time, ip] pairs.
 */
function authWithAttempts(callable $fn): mixed {
    if (!is_dir(APP_DATA_PATH)) {
        @mkdir(APP_DATA_PATH, 0700, true);
    }
    $fh = @fopen(authDataFile(AUTH_ATTEMPTS_FILE), 'c+');
    if ($fh === false) {
        // Cannot record attempts, so cannot limit them: refuse instead.
        return null;
    }
    flock($fh, LOCK_EX);
    $raw = stream_get_contents($fh);
    $log = json_decode($raw ?: '[]', true);
    if (!is_array($log)) {
        $log = [];
    }
    $now = time();
    $log = array_values(array_filter($log, fn($a) => is_array($a) && ($a[0] ?? 0) > $now - AUTH_IP_WINDOW));
    [$newLog, $result] = $fn($log, $now);
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($newLog));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $result;
}

/**
 * Starts a sign-in (or setup) attempt. Returns seconds until this client may
 * try again, or 0 if it may try now. Checking and recording happen under one
 * lock, so firing many requests at once cannot slip extra guesses past the
 * limit: every attempt counts as a failure until authClearFailures() says it
 * succeeded. Fails closed (60 seconds) if the log cannot be written.
 */
function authBeginAttempt(): int {
    $ip = authClientIp();
    $wait = authWithAttempts(function (array $log, int $now) use ($ip) {
        $mine = array_filter($log, fn($a) => $a[1] === $ip && $a[0] > $now - AUTH_IP_WINDOW);
        if (count($mine) >= AUTH_IP_MAX_FAILURES) {
            return [$log, max(1, min(array_column($mine, 0)) + AUTH_IP_WINDOW - $now)];
        }
        $log[] = [$now, $ip];
        return [$log, 0];
    });
    return $wait === null ? 60 : (int)$wait;
}

/** A failed attempt: slow it down and log it. It is already counted. */
function authFailedAttempt(): void {
    error_log('ephshare: failed sign-in from ' . authClientIp());
    sleep(2);
}

/** A successful attempt: forget this client's failures. */
function authClearFailures(): void {
    $ip = authClientIp();
    authWithAttempts(fn(array $log, int $now) => [array_values(array_filter($log, fn($a) => $a[1] !== $ip)), null]);
}

/** Marks this session as signed in. Call only after the password checked out. */
function authSignIn(): void {
    session_regenerate_id(true);
    $_SESSION['auth'] = [
        'at'   => time(),
        'seen' => time(),
        'pw'   => authPasswordFingerprint(),
    ];
    regenerateCsrfToken();
}

/** True if this session is signed in and the sign-in is still valid. */
function isSignedIn(): bool {
    $auth = $_SESSION['auth'] ?? null;
    if (!is_array($auth) || !isPasswordSet()) {
        return false;
    }
    $now = time();
    if (($auth['at'] ?? 0) < $now - AUTH_ABSOLUTE_SECONDS
        || ($auth['seen'] ?? 0) < $now - AUTH_IDLE_SECONDS
        || !hash_equals((string)($auth['pw'] ?? ''), authPasswordFingerprint())) {
        unset($_SESSION['auth']);
        return false;
    }
    $_SESSION['auth']['seen'] = $now;
    return true;
}

/**
 * Gate for every admin page and action. Not signed in: a GET is sent to
 * /login.php, anything else (a form post) gets a bare 403.
 */
function authenticateAdmin(): void {
    if (isSignedIn()) {
        return;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        header('Location: /login.php');
    } else {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Not signed in.\n";
    }
    exit;
}


/**
 * Redirects the user to a specified location with a flash message stored in the session.
 * @param string $location The URL to redirect to (should be absolute from web root, e.g., '/admin.php').
 * @param string $message The message to display to the user.
 * @param string $type The type of message ('msg' for success, 'error' for error).
 */
function redirectWithMessage(string $location, string $message, string $type = 'msg'): void {
    // The session is already guaranteed to be active from the initial block.
    $_SESSION[$type] = $message; // Store the message in the session for display after redirect.
    header('Location: ' . $location);
    exit;
}

/**
 * Displays and then clears any flash messages (success or error) stored in the session.
 * Output includes CSS classes for standard styling.
 */
function displayFlashMessages(): void {
    $output = '';
    // The session is already guaranteed to be active from the initial block.
    if (!empty($_SESSION['msg'])) {
        $output .= '<div class="flash-message success">' . htmlspecialchars($_SESSION['msg']) . '</div>';
        unset($_SESSION['msg']); // Clear message after display (flash message pattern).
    }
    if (!empty($_SESSION['error'])) {
        $output .= '<div class="flash-message error">' . htmlspecialchars($_SESSION['error']) . '</div>';
        unset($_SESSION['error']); // Clear message after display.
    }
    if ($output !== '') {
        echo $output;
    }
}
// --- END: Authentication and Redirection Functions ---


// --- START: Path and Filesystem Validation Functions ---
/**
 * Helper to define a constant only if it's not already defined.
 * @param string $name The name of the constant.
 * @param mixed $value The value of the constant.
 */
function define_once(string $name, mixed $value): void {
    if (!defined($name)) {
        define($name, $value);
    }
}

/**
 * Validates a user-supplied path relative to the application's *User Content* root directory (`public/uploads/`).
 * This is the primary defense against Directory Traversal attacks (LFI/RFI).
 *
 * @param string $relativePath The user-supplied path (e.g., 'images/pic.jpg').
 * @param bool $mustExist If true, the resolved path must exist on the filesystem.
 * @param ?string $mustBeType If set to 'file' or 'dir', checks if the path is of that type.
 * @return string|false The absolute, validated, and safe path if successful, or false on failure.
 */
function validateAndResolvePath(string $relativePath, bool $mustExist = true, ?string $mustBeType = null, string $space = 'public'): string|false {

    // Prevent immediate, explicit directory traversal attempts (e.g., '..') in the path string.
    if (strpos($relativePath, '..') !== false) {
        return false;
    }

    // Never touch dotfiles or dot-folders (uploads/.htaccess is what stops
    // uploaded files running as code; nothing in the app may edit or delete it).
    foreach (preg_split('#[/\\\\]#', $relativePath) as $segment) {
        if ($segment !== '' && $segment[0] === '.') {
            return false;
        }
    }

    $webRootPath = spaceRoot($space);

    // 1. Construct the full path candidate (relative to the selected space's root)
    $trimmedRelativePath = trim($relativePath, DIRECTORY_SEPARATOR . '/');
    $fullPathCandidate = $webRootPath;
    if ($trimmedRelativePath !== '') {
        $fullPathCandidate .= DIRECTORY_SEPARATOR . $trimmedRelativePath;
    }

    // 2. Resolve the path.
    // realpath() is used to canonicalize the path, resolving all symbolic links and redundant directory separators.
    $realFullPath = $mustExist ? realpath($fullPathCandidate) : false;

    // A. Handle case where path MUST exist and failed realpath.
    if ($mustExist && $realFullPath === false) {
        return false;
    }

    // B. If path does NOT need to exist (for create/upload operations),
    // we must check if its intended parent is valid and writable.
    if (!$mustExist) {
        $parentDir = dirname($fullPathCandidate);
        $realParentDir = realpath($parentDir);

        // --- CORRECTED LOGIC FOR ROOT WRITABILITY ---
        // The target for the writability check is the directory where the new item will be created.
        // If the relative path is empty, the target is the web root itself.
        // Otherwise, the target is the resolved parent directory.
        $writeCheckTarget = ($trimmedRelativePath === '') ? $webRootPath : $realParentDir;

        // Ensure the target for writing exists and is a sub-path of the space's root
        $webRootNormalized = rtrim(str_replace('\\', '/', $webRootPath), '/');
        $writeCheckTargetNormalized = rtrim(str_replace('\\', '/', $writeCheckTarget ?: ''), '/');

        // Check 1: Target must exist (realpath success or it's the root)
        // Check 2: Target must be inside the web root (Chroot check)
        // Check 3: Target must be writable
        if ($writeCheckTarget === false || strpos($writeCheckTargetNormalized, $webRootNormalized) !== 0 || !is_writable($writeCheckTarget)) {
            return false;
        }

        // If the path doesn't exist but its parent is valid and writable, return the non-real path candidate for writing/creation
        return $fullPathCandidate;
    }


    // 3. Ensure the resolved path is a child of or same as the space's root
    // This is the CRITICAL, final check against Directory Traversal after realpath.
    $webRootNormalized = rtrim(str_replace('\\', '/', $webRootPath), '/');
    $fullPathNormalized = rtrim(str_replace('\\', '/', $realFullPath), '/');

    if (strpos($fullPathNormalized, $webRootNormalized) !== 0) {
        return false; // Path has broken out of the document root!
    }

    // 4. Perform type checks
    if ($mustBeType === 'file' && !is_file($realFullPath)) {
        return false;
    }
    if ($mustBeType === 'dir' && !is_dir($realFullPath)) {
        return false;
    }

    return $realFullPath; // Path is valid, safe, and of the correct type.
}


/**
 * Decides which entries of a ZIP archive are safe to extract into uploads/.
 *
 * ZipArchive::extractTo() on a whole archive is unsafe: a zip is just a list of
 * attacker-chosen filenames, so it will happily write shell.php into uploads/
 * and bypass every extension check the upload path enforces. We inspect every
 * entry first and extract only the ones that pass.
 *
 * @param ZipArchive $zip An already-opened archive.
 * @return array{0: string[], 1: int} [safe entry names, rejected count]
 */
function vetZipEntries(ZipArchive $zip): array {
    $safeEntries = [];
    $rejected    = 0;

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $entry = $zip->getNameIndex($i);
        if (!is_string($entry) || $entry === '') {
            $rejected++;
            continue;
        }

        // Normalise separators so a Windows-authored zip can't sneak past.
        $normalised = str_replace('\\', '/', $entry);

        // Trailing slash marks a directory entry.
        $isDir = substr($normalised, -1) === '/';

        // Reject absolute paths and any traversal segment.
        if ($normalised[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $normalised)) {
            $rejected++;
            continue;
        }

        // Reject any dotfile or dot-folder segment (.htaccess, .user.ini, ...).
        if (preg_match('#(^|/)\.#', $normalised)) {
            $rejected++;
            continue;
        }

        // Reject anything that isn't a plain relative path of safe characters.
        // This also rules out null bytes and control characters.
        if (!preg_match('#^[A-Za-z0-9._/ -]+$#', $normalised)) {
            $rejected++;
            continue;
        }

        if ($isDir) {
            $safeEntries[] = $entry;
            continue;
        }

        // Files must carry a whitelisted extension. This is what stops shell.php.
        if (!isAllowedUploadFilename(basename($normalised))) {
            $rejected++;
            continue;
        }

        $safeEntries[] = $entry;
    }

    return [$safeEntries, $rejected];
}

/**
 * True if $absPath is the uploads folder itself. Item operations (delete,
 * rename, move, duplicate, archive) must refuse it: "/" resolves there.
 */
function isUploadsRoot(string|false $absPath): bool {
    return $absPath !== false && rtrim(str_replace('\\', '/', $absPath), '/') === rtrim(str_replace('\\', '/', (string)realpath(APP_WEB_ROOT_PATH)), '/');
}

/**
 * Formats bytes into a human-readable string (KB, MB, GB).
 * @param int $bytes The number of bytes.
 * @param int $precision The number of decimal places.
 * @return string The formatted size string.
 */
function formatBytes(int $bytes, int $precision = 2): string {
    if ($bytes < 0) return 'N/A'; // Handle potential errors or negative values
    if ($bytes === 0) return '0 B';

    $size   = ['B', 'KB', 'MB', 'GB', 'TB', 'PB', 'EB', 'ZB', 'YB'];
    // Calculate factor using logarithm for greater range
    $factor = floor(log($bytes, 1024));

    // Ensure factor is within array bounds
    $factor = max(0, min(count($size) - 1, $factor));

    $unit   = $size[$factor];

    return sprintf("%.{$precision}f", $bytes / pow(1024, $factor)) . ' ' . $unit;
}
// --- END: Path and Filesystem Validation Functions ---
