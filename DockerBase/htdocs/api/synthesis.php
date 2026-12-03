<?php
header('Content-Type: application/json; charset=UTF-8');
require_once '../config/db.php';
require_once '../config/clear_check.php';

// POST以外は受け付けない
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POSTで送信してください']);
    exit;
}

// JSONデータを受け取る
$data = json_decode(file_get_contents('php://input'), true);
$itemIds = $data['item_ids'] ?? null;

// 素材が3つ選択されているか確認
if (!is_array($itemIds) || count($itemIds) !== 3) {
    http_response_code(400);
    echo json_encode(['error' => '素材を3つ選択してください']);
    exit;
}

// IDが正しい整数か確認
foreach ($itemIds as $id) {
    if (!is_int($id) || $id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => '不正なアイテムIDです']);
        exit;
    }
}

try {
    // PDOのエラーを例外として扱う
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 合成処理開始
    $pdo->beginTransaction();

    // 【追加】現在のプレイ情報を確認・ロック
    $progress = $pdo->query('
        SELECT id FROM game_progress
        WHERE id = 1
        FOR UPDATE
    ')->fetch(PDO::FETCH_ASSOC);

    if (!$progress) {
        throw new Exception('プレイ情報がありません');
    }

    // 選択されたアイテムと所持数を取得・ロック
    $uniqueIds = array_values(array_unique($itemIds));
    $placeholders = implode(',', array_fill(0, count($uniqueIds), '?'));

    $stmt = $pdo->prepare("
        SELECT
            i.id,
            i.name,
            i.tier,
            COALESCE(u.count, 0) AS count
        FROM items i
        LEFT JOIN user_items u ON i.id = u.item_id
        WHERE i.id IN ($placeholders)
        ORDER BY i.id
        FOR UPDATE
    ");

    $stmt->execute($uniqueIds);
    $ownedItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 選択したアイテムが存在するか確認
    if (count($ownedItems) !== count($uniqueIds)) {
        throw new Exception('存在しないアイテムが選択されています');
    }

    // アイテム情報をIDで管理
    $itemMap = [];

    foreach ($ownedItems as $item) {
        $itemMap[$item['id']] = $item;
    }

    // 素材のTierを確認
    $selectedTier = (int)$itemMap[$itemIds[0]]['tier'];

    if ($selectedTier <= 1) {
        throw new Exception('Tier 1は合成できません');
    }

    foreach ($itemIds as $id) {
        if ((int)$itemMap[$id]['tier'] !== $selectedTier) {
            throw new Exception('同じTierのアイテムを選択してください');
        }
    }

    // 同じアイテムを複数選んだ場合も考慮して所持数を確認
    $requiredCounts = array_count_values($itemIds);

    foreach ($requiredCounts as $id => $required) {
        if ((int)$itemMap[$id]['count'] < $required) {
            throw new Exception('素材の所持数が足りません');
        }
    }

    // 次のTierのアイテムを取得
    $nextTier = $selectedTier - 1;

    $stmt = $pdo->prepare(
        'SELECT id, name, tier FROM items WHERE tier = ? ORDER BY id'
    );

    $stmt->execute([$nextTier]);

    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$results) {
        throw new Exception('合成先のアイテムがありません');
    }

    // 合成結果を均等な確率で抽選
    $selectedResult = $results[random_int(0, count($results) - 1)];

    // 素材を消費
    $update = $pdo->prepare(
        'UPDATE user_items SET count = count - ? WHERE item_id = ? AND count >= ?'
    );

    foreach ($requiredCounts as $id => $required) {
        $update->execute([$required, $id, $required]);

        if ($update->rowCount() !== 1) {
            throw new Exception('素材の消費に失敗しました');
        }
    }

    // 所持数が0になった素材を削除
    $pdo->exec('DELETE FROM user_items WHERE count <= 0');

    // 合成結果を所持アイテムに追加
    $insert = $pdo->prepare("
        INSERT INTO user_items (item_id, count)
        VALUES (?, 1)
        ON DUPLICATE KEY UPDATE count = count + 1
    ");

    $insert->execute([$selectedResult['id']]);

    // 【追加】合成回数を+1
    $updateProgress = $pdo->prepare('
        UPDATE game_progress
        SET synthesis_count = synthesis_count + 1
        WHERE id = 1
    ');

    $updateProgress->execute();

    // クリア判定
    $isNewClear = checkClear($pdo);

    // すべて成功したら確定
    $pdo->commit();

        echo json_encode([
        'status' => 'ok',
        'item' => $selectedResult,
        'message' => '合成成功！',
        'is_new_clear' => $isNewClear
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {

    // エラーが起きたら変更を取り消す
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(400);

    echo json_encode([
        'error' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}
