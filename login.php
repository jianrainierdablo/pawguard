<?php
require_once 'includes/functions.php';
if (!empty($_SESSION['user_id'])) redirect('dashboard.php');

/* ---------- Helpers used only on this page ---------- */

// 30 -> "30 seconds", 300 -> "5 minutes", 3600 -> "1 hour"
function lock_text($secs) {
    if ($secs >= 3600) { $h = (int)round($secs / 3600); return $h . ($h === 1 ? ' hour' : ' hours'); }
    if ($secs >= 60)   { $m = (int)round($secs / 60);   return $m . ($m === 1 ? ' minute' : ' minutes'); }
    return $secs . ' seconds';
}

// 75 -> "01:15"
function mmss($secs) {
    $secs = max(0, (int)$secs);
    return sprintf('%02d:%02d', intdiv($secs, 60), $secs % 60);
}

// Seconds left on an IP block (0 = not blocked). Never breaks the login page.
function ip_block_left($db, $ip) {
    try {
        $q = $db->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), blocked_until) FROM ip_blocks WHERE ip_address = ?");
        $q->execute([$ip]);
        $left = $q->fetchColumn();
        return ($left === false || $left === null) ? 0 : max(0, (int)$left);
    } catch (\Throwable $t) {
        error_log('IP block check error: ' . $t->getMessage());
        return 0;
    }
}

// Blocks this IP for $secs seconds
function block_ip($db, $ip, $secs) {
    try {
        $secs = (int)$secs;
        $db->prepare("INSERT INTO ip_blocks (ip_address, blocked_until)
                      VALUES (?, DATE_ADD(NOW(), INTERVAL $secs SECOND))
                      ON DUPLICATE KEY UPDATE blocked_until = DATE_ADD(NOW(), INTERVAL $secs SECOND)")
           ->execute([$ip]);
    } catch (\Throwable $t) {
        error_log('IP block save error: ' . $t->getMessage());
    }
}

// Emails the owner: failed sign-in attempts + the account is now locked.
// Called ONCE per lockout tier (never once per attempt). It can never break the login page.
function send_lockout_email($user, $tier, $secs, $fails) {
    $when = date('F j, Y \a\t g:i A');
    $ip   = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $dur  = lock_text($secs);

    $subject = 'PawGuard Security Alert: Failed sign-in attempts on your account';
    if ($tier > 1) $subject .= ' (lock level ' . $tier . ')';

    $extra = '';
    $extraAlt = '';
    if ($tier === 2) {
        $extra    = '<p><b>This is the second lock.</b> Someone keeps guessing your password.</p>';
        $extraAlt = "This is the second lock. Someone keeps guessing your password.\n";
    } elseif ($tier >= 3) {
        $extra    = '<p style="color:#b00020"><b>This is the highest lock level.</b> We strongly recommend changing your password now.</p>';
        $extraAlt = "This is the highest lock level. We strongly recommend changing your password now.\n";
    }

    $inner = '<p>Hi ' . e($user['first_name']) . ',</p>'
           . '<p>We noticed <b>' . (int)$fails . ' failed sign-in attempts</b> on your PawGuard account <b>'
           . e($user['username']) . '</b>.</p>'
           . '<p>For your safety, the account is now <b>locked for ' . e($dur) . '</b> (lock level ' . (int)$tier . ' of 3).</p>'
           . '<p><b>When:</b> ' . e($when) . '<br><b>IP address of the latest attempt:</b> ' . e($ip) . '</p>'
           . $extra
           . '<p>If this was you, just wait for the timer to finish and try again carefully.</p>'
           . '<p style="color:#b00020"><b>If this was NOT you</b>, someone may be trying to open your account. '
           . 'Never share your codes with anyone, and use "Forgot password" on the log-in page to set a new password.</p>';

    $alt = "We noticed $fails failed sign-in attempts on your PawGuard account {$user['username']}.\n"
         . "The account is now locked for $dur (lock level $tier of 3).\n"
         . "When: $when\nIP address of the latest attempt: $ip\n\n"
         . $extraAlt
         . "If this was NOT you, someone may be trying to open your account. Use Forgot password to set a new password.";

    try {
        $sent = send_mail($user['email'], $user['first_name'], $subject,
                          email_layout('Failed sign-in attempts on your account', $inner), $alt);
    } catch (\Throwable $t) {
        error_log('Lockout email error: ' . $t->getMessage());
        $sent = false;
    }
    log_event($sent ? 'LOCKOUT_EMAIL_SENT' : 'LOCKOUT_EMAIL_FAILED', $user['username'], $user['id'], 'tier ' . $tier);
    return $sent;
}

/* ---------- Page logic ---------- */

$error = '';
$waitSeconds = 0;
$notice = '';
if (isset($_GET['verified'])) $notice = 'Your account is verified. You can log in now.';
if (isset($_GET['out']))      $notice = 'You have been logged out.';
if (isset($_GET['timeout']))  $notice = 'You were logged out because you were idle for too long.';
if (isset($_GET['reset']))    $notice = 'Your password was changed. You can log in now.';

// Is this IP blocked? The SERVER decides this before anything else.
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
$blocked  = ip_block_left($db, $clientIp) > 0;
if ($blocked) {
    $notice = '';
    $error  = 'You can try again later.';
}

// Still locked from an earlier try? Keep the countdown even after a page refresh.
if (!empty($_SESSION['lock_uid'])) {
    $q = $db->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), locked_until) FROM users WHERE id = ?");
    $q->execute([(int)$_SESSION['lock_uid']]);
    $left = (int)$q->fetchColumn();
    if ($left > 0) $waitSeconds = $left;
    else unset($_SESSION['lock_uid']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$blocked) {
    csrf_check();
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $captchaOk = captcha_check();

    // "wait" = seconds left until the account is unlocked
    $stmt = $db->prepare("SELECT *, TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS wait FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$captchaOk) {
        $error = 'The CAPTCHA letters are not correct. Please try again.';
    } elseif ($user && $user['wait'] !== null && (int)$user['wait'] > 0) {
        // Still locked. The SERVER decides this, not the browser.
        $waitSeconds = (int)$user['wait'];
        $_SESSION['lock_uid'] = (int)$user['id'];
        $error = 'Too many failed attempts. Please wait before trying again.';
    } elseif ($user && password_verify($password, $user['password_hash'])) {
        // Password is correct → send a code. No session yet!
        $_SESSION['login_fails'] = 0;   // correct password: start counting again from zero
        $purpose = $user['is_verified'] ? 'login' : 'register';
        create_otp($user['id'], $purpose);
        $_SESSION['pending_user']    = $user['id'];
        $_SESSION['pending_purpose'] = $purpose;
        redirect('verify.php');
    } else {
        // Wrong username OR wrong password: same message for both
        $error = 'Invalid username or password.';
        log_event('LOGIN_FAILED', $username, $user['id'] ?? null);

        // Count wrong tries in this session (same for real and fake usernames).
        // The Forgot password link only shows after 2 wrong tries.
        $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;

        if ($user) {
            // Already went through all 3 locks (9 wrong tries) and still guessing? Block this IP.
            if ((int)$user['failed_attempts'] >= 9) {
                $blockSecs = (defined('IP_BLOCK_MINUTES') ? IP_BLOCK_MINUTES : 15) * 60;
                block_ip($db, $clientIp, $blockSecs);
                log_event('IP_BLOCKED', $username, $user['id'], $clientIp);
                $blocked = true;
                $error = 'You can try again later.';
            }

            $fails = $user['failed_attempts'] + 1;

            if ($fails % 3 === 0) {                 // 3rd, 6th, 9th, 12th... failure
                $tier = min(intdiv($fails, 3), 3);  // tier 1, 2 or 3
                $secs = LOCK_SECONDS[$tier - 1];
                $db->prepare("UPDATE users SET failed_attempts = ?, locked_until = DATE_ADD(NOW(), INTERVAL $secs SECOND) WHERE id = ?")
                   ->execute([$fails, $user['id']]);
                log_event('LOCKOUT_TIER_' . $tier, $username, $user['id']);
                $waitSeconds = $secs;
                $_SESSION['lock_uid'] = (int)$user['id'];
                $error = $blocked ? 'You can try again later.' : 'Too many failed attempts. Please wait before trying again.';

                // Email the owner: once per tier (3rd, 6th and 9th failure), never once per attempt
                if ($fails <= 9) {
                    send_lockout_email($user, $tier, $secs, $fails);
                }
            } else {
                $db->prepare("UPDATE users SET failed_attempts = ? WHERE id = ?")->execute([$fails, $user['id']]);
            }
        }
    }
}

$locked = $waitSeconds > 0;
$showForgot = ($_SESSION['login_fails'] ?? 0) >= 2;   // Forgot password link: only after 2 wrong tries

$pageTitle = 'Log in';
require 'includes/header.php';
?>
<section class="auth-card fade-up">

  <!-- LEFT: mascot panel -->
  <aside class="auth-side">
    <span class="side-float f1" aria-hidden="true">🦴</span>
    <span class="side-float f2" aria-hidden="true">🐾</span>
    <span class="side-float f3" aria-hidden="true">🐟</span>
    <span class="side-float f4" aria-hidden="true">💉</span>

    <?php require 'includes/mascot.php'; ?>
    <div class="bubble"><?= e($sound) ?> Welcome back!</div>
    <h3>PET VAULT ACCESS</h3>
    <p>Your pets' shots, safe and sound.</p>
    <p aria-hidden="true" style="margin-top:16px; font-size:1.4rem; letter-spacing:8px; opacity:1;">🐶🐾🐱🐾🐰</p>
  </aside>

  <!-- RIGHT: the form -->
  <div class="auth-form">
    <div class="stamp" aria-hidden="true">PawGuard<br>🐾 Secure</div>

    <h2>Welcome back</h2>
    <p class="muted" style="margin-bottom:18px;">Log in to see your pets' records.</p>

    <?php if ($notice): ?><div class="notice"><?= e($notice) ?></div><?php endif; ?>
    <?php if ($error):  ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>

    <?php if ($locked && !$blocked): ?>
      <div class="lock-box" id="lock-panel" data-seconds="<?= (int)$waitSeconds ?>" aria-live="polite">
        🔒 Account locked. Try again in <strong id="lock-timer"><?= e(mmss($waitSeconds)) ?></strong>
      </div>
    <?php endif; ?>

    <form method="post" id="login-form">
      <?= csrf_field() ?>
      <?= field('Username', 'username', [], 'text', true, 'Enter your username') ?>
      <?= field('Password', 'password', [], 'password', true, 'Enter your password') ?>
      <div class="field"><?= captcha_widget() ?></div>
      <button type="submit" class="btn btn-block btn-walk" id="login-btn" <?= ($locked || $blocked) ? 'disabled' : '' ?>>Log in</button>
    </form>

    <?php if ($showForgot): ?>
      <p class="switch"><a href="forgot_password.php">Forgot password?</a></p>
    <?php endif; ?>
    <p class="switch">New here?
      <a href="register.php" id="register-link"
         <?= $locked ? 'aria-disabled="true" tabindex="-1" style="pointer-events:none;opacity:.45;cursor:not-allowed"' : '' ?>>Create an account →</a>
    </p>
  </div>

</section>

<?php if ($locked && !$blocked): ?>
<script>
// Real-time countdown. While it runs: Log-in button and every "register" link are disabled.
(function () {
  var box   = document.getElementById('lock-panel');
  var timer = document.getElementById('lock-timer');
  var btn   = document.getElementById('login-btn');
  var form  = document.getElementById('login-form');
  var links = document.querySelectorAll('a[href="register.php"]');
  if (!box || !timer || !btn) return;

  var locked = true;
  var end = Date.now() + parseInt(box.getAttribute('data-seconds'), 10) * 1000;

  function pad(n) { return n < 10 ? '0' + n : '' + n; }

  function setLinks(disabled) {
    for (var i = 0; i < links.length; i++) {
      var a = links[i];
      if (disabled) {
        a.setAttribute('aria-disabled', 'true');
        a.setAttribute('tabindex', '-1');
        a.style.pointerEvents = 'none';
        a.style.opacity = '.45';
        a.style.cursor = 'not-allowed';
      } else {
        a.removeAttribute('aria-disabled');
        a.removeAttribute('tabindex');
        a.style.pointerEvents = '';
        a.style.opacity = '';
        a.style.cursor = '';
      }
    }
  }

  // Extra protection: even if someone forces a click or Enter key, nothing happens while locked
  for (var i = 0; i < links.length; i++) {
    links[i].addEventListener('click', function (e) { if (locked) e.preventDefault(); });
  }
  if (form) form.addEventListener('submit', function (e) { if (locked) e.preventDefault(); });

  setLinks(true);
  btn.disabled = true;

  function tick() {
    var left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
    timer.textContent = pad(Math.floor(left / 60)) + ':' + pad(left % 60);
    if (left <= 0) {
      locked = false;
      clearInterval(iv);
      btn.disabled = false;
      setLinks(false);
      box.innerHTML = '✅ You can log in again now.';
    }
  }

  tick();
  var iv = setInterval(tick, 250);
})();
</script>
<?php endif; ?>

<?php require 'includes/footer.php'; ?>