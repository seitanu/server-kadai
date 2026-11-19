<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

// 所持アイテムのデータをすべて削除（リセット）
$pdo->exec('TRUNCATE TABLE user_items');

echo json_encode(['status' => 'ok']);