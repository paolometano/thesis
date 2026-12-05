<?php
/*
 * SYSTEM FLOW: Initial or administrative account registration
 * - Load security and database configuration.
 * - Validate submitted account fields and CSRF protection.
 * - Create the account through the application data layer.
 * - Return to the appropriate administration flow.
 */
/**
 * register_prog_head.php
 * -----------------------
 * BSCS Academic Advising System — Program Head Registration Page
 */

declare(strict_types=1);

define('APP_ROOT', __DIR__);

require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/config/security.php';

initSession();
sendSecurityHeaders();
setGlobalErrorHandlers();
http_response_code(404);
redirectTo('home.php');

$message    = '';
$error      = '';
$registered = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';
    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Security token mismatch. Please refresh and try again.';
    } else {
        try {
            $lastName      = cleanStr($_POST['last_name']       ?? '', 60);
            $firstName     = cleanStr($_POST['first_name']      ?? '', 60);
            $middleInitial = cleanStr($_POST['middle_initial']  ?? '', 5);
            $password      = $_POST['password']         ?? '';
            $confirmPass   = $_POST['confirm_password'] ?? '';

            if ($lastName === '' || $firstName === '' || $password === '') {
                throw new Exception('Last name, first name, and password are all required.');
            }

            $success = registerProgramHead(
                $lastName, $firstName, $middleInitial,
                $password, $confirmPass
            );

            if ($success) {
                $message    = 'Registration successful! Redirecting to login in 3 seconds...';
                $registered = true;
                appLog('info', "New BSCS adviser registered: {$lastName}, {$firstName}");
            } else {
                $error = 'Registration failed. Please check your database connection.';
            }

        } catch (Exception $e) {
            $error = $e->getMessage();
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
  <title>Create Account — <?= sanitize(APP_NAME) ?></title>
  <?php if ($registered): ?>
  <meta http-equiv="refresh" content="3;url=home.php">
  <?php endif; ?>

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
      --green:     #059669;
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

    /* ── Left panel — same school photo as home.php ── */
    .l-panel {
      position: relative;
      flex: 0 0 62%;
      overflow: hidden;
      background-image: url('assets/bg/Advisor.jpeg');
      background-size: cover;
      background-position: center 45%;
    }

    /* Light white wash — photo stays bright & visible */
    .l-overlay {
      position: absolute; inset: 0;
      background:
        linear-gradient(to right, rgba(240,243,249,.70) 0%, rgba(240,243,249,.30) 30%, transparent 55%),
        linear-gradient(to top,   rgba(240,243,249,.40) 0%, transparent 35%);
    }

    /* Diagonal wedge that connects left and right panels */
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
      font-weight: 800; line-height: 1.12;
      color: var(--navy); letter-spacing: -.5px;
    }
    .l-hero-title .blue { color: var(--blue); }
    .l-rule { width: 38px; height: 3px; background: var(--blue-lt); border-radius: 2px; margin: 16px 0 14px; }
    .l-hero-sub { font-size: clamp(13px, 1.1vw, 15px); color: var(--navy); opacity: .65; line-height: 1.65; }

    /* ── Right panel ── */
    .r-panel {
      flex: 1;
      background: var(--off-white);
      display: flex; align-items: center; justify-content: center;
      padding: 24px 36px;
      position: relative; z-index: 5;
      overflow-y: auto;
    }
    .r-dots { position: absolute; top: 22px; right: 24px; display: grid; grid-template-columns: repeat(5, 5px); gap: 7px; opacity: .14; }
    .r-dots span { width: 5px; height: 5px; border-radius: 50%; background: var(--navy); display: block; }
    .r-corner { position: absolute; bottom: 0; right: 0; width: 110px; height: 110px; background: var(--navy); clip-path: polygon(100% 0, 100% 100%, 0 100%); }

    /* ── Card ── */
    .card {
      background: var(--white);
      border: 1px solid var(--border);
      border-radius: var(--r-xl);
      padding: 28px 32px 24px;
      width: 100%; max-width: 420px;
      box-shadow: 0 2px 4px rgba(13,31,78,.04), 0 20px 60px rgba(13,31,78,.13);
      animation: rise .55s cubic-bezier(.22,1,.36,1) both;
      position: relative; z-index: 10;
      overflow: hidden;
    }
    @keyframes rise { from { transform: translateY(20px); opacity: 0; } to { transform: none; opacity: 1; } }

    .c-header { text-align: center; margin-bottom: 16px; }
    .c-icon { width: 48px; height: 48px; background: var(--navy); border-radius: var(--r-lg); display: inline-flex; align-items: center; justify-content: center; margin-bottom: 10px; box-shadow: 0 6px 20px rgba(13,31,78,.30); }
    .c-icon i { font-size: 20px; color: #fff; }
    .c-name { font-family: var(--font-d); font-size: 20px; font-weight: 800; color: var(--navy); letter-spacing: -.35px; }
    .c-name em { color: var(--blue); font-style: normal; }
    .c-sub { margin-top: 4px; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 1.8px; color: var(--muted); }
    .c-hr { height: 1px; background: var(--border); margin: 0 0 18px; }

    /* ── Fields ── */
    .f-group { margin-bottom: 12px; }
    .f-label { display: block; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .8px; color: var(--muted); margin-bottom: 5px; }
    .f-wrap { position: relative; }
    .f-icon { position: absolute; left: 11px; top: 50%; transform: translateY(-50%); color: var(--dim); font-size: 13px; pointer-events: none; transition: color var(--ease); }
    .f-wrap:focus-within .f-icon { color: var(--blue); }
    .f-input, .f-select {
      width: 100%;
      background: var(--off-white);
      border: 1.5px solid var(--border);
      border-radius: var(--r-md);
      color: var(--navy);
      font-family: var(--font-b); font-size: 13px;
      padding: 10px 12px 10px 34px;
      outline: none;
      transition: border-color var(--ease), background var(--ease), box-shadow var(--ease);
    }
    .f-select { appearance: none; cursor: pointer; }
    .f-input::placeholder { color: var(--dim); }
    .f-input:focus, .f-select:focus {
      background: var(--white);
      border-color: var(--blue);
      box-shadow: 0 0 0 3px rgba(29,78,216,.11);
    }
    .f-input:disabled, .f-select:disabled { opacity: .5; cursor: not-allowed; }
    .f-input.no-icon { padding-left: 12px; }

    /* Name row: Last / First / M.I. */
    .name-row { display: grid; grid-template-columns: 1fr 1fr 58px; gap: 8px; margin-bottom: 12px; }

    /* ── Alerts ── */
    .alert { display: flex; align-items: flex-start; gap: 8px; padding: 9px 12px; border-radius: var(--r-md); margin-bottom: 12px; font-size: 12px; line-height: 1.5; }
    .alert i { font-size: 13px; margin-top: 1px; flex-shrink: 0; }
    .alert-err  { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); animation: shake .35s ease; }
    .alert-ok   { background: #f0fdf4; border: 1px solid #bbf7d0; color: var(--green); }
    @keyframes shake { 0%,100%{transform:translateX(0)} 25%{transform:translateX(-5px)} 75%{transform:translateX(5px)} }

    /* ── Submit ── */
    .btn-reg {
      width: 100%; padding: 12px;
      background: var(--navy); color: #fff;
      border: none; border-radius: var(--r-md);
      font-family: var(--font-b); font-size: 14px; font-weight: 700;
      cursor: pointer; margin-top: 4px;
      display: flex; align-items: center; justify-content: center; gap: 8px;
      box-shadow: 0 4px 16px rgba(13,31,78,.30);
      transition: background var(--ease), transform var(--ease), box-shadow var(--ease);
    }
    .btn-reg:hover:not(:disabled) { background: var(--navy-mid); transform: translateY(-1px); box-shadow: 0 8px 24px rgba(13,31,78,.28); }
    .btn-reg:active:not(:disabled) { transform: none; }
    .btn-reg:disabled { opacity: .4; cursor: not-allowed; }

    .back-link { display: block; text-align: center; margin-top: 12px; font-size: 12.5px; color: var(--dim); text-decoration: none; transition: color var(--ease); }
    .back-link strong { color: var(--blue); font-weight: 600; }
    .back-link:hover, .back-link:hover strong { color: var(--navy); }

    .c-foot { margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--border); text-align: center; color: var(--dim); font-size: 11px; }
    .c-dot { margin: 0 6px; }

    /* Redirect progress bar */
    .redirect-bar { position: absolute; bottom: 0; left: 0; height: 3px; background: var(--green); width: 0%; transition: width 5s linear; border-radius: 0 0 0 var(--r-xl); }

    /* ── Responsive ── */
    @media (max-width: 860px) {
      html, body { overflow: auto; }
      .root { flex-direction: column; height: auto; min-height: 100vh; }
      .l-panel { flex: 0 0 220px; }
      .l-slice { display: none; }
      .r-panel { padding: 28px 20px 50px; overflow-y: visible; }
      .l-inner { padding: 28px 28px 36px; }
    }
    @media (max-width: 480px) {
      .card { padding: 22px 18px 18px; }
      .name-row { grid-template-columns: 1fr 1fr 52px; gap: 6px; }
    }
  </style>
</head>
<body>

<!-- Splash -->
<div id="splash" role="status" aria-label="Loading">
  <div class="spl-logo">BSCS <span>Advisor</span></div>
  <div class="spl-sub">Academic Advising System</div>
  <div class="spl-bar"><div class="spl-fill"></div></div>
</div>

<div class="root">

  <!-- ════ LEFT PANEL — same look as home.php ════ -->
  <div class="l-panel">
    <div class="l-overlay"></div>
    <div class="l-slice"></div>
    <div class="l-inner">

      <div class="dots"><?php for($i=0;$i<20;$i++): ?><span></span><?php endfor; ?></div>

      <div class="l-logo">
        <div class="l-logo-box"><i class="bi bi-mortarboard-fill"></i></div>
        <div>
          <div class="l-logo-name">BSCS <em>Advisor</em></div>
          <div class="l-logo-tag">Program Head Portal</div>
        </div>
      </div>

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

  <!-- ════ RIGHT PANEL — Registration card ════ -->
  <div class="r-panel">
    <div class="r-dots"><?php for($i=0;$i<20;$i++): ?><span></span><?php endfor; ?></div>
    <div class="r-corner"></div>

    <div class="card">
      <div class="c-header">
        <div class="c-icon"><i class="bi bi-person-plus-fill"></i></div>
        <div class="c-name">BSCS <em>Advisor</em></div>
        <div class="c-sub">Create Program Head Account</div>
      </div>
      <div class="c-hr"></div>

      <?php if ($error): ?>
        <div class="alert alert-err" role="alert">
          <i class="bi bi-x-circle-fill"></i>
          <?= sanitize($error) ?>
        </div>
      <?php endif; ?>

      <?php if ($message): ?>
        <div class="alert alert-ok" role="status">
          <i class="bi bi-check-circle-fill"></i>
          <?= sanitize($message) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="register_prog_head.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">

        <!-- Name Row -->
        <div class="name-row">
          <div>
            <label class="f-label" for="last_name">Last Name</label>
            <div class="f-wrap">
              <i class="bi bi-person f-icon"></i>
              <input type="text" name="last_name" id="last_name"
                     class="f-input" placeholder="Donald"
                     maxlength="15" required
                     <?= $registered ? 'disabled' : '' ?>>
            </div>
          </div>
          <div>
            <label class="f-label" for="first_name">First Name</label>
            <div class="f-wrap">
              <i class="bi bi-person f-icon"></i>
              <input type="text" name="first_name" id="first_name"
                     class="f-input" placeholder="Trump"
                     maxlength="15" required
                     <?= $registered ? 'disabled' : '' ?>>
            </div>
          </div>
          <div>
            <label class="f-label" for="middle_initial">M.I.</label>
            <input type="text" name="middle_initial" id="middle_initial"
                   class="f-input no-icon" placeholder="S."
                   maxlength="3"
                   <?= $registered ? 'disabled' : '' ?>>
          </div>
        </div>

        <!-- Password -->
        <div class="f-group">
          <label class="f-label" for="password">Set Password</label>
          <div class="f-wrap">
            <i class="bi bi-lock f-icon"></i>
            <input type="password" name="password" id="password"
                   class="f-input" placeholder="&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;"
                   maxlength="15" required
                   <?= $registered ? 'disabled' : '' ?>>
          </div>
        </div>

        <!-- Confirm Password -->
        <div class="f-group">
          <label class="f-label" for="confirm_password">Confirm Password</label>
          <div class="f-wrap">
            <i class="bi bi-lock-fill f-icon"></i>
            <input type="password" name="confirm_password" id="confirm_password"
                   class="f-input" placeholder="&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;&#x2022;"
                   maxlength="15" required
                   <?= $registered ? 'disabled' : '' ?>>
          </div>
        </div>

        <button type="submit" class="btn-reg" <?= $registered ? 'disabled' : '' ?>>
          <i class="bi bi-person-plus"></i>
          Create Program Head Account
        </button>
      </form>

      <a href="home.php" class="back-link">
        <i class="bi bi-arrow-left"></i>
        Already have an account? <strong>Sign In</strong>
      </a>

      <div class="c-foot">
        BSCS Advisor &copy; <?= date('Y') ?>
        <span class="c-dot">&#x2022;</span>
        AY <?= sanitize(APP_ACADEMIC_YEAR) ?>
      </div>

      <?php if ($registered): ?>
        <div class="redirect-bar" id="redirectBar"></div>
      <?php endif; ?>
    </div>

  </div><!-- /r-panel -->
</div><!-- /root -->

<script>
  window.addEventListener('load', () => {
    setTimeout(() => document.getElementById('splash').classList.add('gone'), 1500);
  });

  <?php if ($registered): ?>
  document.addEventListener('DOMContentLoaded', () => {
    setTimeout(() => {
      const bar = document.getElementById('redirectBar');
      if (bar) bar.style.width = '100%';
    }, 100);
  });
  <?php endif; ?>
</script>
</body>
</html>
