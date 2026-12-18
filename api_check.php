<?php
require_once __DIR__ . '/functions.php';
header('Content-Type: application/json');

$type = $_GET['type'] ?? '';
$v    = trim($_GET['v'] ?? '');
$out  = ['taken' => false];

if ($v === '') { echo json_encode($out); exit; }

try {
    if ($type === 'username') {
        $row = db()->fetchOne("SELECT id FROM users WHERE username = ? LIMIT 1", [$v]);
        $out['taken'] = (bool)$row;
    } elseif ($type === 'email') {
        if (!filter_var($v, FILTER_VALIDATE_EMAIL)) {
            $out['taken'] = false;
        } else {
            $row = db()->fetchOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$v]);
            $out['taken'] = (bool)$row;
        }
    }
} catch (Exception $e) {
    $out['taken'] = false;
}

echo json_encode($out);