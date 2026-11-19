<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

// 全アイテムのID・名前・ティア・重みを取得
$stmt = $pdo->query('SELECT id, name, tier, weight FROM items WHERE weight > 0 ORDER BY id ASC');
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$items) {
    http_response_code(500);
    echo json_encode(['error' => '排出対象のアイテムがありません']);
    exit;
}

// 全アイテムのweightの合計を計算
$totalWeight = 0;
foreach ($items as $item) {
    $totalWeight += (int)$item['weight'];
}

// 1 〜 totalWeight の間で乱数を生成し、重みに応じて1件抽選
$rand = mt_rand(1, $totalWeight);
$current = 0;
$selectedItem = null;

foreach ($items as $item) {
    $current += (int)$item['weight'];
    if ($rand <= $current) {
        $selectedItem = $item;
        break;
    }
}

// 当選したアイテムの所持数を+1
if ($selectedItem) {
    $upsert = $pdo->prepare('
        INSERT INTO user_items (item_id, count) VALUES (?, 1)
        ON DUPLICATE KEY UPDATE count = count + 1
    ');
    $upsert->execute([$selectedItem['id']]);
}

echo json_encode(['item' => $selectedItem]);
