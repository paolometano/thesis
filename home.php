<?php
/*
 * AGOS SANG SISTEMA: Pahina sang pag-login sang Program Head kag Super Admin.
 * - Ginahanda ang session kag proteksyon batok sa sunod-sunod nga sala nga login.
 * - Gina-usisa ang CSRF token antes beripikahon ang credentials.
 * - Ginapamatud-an ang account sang Super Admin ukon Program Head.
 * - Ginatuytoy ang malampuson nga login sa password reset ukon role dashboard.
 * EN: This request initializes security, checks an existing session, processes
 * credentials with lockout protection, then renders the sign-in form and controls.
 *
 * ──────────────────────────────────────────────────────────────────────────
 * WHAT HAPPENS AFTER A SUCCESSFUL LOGIN (home.php -> index.php -> views/)
 * ──────────────────────────────────────────────────────────────────────────
 * 1. home.php  = LOGIN ONLY. It checks the CSRF token, the username/password
 *    (tryAuthenticate), then creates the session (loginUser). It does NOT show
 *    any student data. Once the session says "authenticated", its job is done.
 * 2. redirectTo('index.php?page=dashboard')  -> the browser makes a NEW request.
 *    We redirect instead of echoing the dashboard here so that:
 *      - a page refresh will not re-submit the login form (Post/Redirect/Get),
 *      - the URL becomes the real page URL, and
 *      - there is only ONE place that guards and serves the app (index.php).
 * 3. index.php = FRONT CONTROLLER / ROUTER. Every logged-in page goes through
 *    it. It calls requireAuth() (kicks out anyone without a session), reads
 *    ?page=..., checks it against a whitelist, loads the data from the models
 *    (MySQL via PDO prepared statements), then picks the view to show.
 *    This is why it is called "index": it is the single entry point.
 * 4. views/*.php = PRESENTATION ONLY (the HTML). A view receives the variables
 *    index.php prepared (e.g. $students), builds its HTML into $content, and
 *    includes views/layout.php, which wraps it with the sidebar/header/footer.
 *    Splitting it this way (MVC-style) keeps SQL out of HTML, lets all pages
 *    share one layout, and means security checks are written once, not 15 times.
 * 5. Role routing after login:
 *      super_admin  -> index.php?page=admin
 *      program_head -> change_password.php (if temp password) else index.php?page=dashboard
 *      teacher      -> teacher_login.php / teacher_portal.php (separate login)
 * Full story: docs/CODE_FLOW_EXPLAINED.md
 */
declare(strict_types=1);
define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/config/security.php';

// IL: Ginahanda ang session kag security settings antes magproseso sang login.
// EN: Start session handling, security headers, and global error handling first.
initSession();
sendSecurityHeaders();
setGlobalErrorHandlers();

// IL: Kon naka-login na ang user, dal-on siya sa dashboard; kon indi suportado ang role, i-logout siya.
// EN: Redirect authenticated roles and end sessions for unsupported roles.
if (isAuthenticated()) {
    if (in_array(currentRole(), ['super_admin', 'program_head', 'teacher'], true)) {
        redirectTo('index.php?page=dashboard');
    } // end if: supported role -> straight to dashboard
    logoutUser();
} // end if: already authenticated (unsupported roles are logged out)

// IL: Ginasubay ang login failures kada IP kag ginakandado anay ang form pagkatapos sang madamo nga sala.
// EN: Track failures per IP and temporarily lock the form after repeated failures.
$ip          = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: 'unknown';
$rlKey       = 'rl_' . md5($ip);
$maxAttempts = 5;
$lockoutSecs = 300;
$attempts    = (int)($_SESSION[$rlKey . '_count'] ?? 0);
$lastFail    = (int)($_SESSION[$rlKey . '_ts']    ?? 0);
$isLockedOut = false;
$lockoutLeft = 0;

if ($attempts >= $maxAttempts) {
    $elapsed = time() - $lastFail;
    $lockoutLeft = max(0, $lockoutSecs - $elapsed);
    $isLockedOut = $lockoutLeft > 0;
    if (!$isLockedOut) { unset($_SESSION[$rlKey.'_count'], $_SESSION[$rlKey.'_ts']); $attempts = 0; }
} // end if: attempt limit reached (lockout window checked / reset)

$loginError = '';
// IL: Ginaproseso lamang ang POST kon wala naka-lock ang login form.
// EN: Process submitted credentials only when the lockout period is inactive.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isLockedOut) {
    $loginError = handleLoginAttempt($ip, $rlKey, $maxAttempts, $attempts);
} // end if: POST request (login form submitted)
$csrfToken = generateCsrfToken();

/**
 * IL: Ginasusi ang CSRF token kag credentials. Kon husto, ginahimo ang session kag
 * ginatuytoy ang user; kon sala, ginarekord ang failure kag ginadugangan ang counter.
 * EN: Validate the request, authenticate credentials, route successful users, or
 * log and count failed attempts until the lockout threshold is reached.
 */
function handleLoginAttempt(string $ip, string $rlKey, int $maxAttempts, int $attempts): string {
    $token = $_POST['csrf_token'] ?? '';

    // IL: Ginauntat ang login kon wala nagatupong ang security token.
    // EN: Reject the request before credential checking if its CSRF token is invalid.
    if ( 
        empty($_SESSION['csrf_token']) || // EN: Ensure a session token exists for comparison.
        !hash_equals($_SESSION['csrf_token'], $token) //EN: Use hash_equals to prevent timing attacks.
    ) {
        return 'Security token mismatch. Please refresh and try again.'; // IL: Kon indi magtupong ang token, ginapakita ang mensahe sang sala. EN: Show a generic error for token mismatch.
    } // end if: CSRF token check

    $username = cleanStr($_POST['program_head_id'] ?? '', 120); // IL: Ginaproseso ang input agod malikawan ang sobra nga kadugayon. EN: Sanitize the input to prevent excessive length.
    $password = $_POST['password'] ?? ''; // IL: Ginakuha ang password nga wala ginahimo nga sobra kadugay. EN: Capture the password without trimming length.
    // IL: Kinahanglan ang duha ka credential antes magkonekta sa account.
    // EN: Stop early when either required credential is missing.
    if ($username === '' || $password === '') {
        return 'Program Head ID and password are required.'; // IL: Kinahanglan ang duha ka credential antes magkonekta sa account. EN: Stop early when either required credential is missing.
    } // end if: empty username/password

    [$ok, $data] = tryAuthenticate($username, $password);

    if ($ok) {
        unset($_SESSION[$rlKey.'_count'], $_SESSION[$rlKey.'_ts']); // Clear the failed-attempt counter on successful login.

        // loginUser() clears the session, so pass the role through it.
        loginUser($data['username'], [   // Create a new session for the authenticated user.
            'role' => $data['role'], // Store the role for dashboard routing and access control.
            'program_head_id' => $data['program_head_id'] ?? null, // Store the Program Head ID for session reference.
            'program_head_db_id' => $data['program_head_db_id'] ?? null, // Store the database ID for internal queries.
            'password_change_required' => $data['password_change_required'] ?? false, // Store the password change requirement for routing to reset page if needed.
        ]);

        appLog('info', "Login: {$username}", [   // Record the successful login for auditing.
            'ip'   => $ip,  // Log the IP address of the successful login.
            'role' => $data['role'],  // Log the role of the authenticated user.
        ]);

        redirectTo(match ($data['role']) {
            'super_admin' => 'index.php?page=admin', // Super Admin dashboard
            default => !empty($data['password_change_required']) // Prompt Program Head to change password
                ? 'change_password.php'  // Program Head must reset temporary password
                : 'index.php?page=dashboard', // Program Head dashboard
        }); // end match: choose the landing page by role (redirectTo() exits the script)
    } // end if ($ok): successful login (failure code below only runs when login failed)

    // IL: Ginarekord ang sala nga login agod marepaso sang Super Admin ang kadudahan nga aktibidad.
    // EN: Log the failed attempt, apply the delay, update the counter, and return feedback.
    appLog('warning', "Failed login: {$username}", [
        'ip' => $ip,
        'attempt' => $attempts + 1,
    ]);

    sleep(LOGIN_FAIL_DELAY); //  EN: Apply a delay to slow down brute-force attempts.

    $attempts++;
    $_SESSION[$rlKey.'_count'] = $attempts;
    $_SESSION[$rlKey.'_ts'] = time();

    $remaining = $maxAttempts - $attempts;

    if ($remaining > 0) {
        return "Invalid credentials. {$remaining} attempt(s) left."; // Show remaining attempts if any are left.
    } // end if: attempts remaining

    return 'Too many failed attempts. Account locked for 5 minutes.'; // Show lockout message when the threshold is reached.
} // end of handleLoginAttempt()

/**
 * IL: Gina-authenticate ang Super Admin ukon Program Head paagi sa pag-usisa sang
 * password, account status, kag expiration; ginarekord man ang login activity.
 * EN: Verify either account type, enforce Program Head account/password rules,
 * update successful-login metadata, and record the authentication outcome.
 *
 * @return array{0: bool, 1: array|null} Resulta sang authentication kag detalye sang account.
 */
function tryAuthenticate(string $username, string $password): array {
    // IL: Ang Super Admin account ginaberipika paagi sa configured password hash.
    // EN: Check the configured Super Admin credentials before querying Program Heads.
    if ($username === ADMIN_USER && password_verify($password, ADMIN_HASH)) { // EN: Return the role and username for a successful Super Admin login.
        return [
            true,
            [
                'username' => 'admin',
                'role' => 'super_admin',
            ],
        ];
    } // end if: Super Admin credentials matched (config/app.php ADMIN_USER / ADMIN_HASH)

    // DATABASE QUERY: fetch ONE Program Head by the ID typed in the form. The '?' is a
    // prepared-statement placeholder, so the typed value can never be run as SQL (no SQL injection).
    $rows = dbQuery(
        'SELECT id, program_head_id, username, last_name, first_name, password_hash,
                is_active, password_change_required, temporary_password_expires_at 
         FROM program_heads
         WHERE program_head_id = ?
         LIMIT 1',
        [$username]
    );

    // IL: Ginapasulod lamang ang aktibo nga account nga may balido nga password kag temporary password.
    // EN: Accept only an active account with a valid password and unexpired required reset.
    if (
        $rows &&
        (int)$rows[0]['is_active'] === 1 &&
        (!(int)$rows[0]['password_change_required'] ||
            ($rows[0]['temporary_password_expires_at'] !== null &&
             strtotime($rows[0]['temporary_password_expires_at']) >= time())) &&
        password_verify($password, $rows[0]['password_hash'])
    ) {
        $head = $rows[0];
        // DATABASE QUERY: remember when/where this account last signed in.
        dbExecute(
            'UPDATE program_heads SET last_login_at = NOW(), last_login_ip = ? WHERE id = ?',
            [filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null, $head['id']]
        );
        // DATABASE QUERY: write a SUCCESS row to the login_activity audit trail.
        dbExecute(
            'INSERT INTO login_activity (program_head_id, supplied_identifier, event_type, ip_address)
             VALUES (?, ?, \'SUCCESS\', ?)',
            [$head['id'], $username, filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null]
        );
        return [
            true,
            [
                'username' => $head['first_name'] . ' ' . $head['last_name'],
                'role' => 'program_head',
                'program_head_id' => $head['program_head_id'],
                'program_head_db_id' => (int)$head['id'],
                'password_change_required' => (int)$head['password_change_required'] === 1,
            ],
        ];
    } // end if: Program Head account is active, not expired, and password_verify() passed

    // DATABASE QUERY: write a FAILURE row so the Super Admin can review suspicious sign-ins.
    dbExecute(
        'INSERT INTO login_activity (program_head_id, supplied_identifier, event_type, ip_address)
         VALUES (?, ?, \'FAILURE\', ?)',
        [$rows[0]['id'] ?? null, $username, filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: null]
    );

    return [false, null];
} // end of tryAuthenticate()
// ── END OF PHP LOGIC ──────────────────────────────────────────────────────────
// Everything below this line is the HTML the browser receives (the "view" of the login page).
// The PHP above runs on the SERVER first; the browser never sees it, only the finished HTML.
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>BSCS Advisor — Sign In</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">
  <!-- IL: Ginadekorasyunan sang CSS ang login layout, fields, alerts, kag mobile view. -->
  <!-- EN: Styles define the theme, split layout, login form, alerts, and responsive states. -->
  <style>
    /* Ini nga stylesheet nagahimo sang tema, duha ka panel, login card, kag responsive nga porma. */
    :root {
      --navy:      #0d1f4e;
      --navy-mid:  #152c6b;
      --blue:      #1d4ed8;
      --blue-lt:   #3b82f6;
      --blue-sky:  #60a5fa;
      --white:     #ffffff;
      --off-white: #f0f3f9;
      --border:    #dce4f2;
      --muted:     #5c709a;
      --dim:       #8fa3c8;
      --red:       #dc2626;
      --amber:     #d97706;
      --font-d:    'Sora', sans-serif;
      --font-b:    'DM Sans', sans-serif;
      --r-xl:      22px;
      --r-lg:      14px;
      --r-md:      10px;
      --ease:      0.22s ease;
    }
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { height: 100%; font-family: var(--font-b); overflow: hidden; }

    /* ── Splash ── */
    #splash {
      position: fixed; inset: 0; z-index: 1000;
      background: var(--navy);
      display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px;
      transition: opacity .65s ease, visibility .65s ease;
    }
    #splash.gone { opacity: 0; visibility: hidden; pointer-events: none; }
    .spl-logo { font-family: var(--font-d); font-size: 40px; font-weight: 800; color: #fff; letter-spacing: -1px; }
    .spl-logo span { color: var(--blue-sky); }
    .spl-sub { font-size: 10px; letter-spacing: 3px; text-transform: uppercase; color: rgba(255,255,255,.38); }
    .spl-bar { width: 110px; height: 2px; background: rgba(255,255,255,.1); border-radius: 99px; overflow: hidden; }
    .spl-fill { height: 100%; background: var(--blue-sky); width: 0; animation: fill 1.4s ease forwards; }
    @keyframes fill { to { width: 100%; } }

    /* ── Root layout ── */
    .root { display: flex; height: 100vh; width: 100vw; }

    /* ══════════════════════════════════════════
       LEFT PANEL
       - School photo fills the entire panel
       - Soft white gradient only on the far left
         so logo + text are readable but the photo
         is bright and clearly visible everywhere else
       ══════════════════════════════════════════ */
    .l-panel {
      position: relative;
      flex: 0 0 62%;          /* ← adjust width of photo side here */
      overflow: hidden;
      background-image: url('assets/bg/Silay.jpg');
      background-size: cover;
      background-position: center 45%;
    }

    /* Very subtle light wash — only enough to keep text legible.
       The photo stays vivid, matching the reference screenshot. */
    .l-overlay {
      position: absolute; inset: 0;
      background:
        linear-gradient(to right, rgba(240,243,249,.70) 0%, rgba(240,243,249,.30) 30%, transparent 55%),
        linear-gradient(to top,   rgba(240,243,249,.40) 0%, transparent 35%);
    }

    /* Diagonal off-white wedge that blends into the right panel */
    .l-slice {
      position: absolute; top: 0; right: -1px;
      width: 130px; height: 100%;
      background: var(--off-white);
      clip-path: polygon(55% 0, 100% 0, 100% 100%, 0% 100%);
      z-index: 2;
    }

    .l-inner {
      position: relative; z-index: 3;
      height: 100%;
      display: flex; flex-direction: column;
      padding: 38px 50px 50px;
    }

    /* Dot grid — dark navy (panel is light) */
    .dots { display: grid; grid-template-columns: repeat(5, 5px); gap: 7px; opacity: .14; }
    .dots span { width: 5px; height: 5px; border-radius: 50%; background: var(--navy); display: block; }

    /* Logo row */
    .l-logo { display: flex; align-items: center; gap: 13px; margin-top: 14px; }
    .l-logo-box {
      width: 46px; height: 46px;
      background: var(--navy);
      border-radius: 11px;
      display: flex; align-items: center; justify-content: center;
      box-shadow: 0 4px 16px rgba(13,31,78,.30);
      flex-shrink: 0;
    }
    .l-logo-box i { font-size: 21px; color: #fff; }
    .l-logo-name { font-family: var(--font-d); font-size: 17px; font-weight: 800; color: var(--navy); letter-spacing: -.2px; }
    .l-logo-name em { color: var(--blue); font-style: normal; }
    .l-logo-tag { font-size: 10px; font-weight: 500; color: var(--muted); text-transform: uppercase; letter-spacing: 1.5px; margin-top: 2px; }

    /* Hero text — pushed to bottom-left, dark navy on light wash */
    .l-hero { margin-top: auto; }
    .l-hero-title {
      font-family: var(--font-d);
      font-size: clamp(28px, 3vw, 44px);
      font-weight: 800;
      line-height: 1.12;
      color: var(--navy);
      letter-spacing: -.5px;
    }
    .l-hero-title .blue { color: var(--blue); }
    .l-rule { width: 38px; height: 3px; background: var(--blue-lt); border-radius: 2px; margin: 16px 0 14px; }
    .l-hero-sub { font-size: clamp(13px, 1.1vw, 15px); color: var(--navy); opacity: .65; line-height: 1.65; }

    /* ══════════════════════════════════════════
       RIGHT PANEL — off-white, holds the card
       ══════════════════════════════════════════ */
    .r-panel {
      flex: 1;
      background: var(--off-white);
      display: flex; align-items: center; justify-content: center;
      padding: 32px 36px;
      position: relative; z-index: 5;
    }
    .r-dots {
      position: absolute; top: 22px; right: 24px;
      display: grid; grid-template-columns: repeat(5, 5px); gap: 7px; opacity: .14;
    }
    .r-dots span { width: 5px; height: 5px; border-radius: 50%; background: var(--navy); display: block; }
    /* Navy triangle corner accent */
  

    /* ── Login Card ── */
    .card {
      background: var(--white);
      border: 1px solid var(--border);
      border-radius: var(--r-xl);
      padding: 36px 38px 30px;
      width: 100%; max-width: 410px;
      box-shadow: 0 2px 4px rgba(13,31,78,.04), 0 20px 60px rgba(13,31,78,.13);
      animation: rise .55s cubic-bezier(.22,1,.36,1) both;
      position: relative; z-index: 10;
    }
    @keyframes rise { from { transform: translateY(20px); opacity: 0; } to { transform: none; opacity: 1; } }

    .c-header { text-align: center; margin-bottom: 20px; }
    .c-icon {
      width: 56px; height: 56px;
      background: var(--navy);
      border-radius: var(--r-lg);
      display: inline-flex; align-items: center; justify-content: center;
      margin-bottom: 14px;
      box-shadow: 0 6px 20px rgba(13,31,78,.30);
    }
    .c-icon i { font-size: 24px; color: #fff; }
    .c-name { font-family: var(--font-d); font-size: 22px; font-weight: 800; color: var(--navy); letter-spacing: -.35px; }
    .c-name em { color: var(--blue); font-style: normal; }
    .c-sub { margin-top: 5px; font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: 1.8px; color: var(--muted); }
    .c-hr { height: 1px; background: var(--border); margin: 0 0 22px; }

    /* ── Form ── */
    .f-group { margin-bottom: 15px; }
    .f-label { display: block; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: var(--muted); margin-bottom: 7px; }
    .f-wrap { position: relative; }
    .f-icon { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--dim); font-size: 15px; pointer-events: none; transition: color var(--ease); }
    .f-wrap:focus-within .f-icon { color: var(--blue); }
    .f-input {
      width: 100%;
      background: var(--off-white);
      border: 1.5px solid var(--border);
      border-radius: var(--r-md);
      color: var(--navy);
      font-family: var(--font-b); font-size: 14px;
      padding: 12px 14px 12px 40px;
      outline: none;
      transition: border-color var(--ease), background var(--ease), box-shadow var(--ease);
    }
    .f-input::placeholder { color: var(--dim); }
    .f-input:focus { background: var(--white); border-color: var(--blue); box-shadow: 0 0 0 3.5px rgba(29,78,216,.11); }
    .password-input { padding-right: 42px; }
    .password-toggle {
      position: absolute;
      right: 12px;
      top: 50%;
      transform: translateY(-50%);
      width: 28px;
      height: 28px;
      border: none;
      background: transparent;
      color: var(--dim);
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      transition: color var(--ease);
    }
    .password-toggle:hover,
    .password-toggle:focus-visible { color: var(--blue); outline: none; }

    .btn-sign {
      width: 100%; padding: 14px;
      background: var(--navy); color: #fff;
      border: none; border-radius: var(--r-md);
      font-family: var(--font-b); font-size: 15px; font-weight: 700;
      cursor: pointer;
      display: flex; align-items: center; justify-content: center; gap: 9px;
      box-shadow: 0 4px 16px rgba(13,31,78,.30);
      transition: background var(--ease), transform var(--ease), box-shadow var(--ease);
    }
    .btn-sign:hover:not(:disabled) { background: var(--navy-mid); transform: translateY(-1px); box-shadow: 0 8px 24px rgba(13,31,78,.28); }
    .btn-sign:active:not(:disabled) { transform: none; }
    .btn-sign:disabled { opacity: .4; cursor: not-allowed; }

    .reg { display: block; text-align: center; margin-top: 16px; font-size: 13px; color: var(--dim); text-decoration: none; transition: color var(--ease); }
    .reg strong { color: var(--blue); font-weight: 600; }
    .reg:hover, .reg:hover strong { color: var(--navy); }

    .c-foot { margin-top: 18px; padding-top: 16px; border-top: 1px solid var(--border); text-align: center; display: flex; align-items: center; justify-content: center; gap: 5px; color: var(--dim); font-size: 12px; }
    .c-foot i { font-size: 15px; }
    .c-dot { margin: 0 6px; }

    /* ── Alerts ── */
    .alert { display: flex; align-items: flex-start; gap: 8px; padding: 10px 13px; border-radius: var(--r-md); margin-bottom: 14px; font-size: 12.5px; line-height: 1.5; }
    .alert i { font-size: 13px; margin-top: 1px; flex-shrink: 0; }
    .alert-err  { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); animation: shake .35s ease; }
    .alert-warn { background: #fffbeb; border: 1px solid #fde68a; color: var(--amber); }
    @keyframes shake { 0%,100%{transform:translateX(0)} 25%{transform:translateX(-5px)} 75%{transform:translateX(5px)} }

    /* ── Responsive ── */
    @media (max-width: 860px) {
      html, body { overflow: auto; }
      .root { flex-direction: column; height: auto; min-height: 100vh; }
      .l-panel { flex: 0 0 280px; }
      .l-slice { display: none; }
      .r-panel { padding: 32px 20px 50px; }
      .l-inner { padding: 30px 28px 40px; }
    }
    @media (max-width: 480px) {
      .card { padding: 26px 22px 22px; }
      .l-panel { flex: 0 0 220px; }
    }

    .f-select {
  appearance: none;
  -webkit-appearance: none;
  cursor: pointer;
  padding-right: 40px;
  min-height: 42px;
  background-color: var(--off-white);
  background-image:
    linear-gradient(45deg, transparent 50%, var(--muted) 50%),
    linear-gradient(135deg, var(--muted) 50%, transparent 50%);
  background-position:
    calc(100% - 17px) 50%,
    calc(100% - 12px) 50%;
  background-size: 5px 5px, 5px 5px;
  background-repeat: no-repeat;
}

.f-select:focus {
  background-color: var(--white);
}

.f-select option {
  color: var(--navy);
  background: var(--white);
}

.f-select:invalid {
  color: var(--dim);
}

/* Required field notice */
.required-notice {
  display: none;
  margin-top: 6px;
  padding-left: 2px;
  color: var(--red);
  font-size: 11.5px;
  line-height: 1.4;
}

.f-group.has-error .required-notice {
  display: block;
}

.f-group.has-error .f-input {
  border-color: var(--red);
  box-shadow: 0 0 0 3px rgba(220,38,38,.08);
}

.f-group.has-error .f-input:focus {
  border-color: var(--red);
  box-shadow: 0 0 0 3px rgba(220,38,38,.10);
}

.f-group.has-error .f-icon {
  color: var(--red);
}

  </style>
</head>

<body>

<!-- IL: Splash screen ini nga nagapakita samtang nagahanda ang login page. -->
<!-- EN: Show a brief loading layer while the sign-in interface becomes ready. -->
<!-- Splash -->
<div id="splash" role="status" aria-label="Loading">
  <div class="spl-logo">BSCS <span>Advisor</span></div>
  <div class="spl-sub">Academic Advising System</div>
  <div class="spl-bar"><div class="spl-fill"></div></div>
</div>

<div class="root">

  <!-- ════ LEFT PANEL — School photo + hero copy ════ -->
  <div class="l-panel">
    <div class="l-overlay"></div>
    <div class="l-slice"></div>
    <div class="l-inner">

      <!-- Dot grid (top-left decoration) -->
      <!-- IL: Ginahimo sang PHP loop ang mga dekoratibo nga tuldok sa wala nga panel. -->
      <!-- EN: Repeat decorative dots to fill the upper-left accent grid. -->
      <div class="dots"><?php for($i=0;$i<20;$i++): ?><span></span><?php endfor; ?></div>

      <!-- Logo -->
      <div class="l-logo">
        <div class="l-logo-box"><i class="bi bi-mortarboard-fill"></i></div>
        <div>
          <div class="l-logo-name">BSCS <em>Advisor</em></div>
          <div class="l-logo-tag">Program Head Portal</div>
        </div>
      </div>

      <!-- Hero text -->
      <div class="l-hero">
        <div class="l-hero-title">
          Guiding Students.<br><span class="blue">Building Futures.</span>
        </div>
        <div class="l-rule"></div>
        <div class="l-hero-sub">
          Rule-Based Decision Support<br>System for Academic Guidance
        </div>
      </div>

    </div>
  </div>

  <!-- ════ RIGHT PANEL — Login card ════ -->
  <div class="r-panel">
    <!-- IL: Pareho nga dekoratibo nga tuldok sa ibabaw sang login panel. -->
    <!-- EN: Render the matching decorative grid above the sign-in card. -->
    <div class="r-dots"><?php for($i=0;$i<20;$i++): ?><span></span><?php endfor; ?></div>
    <div class="r-corner"></div>

    <div class="card">
      <div class="c-header">
        <div class="c-icon"><i class="bi bi-mortarboard-fill"></i></div>
        <div class="c-name">BSCS <em>Advisor</em></div>
        <div class="c-sub">Program Head Portal</div>
      </div>
      <div class="c-hr"></div>

      <!-- IL: Ipakita ang mensahe kon naka-lock ang login ukon may sala nga credentials. -->
      <!-- EN: Show lockout timing or a sanitized authentication error when present. -->
      <?php if ($isLockedOut): ?>
        <div class="alert alert-warn" role="alert">
          <i class="bi bi-clock-history"></i>
          Account locked. Try again in <strong><?= ceil($lockoutLeft / 60) ?> minute(s)</strong>.
        </div>
      <?php endif; /* end if: $isLockedOut */ ?>

      <?php if ($loginError): ?>
        <div class="alert alert-err" role="alert">
          <i class="bi bi-exclamation-circle-fill"></i>
          <?= sanitize($loginError) ?>
        </div>
      <?php endif; /* end if: $loginError */ ?>

      <!-- IL: Ini nga form nagapadala sang account ID, password, kag CSRF token sa PHP handler. -->
      <!-- EN: Submit the account identifier, password, and CSRF token for server-side validation. -->
      <form method="POST" action="home.php">
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">

        <div class="f-group">
          <label class="f-label" for="program_head_id">Username or Program Head ID</label>
          <div class="f-wrap">
            <i class="bi bi-person f-icon"></i>
            <input id="program_head_id" type="text" name="program_head_id" class="f-input"
                   placeholder="Enter your username or assigned ID" autocomplete="username" maxlength="120"
                   <?= $isLockedOut ? 'disabled' : '' ?> required>
            <div class="required-notice" id="usernameNotice">Program Head ID is required.</div>
          </div>
        </div>

        <div class="f-group">
          <label class="f-label" for="password">Password</label>
          <div class="f-wrap">
            <i class="bi bi-lock f-icon"></i>
            <input id="password" type="password" name="password" class="f-input password-input"
                   placeholder="&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;"
                   autocomplete="current-password" maxlength="20"
                   <?= $isLockedOut ? 'disabled' : '' ?> required>
            <button type="button" class="password-toggle" id="passwordToggle"
                    aria-label="Show password" aria-controls="password"
                    <?= $isLockedOut ? 'disabled' : '' ?>>
              <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
            <div class="required-notice" id="passwordNotice">Password is required.</div>
          </div>
        </div>

                <button type="submit" class="btn-sign" <?= $isLockedOut ? 'disabled' : '' ?>>
          <i class="bi bi-box-arrow-in-right"></i> Sign In
        </button>
        <a href="forgot_password.php" class="reg">Forgot Password?</a>
        
      </form> <!-- /login form: POSTs back to home.php (see handleLoginAttempt) -->
    

      <div class="c-foot">
        <i class="bi bi-mortarboard"></i>
        AY <?= sanitize(APP_ACADEMIC_YEAR) ?>
        <span class="c-dot">&#x2022;</span>
        <?= sanitize(APP_SEMESTER) ?>
      </div><!-- /c-foot -->
    </div><!-- /card -->

  </div><!-- /r-panel -->
</div><!-- /root -->

<!-- IL: Ginadumala sang JavaScript ang pagpakita sang password kag pagtago sang splash screen. -->
<!-- EN: Initialize password visibility controls and dismiss the loading layer. -->
<script>
  window.addEventListener('DOMContentLoaded', () => {
    const loginForm = document.querySelector('form');
    const passwordInput = document.getElementById('password');
    const passwordToggle = document.getElementById('passwordToggle');

    // IL: Ang toggle button nagailis sang password field sa makita ukon natago nga teksto.
    // EN: Toggle password visibility and keep the accessible button label in sync.
    if (passwordInput && passwordToggle) {
      passwordToggle.addEventListener('click', () => {
        const showPassword = passwordInput.type === 'password';
        passwordInput.type = showPassword ? 'text' : 'password';
        passwordToggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
        passwordToggle.innerHTML = showPassword
          ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>'
          : '<i class="bi bi-eye" aria-hidden="true"></i>';
      });
    }

    // IL: Ginahalin ang splash screen pagkatapos sang madasig nga loading animation.
    // EN: Hide the splash layer after its brief loading animation.
    setTimeout(() => {
      const splash = document.getElementById('splash');
      if (splash) splash.classList.add('gone');
    }, 1500);
  }); // end of DOMContentLoaded handler (password toggle + splash hide)
</script>
</body>
</html>
