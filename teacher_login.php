<?php
/*
 * SYSTEM FLOW: Teacher authentication page
 * - Redirect already authenticated users to the correct portal.
 * - Validate the CSRF token and teacher credentials.
 * - Create the authenticated teacher session on success.
 * - Render the login form when credentials are missing or invalid.
 */
declare(strict_types=1);

define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/config/security.php';

initSession();
sendSecurityHeaders();
setGlobalErrorHandlers();

if (isAuthenticated()) {
    redirectTo(currentRole() === 'teacher'
        ? 'teacher_portal.php'
        : 'index.php?page=dashboard');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $username = cleanStr((string)($_POST['username'] ?? ''), 80);
    $password = (string)($_POST['password'] ?? '');

    if (!hash_equals((string)($_SESSION['csrf_token'] ?? ''), $token)) {
        $error = 'Security token mismatch. Refresh the page and try again.';
    } elseif ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } else {
        $teacher = dbQuery(
            'SELECT teacher_id, employee_id, username, first_name, last_name, password_hash, is_active
               FROM teachers
              WHERE username=? LIMIT 1',
            [$username]
        )[0] ?? null;

        if (!$teacher || (int)$teacher['is_active'] !== 1 ||
            !password_verify($password, (string)$teacher['password_hash'])) {
            $error = 'Invalid username or password.';
        } else {
            dbExecute(
                'UPDATE teachers SET last_login_at=NOW() WHERE teacher_id=?',
                [(int)$teacher['teacher_id']]
            );
            loginUser(trim($teacher['first_name'] . ' ' . $teacher['last_name']), [
                'role' => 'teacher',
                'teacher_db_id' => (int)$teacher['teacher_id'],
                'password_change_required' => false,
            ]);
            redirectTo('teacher_portal.php');
        }
    }
}

$csrfToken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Teacher Login - BSCS Adviser</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600&display=swap" rel="stylesheet">
  <style>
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

    .root { display: flex; height: 100vh; width: 100vw; }
    .l-panel {
      position: relative;
      flex: 0 0 62%;
      overflow: hidden;
      background-image: url('assets/bg/Silay.jpg');
      background-size: cover;
      background-position: center 45%;
    }
    .l-overlay {
      position: absolute; inset: 0;
      background:
        linear-gradient(to right, rgba(240,243,249,.70) 0%, rgba(240,243,249,.30) 30%, transparent 55%),
        linear-gradient(to top, rgba(240,243,249,.40) 0%, transparent 35%);
    }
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
    .dots { display: grid; grid-template-columns: repeat(5, 5px); gap: 7px; opacity: .14; }
    .dots span { width: 5px; height: 5px; border-radius: 50%; background: var(--navy); display: block; }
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
    .alert { display: flex; align-items: flex-start; gap: 8px; padding: 10px 13px; border-radius: var(--r-md); margin-bottom: 14px; font-size: 12.5px; line-height: 1.5; }
    .alert i { font-size: 13px; margin-top: 1px; flex-shrink: 0; }
    .alert-err { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); animation: shake .35s ease; }
    .alert-warn { background: #fffbeb; border: 1px solid #fde68a; color: var(--amber); }
    @keyframes shake { 0%,100% { transform: translateX(0); } 25% { transform: translateX(-5px); } 75% { transform: translateX(5px); } }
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
      background-position: calc(100% - 17px) 50%, calc(100% - 12px) 50%;
      background-size: 5px 5px, 5px 5px;
      background-repeat: no-repeat;
    }
    .f-select:focus { background-color: var(--white); }
    .f-select option { color: var(--navy); background: var(--white); }
    .f-select:invalid { color: var(--dim); }
    .required-notice {
      display: none;
      margin-top: 6px;
      padding-left: 2px;
      color: var(--red);
      font-size: 11.5px;
      line-height: 1.4;
    }
    .f-group.has-error .required-notice { display: block; }
    .f-group.has-error .f-input { border-color: var(--red); box-shadow: 0 0 0 3px rgba(220,38,38,.08); }
    .f-group.has-error .f-input:focus { border-color: var(--red); box-shadow: 0 0 0 3px rgba(220,38,38,.10); }
    .f-group.has-error .f-icon { color: var(--red); }
  </style>
</head>
<body>
<div id="splash" role="status" aria-label="Loading">
  <div class="spl-logo">BSCS <span>Advisor</span></div>
  <div class="spl-sub">Academic Advising System</div>
  <div class="spl-bar"><div class="spl-fill"></div></div>
</div>

<div class="root">
  <div class="l-panel">
    <div class="l-overlay"></div>
    <div class="l-slice"></div>
    <div class="l-inner">
      <div class="dots"><?php for ($i = 0; $i < 20; $i++): ?><span></span><?php endfor; ?></div>
      <div class="l-logo">
        <div class="l-logo-box"><i class="bi bi-mortarboard-fill"></i></div>
        <div>
          <div class="l-logo-name">BSCS <em>Advisor</em></div>
          <div class="l-logo-tag">Teacher Portal</div>
        </div>
      </div>
      <div class="l-hero">
        <div class="l-hero-title">Guiding Students.<br><span class="blue">Building Futures.</span></div>
        <div class="l-rule"></div>
        <div class="l-hero-sub">Rule-Based Decision Support<br>System for Academic Guidance</div>
      </div>
    </div>
  </div>

  <div class="r-panel">
    <div class="r-dots"><?php for ($i = 0; $i < 20; $i++): ?><span></span><?php endfor; ?></div>
    <div class="r-corner"></div>
    <div class="card">
      <div class="c-header">
        <div class="c-icon"><i class="bi bi-mortarboard-fill"></i></div>
        <div class="c-name">BSCS <em>Advisor</em></div>
        <div class="c-sub">Teacher Portal</div>
      </div>
      <div class="c-hr"></div>
      <?php if ($error): ?>
        <div class="alert alert-err" role="alert">
          <i class="bi bi-exclamation-circle-fill"></i>
          <?= sanitize($error) ?>
        </div>
      <?php endif; ?>
      <form method="POST" action="teacher_login.php">
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
        <div class="f-group">
          <label class="f-label" for="username">Username</label>
          <div class="f-wrap">
            <i class="bi bi-person f-icon"></i>
            <input id="username" type="text" name="username" class="f-input"
                   placeholder="Enter your username" autocomplete="username" maxlength="80" required autofocus>
          </div>
        </div>
        <div class="f-group">
          <label class="f-label" for="password">Password</label>
          <div class="f-wrap">
            <i class="bi bi-lock f-icon"></i>
            <input id="password" type="password" name="password" class="f-input password-input"
                   placeholder="&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;"
                   autocomplete="current-password" required>
            <button type="button" class="password-toggle" id="passwordToggle"
                    aria-label="Show password" aria-controls="password">
              <i class="bi bi-eye" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <button type="submit" class="btn-sign">
          <i class="bi bi-box-arrow-in-right"></i> Sign In
        </button>
      </form>
      <div class="c-foot">
        <i class="bi bi-mortarboard"></i>
        AY <?= sanitize(APP_ACADEMIC_YEAR) ?>
        <span class="c-dot">&#x2022;</span>
        <?= sanitize(APP_SEMESTER) ?>
      </div>
    </div>
  </div>
</div>

<script>
  window.addEventListener('DOMContentLoaded', () => {
    const passwordInput = document.getElementById('password');
    const passwordToggle = document.getElementById('passwordToggle');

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

    setTimeout(() => {
      const splash = document.getElementById('splash');
      if (splash) splash.classList.add('gone');
    }, 1500);
  });
</script>
</body>
</html>
