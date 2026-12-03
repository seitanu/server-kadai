<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';
require_once '../config/clear_check.php';

// ガチャ回数を取得（指定がなければ1回）
$drawCount = $_GET['count'] ?? '1';

// 1連と10連以外は受け付けない
if (!in_array($drawCount, ['1', '10'], true)) {
    http_response_code(400);

    echo json_encode([
        'error' => 'ガチャ回数は1回または10回を指定してください'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

$drawCount = (int)$drawCount;

try {

    // PDOのエラーを例外として扱う
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // トランザクション開始
    $pdo->beginTransaction();

    // 現在のプレイ情報を確認・ロック
    $progress = $pdo->query('
        SELECT id FROM game_progress
        WHERE id = 1
        FOR UPDATE
    ')->fetch(PDO::FETCH_ASSOC);

    if (!$progress) {
        throw new RuntimeException('プレイ情報がありません');
    }

    // 全アイテムのID・名前・ティア・重みを取得
    $stmt = $pdo->query('
        SELECT id, name, tier, weight
        FROM items
        WHERE weight > 0
        ORDER BY id ASC
    ');

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!$items) {
        throw new RuntimeException('排出対象のアイテムがありません');
    }

    // 全アイテムのweightの合計を計算
    $totalWeight = 0;

    foreach ($items as $item) {
        $totalWeight += (int)$item['weight'];
    }

    // アイテム付与用SQLを準備
    $upsert = $pdo->prepare('
        INSERT INTO user_items (item_id, count)
        VALUES (?, 1)
        ON DUPLICATE KEY UPDATE count = count + 1
    ');

    // ガチャ回数加算用SQLを準備
    $updateProgress = $pdo->prepare('
        UPDATE game_progress
        SET gacha_count = gacha_count + 1
        WHERE id = 1
    ');

    // 抽選結果を保存する配列
    $results = [];

    // 今回のガチャでクリアしたか
    $isNewClear = false;

    // 指定された回数だけガチャを実行
    for ($i = 0; $i < $drawCount; $i++) {

        // 重みに応じて1件抽選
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

        // 抽選結果を確認
        if (!$selectedItem) {
            throw new RuntimeException('ガチャの抽選に失敗しました');
        }

        // 当選したアイテムの所持数を+1
        $upsert->execute([$selectedItem['id']]);

        // ガチャ回数を+1
        $updateProgress->execute();

        // 抽選結果を配列に追加
        $results[] = $selectedItem;

        // クリア判定
        if (checkClear($pdo)) {
            $isNewClear = true;
        }
    }

    // すべての変更を確定
    $pdo->commit();

    // ガチャ結果を返す
    echo json_encode([
        'status' => 'ok',
        'item' => $results[0],
        'items' => $results,
        'draw_count' => $drawCount,
        'is_new_clear' => $isNewClear
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    // エラーが発生した場合は変更を取り消す
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // 詳細なエラーはサーバーのログに記録
    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        'error' => 'ガチャ処理に失敗しました'
    ], JSON_UNESCAPED_UNICODE);
}
