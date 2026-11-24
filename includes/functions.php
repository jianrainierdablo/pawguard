<?php
date_default_timezone_set('Asia/Manila');

// Safer session cookie, then start the session
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
    session_start();
}

// Security headers on every page
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/db.php';

// Safety net: if config.php did not define these, use defaults
if (!defined('IDLE_SECONDS')) {
    define('IDLE_SECONDS', 600);   // 10 minutes of no activity = auto log out
}
if (!defined('OTP_MINUTES')) {
    define('OTP_MINUTES', 5);      // how long an email code works
}

/* ---------- Small helpers ---------- */

// Makes text safe to show on a page (stops XSS)
function e($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function redirect($url) {
    header("Location: $url");
    exit;
}

// Remembers what the user typed so the form is not emptied after an error
function old($name) {
    return e($_POST[$name] ?? '');
}

// One password rule for register, forgot password and change password.
// Returns an error message, or '' if the password is fine.
function password_error($pw) {
    if (strlen($pw) < 8 || strlen($pw) > 64
        || !preg_match('/[a-z]/', $pw)
        || !preg_match('/[A-Z]/', $pw)
        || !preg_match('/\d/', $pw)
        || !preg_match('/[^A-Za-z0-9]/', $pw)) {
        return 'Password needs 8 to 64 characters with a capital letter, a small letter, a number and a special character (like ! @ # $).';
    }
    return '';
}

function field_error($errors, $name) {
    return isset($errors[$name]) ? '<p class="error">' . e($errors[$name]) . '</p>' : '';
}

// Builds one form field: label ABOVE the box, red * or "optional", error under it
function field($label, $name, $errors, $type = 'text', $required = true, $placeholder = '') {
    $mark  = $required ? '<span class="req">*</span>' : '<span class="opt">optional</span>';
    $class = isset($errors[$name]) ? 'invalid' : '';
    $value = ($type === 'password') ? '' : old($name);
    $input = '<input type="' . $type . '" id="' . $name . '" name="' . $name . '" value="' . $value
           . '" placeholder="' . e($placeholder) . '" class="' . $class . '">';
    if ($type === 'password') {
        $input = '<div class="pw-wrap">' . $input
               . '<button type="button" class="toggle-pw" data-target="' . $name . '">Show</button></div>';
    }
    return '<div class="field"><label for="' . $name . '">' . e($label) . ' ' . $mark . '</label>'
         . $input . '<p class="hint" id="' . $name . '-hint"></p>' . field_error($errors, $name) . '</div>';
}

/* ---------- CSRF: a secret token in every form ---------- */

function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field() {
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function csrf_check() {
    $ok = isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);
    if (!$ok) {
        log_event('CSRF_REJECTED');
        die('Security check failed. Please go back and try again.');
    }
}

/* ---------- Activity log (only ever adds rows) ---------- */

function log_event($type, $usernameTyped = '', $userId = null, $details = '') {
    global $db;
    $stmt = $db->prepare(
        "INSERT INTO activity_log (event_type, username_typed, user_id, ip_address, user_agent, details)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([
        $type,
        substr($usernameTyped, 0, 50),
        $userId,
        $_SERVER['REMOTE_ADDR'] ?? '',
        substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        substr($details, 0, 255),
    ]);
}

/* ---------- Page guards ---------- */

function require_login() {
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
    // Idle too long? Log out.
    if (isset($_SESSION['last_active']) && time() - $_SESSION['last_active'] > IDLE_SECONDS) {
        $_SESSION = [];
        session_destroy();
        redirect('login.php?timeout=1');
    }
    $_SESSION['last_active'] = time();
    // Tell the browser not to keep this page (so the Back button can't show it after log-out)
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
}

function require_admin() {
    require_login();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        log_event('ADMIN_ACCESS_DENIED', $_SESSION['username'], $_SESSION['user_id']);
        http_response_code(403);
        die('Access denied.');
    }
}

/* ---------- Email (PHPMailer) ---------- */

// Sends one email. Returns true if sent, false if it failed.
function send_mail($toEmail, $toName, $subject, $htmlBody, $altBody) {
    require_once __DIR__ . '/phpmailer/src/Exception.php';
    require_once __DIR__ . '/phpmailer/src/PHPMailer.php';
    require_once __DIR__ . '/phpmailer/src/SMTP.php';

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(SMTP_USER, MAIL_FROM_NAME);
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $altBody;
        $mail->send();
        return true;
    } catch (\Exception $ex) {
        error_log('Mail error: ' . $mail->ErrorInfo);
        return false;
    }
}

// Wraps the message in a simple PawGuard-styled email layout
function email_layout($title, $innerHtml) {
    return '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;border:1px solid #eadadd;border-radius:12px;overflow:hidden">'
         . '<div style="background:#7a0019;color:#fff;padding:16px 20px;font-size:20px;font-weight:bold">🐾 PawGuard</div>'
         . '<div style="padding:20px;color:#333;font-size:15px;line-height:1.5">'
         . '<h2 style="margin:0 0 12px;color:#7a0019;font-size:18px">' . e($title) . '</h2>'
         . $innerHtml
         . '</div>'
         . '<div style="background:#faf3f4;color:#888;padding:12px 20px;font-size:12px">PawGuard · Pet Vaccination Record Vault</div>'
         . '</div>';
}

/* ---------- One-time codes (OTP) ---------- */

function create_otp($userId, $purpose) {
    global $db;
    // Cancel any older unused code
    $db->prepare("UPDATE otp_codes SET is_used = 1 WHERE user_id = ? AND purpose = ? AND is_used = 0")
       ->execute([$userId, $purpose]);

    // random_int is a secure random number maker
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    $stmt = $db->prepare(
        "INSERT INTO otp_codes (user_id, code_hash, purpose, expires_at)
         VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL " . OTP_MINUTES . " MINUTE))"
    );
    $stmt->execute([$userId, password_hash($code, PASSWORD_DEFAULT), $purpose]);

    // Send the code to the email the user typed when registering
    $sent = send_otp_email($userId, $code, $purpose);
    log_event($sent ? 'OTP_SENT' : 'OTP_SEND_FAILED', '', $userId, $purpose);
    return $sent;
}

// Emails the code. The subject and message depend on the purpose:
// register = Registration Code, login = Log-in Verification Code, reset = Reset Password
function send_otp_email($userId, $code, $purpose = 'login') {
    global $db;

    $s = $db->prepare("SELECT email, first_name FROM users WHERE id = ?");
    $s->execute([$userId]);
    $user = $s->fetch();
    if (!$user) return false;

    if ($purpose === 'register') {
        $subject = 'PawGuard Registration Code';
        $title   = 'Registration Code';
        $intro   = 'Welcome to PawGuard! Use this code to verify your new account.';
        $ignore  = 'If you did not create a PawGuard account, you may ignore this message.';
    } elseif ($purpose === 'reset') {
        $subject = 'PawGuard Reset Password';
        $title   = 'Reset Password';
        $intro   = 'We received a request to reset your PawGuard password. Use this code to continue.';
        $ignore  = 'If this is not you, you may ignore this message. Your password will not be changed.';
    } else {
        $subject = 'PawGuard Log-in Verification Code';
        $title   = 'Log-in Verification Code';
        $intro   = 'Use this code to finish logging in to your PawGuard account.';
        $ignore  = 'If this is not you, you may ignore this message and consider changing your password.';
    }

    $inner = '<p>Hi ' . e($user['first_name']) . ',</p>'
           . '<p>' . e($intro) . '</p>'
           . '<p style="text-align:center;margin:20px 0"><span style="display:inline-block;background:#faf3f4;border:1px dashed #7a0019;border-radius:8px;padding:10px 22px;font-size:28px;font-weight:bold;letter-spacing:6px;color:#7a0019">' . e($code) . '</span></p>'
           . '<p>This code works for ' . OTP_MINUTES . ' minutes. Do not share it with anyone.</p>'
           . '<p style="color:#666">' . e($ignore) . '</p>';

    $alt = $intro . "\n\nYour code: $code\nIt works for " . OTP_MINUTES . " minutes. Do not share it with anyone.\n\n" . $ignore;

    return send_mail($user['email'], $user['first_name'], $subject, email_layout($title, $inner), $alt);
}

// Tells the user by email that their password was changed.
// $how = 'reset' (forgot password) or 'changed' (change password page)
function send_password_changed_email($userId, $how = 'changed') {
    global $db;

    $s = $db->prepare("SELECT email, first_name, username FROM users WHERE id = ?");
    $s->execute([$userId]);
    $user = $s->fetch();
    if (!$user) return false;

    $when  = date('F j, Y \a\t g:i A');
    $ip    = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    $means = ($how === 'reset') ? 'using the Forgot Password page' : 'from your account settings';

    $inner = '<p>Hi ' . e($user['first_name']) . ',</p>'
           . '<p>The password for your PawGuard account <b>' . e($user['username']) . '</b> was changed ' . e($means) . '.</p>'
           . '<p><b>When:</b> ' . e($when) . '<br><b>IP address:</b> ' . e($ip) . '</p>'
           . '<p>If this was you, you do not need to do anything.</p>'
           . '<p style="color:#b00020"><b>If this was NOT you</b>, reset your password right away using "Forgot password" on the log-in page, or contact the admin.</p>';

    $alt = "The password for your PawGuard account {$user['username']} was changed $means.\n"
         . "When: $when\nIP address: $ip\n\n"
         . "If this was NOT you, reset your password right away or contact the admin.";

    $sent = send_mail($user['email'], $user['first_name'], 'PawGuard Password Changed',
                      email_layout('Your password was changed', $inner), $alt);
    log_event($sent ? 'PASSWORD_NOTICE_SENT' : 'PASSWORD_NOTICE_FAILED', '', $userId, $how);
    return $sent;
}

// Returns 'ok', 'wrong' or 'expired'
function check_otp($userId, $purpose, $code) {
    global $db;
    $stmt = $db->prepare(
        "SELECT * FROM otp_codes
         WHERE user_id = ? AND purpose = ? AND is_used = 0 AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$userId, $purpose]);
    $row = $stmt->fetch();

    if (!$row || $row['attempts'] >= 3) {
        return 'expired';
    }
    if (password_verify($code, $row['code_hash'])) {
        $db->prepare("UPDATE otp_codes SET is_used = 1 WHERE id = ?")->execute([$row['id']]);
        return 'ok';
    }
    $db->prepare("UPDATE otp_codes SET attempts = attempts + 1 WHERE id = ?")->execute([$row['id']]);
    log_event('OTP_FAILED', '', $userId, $purpose);
    return 'wrong';
}

/* ---------- CAPTCHA (Gimpy-r style image) ---------- */

function captcha_widget() {
    return '<label for="captcha">Type the letters you see <span class="req">*</span></label>'
         . '<div class="captcha-row">'
         . '<img src="captcha.php?t=' . time() . '" id="captcha-img" alt="CAPTCHA" width="220" height="80">'
         . '<button type="button" class="link-button" '
         . 'onclick="document.getElementById(\'captcha-img\').src=\'captcha.php?t=\'+Date.now()">New image</button>'
         . '</div>'
         . '<input type="text" id="captcha" name="captcha" maxlength="6" autocomplete="off" placeholder="Letters in the image">';
}

// True only if the typed letters match. A code works once only.
function captcha_check() {
    $real  = $_SESSION['captcha'] ?? '';
    $typed = strtoupper(trim($_POST['captcha'] ?? ''));
    unset($_SESSION['captcha']);
    return $real !== '' && hash_equals($real, $typed);
}