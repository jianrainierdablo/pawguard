(function () {
  'use strict';

  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  var PETS = [
    ['🐶', 'Woof!'], ['🐱', 'Meow!'], ['🐕', 'Bark bark!'], ['🐈', 'Purr~'],
    ['🐩', 'Yip yip!'], ['🐰', '*thump*'], ['🐹', 'Squeak!'], ['🐾', 'Pawsome!']
  ];
  function pick(list) { return list[Math.floor(Math.random() * list.length)]; }

  /* ---------- 1. Mascot eyes follow the mouse ---------- */
  var mascots = document.querySelectorAll('.mascot');
  function look(x, y) {
    mascots.forEach(function (m) {
      m.querySelectorAll('.m-eye').forEach(function (eye) {
        var r = eye.getBoundingClientRect();
        var dx = x - (r.left + r.width / 2);
        var dy = y - (r.top + r.height / 2);
        var d = Math.hypot(dx, dy) || 1;
        var k = Math.min(7, d / 12);
        var p = eye.firstElementChild;
        p.style.setProperty('--px', (dx / d * k) + 'px');
        p.style.setProperty('--py', (dy / d * k) + 'px');
      });
    });
  }

  /* ---------- 2. Mascot covers its eyes on password fields ---------- */
  document.addEventListener('focusin', function (e) {
    if (e.target.type === 'password') mascots.forEach(function (m) { m.classList.add('shy'); });
  });
  document.addEventListener('focusout', function (e) {
    if (e.target.type === 'password') mascots.forEach(function (m) { m.classList.remove('shy'); });
  });

  /* ---------- 3. Mascot gets sad when there is an error ---------- */
  if (document.querySelector('.notice.error')) {
    mascots.forEach(function (m) { m.classList.add('sad'); });
  }

  if (reduce) return;

  /* ---------- 4. Random pet pops up when you hover links/buttons ---------- */
  var HOVER = '.site-header nav a, .site-header .logo, .site-header .link-button, .btn, .hero-actions a';
  var lastPop = new WeakMap();

  function popPet(el) {
    var now = Date.now();
    if (now - (lastPop.get(el) || 0) < 1200) return;
    lastPop.set(el, now);

    var rect = el.getBoundingClientRect();
    var pet = pick(PETS);
    var span = document.createElement('span');
    span.className = 'pop-pet';
    span.style.left = (rect.left + rect.width / 2) + 'px';
    span.style.top = Math.max(rect.top, 70) + 'px';
    span.textContent = pet[0];
    var bubble = document.createElement('b');
    bubble.textContent = pet[1];
    span.appendChild(bubble);
    document.body.appendChild(span);
    span.addEventListener('animationend', function () { span.remove(); });
  }

  document.addEventListener('mouseover', function (e) {
    var t = e.target.closest(HOVER);
    if (!t || t.disabled || t.contains(e.relatedTarget)) return;
    popPet(t);
  });

  /* ---------- 5. Little burst when you click a link ---------- */
  var BURST = ['🐾', '🦴', '🐶', '🐱', '❤️', '🐟'];
  function burst(x, y) {
    for (var i = 0; i < 8; i++) {
      var s = document.createElement('span');
      var ang = (Math.PI * 2 * i) / 8 + Math.random() * 0.5;
      var dist = 50 + Math.random() * 50;
      s.className = 'burst';
      s.textContent = pick(BURST);
      s.style.left = x + 'px';
      s.style.top = y + 'px';
      s.style.setProperty('--dx', Math.cos(ang) * dist + 'px');
      s.style.setProperty('--dy', Math.sin(ang) * dist + 'px');
      document.body.appendChild(s);
      s.addEventListener('animationend', function () { this.remove(); });
    }
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (a.target || a.hasAttribute('download') || a.getAttribute('href').charAt(0) === '#') return;
    e.preventDefault();
    burst(e.clientX, e.clientY);
    setTimeout(function () { window.location.href = a.href; }, 300);
  });

  /* ---------- 6. Paw-print trail behind the mouse ---------- */
  var lx = -999, ly = -999, flip = 1;
  document.addEventListener('mousemove', function (e) {
    look(e.clientX, e.clientY);
    var dx = e.clientX - lx, dy = e.clientY - ly;
    if (Math.hypot(dx, dy) < 90) return;
    var rot = Math.atan2(dy, dx) * 180 / Math.PI + 90;
    flip = -flip;
    var p = document.createElement('span');
    p.className = 'trail-paw';
    p.textContent = '🐾';
    p.style.left = (e.clientX + flip * 7) + 'px';
    p.style.top = e.clientY + 'px';
    p.style.setProperty('--rot', rot + 'deg');
    document.body.appendChild(p);
    p.addEventListener('animationend', function () { p.remove(); });
    lx = e.clientX; ly = e.clientY;
  });
})();