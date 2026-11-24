<?php
require_once 'includes/functions.php';
$pageTitle = 'Home';
require 'includes/header.php';
?>
<section class="hero fade-up">
  <h1>Keep every vaccine record safe.</h1>
  <p>Save your pets' shots in one private place and never miss a due date again.</p>
  <div class="hero-actions">
    <?php if (!empty($_SESSION['user_id'])): ?>
      <a class="btn btn-gold" href="dashboard.php">Open My Pets</a>
    <?php else: ?>
      <a class="btn btn-gold" href="register.php">Create an account</a>
      <a class="btn btn-ghost" href="login.php">Log in</a>
    <?php endif; ?>
  </div>
</section>

<section class="grid-3">
  <div class="card fade-up d1" style="max-width:620px; margin:0 auto; text-align:center;">
    <div class="icon" style="width:auto; padding:0 18px; letter-spacing:6px;" aria-hidden="true">🐶🐱🐰🐹</div>
    <p style="font-size:1.05rem;">
      PawGuard is a cozy little vault for your furry friends' shots.
      Every vaccine and due date stays in one safe spot, so tails keep wagging and whiskers stay healthy! 🐾
    </p>
  </div>
</section>
<?php require 'includes/footer.php'; ?>