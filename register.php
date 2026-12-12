<?php
require_once 'includes/functions.php';
if (!empty($_SESSION['user_id'])) redirect('dashboard.php');

$errors = [];

// Security questions list (for the dropdowns)
$questions = $db->query("SELECT id, question FROM security_questions ORDER BY id")->fetchAll();

// Checks a name. Returns an error message, or '' if the name is fine.
function check_name($value, $label) {
    if ($value === '')                          return "$label is required.";
    if (preg_match('/\d/', $value))             return "Numbers are not allowed in $label.";
    if (!preg_match('/^[A-Za-z ]+$/', $value))  return "Only letters and spaces are allowed in $label.";
    if (strpos($value, '  ') !== false)         return 'Double spaces are not allowed.';
    if (strlen($value) < 2 || strlen($value) > 30) return "$label must be 2 to 30 characters.";
    if (!preg_match('/^[A-Z][a-z]*( [A-Z][a-z]*)*$/', $value))
        return "Each word in $label must start with a capital letter (example: Juan Carlo).";
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Honeypot: real people never see this hidden box. Bots fill it.
    if (!empty($_POST['website'])) redirect('index.php');

    $first    = trim($_POST['first_name'] ?? '');
    $last     = trim($_POST['last_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email    = strtolower(trim($_POST['email'] ?? ''));
    $phone    = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';
    $sq       = $_POST['sq'] ?? [];
    $sa       = $_POST['sa'] ?? [];
    if (!is_array($sq) || !is_array($sa)) { $sq = []; $sa = []; }

    if ($m = check_name($first, 'First Name')) $errors['first_name'] = $m;
    if ($m = check_name($last, 'Family Name')) $errors['last_name'] = $m;

    if (!preg_match('/^[A-Za-z][A-Za-z0-9]{4,14}$/', $username))
        $errors['username'] = 'Username must be 5 to 15 characters, letters and numbers only, starting with a letter.';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)
        $errors['email'] = 'Please enter a valid email address.';

    if (!preg_match('/^09\d{9}$/', $phone))
        $errors['phone'] = 'Phone number must be 11 digits and start with 09.';

    if ($m = password_error($password)) $errors['password'] = $m;

    if ($password !== $confirm) $errors['confirm'] = 'Passwords do not match.';

    // Security questions: 3 different, valid questions with answers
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

    if (empty($_POST['consent'])) $errors['consent'] = 'You must agree to the Privacy Notice to register.';

    if (!captcha_check()) $errors['captcha'] = 'The CAPTCHA letters are not correct. Please try again.';

    // Is the username or email already used?
    if (!isset($errors['username'])) {
        $s = $db->prepare("SELECT id FROM users WHERE username = ?");
        $s->execute([$username]);
        if ($s->fetch()) $errors['username'] = 'This username is already taken.';
    }
    if (!isset($errors['email'])) {
        $s = $db->prepare("SELECT id FROM users WHERE email = ?");
        $s->execute([$email]);
        if ($s->fetch()) $errors['email'] = 'This email is already registered.';
    }

    // No errors? Save the user.
    if (!$errors) {
        try {
            $db->beginTransaction();

            $stmt = $db->prepare(
                "INSERT INTO users (first_name, last_name, username, email, phone, password_hash, consent_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())"
            );
            $stmt->execute([$first, $last, $username, $email, $phone, password_hash($password, PASSWORD_DEFAULT)]);
            $newId = (int)$db->lastInsertId();

            $ins = $db->prepare("INSERT INTO user_security_answers (user_id, question_id, answer_hash) VALUES (?, ?, ?)");
            foreach ($sq as $i => $qid) {
                $clean = mb_strtolower(trim((string)$sa[$i]));
                $ins->execute([$newId, (int)$qid, password_hash($clean, PASSWORD_DEFAULT)]);
            }

            $db->commit();

            log_event('REGISTERED', $username, $newId);
            create_otp($newId, 'register');
            $_SESSION['pending_user']    = $newId;
            $_SESSION['pending_purpose'] = 'register';
            redirect('verify.php');
        } catch (PDOException $ex) {
            if ($db->inTransaction()) $db->rollBack();
            error_log($ex->getMessage());
            $errors['username'] = 'That username or email is already registered.';
        }
    }
}

$pageTitle = 'Register';
require 'includes/header.php';
?>
<style>
  /* small gap between the question dropdown and its answer box */
  .field select[name^="sq"] { display:block; margin-bottom:10px; }
  /* questions already picked in another dropdown are grayed out */
  .field select[name^="sq"] option:disabled { color:#9ca3af; }
</style>
<section class="card narrow fade-up">
  <h2>Create your account</h2>
  <p class="muted">Fields marked <span class="req">*</span> are required.</p>

  <form method="post" id="register-form" novalidate>
    <?= csrf_field() ?>
    <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>

    <div class="grid-2">
      <?= field('First Name', 'first_name', $errors, 'text', true, 'Enter your first name') ?>
      <?= field('Family Name', 'last_name', $errors, 'text', true, 'Enter your family name') ?>
    </div>
    <?= field('Username', 'username', $errors, 'text', true, 'Enter your username') ?>
    <?= field('Email', 'email', $errors, 'email', true, 'Enter your email address') ?>
    <?= field('Phone Number', 'phone', $errors, 'text', true, 'Enter your phone number (09xxxxxxxxx)') ?>

    <?= field('Password', 'password', $errors, 'password', true, 'Enter your password') ?>
    <div class="meter"><div id="meter-bar" class="meter-bar"></div></div>
    <p class="hint">Use 8+ characters with a capital letter, a small letter, a number and a special character.</p>

    <?= field('Re-enter Password', 'confirm', $errors, 'password', true, 'Re-enter your password') ?>

    <h3 style="margin-top:20px;">Security questions</h3>
    <p class="hint">Pick 3 different questions. You will need them if you forget your password.</p>

    <?php for ($n = 0; $n < 3; $n++):
        $selected = $_POST['sq'][$n] ?? '';
        $answer   = $_POST['sa'][$n] ?? '';
    ?>
      <div class="field">
        <label for="sq<?= $n ?>">Question <?= $n + 1 ?> <span class="req">*</span></label>
        <select name="sq[<?= $n ?>]" id="sq<?= $n ?>" class="<?= isset($errors['sq']) ? 'invalid' : '' ?>">
          <option value="" disabled hidden <?= (string)$selected === '' ? 'selected' : '' ?>>Select a security question</option>
          <?php foreach ($questions as $q): ?>
            <option value="<?= (int)$q['id'] ?>" <?= (string)$selected === (string)$q['id'] ? 'selected' : '' ?>>
              <?= e($q['question']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <input type="text" name="sa[<?= $n ?>]" value="<?= e($answer) ?>" placeholder="Enter your answer"
               autocomplete="off" maxlength="100" class="<?= isset($errors['sq']) ? 'invalid' : '' ?>">
      </div>
    <?php endfor; ?>
    <?= field_error($errors, 'sq') ?>

    <div class="field">
      <label class="check-label">
        <input type="checkbox" name="consent" value="1" <?= !empty($_POST['consent']) ? 'checked' : '' ?>>
        <span>I have read the <a href="privacy.php" target="_blank">Privacy Notice</a> and agree to the collection
        and processing of my personal data in accordance with the Data Privacy Act of 2012 (RA 10173).</span>
      </label>
      <?= field_error($errors, 'consent') ?>
    </div>

    <div class="field"><?= captcha_widget() ?><?= field_error($errors, 'captcha') ?></div>

    <button type="submit" class="btn btn-block">Register</button>
  </form>
</section>
<script>
// Security questions: a question picked in one dropdown is grayed out (disabled) in the other two.
(function () {
  var selects = document.querySelectorAll('select[name^="sq"]');
  if (!selects.length) return;

  function refresh() {
    var chosen = [];
    selects.forEach(function (s) { if (s.value) chosen.push(s.value); });

    selects.forEach(function (s) {
      Array.prototype.forEach.call(s.options, function (o) {
        if (!o.value) return;                       // skip the "Select a security question" line
        // disabled only if another dropdown already uses it (never its own choice)
        o.disabled = (o.value !== s.value) && chosen.indexOf(o.value) !== -1;
      });
    });
  }

  selects.forEach(function (s) { s.addEventListener('change', refresh); });
  refresh();
})();
</script>
<?php require 'includes/footer.php'; ?>