<?php
require_once 'includes/functions.php';
require_admin();   // normal users get "Access denied"

// Auto-refresh reloads with ?auto=1. Do not fill the log with those reloads.
if (!isset($_GET['auto'])) {
    log_event('ADMIN_VIEWED_DASHBOARD', $_SESSION['username'], $_SESSION['user_id']);
}

// 1. Accounts that are locked right now
$locked = $db->query(
    "SELECT username, failed_attempts, TIMESTAMPDIFF(SECOND, NOW(), locked_until) AS wait
     FROM users WHERE locked_until > NOW() ORDER BY locked_until DESC"
)->fetchAll();

// 2. Today's numbers
$today = $db->query("SELECT event_type, COUNT(*) FROM activity_log WHERE DATE(created_at) = CURDATE() GROUP BY event_type")
            ->fetchAll(PDO::FETCH_KEY_PAIR);
function n($arr, $key) { return (int)($arr[$key] ?? 0); }

$cards = [
    'Successful log-ins' => n($today, 'LOGIN_SUCCESS'),
    'Failed log-ins'     => n($today, 'LOGIN_FAILED'),
    'Lockouts today'     => n($today, 'LOCKOUT_TIER_1') + n($today, 'LOCKOUT_TIER_2') + n($today, 'LOCKOUT_TIER_3'),
    'Alert emails sent'  => n($today, 'LOCKOUT_EMAIL_SENT'),
    'Codes sent'         => n($today, 'OTP_SENT'),
    'Wrong codes'        => n($today, 'OTP_FAILED'),
    'Password changes'   => n($today, 'PASSWORD_RESET') + n($today, 'PASSWORD_CHANGED'),
    'Locked right now'   => count($locked),
];

// 3. Failed log-ins per hour (last 24 hours)
$rows = $db->query(
    "SELECT HOUR(created_at) AS h, COUNT(*) FROM activity_log
     WHERE event_type = 'LOGIN_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY h"
)->fetchAll(PDO::FETCH_KEY_PAIR);
$hours = [];
for ($h = 0; $h < 24; $h++) { $hours[$h] = (int)($rows[$h] ?? 0); }
$max = max(1, max($hours));

// 4. Top 5 IPs with the most failures
$topIps = $db->query(
    "SELECT ip_address, COUNT(*) AS c FROM activity_log
     WHERE event_type = 'LOGIN_FAILED' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     GROUP BY ip_address ORDER BY c DESC LIMIT 5"
)->fetchAll();

// 5. Latest 50 events (with an optional filter)
$types = $db->query("SELECT DISTINCT event_type FROM activity_log ORDER BY event_type")->fetchAll(PDO::FETCH_COLUMN);
$filter = $_GET['type'] ?? '';
if ($filter !== '') {
    $stmt = $db->prepare("SELECT * FROM activity_log WHERE event_type = ? ORDER BY id DESC LIMIT 50");
    $stmt->execute([$filter]);
} else {
    $stmt = $db->query("SELECT * FROM activity_log ORDER BY id DESC LIMIT 50");
}
$events = $stmt->fetchAll();

$pageTitle = 'Security Monitor';
require 'includes/header.php';
?>
<h2 class="page-title fade-up">Security Monitor</h2>
<p class="muted fade-up">Read-only. Nothing on this page can change the log.</p>
<p class="muted fade-up">
  <label><input type="checkbox" id="auto-refresh" checked> Auto-refresh every 30 seconds</label>
</p>

<section class="stat-grid">
  <?php $i = 0; foreach ($cards as $label => $value): ?>
    <div class="stat fade-up" style="animation-delay: <?= $i++ * 0.06 ?>s">
      <span class="stat-num"><?= (int)$value ?></span>
      <span class="stat-label"><?= e($label) ?></span>
    </div>
  <?php endforeach; ?>
</section>

<section class="card fade-up">
  <h3>Accounts locked right now</h3>
  <?php if (!$locked): ?>
    <p class="muted">No locked accounts. 🎉</p>
  <?php else: ?>
    <table>
      <tr><th>Username</th><th>Failed attempts</th><th>Lock level</th><th>Unlocks in</th></tr>
      <?php foreach ($locked as $lk):
          $tier = min(max(intdiv((int)$lk['failed_attempts'], 3), 1), 3);
          $w = max(0, (int)$lk['wait']);
      ?>
        <tr>
          <td><?= e($lk['username']) ?></td>
          <td><?= (int)$lk['failed_attempts'] ?></td>
          <td><span class="badge <?= $tier >= 2 ? 'bad' : 'warn' ?>">Level <?= $tier ?> of 3</span></td>
          <td><strong class="countdown" data-seconds="<?= $w ?>"><?= sprintf('%02d:%02d', intdiv($w, 60), $w % 60) ?></strong></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<section class="card fade-up">
  <h3>Failed log-ins by hour (last 24 hours)</h3>
  <div class="chart">
    <?php foreach ($hours as $h => $c): ?>
      <div class="bar-col">
        <span class="bar-value"><?= $c ?></span>
        <div class="bar-track"><div class="bar" data-value="<?= $c ?>" data-max="<?= $max ?>"></div></div>
        <span class="bar-label"><?= sprintf('%02d', $h) ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="card fade-up">
  <h3>Top IP addresses (failures, 24 hours)</h3>
  <?php if (!$topIps): ?>
    <p class="muted">No failed log-ins. 🎉</p>
  <?php else: ?>
    <table>
      <tr><th>IP address</th><th>Failures</th><th>Status</th></tr>
      <?php foreach ($topIps as $row): ?>
        <tr>
          <td><?= e($row['ip_address']) ?></td>
          <td><?= (int)$row['c'] ?></td>
          <td><span class="badge <?= $row['c'] >= 5 ? 'bad' : 'ok' ?>"><?= $row['c'] >= 5 ? 'Suspicious' : 'Normal' ?></span></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>
</section>

<section class="card fade-up">
  <h3>Recent events</h3>
  <form method="get" class="filter-form">
    <label for="type">Show:</label>
    <select name="type" id="type">
      <option value="">All events</option>
      <?php foreach ($types as $t): ?>
        <option value="<?= e($t) ?>" <?= $filter === $t ? 'selected' : '' ?>><?= e($t) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-small">Filter</button>
  </form>

  <div class="table-wrap">
    <table>
      <tr><th>Time</th><th>Event</th><th>Username typed</th><th>IP</th><th>Details</th></tr>
      <?php foreach ($events as $ev):
          // Red = something went wrong or looks suspicious. Green = normal.
          $bad = (bool)preg_match('/FAIL|DENIED|CSRF|LOCKOUT_TIER|FORGOT_LOCKED/', $ev['event_type']);
      ?>
        <tr>
          <td><?= e($ev['created_at']) ?></td>
          <td><span class="badge <?= $bad ? 'bad' : 'ok' ?>"><?= e($ev['event_type']) ?></span></td>
          <td><?= e($ev['username_typed']) ?></td>
          <td><?= e($ev['ip_address']) ?></td>
          <td><?= e($ev['details']) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  </div>
</section>

<script>
// Live countdown for the locked accounts table
(function () {
  var items = document.querySelectorAll('.countdown');
  if (!items.length) return;
  var ends = [];
  for (var i = 0; i < items.length; i++) {
    ends.push(Date.now() + parseInt(items[i].getAttribute('data-seconds'), 10) * 1000);
  }
  function pad(n) { return n < 10 ? '0' + n : '' + n; }
  setInterval(function () {
    for (var i = 0; i < items.length; i++) {
      var left = Math.max(0, Math.ceil((ends[i] - Date.now()) / 1000));
      items[i].textContent = left > 0 ? pad(Math.floor(left / 60)) + ':' + pad(left % 60) : 'Unlocked';
    }
  }, 500);
})();

// Auto-refresh every 30 seconds (keeps the current filter)
(function () {
  var box = document.getElementById('auto-refresh');
  if (!box) return;
  setInterval(function () {
    if (!box.checked) return;
    var u = new URL(window.location.href);
    u.searchParams.set('auto', '1');
    window.location.href = u.toString();
  }, 30000);
})();
</script>
<?php require 'includes/footer.php'; ?>