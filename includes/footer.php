  </main>
  <footer class="site-footer">
    <span class="runner" aria-hidden="true">🐕💨</span>
    <span class="paws" aria-hidden="true"><span>🐾</span><span>🐾</span><span>🐾</span><span>🐾</span></span>
    © <?= date('Y') ?> <?= e(SITE_NAME) ?>. All rights reserved.
  </footer>

  <?php if (!empty($_SESSION['user_id'])): ?>
  <?php
    // Seconds left before the server would log this user out
    $idleLeft = IDLE_SECONDS;
    if (isset($_SESSION['last_active'])) {
        $idleLeft = max(0, IDLE_SECONDS - (time() - $_SESSION['last_active']));
    }
  ?>
  <!-- Automatic idle log-out: only a mouse click or a tap resets the countdown, zero = log out -->
  <script>
  (function () {
    var idleMs    = <?= (int)IDLE_SECONDS ?> * 1000;
    var pingEvery = Math.max(1000, Math.min(15000, Math.floor(idleMs / 3)));
    var deadline  = Date.now() + <?= (int)$idleLeft ?> * 1000;
    var csrf      = <?= json_encode(csrf_token()) ?>;
    var checking  = false;
    var dirty     = false;   // activity happened that the server does not know yet
    var lastPing  = Date.now();

    function goLogin() {
      window.location.href = 'login.php?timeout=1';
    }

    function post(url, extra) {
      var data = new FormData();
      data.append('csrf', csrf);
      if (extra) data.append(extra, '1');
      return fetch(url, { method: 'POST', body: data, credentials: 'same-origin' })
        .then(function (r) { return r.json(); });
    }

    // User clicked: restart the countdown
    function activity() {
      if (checking || Date.now() >= deadline) return;
      deadline = Date.now() + idleMs;
      dirty = true;
    }

    // Tell the server the user is still active
    function ping() {
      dirty = false;
      lastPing = Date.now();
      post('keepalive.php')
        .then(function (res) {
          if (res.expired) {
            goLogin();
          } else if (res.remaining) {
            deadline = Date.now() + res.remaining * 1000;
          }
        })
        .catch(function () { /* network problem: try again on the next activity */ });
    }

    // Countdown reached zero: the server decides if it is really expired
    function check() {
      if (checking || Date.now() < deadline) return;
      checking = true;

      post('logout.php', 'idle')
        .then(function (res) {
          if (res.expired) {
            goLogin();
          } else {
            // Still active (maybe in another tab): restart from the server's time
            deadline = Date.now() + res.remaining * 1000;
            checking = false;
          }
        })
        .catch(goLogin);
    }

    // Only clicks (and taps on a phone) count as activity. Moving the mouse does NOT.
    ['mousedown', 'click', 'touchstart'].forEach(function (ev) {
      document.addEventListener(ev, activity, { passive: true, capture: true });
    });

    setInterval(function () {
      if (dirty && !checking && Date.now() - lastPing >= pingEvery) ping();
      check();
    }, 1000);

    document.addEventListener('visibilitychange', check);
  })();
  </script>
  <?php endif; ?>

  <script src="js/app.js"></script>
  <script src="js/pets.js"></script>
</body>
</html>
