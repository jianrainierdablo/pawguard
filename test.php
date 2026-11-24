<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "1. Nagsugod<br>";

echo "Mga file sa includes: ";
print_r(scandir(__DIR__ . '/includes'));
echo "<br>";

require_once 'includes/config.php';
echo "2. config.php OK<br>";

require_once 'includes/db.php';
echo "3. db.php OK<br>";

require_once 'includes/functions.php';
echo "4. functions.php OK<br>";