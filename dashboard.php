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

// "overdue by 3 days" / "due today" / "due in 5 days"
function due_note($d) {
    $d = (int)$d;
    $n = abs($d) . (abs($d) === 1 ? ' day' : ' days');
    if ($d < 0)   return 'overdue by ' . $n;
    if ($d === 0) return 'due today';
    return 'due in ' . $n;
}

// This owner's vaccines that are overdue or due within $days days.
// $onlyNew = true skips records we already emailed in the last 7 days.
function get_due_pets($db, $userId, $days, $onlyNew = false) {
    $sql = "SELECT id, pet_name, pet_type, vaccine_name, next_due, DATEDIFF(next_due, CURDATE()) AS days_left
            FROM pets
            WHERE user_id = ? AND next_due IS NOT NULL AND DATEDIFF(next_due, CURDATE()) <= ?";
    if ($onlyNew) $sql .= " AND (reminder_sent_on IS NULL OR reminder_sent_on <= DATE_SUB(CURDATE(), INTERVAL 7 DAY))";
    $sql .= " ORDER BY next_due ASC";
    $s = $db->prepare($sql);
    $s->execute([$userId, (int)$days]);
    return $s->fetchAll();
}

// Remember that these records were emailed today
function mark_reminded($db, $userId, $rows) {
    $u = $db->prepare("UPDATE pets SET reminder_sent_on = CURDATE() WHERE id = ? AND user_id = ?");
    foreach ($rows as $r) $u->execute([(int)$r['id'], $userId]);
}

// Emails the owner one list of the vaccines that need attention. Returns true if it was sent.
function send_pet_reminder_email($db, $userId, $rows) {
    if (!$rows) return false;

    $q = $db->prepare("SELECT first_name, email FROM users WHERE id = ?");
    $q->execute([$userId]);
    $u = $q->fetch();
    if (!$u) return false;

    $list = '';
    $alt  = '';
    foreach ($rows as $r) {
        $note  = due_note($r['days_left']);
        $list .= '<li><b>' . e($r['pet_name']) . '</b> (' . e($r['pet_type']) . ') - ' . e($r['vaccine_name'])
               . ': ' . e($note) . ' (' . e($r['next_due']) . ')</li>';
        $alt  .= $r['pet_name'] . ' - ' . $r['vaccine_name'] . ': ' . $note . ' (' . $r['next_due'] . ")\n";
    }

    $inner = '<p>Hi ' . e($u['first_name']) . ',</p>'
           . '<p>These vaccines need your attention:</p>'
           . '<ul>' . $list . '</ul>'
           . '<p>Please visit your vet to keep your pets protected.</p>';

    try {
        return (bool)send_mail($u['email'], $u['first_name'], 'PawGuard Reminder: vaccines due',
                               email_layout('Vaccine reminder', $inner),
                               'Hi ' . $u['first_name'] . ",\n\nThese vaccines need your attention:\n" . $alt . "\nPlease visit your vet to keep your pets protected.");
    } catch (\Throwable $t) {
        error_log('Reminder email error: ' . $t->getMessage());
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // "Email me my reminders" button: one email with everything overdue or due in the next 30 days
    if (isset($_POST['send_reminders'])) {
        // wait 1 minute between emails, so the button cannot be spammed
        if (time() - ($_SESSION['reminder_manual'] ?? 0) < 60) redirect('dashboard.php?wait=1');
        $_SESSION['reminder_manual'] = time();

        $rows = get_due_pets($db, $userId, 30);
        if (!$rows) redirect('dashboard.php?noremind=1');

        if (send_pet_reminder_email($db, $userId, $rows)) {
            mark_reminded($db, $userId, $rows);
            log_event('REMINDER_EMAIL_SENT', $_SESSION['username'], $userId, 'manual');
            redirect('dashboard.php?emailed=1');
        }
        redirect('dashboard.php?emailfail=1');
    }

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

// Automatic reminder: when the owner opens the dashboard, email what is overdue or due within 7 days.
// A record is emailed only once a week (reminder_sent_on), and we try at most once every 10 minutes.
$autoMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && time() - ($_SESSION['reminder_try'] ?? 0) > 600) {
    try {
        $rows = get_due_pets($db, $userId, 7, true);
        if ($rows) {
            $_SESSION['reminder_try'] = time();
            if (send_pet_reminder_email($db, $userId, $rows)) {
                mark_reminded($db, $userId, $rows);
                log_event('REMINDER_EMAIL_SENT', $_SESSION['username'], $userId, 'auto');
                $autoMsg = 'We emailed you a reminder: ' . count($rows)
                         . (count($rows) === 1 ? ' vaccine is' : ' vaccines are') . ' overdue or due within 7 days.';
            }
        }
    } catch (\Throwable $t) {
        error_log('Reminder error: ' . $t->getMessage());   // never breaks the dashboard
    }
}

$stmt = $db->prepare("SELECT *, DATEDIFF(next_due, CURDATE()) AS days_left FROM pets WHERE user_id = ? ORDER BY next_due IS NULL, next_due ASC");
$stmt->execute([$userId]);
$pets = $stmt->fetchAll();

// Totals for the summary strip
$counts = ['bad' => 0, 'warn' => 0, 'ok' => 0];
foreach ($pets as $p) {
    if ($p['next_due'] === null) continue;
    if ($p['days_left'] < 0)       $counts['bad']++;
    elseif ($p['days_left'] <= 30) $counts['warn']++;
    else                           $counts['ok']++;
}

$pageTitle = 'My Pets';
require 'includes/header.php';
?>
<h2 class="page-title fade-up">Hello, <?= e($_SESSION['first_name']) ?> 👋</h2>
<?php if (isset($_GET['added'])):   ?><div class="notice">Record saved.</div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="notice">Record deleted.</div><?php endif; ?>
<?php if ($autoMsg): ?><div class="notice">&#128231; <?= e($autoMsg) ?></div><?php endif; ?>
<?php if (isset($_GET['emailed'])):   ?><div class="notice">Reminder email sent. Check your inbox. &#128231;</div><?php endif; ?>
<?php if (isset($_GET['emailfail'])): ?><div class="notice error">We could not send the email. Please try again later.</div><?php endif; ?>
<?php if (isset($_GET['noremind'])):  ?><div class="notice">Nothing is overdue or due within 30 days, so there is nothing to remind you about. &#127881;</div><?php endif; ?>
<?php if (isset($_GET['wait'])):      ?><div class="notice error">Please wait a minute before sending another reminder.</div><?php endif; ?>

<?php if ($pets): ?>
<div class="card fade-up" style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; margin-bottom:16px;">
  <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
    <span class="badge bad"><?= (int)$counts['bad'] ?> Overdue</span>
    <span class="badge warn"><?= (int)$counts['warn'] ?> Due soon</span>
    <span class="badge ok"><?= (int)$counts['ok'] ?> Up to date</span>
  </div>
  <form method="post">
    <?= csrf_field() ?>
    <button type="submit" name="send_reminders" value="1" class="btn">&#128231; Email me my reminders</button>
  </form>
</div>
<?php endif; ?>

<div class="dash-layout">
  <section class="card fade-up">
    <h3>Add a vaccine record</h3>
    <form method="post" novalidate>
      <?= csrf_field() ?>
      <?= field('Pet Name', 'pet_name', $errors, 'text', true, 'Enter pet name') ?>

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

      <?= field('Vaccine Name', 'vaccine_name', $errors, 'text', true, 'Enter vaccine name (example: Anti-rabies)') ?>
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
          <p class="muted">Given: <?= e($p['date_given']) ?><br>Next due: <?= e($p['next_due'] ?? '—') ?><?= $p['next_due'] !== null ? ' (' . e(due_note($p['days_left'])) . ')' : '' ?></p>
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