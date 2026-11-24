document.addEventListener('DOMContentLoaded', function () {

  // 1. "Show / Hide" password buttons
  document.querySelectorAll('.toggle-pw').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.dataset.target);
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
    });
  });

  // 2. Password strength meter (register page only)
  var pw = document.getElementById('password');
  var meter = document.getElementById('meter-bar');
  var form = document.getElementById('register-form');
  var strength = 'weak';

  function rate(v) {
    if (v.length < 8) return 'weak';
    var points = 1;                                            // long enough
    if (/[a-z]/.test(v) && /[A-Z]/.test(v)) points++;          // small + capital letters
    if (/\d/.test(v)) points++;                                // a number
    if (/[^A-Za-z0-9]/.test(v)) points++;                      // a symbol
    if (points >= 4) return 'strong';
    if (points >= 3) return 'medium';
    return 'weak';
  }

  if (pw && meter) {
    pw.addEventListener('input', function () {
      strength = rate(pw.value);
      meter.className = 'meter-bar ' + (pw.value ? strength : '');
    });
  }
  if (form) {
    form.addEventListener('submit', function (e) {
      if (pw && rate(pw.value) === 'weak') {
        e.preventDefault();
        var hint = document.getElementById('password-hint');
        hint.textContent = 'Your password is too weak. Please make it stronger.';
        hint.className = 'hint badtext';
        pw.focus();
      }
    });
  }

  // 3. Check the username while typing (waits 0.4 seconds after you stop)
  var user = document.getElementById('username');
  var userHint = document.getElementById('username-hint');
  if (user && form && userHint) {
    var timer;
    user.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () {
        if (user.value.trim() === '') { userHint.textContent = ''; return; }
        fetch('check_username.php?u=' + encodeURIComponent(user.value.trim()))
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (d.status === 'free') {
              userHint.textContent = '✓ This username is available.'; userHint.className = 'hint good';
            } else if (d.status === 'taken') {
              userHint.textContent = '✗ This username is already taken.'; userHint.className = 'hint badtext';
            } else {
              userHint.textContent = '5 to 15 letters or numbers, starting with a letter.'; userHint.className = 'hint';
            }
          });
      }, 400);
    });
  }

  // 4. Lockout countdown on the log-in page
  var lockBox = document.getElementById('lock-box');
  if (lockBox) {
    var left = parseInt(lockBox.dataset.seconds, 10);
    var counter = document.getElementById('lock-count');
    var loginBtn = document.getElementById('login-btn');
    var tick = setInterval(function () {
      left--;
      counter.textContent = left;
      if (left <= 0) {
        clearInterval(tick);
        lockBox.classList.add('done');
        lockBox.textContent = 'You can try again now.';
        loginBtn.disabled = false;
      }
    }, 1000);
  }

  // 5. Make the admin bars grow
  setTimeout(function () {
    document.querySelectorAll('.bar').forEach(function (bar) {
      var value = Number(bar.dataset.value);
      var max = Number(bar.dataset.max);
      bar.style.height = (value / max * 100) + '%';
    });
  }, 250);
});