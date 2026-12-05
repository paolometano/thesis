<?php
/*
 * SYSTEM FLOW: Mandatory first-login password change
 * - Require a Program Head session marked for password change.
 * - Verify the temporary password, expiration, and new-password strength.
 * - Replace the temporary credential and clear the forced-change state.
 */
declare(strict_types=1); define('APP_ROOT',__DIR__); require_once APP_ROOT.'/config/app.php'; require_once APP_ROOT.'/config/security.php'; 
initSession(); 
sendSecurityHeaders(); 
setGlobalErrorHandlers(); 
requireProgramHead();
if(empty($_SESSION['password_change_required'])) 
  redirectTo('index.php?page=dashboard'); $error='';
if($_SERVER['REQUEST_METHOD']==='POST')
  { 
    $token=$_POST['csrf_token']??''; 
    $temporary=(string)($_POST['temporary_password']??''); 
    $password=(string)($_POST['password']??''); 
    $confirm=(string)($_POST['confirm_password']??'');

 if(!is_string($token)||empty($_SESSION['csrf_token'])||!hash_equals($_SESSION['csrf_token'],$token)) 
  $error='Security token mismatch.';
 elseif(strlen($password)<12||!preg_match('/[A-Z]/',$password)||!preg_match('/[a-z]/',$password)||!preg_match('/\d/',$password)) 
  $error='Use at least 12 characters with upper-case, lower-case, and a number.';
 elseif($password!==$confirm) $error='Passwords do not match.';
 else {
   $account=dbQuery(
    'SELECT password_hash,password_change_required,temporary_password_expires_at 
    FROM program_heads 
    WHERE id=? 
    AND is_active=1 
    LIMIT 1',
    [(int)$_SESSION['program_head_db_id']])[0]??null;
  if(!$account||(int)$account['password_change_required']!==1||!$account['temporary_password_expires_at']||strtotime($account['temporary_password_expires_at'])<time()||!password_verify($temporary,$account['password_hash'])) $error='Temporary password is invalid or has expired.';
  elseif(hash_equals($temporary,$password)) $error='Your new password must differ from the temporary password.';
  else { $hash=password_hash($password,PASSWORD_DEFAULT); 
  $changed=dbExecute
  ('UPDATE program_heads 
    SET password_hash=?,password_change_required=0,temporary_password_expires_at=NULL WHERE id=? AND is_active=1 AND password_change_required=1 AND temporary_password_expires_at IS NOT NULL AND temporary_password_expires_at>=NOW()',[$hash,(int)$_SESSION['program_head_db_id']]); if($changed!==1) $error='Temporary password is invalid or has expired.'; else { $_SESSION['password_change_required']=false; session_regenerate_id(true); appLog('info','Program Head completed password reset',['program_head_id'=>$_SESSION['program_head_id']??'']); redirectTo('index.php?page=dashboard'); } }
 }
 } 
 $csrfToken=generateCsrfToken();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <title>Change Password</title>
  <style>
    .password-field-wrap { position: relative; }
    .password-field-wrap .form-control { padding-right: 2.75rem; }
    .password-toggle {
      position: absolute;
      right: .75rem;
      top: 50%;
      transform: translateY(-50%);
      width: 28px;
      height: 28px;
      border: 0;
      background: transparent;
      color: #94a3b8;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 16px;
      transition: color .2s ease;
    }
    .password-toggle:hover,
    .password-toggle:focus-visible { color: #1d4ed8; outline: none; }
  </style>
</head>
<body class="bg-light">
  <main class="container py-5" style="max-width:520px">
    <div class="card">
      <div class="card-body p-4">
        <h1 class="h4">Set your new password</h1>
        <p class="text-muted">Verify the temporary password and choose a new password to continue.</p>
        <?php if ($error): ?>
          <div class="alert alert-danger"><?= sanitize($error) ?></div>
        <?php endif; ?>
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= sanitize($csrfToken) ?>">
          <label class="form-label" for="temporary_password">Temporary password</label>
          <div class="password-field-wrap mb-3">
            <input id="temporary_password" class="form-control" type="password" name="temporary_password" required>
            <button class="password-toggle" type="button" aria-label="Show password" aria-controls="temporary_password"><i class="bi bi-eye" aria-hidden="true"></i></button>
          </div>
          <label class="form-label" for="password">New password</label>
          <div class="password-field-wrap mb-3">
            <input id="password" class="form-control" type="password" name="password" minlength="12" required>
            <button class="password-toggle" type="button" aria-label="Show password" aria-controls="password"><i class="bi bi-eye" aria-hidden="true"></i></button>
          </div>
          <label class="form-label" for="confirm_password">Confirm new password</label>
          <div class="password-field-wrap mb-3">
            <input id="confirm_password" class="form-control" type="password" name="confirm_password" minlength="12" required>
            <button class="password-toggle" type="button" aria-label="Show password" aria-controls="confirm_password"><i class="bi bi-eye" aria-hidden="true"></i></button>
          </div>
          <button class="btn btn-primary w-100" type="submit">Update password</button>
        </form>
      </div>
    </div>
  </main>
  <script>
    document.querySelectorAll('.password-toggle').forEach(function (toggle) {
      const passwordInput = document.getElementById(toggle.getAttribute('aria-controls'));
      if (!passwordInput) return;

      toggle.addEventListener('click', function () {
        const showPassword = passwordInput.type === 'password';
        passwordInput.type = showPassword ? 'text' : 'password';
        toggle.setAttribute('aria-label', showPassword ? 'Hide password' : 'Show password');
        toggle.innerHTML = showPassword
          ? '<i class="bi bi-eye-slash" aria-hidden="true"></i>'
          : '<i class="bi bi-eye" aria-hidden="true"></i>';
      });
    });
  </script>
</body>
</html>
