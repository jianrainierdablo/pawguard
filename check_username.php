<?php
require_once 'includes/functions.php';
header('Content-Type: application/json');

$u = trim($_GET['u'] ?? '');

if (!preg_match('/^[A-Za-z][A-Za-z0-9]{4,14}$/', $u)) {
    echo json_encode(['status' => 'invalid']);
    exit;
}

$stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
$stmt->execute([$u]);
echo json_encode(['status' => $stmt->fetch() ? 'taken' : 'free']);