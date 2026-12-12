<?php
require_once 'includes/functions.php';
require_login();

$errors  = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $hash = $stmt->fetchColumn();

    $cur = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $con = $_POST['confirm_password'] ?? '';

    if (!password_verify($cur, $hash)) {
        log_event('PASSWORD_CHANGE_FAILED', $_SESSION['username'], $_SESSION['user_id']);
        $errors['current_password'] = 'Current password is wrong.';
    }
    if ($m = password_error($new)) $errors['new_password'] = $m;
    if ($new !== $con) $errors['confirm_password'] = 'Passwords do not match.';
    if (!$errors && password_verify($new, $hash)) $errors['new_password'] = 'New password must be different from the current one.';

    if (!$errors) {
        $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
           ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['user_id']]);
        log_event('PASSWORD_CHANGED', $_SESSION['username'], $_SESSION['user_id']);
        send_password_changed_email($_SESSION['user_id'], 'changed');   // email notice
        $success = 'Your password was updated. We also sent a notice to your email.';
    }
}

$pageTitle = 'Change Password';
require 'includes/header.php';
?>
<section class="card narrow fade-up">
  <h2>Change password</h2>

  <?php if ($success): ?><div class="notice"><?= e($success) ?></div><?php endif; ?>

  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <?= field('Current password', 'current_password', $errors, 'password', true, 'Enter your current password') ?>
    <?= field('New password', 'new_password', $errors, 'password', true, 'Enter your new password') ?>
    <?= field('Re-enter new password', 'confirm_password', $errors, 'password', true, 'Re-enter your new password') ?>
    <button type="submit" class="btn btn-block">Update password</button>
  </form>
  <p class="switch"><a href="dashboard.php">← Back to dashboard</a></p>
</section>
<?php require 'includes/footer.php'; ?>
