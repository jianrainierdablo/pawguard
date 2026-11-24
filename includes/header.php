<?php
$loggedIn = !empty($_SESSION['user_id']);
$current  = basename($_SERVER['PHP_SELF']);
$cur = function (string $file) use ($current) {
    return $current === $file ? ' aria-current="page"' : '';
};

$bgPets = ['🐶', '🐱', '🐾', '🐕', '🐈', '🐩', '🦴', '🐟', '🐹', '🐰', '🐾', '🐶', '🐱'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(($pageTitle ?? 'Welcome') . ' · ' . SITE_NAME) ?></title>
  <link rel="stylesheet" href="css/style.css">
</head>
<body>

  <!-- Animated pet background (decoration only) -->
  <div class="bg-scene" aria-hidden="true">
    <span class="bg-blob b1"></span>
    <span class="bg-blob b2"></span>
    <span class="bg-blob b3"></span>

    <?php for ($i = 0; $i < 10; $i++): ?>
      <span class="bg-box" style="--x:<?= mt_rand(2, 96) ?>%; --size:<?= mt_rand(26, 70) ?>px; --dur:<?= mt_rand(16, 34) ?>s; --delay:-<?= mt_rand(0, 30) ?>s;"></span>
    <?php endfor; ?>

    <?php for ($i = 0; $i < 18; $i++): ?>
      <span class="bg-pet" style="--x:<?= mt_rand(2, 96) ?>%; --size:<?= mt_rand(28, 58) ?>px; --dur:<?= mt_rand(14, 30) ?>s; --delay:-<?= mt_rand(0, 30) ?>s;"><?= $bgPets[$i % count($bgPets)] ?></span>
    <?php endfor; ?>
  </div>
  <span class="peek dog" aria-hidden="true">🐶</span>
  <span class="peek cat" aria-hidden="true">🐱</span>

  <!-- Scrolling ticker -->
  <div class="brand-bar">
    <div class="ticker" aria-label="<?= e(SITE_NAME) ?> Pet Vaccination Record Vault">
      <?php for ($i = 0; $i < 8; $i++): ?>
        <span aria-hidden="true">🐾 <?= e(SITE_NAME) ?> · Pet Vaccination Record Vault · 🐶 Woof · 🐱 Meow · 💉 Never miss a shot ·</span>
      <?php endfor; ?>
    </div>
  </div>

  <header class="site-header">
    <a class="logo" href="index.php"><?= e(SITE_NAME) ?></a>
    <nav>
      <a href="index.php"<?= $cur('index.php') ?>>Home</a>
      <?php if ($loggedIn): ?>
        <a href="dashboard.php"<?= $cur('dashboard.php') ?>>My Pets</a>
        <a href="change_password.php"<?= $cur('change_password.php') ?>>Password</a>
        <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
          <a href="admin.php"<?= $cur('admin.php') ?>>Monitor</a>
        <?php endif; ?>
        <form method="post" action="logout.php" class="inline-form">
          <?= csrf_field() ?>
          <button type="submit" class="link-button">Log out</button>
        </form>
      <?php else: ?>
        <?php if ($current !== 'register.php'): ?><a href="register.php">Register</a><?php endif; ?>
        <?php if ($current !== 'login.php'): ?><a href="login.php">Log in</a><?php endif; ?>
      <?php endif; ?>
    </nav>
  </header>

  <main class="container">