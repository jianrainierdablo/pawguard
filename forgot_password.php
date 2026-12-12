<?php
require_once 'includes/functions.php';
if (!empty($_SESSION['user_id'])) redirect('dashboard.php');

$error = '';
$info  = '';
$step  = (int)($_SESSION['fp_step'] ?? 1);

function fp_reset_session() {
    unset($_SESSION['fp_step'], $_SESSION['fp_user'], $_SESSION['fp_tries']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Too many wrong tries in this reset = start over
    if (($_SESSION['fp_tries'] ?? 0) >= 5) {
        log_event('FORGOT_LOCKED', '', $_SESSION['fp_user'] ?? null);
        fp_reset_session();
        $step  = 1;
        $error = 'Too many wrong attempts. Please start again.';
    }

    // STEP 1: username + captcha
    elseif ($step === 1) {
        $username = trim($_POST['username'] ?? '');

        if (!captcha_check()) {
            $error = 'The CAPTCHA letters are not correct. Please try again.';
        } else {
            $stmt = $db->prepare("SELECT id, username FROM users WHERE username = ? AND is_verified = 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            $count = 0;
            if ($user) {
                $c = $db->prepare("SELECT COUNT(*) FROM user_security_answers WHERE user_id = ?");
                $c->execute([$user['id']]);
                $count = (int)$c->fetchColumn();
            }

            if ($user && $count >= 3) {
                $_SESSION['fp_user']  = (int)$user['id'];
                $_SESSION['fp_step']  = 2;
                $_SESSION['fp_tries'] = 0;
                log_event('FORGOT_STARTED', $user['username'], $user['id']);
                $step = 2;
            } else {
                log_event('FORGOT_FAILED', $username, $user['id'] ?? null);
                // Same message for every case, so nobody can guess which usernames exist
                $error = 'We cannot reset this account. Check the username, or contact the admin.';
            }
        }
    }

    // STEP 2: security answers
    elseif ($step === 2) {
        $uid = (int)$_SESSION['fp_user'];
        $stmt = $db->prepare("SELECT question_id, answer_hash FROM user_security_answers WHERE user_id = ?");
        $stmt->execute([$uid]);
        $saved = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $given = $_POST['sa'] ?? [];
        if (!is_array($given)) $given = [];

        $ok = count($saved) >= 3;
        foreach ($saved as $qid => $hash) {
            $typed = mb_strtolower(trim((string)($given[$qid] ?? '')));
            if ($typed === '' || !password_verify($typed, $hash)) $ok = false;
        }

        if ($ok) {
            create_otp($uid, 'reset');           // emails the code
            $_SESSION['fp_step'] = 3;
            $step = 3;
            $info = 'We sent a 6-digit code to your email.';
        } else {
            $_SESSION['fp_tries'] = ($_SESSION['fp_tries'] ?? 0) + 1;
            log_event('FORGOT_ANSWER_FAILED', '', $uid);
            $error = 'One or more answers are wrong.';
        }
    }

    // STEP 3: OTP code (or resend)
    elseif ($step === 3) {
        $uid = (int)$_SESSION['fp_user'];

        if (isset($_POST['resend'])) {
            if (create_otp($uid, 'reset')) $info = 'A new code was sent. The old one no longer works.';
            else $error = 'We could not send the email. Please try again.';
        } else {
            $code = trim($_POST['code'] ?? '');
            if (!preg_match('/^\d{6}$/', $code)) {
                $error = 'Please enter the 6-digit code.';
            } else {
                $result = check_otp($uid, 'reset', $code);
                if ($result === 'ok') {
                    $_SESSION['fp_step'] = 4;
                    $step = 4;
                } elseif ($result === 'wrong') {
                    $_SESSION['fp_tries'] = ($_SESSION['fp_tries'] ?? 0) + 1;
                    $error = 'That code is not correct.';
                } else {
                    $error = 'This code has expired or was tried too many times. Press "Send me a new code".';
                }
            }
        }
    }

    // STEP 4: new password
    elseif ($step === 4) {
        $uid = (int)$_SESSION['fp_user'];
        $new = $_POST['new_password'] ?? '';
        $con = $_POST['confirm_password'] ?? '';

        if ($m = password_error($new)) {
            $error = $m;
        } elseif ($new !== $con) {
            $error = 'Passwords do not match.';
        } else {
            $db->prepare("UPDATE users SET password_hash = ?, failed_attempts = 0, locked_until = NULL WHERE id = ?")
               ->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
            log_event('PASSWORD_RESET', '', $uid);
            send_password_changed_email($uid, 'reset');   // email notice
            fp_reset_session();
            redirect('login.php?reset=1');
        }
    }
}

$pageTitle = 'Forgot Password';
require 'includes/header.php';
?>
<section class="card narrow auth fade-up">
  <h2>Forgot password</h2>
  <p class="muted">Step <?= (int)$step ?> of 4</p>

  <?php if ($info):  ?><div class="notice"><?= e($info) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>

    <?php if ($step === 1): ?>
      <?= field('Username', 'username', [], 'text', true, 'Enter your username') ?>
      <div class="field"><?= captcha_widget() ?></div>

    <?php elseif ($step === 2):
        $stmt = $db->prepare("SELECT q.id, q.question FROM user_security_answers a
                              JOIN security_questions q ON q.id = a.question_id
                              WHERE a.user_id = ? ORDER BY q.id");
        $stmt->execute([(int)$_SESSION['fp_user']]);
        foreach ($stmt->fetchAll() as $q): ?>
          <div class="field">
            <label for="sa<?= (int)$q['id'] ?>"><?= e($q['question']) ?> <span class="req">*</span></label>
            <input type="text" id="sa<?= (int)$q['id'] ?>" name="sa[<?= (int)$q['id'] ?>]" maxlength="100" autocomplete="off" placeholder="Enter your answer">
          </div>
        <?php endforeach; ?>

    <?php elseif ($step === 3): ?>
      <div class="field">
        <label for="code">6-digit code <span class="req">*</span></label>
        <input type="text" id="code" name="code" class="code-input" maxlength="6"
               inputmode="numeric" autocomplete="off" placeholder="Enter 6-digit code">
      </div>

    <?php elseif ($step === 4): ?>
      <?= field('New password', 'new_password', [], 'password', true, 'Enter your new password') ?>
      <?= field('Re-enter new password', 'confirm_password', [], 'password', true, 'Re-enter your new password') ?>
      <p class="hint">8+ characters with a capital letter, a small letter, a number and a special character.</p>
    <?php endif; ?>

    <button type="submit" class="btn btn-block">Continue</button>
  </form>

  <?php if ($step === 3): ?>
    <form method="post" class="resend">
      <?= csrf_field() ?>
      <button type="submit" name="resend" value="1" class="link-button">Send me a new code</button>
    </form>
  <?php endif; ?>

  <p class="switch"><a href="login.php">← Back to log in</a></p>
</section>
<?php require 'includes/footer.php'; ?>