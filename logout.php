<?php
require_once 'includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');

// Automatic idle log-out (sent by the countdown script in includes/footer.php)
if (isset($_POST['idle'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');

    // Already logged out (for example the server timeout fired first)
    if (empty($_SESSION['user_id'])) {
        echo json_encode(['expired' => true]);
        exit;
    }

    csrf_check();

    // Server decides: only log out if the idle time really passed (2 seconds of rounding room)
    $idleFor = time() - ($_SESSION['last_active'] ?? time());
    if ($idleFor < IDLE_SECONDS - 2) {
        echo json_encode(['expired' => false, 'remaining' => max(1, IDLE_SECONDS - $idleFor)]);
        exit;
    }

    log_event('LOGOUT', $_SESSION['username'] ?? '', $_SESSION['user_id'], 'idle timeout');
    $_SESSION = [];
    session_destroy();
    echo json_encode(['expired' => true]);
    exit;
}

csrf_check();

if (!empty($_SESSION['user_id'])) {
    log_event('LOGOUT', $_SESSION['username'], $_SESSION['user_id']);
}
$_SESSION = [];
session_destroy();
redirect('login.php?out=1');