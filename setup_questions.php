<?php
require_once 'includes/functions.php';
require_login();

$uid     = (int)$_SESSION['user_id'];
$errors  = [];
$success = '';

$c = $db->prepare("SELECT COUNT(*) FROM user_security_answers WHERE user_id = ?");
$c->execute([$uid]);
$already = (int)$c->fetchColumn() >= 3;

$questions = $db->query("SELECT id, question FROM security_questions ORDER BY id")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$already) {
    csrf_check();

    $sq = $_POST['sq'] ?? [];
    $sa = $_POST['sa'] ?? [];
    if (!is_array($sq) || !is_array($sa)) { $sq = []; $sa = []; }

    $validIds = array_column($questions, 'id');
    if (count($sq) !== 3 || count($sa) !== 3
        || count(array_unique($sq)) !== 3 || array_diff($sq, $validIds)) {
        $errors['sq'] = 'Please choose 3 different security questions.';
    } else {
        foreach ($sa as $a) {
            $len = strlen(trim((string)$a));
            if ($len < 2 || $len > 100) {
                $errors['sq'] = 'Answer all 3 questions (2 to 100 characters each).';
                break;
            }
        }
    }

    if (!$errors) {
        $ins = $db->prepare("INSERT INTO user_security_answers (user_id, question_id, answer_hash) VALUES (?, ?, ?)");
        foreach ($sq as $i => $qid) {
            $clean = mb_strtolower(trim((string)$sa[$i]));
            $ins->execute([$uid, (int)$qid, password_hash($clean, PASSWORD_DEFAULT)]);
        }
        log_event('SECURITY_QUESTIONS_SET', $_SESSION['username'], $uid);
        $already = true;
        $success = 'Your security questions were saved.';
    }
}

$pageTitle = 'Security Questions';
require 'includes/header.php';
?>
<section class="card narrow fade-up">
  <h2>Security questions</h2>

  <?php if ($success): ?><div class="notice"><?= e($success) ?></div><?php endif; ?>

  <?php if ($already): ?>
    <p class="muted">Your security questions are already set. 👍</p>
  <?php else: ?>
    <p class="muted">Pick 3 different questions. You will need them if you forget your password.</p>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <?php for ($n = 0; $n < 3; $n++):
          $selected = $_POST['sq'][$n] ?? '';
          $answer   = $_POST['sa'][$n] ?? '';
      ?>
        <div class="field">
          <label for="sq<?= $n ?>">Question <?= $n + 1 ?> <span class="req">*</span></label>
          <select name="sq[]" id="sq<?= $n ?>" class="<?= isset($errors['sq']) ? 'invalid' : '' ?>">
            <option value="">-- Choose a question --</option>
            <?php foreach ($questions as $q): ?>
              <option value="<?= (int)$q['id'] ?>" <?= (string)$selected === (string)$q['id'] ? 'selected' : '' ?>>
                <?= e($q['question']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <input type="text" name="sa[]" value="<?= e($answer) ?>" placeholder="Your answer"
                 autocomplete="off" maxlength="100" class="<?= isset($errors['sq']) ? 'invalid' : '' ?>">
        </div>
      <?php endfor; ?>
      <?= field_error($errors, 'sq') ?>
      <button type="submit" class="btn btn-block">Save</button>
    </form>
  <?php endif; ?>
</section>
<?php require 'includes/footer.php'; ?>