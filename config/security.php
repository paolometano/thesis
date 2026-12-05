<?php
/**
 * config/security.php
 * ───────────────────────────────────────────────────────────────────
 * BSCS Academic Advising System v9.0 — Security & Authentication
 *
 * FUNCTION FLOW / AGOS SANG MGA FUNCTION
 * EN: Harden the session -> authenticate and authorize roles -> verify CSRF
 * tokens -> sanitize output and validate input -> queue messages and redirect
 * -> send security headers and handle application errors.
 * IL: Protektahan ang session -> patunayan ang login kag role -> usisaon ang CSRF
 * token -> limpyohan ang output kag input -> magbutang sang mensahe kag redirect
 * -> magpadala sang security headers kag magdumala sang errors.
 *
 * FUNCTION MAP / MAPA SANG MGA FUNCTION
 * EN: initSession/loginUser/logoutUser manage sessions; requireAuth and role
 * guards restrict routes; generate/verifyCsrfToken protect state-changing forms;
 * sanitize/clean helpers handle output/input; flash/redirect manage navigation;
 * sendSecurityHeaders/setGlobalErrorHandlers configure response protection.
 * IL: Ang session functions nagahanda kag nagatapos sang login; ang auth guards
 * nagapugong sang indi awtorisado nga ruta; ang CSRF functions nagaprotekta sang
 * forms; ang sanitize/clean helpers nagalimpyo sang data; ang flash/redirect
 * nagadumala sang feedback kag pagbalhin; ang header/error functions nagahanda
 * sang proteksyon kag pagdumala sang sala.
 * METHOD STEPS / MGA HAKBANG SANG METHODS
 * initSession -> isAuthenticated/currentRole -> requireAuth/role guard:
 * start a protected session and enforce route access.
 * generateCsrfToken -> verifyCsrfToken( Json): protect form and AJAX writes.
 * cleanStr/cleanInt/cleanFloat/cleanStudentNo -> sanitize/ sanitizeHtml:
 * validate request values and safely encode output.
 * flash/getFlashMessages -> redirect/redirectTo: return feedback and navigate.
 * sendSecurityHeaders/setGlobalErrorHandlers: secure the response and report failures.
 * Ilonggo: session -> login/role check -> CSRF -> limpyo kag validate data ->
 * flash/redirect -> security headers kag error handler.
 *
 * PURPOSE:
 *   Handles all security-related functionality:
 *   - Session management (start, timeout, rotation)
 *   - Login / logout
 *   - CSRF protection (prevents fake form submissions)
 *   - Input sanitization (prevents XSS attacks)
 *   - HTTP security headers
 *   - Global error handling
 *
 * ── CHANGES IN v9.0 ─────────────────────────────────────────────
 *   - Added clearer inline comments for thesis documentation
 *   - All bug fixes from v8.0 retained (see below)
 *
 * ── BUG HISTORY ─────────────────────────────────────────────────
 *
 *  BUG 1 (FATAL — FIXED in v6):
 *    sendSecurityHeaders() referenced SUPABASE_URL (never defined).
 *    This crashed EVERY page load. Fixed by removing the undefined constant.
 *    The app uses local MySQL — no Supabase URL needed.
 *
 *  BUG 2 (FIXED in v6):
 *    logoutUser() called session_destroy() BEFORE setcookie().
 *    Cookie params become unavailable after session is destroyed.
 *    Fixed: call setcookie() first, then session_destroy().
 *
 *  BUG 3 (FIXED in v6):
 *    After idle timeout, session_start() was called without resetting
 *    session_name() first, causing a PHP warning.
 *    Fixed: call session_name(SESSION_NAME) before the second session_start().
 *
 *  BUG 4 (FIXED in v6):
 *    redirectTo() had no protection against HTTP header injection via \r\n.
 *    Fixed: strip \r, \n, and their URL-encoded forms from the URL.
 *
 *  BUG 5 (FIXED in v6):
 *    verifyCsrfToken() and sendSecurityHeaders() could emit "headers already sent"
 *    warnings if called after any output. Fixed: added headers_sent() guards.
 */

declare(strict_types=1);

// Safety: this file must not be opened directly in the browser
defined('APP_ROOT') or die('Direct access not permitted.');

// =============================================================================
// SESSION MANAGEMENT
// =============================================================================

/**
 * initSession()
 *
 * Starts and configures the PHP session with security hardening.
 *
 * Key security features:
 *  - Strict mode: session IDs must exist on the server (no client-invented IDs)
 *  - Cookies only: session ID never exposed in the URL
 *  - HttpOnly flag: JavaScript cannot read the session cookie (XSS protection)
 *  - SameSite=Strict: cookie not sent on cross-site requests (CSRF protection)
 *  - Idle timeout: auto-logout after SESSION_LIFETIME seconds of inactivity
 *  - ID rotation: session ID regenerated every 30 minutes (hijacking protection)
 */
function initSession(): void
{
    // Don't start a second session if one is already running
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Configure session settings BEFORE starting the session
    ini_set('session.use_strict_mode',    '1');    // Reject unknown session IDs
    ini_set('session.use_only_cookies',   '1');    // Session ID in cookie, not URL
    ini_set('session.use_trans_sid',      '0');    // No session ID in URLs
    ini_set('session.cookie_httponly',    '1');    // Cookie not accessible via JavaScript
    ini_set('session.cookie_samesite',    'Strict');
    ini_set('session.gc_maxlifetime',     (string) SESSION_LIFETIME);
    ini_set('session.cookie_lifetime',    '0');    // Cookie deleted when browser closes

    // Enable Secure flag only on HTTPS (not needed for local XAMPP)
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        ini_set('session.cookie_secure', '1');
    }

    // Fix for XAMPP: use system temp dir if the default session path is not writable
    $savePath = session_save_path() ?: '';
    if (PHP_SAPI !== 'cli' && $savePath !== '' && !is_writable($savePath)) {
        session_save_path(sys_get_temp_dir());
    }

    session_name(SESSION_NAME);
    session_start();

    // On the very first visit: set timestamps and regenerate the session ID
    if (!isset($_SESSION['_created'])) {
        $_SESSION['_created']     = time();
        $_SESSION['_last_active'] = time();
        session_regenerate_id(true);  // Prevent session fixation attacks
    }

    // Check for idle timeout — if inactive too long, destroy the session
    $lastActive = $_SESSION['_last_active'] ?? 0;
    if ((time() - $lastActive) > SESSION_LIFETIME) {
        session_unset();
        session_destroy();

        // BUG FIX: must reset session_name() before starting a new session
        session_name(SESSION_NAME);
        session_start();

        $_SESSION['_created']     = time();
        $_SESSION['_last_active'] = time();
        session_regenerate_id(true);
        return;
    }

    // Update last active timestamp on every request
    $_SESSION['_last_active'] = time();

    // Rotate the session ID every 30 minutes for extra security
    if ((time() - ($_SESSION['_created'] ?? 0)) > 1800) {
        session_regenerate_id(true);
        $_SESSION['_created'] = time();
    }
} // end of initSession()

// =============================================================================
// AUTHENTICATION HELPERS
// =============================================================================

/**
 * requireAuth()
 *
 * Redirects to the login page if the user is not authenticated.
 * Use at the top of any page that requires login.
 */
function requireAuth(): void
{
    if (empty($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
        // Remember where the user was trying to go, so we can send them back after login
        $_SESSION['redirect_after_login'] = filter_var(
            $_SERVER['REQUEST_URI'] ?? '',
            FILTER_SANITIZE_URL
        );
        $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
        $loginPage = $script === 'teacher_portal.php'
            ? 'teacher_login.php'
            : 'home.php';
        header('Location: ' . $loginPage);
        exit;
    }

    if (!in_array(currentRole(), ['super_admin', 'program_head', 'teacher'], true)) {
        logoutUser();
        redirectTo('home.php');
    }

    if (currentRole() === 'program_head') {
        $headId = (int)($_SESSION['program_head_db_id'] ?? 0);
        if ($headId > 0) {
            $account = dbQuery(
                'SELECT is_active, password_change_required FROM program_heads WHERE id = ? LIMIT 1',
                [$headId]
            )[0] ?? null;
            if (!$account || (int)$account['is_active'] !== 1) {
                logoutUser();
                redirectTo('home.php');
            }
            $_SESSION['password_change_required'] =
                (int)($account['password_change_required'] ?? 0) === 1;
        }
        if (!empty($_SESSION['password_change_required']) &&
            basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'change_password.php') {
            redirectTo('change_password.php');
        }

    } elseif (currentRole() === 'teacher') {
        $teacherId = (int)($_SESSION['teacher_db_id'] ?? 0);
        if ($teacherId > 0) {
            $account = dbQuery(
                'SELECT is_active FROM teachers WHERE teacher_id=? LIMIT 1',
                [$teacherId]
            )[0] ?? null;
            if (!$account || (int)$account['is_active'] !== 1) {
                logoutUser();
                redirectTo('teacher_login.php');
            }
        }
    }
} // end of requireAuth()

/**
 * requireAuthJson()
 *
 * Same as requireAuth() but returns a JSON error response instead of redirecting.
 * Use for AJAX endpoints that expect JSON.
 */
function requireAuthJson(): void
{
    if (empty($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
        if (!headers_sent()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode(['error' => 'Unauthorized. Please log in.'], JSON_THROW_ON_ERROR);
        exit;
    }
} // end of requireAuthJson()

/**
 * isAuthenticated()
 *
 * Returns true if the current user is logged in.
 *
 * @return bool
 */
function isAuthenticated(): bool
{
    return !empty($_SESSION['authenticated']) && $_SESSION['authenticated'] === true;
} // end of isAuthenticated()

/**
 * loginUser()
 *
 * Marks the session as authenticated and records login metadata.
 * Called after successful credential verification.
 *
 * Also regenerates the session ID to prevent session fixation:
 * an attacker who had the old session ID can no longer use it.
 *
 * BUG FIX (v10): previously, callers set extra session data (e.g.
 * $_SESSION['user'] = [...]) BEFORE calling this function — but this
 * function calls session_unset(), which wiped that data out immediately.
 * The fix: any extra session fields (such as role) are now passed
 * in via $extra and written AFTER session_unset()/regeneration, so they
 * actually survive.
 *
 * @param string $username  The username/display name to store in the session
 * @param array  $extra     Optional extra session fields, e.g.
 *                          ['role' => 'program_head']
 */
function loginUser(string $username, array $extra = []): void
{
    session_unset();
    session_regenerate_id(true);   // New session ID after login (security best practice)

    $_SESSION['authenticated'] = true;
    $_SESSION['username']      = $username;
    $_SESSION['login_time']    = time();
    $_SESSION['_created']      = time();
    $_SESSION['_last_active']  = time();

    // Write identity and authorization fields only after session_unset().
    $_SESSION['role'] = $extra['role'] ?? 'program_head';
    foreach (['program_head_id', 'program_head_db_id', 'teacher_db_id', 'password_change_required'] as $key) {
        if (array_key_exists($key, $extra)) {
            $_SESSION[$key] = $extra[$key];
        }
    }
} // end of loginUser()

// =============================================================================
// ROLE ACCESS HELPERS
// =============================================================================

/**
 * currentRole()
 * Returns the logged-in user's role, e.g. 'super_admin' or 'program_head'.
 */
function currentRole(): string
{
    return (string)($_SESSION['role'] ?? 'program_head');
} // end of currentRole()

/**
 * isSuperAdmin()
 * True if the logged-in user is the super admin.
 */
function isSuperAdmin(): bool
{
    return currentRole() === 'super_admin';
} // end of isSuperAdmin()

/**
 * requireSuperAdmin()
 *
 * Protects administration routes. A valid login is not enough.
 * The current session must explicitly have the super_admin role.
 *
 * Study note:
 * Authorization answers "what is this logged-in user allowed to do?"
 * Authentication only answers "who is this user?"
 */
function requireSuperAdmin(): void
{
    if (!isAuthenticated() || !isSuperAdmin()) {
        http_response_code(403);
        $page_title = 'Access Denied';
        $page_subtitle = 'Administrator privileges are required.';
        include APP_ROOT . '/views/error.php';
        exit;
    }
} // end of requireSuperAdmin()

/** Restricts academic record operations to active Program Head accounts. */
function requireProgramHead(): void
{
    if (!isAuthenticated() || currentRole() !== 'program_head') {
        http_response_code(403);
        $page_title = 'Access Denied';
        $page_subtitle = 'Program Head privileges are required for student academic records.';
        include APP_ROOT . '/views/error.php';
        exit;
    }

    $headId = (int)($_SESSION['program_head_db_id'] ?? 0);
    $account = $headId > 0
        ? (dbQuery(
            'SELECT is_active, password_change_required FROM program_heads WHERE id = ? LIMIT 1',
            [$headId]
        )[0] ?? null)
        : null;
    if (!$account || (int)$account['is_active'] !== 1) {
        logoutUser();
        redirectTo('home.php');
    }
    $_SESSION['password_change_required'] =
        (int)($account['password_change_required'] ?? 0) === 1;

    if (!empty($_SESSION['password_change_required']) &&
        basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'change_password.php') {
        redirectTo('change_password.php');
    }
} // end of requireProgramHead()

/** JSON variant used by student-data AJAX routes. */
function requireProgramHeadJson(): void
{
    if (!isAuthenticated() || currentRole() !== 'program_head') {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['error' => 'Program Head privileges are required.'], JSON_THROW_ON_ERROR);
        exit;
    }

    if (!empty($_SESSION['password_change_required'])) {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['error' => 'Password change is required before accessing academic records.'], JSON_THROW_ON_ERROR);
        exit;
    }
} // end of requireProgramHeadJson()

/** Require an authenticated, active teacher account. */
function requireTeacher(): void
{
    if (!isAuthenticated() || currentRole() !== 'teacher') {
        http_response_code(403);
        echo 'Teacher privileges are required.';
        exit;
    }

    $teacherId = (int)($_SESSION['teacher_db_id'] ?? 0);
    $account = $teacherId > 0
        ? (dbQuery(
            'SELECT is_active, password_change_required FROM teachers WHERE teacher_id=? LIMIT 1',
            [$teacherId]
        )[0] ?? null)
        : null;

    if (!$account || (int)$account['is_active'] !== 1) {
        logoutUser();
        redirectTo('teacher_login.php');
    }

    $_SESSION['password_change_required'] =
        (int)($account['password_change_required'] ?? 0) === 1;
} // end of requireTeacher()

/**
 * studentExists()
 * True if the requested student exists. Administrator-only routes use
 * separate role checks.
 *
 * @param array|null $student  A student row, or null
 */
function studentExists(?array $student): bool
{
    return $student !== null;
} // end of studentExists()

/**
 * logoutUser()
 *
 * Clears the session and expires the session cookie.
 *
 * BUG FIX (v6): setcookie() must be called BEFORE session_destroy()
 * because after destroy, session_get_cookie_params() returns empty values.
 */
function logoutUser(): void
{
    // Step 1: Expire the session cookie in the browser
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 86400,     // Set expiry in the past = delete the cookie
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    // Step 2: Clear all session variables and destroy the server-side session
    session_unset();
    session_destroy();
} // end of logoutUser()

// =============================================================================
// CSRF PROTECTION
// =============================================================================
//
// CSRF (Cross-Site Request Forgery) is an attack where a malicious website
// tricks a logged-in user's browser into sending a request to this system.
//
// We protect against this by including a secret token in every form.
// The server checks the token on every POST request.
// An attacker cannot know the token value, so their fake request is rejected.

/**
 * generateCsrfToken()
 *
 * Returns the current CSRF token, generating a new one if needed.
 * Tokens are valid for 30 minutes and then automatically refreshed.
 *
 * @return string  64-character hex token
 */
function generateCsrfToken(): string
{
    $now = time();

    // Generate a new token if there isn't one, or if the current one is expired (>30 min)
    if (
        empty($_SESSION['csrf_token']) ||
        empty($_SESSION['csrf_token_time']) ||
        ($now - $_SESSION['csrf_token_time']) > 1800
    ) {
        $_SESSION['csrf_token']      = bin2hex(random_bytes(32));   // 64-char secure random token
        $_SESSION['csrf_token_time'] = $now;
    }

    return $_SESSION['csrf_token'];
} // end of generateCsrfToken()

/**
 * verifyCsrfToken()
 *
 * Validates the CSRF token from a POST form submission.
 * Shows a 403 Forbidden error page if the token is missing or wrong.
 *
 * Call this at the top of any POST handler.
 */
function verifyCsrfToken(): void
{
    $token = $_POST['csrf_token'] ?? '';

    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)    // Constant-time comparison (timing attack safe)
    ) {
        appLog('warning', 'CSRF token mismatch', [
            'uri'  => $_SERVER['REQUEST_URI'] ?? '',
            'user' => $_SESSION['username']   ?? 'unknown',
            'ip'   => $_SERVER['REMOTE_ADDR'] ?? '',
        ]);

        if (!headers_sent()) {
            http_response_code(403);
        }

        echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
            . '<title>403 Forbidden</title>'
            . '<style>body{font-family:sans-serif;text-align:center;padding:60px;'
            . 'background:#0f172a;color:#f8fafc}h2{color:#ef4444}a{color:#60a5fa}</style></head>'
            . '<body><h2>403 — Security Token Invalid</h2>'
            . '<p>Your session may have expired. Please go back and try again.</p>'
            . '<p><a href="index.php">Return to Dashboard</a></p></body></html>';
        exit;
    }

    // Rotate the token after each successful POST (one-time use per request)
    $_SESSION['csrf_token']      = bin2hex(random_bytes(32));
    $_SESSION['csrf_token_time'] = time();
} // end of verifyCsrfToken()

/**
 * verifyCsrfTokenJson()
 *
 * Same as verifyCsrfToken() but returns a JSON error for AJAX requests.
 * Accepts token from either POST body or X-CSRF-Token header.
 */
function verifyCsrfTokenJson(): void
{
    $token = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');

    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        appLog('warning', 'CSRF mismatch on AJAX', ['uri' => $_SERVER['REQUEST_URI'] ?? '']);

        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=UTF-8');
        }

        echo json_encode(['error' => 'CSRF token invalid.'], JSON_THROW_ON_ERROR);
        exit;
    }
} // end of verifyCsrfTokenJson()

// =============================================================================
// INPUT SANITIZATION
// =============================================================================

/**
 * sanitize()
 *
 * Escapes a value for safe HTML output. Use on ALL user-supplied data
 * before displaying it in HTML to prevent XSS attacks.
 *
 * Example: echo sanitize($student['full_name']);
 *
 * @param mixed $val  Any value (will be cast to string)
 * @return string     HTML-escaped string
 */
function sanitize(mixed $val): string
{
    return htmlspecialchars((string) $val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
} // end of sanitize()

/**
 * sanitizeHtml()
 *
 * For APP-GENERATED strings that already contain safe HTML entities
 * like &#9888; (⚠) and &#10003; (✓) produced by RulesEngine::riskExplanation().
 *
 * WHY NOT sanitize():
 *   Using sanitize() on "&#9888;" would double-escape it to "&amp;#9888;"
 *   which would display as the literal text "&#9888;" on screen.
 *   This function preserves the entities while still stripping real HTML tags.
 *
 * IMPORTANT: Only use this for app-generated strings — NEVER for user input.
 *
 * @param string $val  App-generated string with HTML entities
 * @return string      Safe string with entities preserved, tags stripped
 */
function sanitizeHtml(string $val): string
{
    return strip_tags($val, '<strong><em>');
} // end of sanitizeHtml()

/**
 * cleanStr()
 *
 * Strips HTML tags and trims whitespace from a string.
 * Truncates to $maxLen characters to prevent oversized inputs.
 *
 * @param string $val     Input string
 * @param int    $maxLen  Maximum allowed length
 * @return string
 */
function cleanStr(string $val, int $maxLen = 500): string
{
    $cleaned = trim(strip_tags($val));

    if (mb_strlen($cleaned) > $maxLen) {
        $cleaned = mb_substr($cleaned, 0, $maxLen);
    }

    return $cleaned;
} // end of cleanStr()

/**
 * cleanInt()
 *
 * Extracts an integer from a value, stripping all non-numeric characters.
 *
 * @param mixed $val
 * @return int
 */
function cleanInt(mixed $val): int
{
    return (int) filter_var($val, FILTER_SANITIZE_NUMBER_INT);
} // end of cleanInt()

/**
 * cleanFloat()
 *
 * Extracts a float from a value.
 *
 * @param mixed $val
 * @return float
 */
function cleanFloat(mixed $val): float
{
    return (float) filter_var($val, FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
} // end of cleanFloat()

/**
 * cleanStudentNo()
 *
 * Validates and cleans a student number.
 * Acceptable formats: "MP-C12190", "2025-C-001", "AJ-C081404", etc.
 * Returns empty string if the format is invalid.
 *
 * @param string $val  Raw input from form
 * @return string      Cleaned student number, or '' if invalid
 */
function cleanStudentNo(string $val): string
{
    $cleaned = trim(strip_tags(strtoupper($val)));

    // Allow letters, digits, hyphens; 3–40 characters
    if (!preg_match('/^[A-Z0-9][A-Z0-9\-]{2,39}$/i', $cleaned)) {
        return '';
    }

    return $cleaned;
} // end of cleanStudentNo()

// =============================================================================
// FLASH MESSAGES
// =============================================================================
//
// Flash messages are one-time notifications that appear after a redirect.
// They are stored in the session and automatically cleared after being shown.

/**
 * flash()
 *
 * Adds a flash message to the session.
 * It will be displayed once on the next page load, then removed.
 *
 * @param string $type     'success', 'danger', 'warning', or 'info'
 * @param string $message  The message to display
 */
function flash(string $type, string $message): void
{
    $allowed = ['success', 'danger', 'warning', 'info'];

    if (!in_array($type, $allowed, true)) {
        $type = 'info';
    }

    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
} // end of flash()

/**
 * getFlashMessages()
 *
 * Returns all pending flash messages and clears them from the session.
 * Call this once per page render in layout.php.
 *
 * @return array  List of ['type' => string, 'msg' => string]
 */
function getFlashMessages(): array
{
    $msgs = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $msgs;
} // end of getFlashMessages()

// =============================================================================
// REDIRECT HELPERS
// =============================================================================

/**
 * redirect()
 *
 * Redirects to index.php with optional query parameters.
 * Keys and values are sanitized before use in the URL.
 *
 * Example: redirect(['page' => 'students'])  → index.php?page=students
 *
 * @param array $params  Key-value pairs for query string
 */
function redirect(array $params = []): void
{
    $safe = [];

    foreach ($params as $k => $v) {
        // Only allow alphanumeric keys with underscores
        $k = preg_replace('/[^a-z0-9_]/i', '', (string) $k);
        $v = rawurlencode((string) $v);

        if ($k !== '') {
            $safe[$k] = $v;
        }
    }

    $qs = $safe ? '?' . implode('&', array_map(
        fn($k, $v) => $k . '=' . $v,
        array_keys($safe),
        $safe
    )) : '';

    header('Location: index.php' . $qs);
    exit;
} // end of redirect()

/**
 * redirectTo()
 *
 * Redirects to any URL.
 * Strips \r\n characters to prevent HTTP header injection attacks.
 *
 * @param string $url  Target URL
 */
function redirectTo(string $url): void
{
    // BUG FIX: strip carriage return and newline to prevent header injection
    $url = str_replace(["\r", "\n", "%0d", "%0a", "%0D", "%0A"], '', $url);
    header('Location: ' . $url);
    exit;
} // end of redirectTo()

// =============================================================================
// HTTP SECURITY HEADERS
// =============================================================================

/**
 * sendSecurityHeaders()
 *
 * Adds HTTP headers that tell the browser to apply extra security policies.
 *
 * Headers explained:
 *  - X-Content-Type-Options: browser won't try to "sniff" the file type
 *  - X-Frame-Options: page can't be embedded in an iframe (prevents clickjacking)
 *  - Content-Security-Policy: whitelist of allowed resource origins
 *
 * BUG FIX (v6): Previous version referenced undefined constant SUPABASE_URL
 * which caused a FATAL ERROR on every page load. That line has been removed.
 */
function sendSecurityHeaders(): void
{
    // Guard: headers cannot be sent after output has already started
    if (headers_sent()) {
        return;
    }

    header_remove('X-Powered-By');   // Don't reveal PHP version to attackers
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header(
        "Content-Security-Policy: default-src 'self'; " .
        "script-src 'self' 'unsafe-inline' cdn.jsdelivr.net; " .
        "style-src 'self' 'unsafe-inline' cdn.jsdelivr.net fonts.googleapis.com fonts.gstatic.com; " .
        "font-src 'self' fonts.gstatic.com cdn.jsdelivr.net; " .
        "img-src 'self' data:; " .
        "connect-src 'self';"
    );
} // end of sendSecurityHeaders()

// =============================================================================
// GLOBAL ERROR HANDLERS
// =============================================================================

/**
 * setGlobalErrorHandlers()
 *
 * Registers custom handlers for PHP errors and uncaught exceptions.
 *
 * Why this is important:
 *  - In production, PHP errors should be LOGGED, not displayed to users.
 *    Showing raw PHP errors can reveal file paths, database names, etc.
 *  - In development mode (APP_ENV = 'development'), full error details are shown.
 *
 * Note: This does not suppress fatal parse errors — only runtime errors.
 */
function setGlobalErrorHandlers(): void
{
    // Handle PHP runtime errors (E_WARNING, E_NOTICE, etc.)
    set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline): bool {
        appLog('php_error', "[{$errno}] {$errstr}", [
            'file' => basename($errfile),
            'line' => $errline,
        ]);
        return true;   // Suppress default PHP error output — logged only
    }, E_ALL & ~E_NOTICE & ~E_STRICT);

    // Handle uncaught exceptions
    set_exception_handler(function (Throwable $e): void {
        appLog('exception', $e->getMessage(), [
            'file'  => basename($e->getFile()),
            'line'  => $e->getLine(),
            'class' => get_class($e),
        ]);

        if (!headers_sent()) {
            http_response_code(500);
        }

        if (defined('APP_ENV') && APP_ENV === 'development') {
            // Development: show detailed error for debugging
            echo '<pre style="background:#1e293b;color:#f8fafc;padding:20px;'
                . 'border-radius:8px;margin:20px;font-size:13px">'
                . '<strong>Uncaught Exception:</strong> '
                . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . "\n"
                . 'File: ' . htmlspecialchars(basename($e->getFile()), ENT_QUOTES, 'UTF-8')
                . ':' . $e->getLine() . "\n"
                . 'Trace: ' . htmlspecialchars($e->getTraceAsString(), ENT_QUOTES, 'UTF-8')
                . '</pre>';
        } else {
            // Production: show a user-friendly generic error page
            echo renderDbError(
                'An unexpected error occurred. Please try again or contact the system administrator.'
            );
        }

        exit;
    });
} // end of setGlobalErrorHandlers()
