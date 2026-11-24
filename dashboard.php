<?php
require_once 'includes/functions.php';
require_login();

$userId = (int)$_SESSION['user_id'];
$errors = [];

// Checks a date like 2026-05-20
function valid_date($text) {
    $d = DateTime::createFromFormat('Y-m-d', $text);
    return $d && $d->format('Y-m-d') === $text;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (isset($_POST['delete_id'])) {
        // "AND user_id = ?" makes sure you can only delete YOUR OWN records
        $db->prepare("DELETE FROM pets WHERE id = ? AND user_id = ?")->execute([(int)$_POST['delete_id'], $userId]);
        log_event('PET_DELETED', $_SESSION['username'], $userId);
        redirect('dashboard.php?deleted=1');
    }

    $petName = trim($_POST['pet_name'] ?? '');
    $petType = $_POST['pet_type'] ?? '';
    $vaccine = trim($_POST['vaccine_name'] ?? '');
    $given   = $_POST['date_given'] ?? '';
    $due     = $_POST['next_due'] ?? '';

    if (!preg_match('/^[A-Za-z ]{2,30}$/', $petName))
        $errors['pet_name'] = 'Pet name must be 2 to 30 letters or spaces.';

    // The server checks the dropdown, because anyone can fake a dropdown value
    if (!in_array($petType, PET_TYPES, true))
        $errors['pet_type'] = 'Please choose a valid pet type.';

    if (!preg_match('/^[A-Za-z0-9 \-]{2,50}$/', $vaccine))
        $errors['vaccine_name'] = 'Vaccine name must be 2 to 50 letters, numbers, spaces or dashes.';

    if (!valid_date($given))             $errors['date_given'] = 'Please choose the date the vaccine was given.';
    elseif ($given > date('Y-m-d'))      $errors['date_given'] = 'The date cannot be in the future.';

    if ($due !== '') {
        if (!valid_date($due))                          $errors['next_due'] = 'Please choose a valid due date.';
        elseif (!isset($errors['date_given']) && $due < $given) $errors['next_due'] = 'Next due date cannot be before the date given.';
    }

    if (!$errors) {
        $db->prepare("INSERT INTO pets (user_id, pet_name, pet_type, vaccine_name, date_given, next_due) VALUES (?, ?, ?, ?, ?, ?)")
           ->execute([$userId, $petName, $petType, $vaccine, $given, $due === '' ? null : $due]);
        log_event('PET_ADDED', $_SESSION['username'], $userId);
        redirect('dashboard.php?added=1');
    }
}

$stmt = $db->prepare("SELECT *, DATEDIFF(next_due, CURDATE()) AS days_left FROM pets WHERE user_id = ? ORDER BY next_due IS NULL, next_due ASC");
$stmt->execute([$userId]);
$pets = $stmt->fetchAll();

$pageTitle = 'My Pets';
require 'includes/header.php';
?>
<h2 class="page-title fade-up">Hello, <?= e($_SESSION['first_name']) ?> 👋</h2>
<?php if (isset($_GET['added'])):   ?><div class="notice">Record saved.</div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="notice">Record deleted.</div><?php endif; ?>

<div class="dash-layout">
  <section class="card fade-up">
    <h3>Add a vaccine record</h3>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <?= field('Pet Name', 'pet_name', $errors) ?>

      <div class="field">
        <label for="pet_type">Pet Type <span class="req">*</span></label>
        <select id="pet_type" name="pet_type" class="<?= isset($errors['pet_type']) ? 'invalid' : '' ?>">
          <option value="">Choose...</option>
          <?php foreach (PET_TYPES as $t): ?>
            <option value="<?= e($t) ?>" <?= ($_POST['pet_type'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
          <?php endforeach; ?>
        </select>
        <?= field_error($errors, 'pet_type') ?>
      </div>

      <?= field('Vaccine Name', 'vaccine_name', $errors) ?>
      <?= field('Date Given', 'date_given', $errors, 'date') ?>
      <?= field('Next Due Date', 'next_due', $errors, 'date', false) ?>
      <button type="submit" class="btn btn-block">Save record</button>
    </form>
  </section>

  <section>
    <h3 class="section-title">Your pets' records</h3>
    <?php if (!$pets): ?>
      <div class="card empty fade-up">No records yet. Add your first one on the left. 🐾</div>
    <?php endif; ?>

    <div class="pet-grid">
      <?php foreach ($pets as $i => $p):
          if ($p['next_due'] === null)       { $label = 'No due date'; $cls = 'neutral'; }
          elseif ($p['days_left'] < 0)       { $label = 'Overdue';     $cls = 'bad'; }
          elseif ($p['days_left'] <= 30)     { $label = 'Due soon';    $cls = 'warn'; }
          else                               { $label = 'Up to date';  $cls = 'ok'; }
      ?>
        <article class="card pet-card fade-up" style="animation-delay: <?= $i * 0.07 ?>s">
          <div class="pet-top">
            <h4><?= e($p['pet_name']) ?> <small><?= e($p['pet_type']) ?></small></h4>
            <span class="badge <?= $cls ?>"><?= $label ?></span>
          </div>
          <p><strong><?= e($p['vaccine_name']) ?></strong></p>
          <p class="muted">Given: <?= e($p['date_given']) ?><br>Next due: <?= e($p['next_due'] ?? '—') ?></p>
          <form method="post" class="del-form">
            <?= csrf_field() ?>
            <input type="hidden" name="delete_id" value="<?= (int)$p['id'] ?>">
            <button type="submit" class="link-button danger">Delete</button>
          </form>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
</div>
<?php require 'includes/footer.php'; ?>