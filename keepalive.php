<?php
require_once 'includes/functions.php';

header('Content-Type: application/json');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => true]);
    exit;
}

// Not logged in anymore (for example the session already expired)
if (empty($_SESSION['user_id'])) {
    echo json_encode(['expired' => true]);
    exit;
}

// Same CSRF rule as the forms, but answer in JSON instead of die()
if (!isset($_POST['csrf'], $_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
    http_response_code(403);
    echo json_encode(['error' => true]);
    exit;
}

// Same rule as require_login(): too long idle = log out
$idleFor = time() - ($_SESSION['last_active'] ?? time());
if ($idleFor > IDLE_SECONDS) {
    $_SESSION = [];
    session_destroy();
    echo json_encode(['expired' => true]);
    exit;
}

// Still active: restart the idle time
$_SESSION['last_active'] = time();
echo json_encode(['expired' => false, 'remaining' => IDLE_SECONDS]);