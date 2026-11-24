<?php
require_once 'includes/functions.php';

// Nobody can skip to this page without first passing step 1
if (empty($_SESSION['pending_user'])) redirect('login.php');

$userId  = (int)$_SESSION['pending_user'];
$purpose = $_SESSION['pending_purpose'];
$error = '';
$info  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (isset($_POST['resend'])) {
        if (create_otp($userId, $purpose)) {
            $info = 'A new code was sent to your email. The old one no longer works.';
        } else {
            $error = 'We could not send the email. Please try again.';
        }
    } else {
        $code = trim($_POST['code'] ?? '');

        if (!preg_match('/^\d{6}$/', $code)) {
            $error = 'Please enter the 6-digit code.';
        } else {
            $result = check_otp($userId, $purpose, $code);

            if ($result === 'ok') {
                if ($purpose === 'register') {
                    // Account is now active
                    $db->prepare("UPDATE users SET is_verified = 1 WHERE id = ?")->execute([$userId]);
                    log_event('ACCOUNT_VERIFIED', '', $userId);
                    unset($_SESSION['pending_user'], $_SESSION['pending_purpose']);
                    redirect('login.php?verified=1');
                }

                // purpose = login → NOW we create the session
                $s = $db->prepare("SELECT * FROM users WHERE id = ?");
                $s->execute([$userId]);
                $user = $s->fetch();

                session_regenerate_id(true); // new session ID stops "session fixation"
                $_SESSION['user_id']     = $user['id'];
                $_SESSION['username']    = $user['username'];
                $_SESSION['first_name']  = $user['first_name'];
                $_SESSION['role']        = $user['role'];
                $_SESSION['last_active'] = time();
                unset($_SESSION['pending_user'], $_SESSION['pending_purpose']);

                $db->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL WHERE id = ?")->execute([$userId]);
                log_event('LOGIN_SUCCESS', $user['username'], $userId);

                redirect($user['role'] === 'admin' ? 'admin.php' : 'dashboard.php');
            }

            $error = ($result === 'wrong')
                ? 'That code is not correct.'
                : 'This code has expired or was tried too many times. Please ask for a new one.';
        }
    }
}

$pageTitle = 'Enter Code';
require 'includes/header.php';
?>
<section class="card narrow auth fade-up">
  <h2><?= $purpose === 'register' ? 'Verify your account' : 'Your log-in code' ?></h2>
  <p class="muted">We sent a 6-digit code to your email. It works for <?= OTP_MINUTES ?> minutes.</p>

  <?php if ($info):  ?><div class="notice"><?= e($info) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>

  <form method="post">
    <?= csrf_field() ?>
    <div class="field">
      <label for="code">6-digit code <span class="req">*</span></label>
      <input type="text" id="code" name="code" class="code-input" maxlength="6"
             inputmode="numeric" autocomplete="off" placeholder="••••••">
    </div>
    <button type="submit" class="btn btn-block">Verify</button>
  </form>

  <form method="post" class="resend">
    <?= csrf_field() ?>
    <button type="submit" name="resend" value="1" class="link-button">Send me a new code</button>
  </form>
</section>
<?php require 'includes/footer.php'; ?>