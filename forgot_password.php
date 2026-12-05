<?php
/*
 * SYSTEM FLOW: Program Head password-reset request
 * - Collect a program-head ID and verify its CSRF token.
 * - Validate the account and create or update a temporary credential.
 * - Log the reset action and direct the account to the password-change page.
 */
declare(strict_types=1);

define('APP_ROOT', __DIR__);
require_once APP_ROOT . '/config/app.php';
require_once APP_ROOT . '/config/security.php';

initSession();
sendSecurityHeaders();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    $identifier = cleanProgramHeadId((string) ($_POST['program_head_id'] ?? ''));
    $explanation = cleanStr((string) ($_POST['explanation'] ?? ''), 500);

    if (!is_string($token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Security token mismatch.';
    } elseif ($identifier === '') {
        $error = 'Enter a valid Program Head ID.';
    } else {
        $limit = (int) ($_SESSION['reset_request_count'] ?? 0);
        if ($limit >= 3) {
            $error = 'Too many requests. Try again later.';
        } else {
            $head = dbQuery(
                'SELECT id FROM program_heads WHERE program_head_id=? LIMIT 1',
                [$identifier]
            )[0] ?? null;

            if ($head && !dbQuery(
                "SELECT request_id FROM password_reset_requests WHERE program_head_id=? AND status='PENDING' LIMIT 1",
                [$head['id']]
            )) {
                dbExecute(
                    'INSERT INTO password_reset_requests(program_head_id,requested_identifier,explanation) VALUES(?,?,?)',
                    [$head['id'], $identifier, $explanation ?: null]
                );
            }

            $_SESSION['reset_request_count'] = $limit + 1;
            $message = 'If the account is eligible, the Super Admin will review the request. No password was sent by this system.';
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
  <title>BSCS Advisor - Password Reset</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700;800&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --navy: #0d1f4e;
      --navy-mid: #152c6b;
      --blue: #1d4ed8;
      --blue-lt: #60a5fa;
      --white: #ffffff;
      --off-white: #f0f3f9;
      --border: #dce4f2;
      --muted: #5c709a;
      --dim: #8fa3c8;
      --red: #dc2626;
      --green: #15803d;
      --font-d: 'Sora', sans-serif;
      --font-b: 'DM Sans', sans-serif;
      --ease: .22s ease;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      min-height: 100vh;
      font-family: var(--font-b);
      color: var(--navy);
      background:
        radial-gradient(circle at 10% 10%, rgba(96, 165, 250, .16), transparent 28%),
        linear-gradient(135deg, #eef4ff 0%, #f8fafc 58%, #edf2fa 100%);
      display: grid;
      place-items: center;
      padding: 24px;
    }

    .reset-shell {
      position: relative;
      width: min(100%, 460px);
    }

    .brand {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 10px;
      margin-bottom: 18px;
      font-family: var(--font-d);
      font-size: 20px;
      font-weight: 800;
    }

    .brand em { color: var(--blue); font-style: normal; }

    .brand-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: grid;
      place-items: center;
      background: var(--navy);
      color: var(--white);
      box-shadow: 0 8px 22px rgba(13, 31, 78, .22);
      font-size: 20px;
    }

    .card {
      background: var(--white);
      border: 1px solid var(--border);
      border-radius: 22px;
      padding: 34px 38px 30px;
      box-shadow: 0 20px 60px rgba(13, 31, 78, .13);
      animation: rise .55s cubic-bezier(.22, 1, .36, 1) both;
    }

    @keyframes rise {
      from { transform: translateY(16px); opacity: 0; }
      to { transform: none; opacity: 1; }
    }

    .card-header { text-align: center; margin-bottom: 22px; }

    .reset-icon {
      width: 56px;
      height: 56px;
      margin: 0 auto 14px;
      border-radius: 14px;
      display: grid;
      place-items: center;
      background: #eaf1ff;
      color: var(--blue);
      font-size: 24px;
    }

    h1 {
      font-family: var(--font-d);
      font-size: 21px;
      line-height: 1.25;
    }

    .subtitle {
      max-width: 330px;
      margin: 8px auto 0;
      color: var(--muted);
      font-size: 13.5px;
      line-height: 1.55;
    }

    .divider {
      height: 1px;
      margin: 0 0 20px;
      background: var(--border);
    }

    .alert {
      display: flex;
      align-items: flex-start;
      gap: 9px;
      margin-bottom: 16px;
      border-radius: 10px;
      padding: 11px 13px;
      font-size: 12.5px;
      line-height: 1.45;
    }

    .alert i { margin-top: 1px; flex-shrink: 0; }
    .alert-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: var(--green); }
    .alert-error { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); }

    .f-group { margin-bottom: 16px; }
    .f-label {
      display: block;
      margin-bottom: 7px;
      color: var(--muted);
      font-size: 10.5px;
      font-weight: 700;
      letter-spacing: .8px;
      text-transform: uppercase;
    }

    .optional { color: var(--dim); font-weight: 500; text-transform: none; letter-spacing: 0; }

    .f-wrap { position: relative; }
    .f-icon {
      position: absolute;
      left: 13px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--dim);
      font-size: 15px;
      pointer-events: none;
      transition: color var(--ease);
    }

    .text-icon { top: 13px; transform: none; }
    .f-wrap:focus-within .f-icon { color: var(--blue); }

    .f-input {
      width: 100%;
      border: 1.5px solid var(--border);
      border-radius: 10px;
      background: var(--off-white);
      padding: 12px 14px 12px 40px;
      color: var(--navy);
      font: 500 14px var(--font-b);
      outline: none;
      transition: border-color var(--ease), background var(--ease), box-shadow var(--ease);
    }

    textarea.f-input {
      min-height: 92px;
      resize: vertical;
      line-height: 1.45;
    }

    .f-input::placeholder { color: var(--dim); }
    .f-input:focus {
      background: var(--white);
      border-color: var(--blue);
      box-shadow: 0 0 0 3.5px rgba(29, 78, 216, .11);
    }

    .btn-submit {
      width: 100%;
      border: none;
      border-radius: 10px;
      background: var(--navy);
      color: var(--white);
      padding: 13px 14px;
      font: 700 15px var(--font-b);
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 9px;
      box-shadow: 0 4px 16px rgba(13, 31, 78, .30);
      transition: background var(--ease), transform var(--ease), box-shadow var(--ease);
    }

    .btn-submit:hover {
      background: var(--navy-mid);
      transform: translateY(-1px);
      box-shadow: 0 8px 24px rgba(13, 31, 78, .28);
    }

    .back-link {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      margin-top: 16px;
      color: var(--muted);
      font-size: 13px;
      font-weight: 600;
      text-decoration: none;
      transition: color var(--ease);
    }

    .back-link:hover { color: var(--navy); }

    @media (max-width: 520px) {
      body { padding: 16px; }
      .card { padding: 28px 22px 24px; border-radius: 18px; }
      .brand { margin-bottom: 14px; }
    }
  </style>
</head>
<body>
  <main class="reset-shell">
    <div class="brand">
      <span class="brand-icon"><i class="bi bi-mortarboard-fill"></i></span>
      <div>BSCS <em>Advisor</em></div>
    </div>

    <section class="card" aria-labelledby="reset-title">
      <div class="card-header">
        <div class="reset-icon"><i class="bi bi-key-fill"></i></div>
        <h1 id="reset-title">Reset Your Password</h1>
        <p class="subtitle">Submit a request for the Super Admin to provide a temporary password through an approved internal channel.</p>
      </div>
      <div class="divider"></div>

      <?php if ($message): ?>
        <div class="alert alert-success" role="status">
          <i class="bi bi-check-circle-fill"></i>
          <span><?= sanitize($message) ?></span>
        </div>
      <?php endif; ?>

      <?php if ($error): ?>
        <div class="alert alert-error" role="alert">
          <i class="bi bi-exclamation-circle-fill"></i>
          <span><?= sanitize($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="POST" action="forgot_password.php">
        <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">

        <div class="f-group">
          <label class="f-label" for="program_head_id">Program Head ID</label>
          <div class="f-wrap">
            <i class="bi bi-person f-icon"></i>
            <input
              class="f-input"
              id="program_head_id"
              name="program_head_id"
              type="text"
              maxlength="40"
              autocomplete="username"
              placeholder="Enter your assigned ID"
              required
            >
          </div>
        </div>

        <div class="f-group">
          <label class="f-label" for="explanation">Explanation <span class="optional">(optional)</span></label>
          <div class="f-wrap">
            <i class="bi bi-chat-text f-icon text-icon"></i>
            <textarea
              class="f-input"
              id="explanation"
              name="explanation"
              maxlength="500"
              placeholder="Tell the administrator why you need reset access"
            ></textarea>
          </div>
        </div>

        <button class="btn-submit" type="submit">
          <i class="bi bi-send-fill"></i>
          Submit Request
        </button>
      </form>

      <a class="back-link" href="home.php">
        <i class="bi bi-arrow-left"></i>
        Back to Sign In
      </a>
    </section>
  </main>
</body>
</html>
