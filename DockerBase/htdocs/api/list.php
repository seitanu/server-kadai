<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

$stmt = $pdo->query('
    SELECT i.id, i.name, i.tier, i.weight, COALESCE(u.count, 0) AS count
    FROM items i
    LEFT JOIN user_items u ON i.id = u.item_id
    ORDER BY i.tier ASC, i.id ASC
');
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode(['items' => $items]);
