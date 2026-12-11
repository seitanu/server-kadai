<?php
header('Content-Type: application/json; charset=UTF-8');

require_once '../config/db.php';
require_once '../config/clear_check.php';

// 1回のリクエストで実行できる最大合成回数
$maxOperations = 1000;

// POST以外は受け付けない
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    echo json_encode([
        'error' => 'POSTで送信してください'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// JSONデータを受け取る
$data = json_decode(
    file_get_contents('php://input'),
    true
);

$mode = $data['mode'] ?? null;
$tier = $data['tier'] ?? null;
$count = $data['count'] ?? null;

// 合成モードを確認
if (!in_array($mode, ['count', 'max', 'auto'], true)) {

    http_response_code(400);

    echo json_encode([
        'error' => '不正な合成モードです'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// 回数指定・最大合成の場合はTierを確認
if ($mode !== 'auto') {

    if (!is_int($tier) || $tier < 2 || $tier > 5) {

        http_response_code(400);

        echo json_encode([
            'error' => 'Tier 2～5を指定してください'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}

// 回数指定合成の場合は回数を確認
if ($mode === 'count') {

    if (
        !is_int($count) ||
        $count < 1 ||
        $count > $maxOperations
    ) {

        http_response_code(400);

        echo json_encode([
            'error' => '合成回数が不正です'
        ], JSON_UNESCAPED_UNICODE);

        exit;
    }
}

try {

    // PDOのエラーを例外として扱う
    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    // トランザクション開始
    $pdo->beginTransaction();

    // 現在のプレイ情報を確認・ロック
    $progress = $pdo->query('
        SELECT id FROM game_progress
        WHERE id = 1
        FOR UPDATE
    ')->fetch(PDO::FETCH_ASSOC);

    if (!$progress) {

        throw new RuntimeException(
            'プレイ情報がありません'
        );
    }

    // 全アイテムと現在の所持数を取得
    $stmt = $pdo->query('
        SELECT
            i.id,
            i.name,
            i.tier,
            COALESCE(u.count, 0) AS count
        FROM items i
        LEFT JOIN user_items u
            ON i.id = u.item_id
        ORDER BY i.id ASC
        FOR UPDATE
    ');

    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // アイテム情報をIDで管理
    $itemMap = [];

    // アイテムIDをTierごとに管理
    $tierItems = [
        1 => [],
        2 => [],
        3 => [],
        4 => [],
        5 => []
    ];

    foreach ($items as $item) {

        $id = (int)$item['id'];
        $itemTier = (int)$item['tier'];

        $itemMap[$id] = [
            'id' => $id,
            'name' => $item['name'],
            'tier' => $itemTier,
            'count' => (int)$item['count']
        ];

        if (isset($tierItems[$itemTier])) {

            $tierItems[$itemTier][] = $id;

        }
    }

    // 素材消費用SQL
    $consume = $pdo->prepare('
        UPDATE user_items
        SET count = count - ?
        WHERE item_id = ?
        AND count >= ?
    ');

    // アイテム付与用SQL
    $insert = $pdo->prepare('
        INSERT INTO user_items (item_id, count)
        VALUES (?, 1)
        ON DUPLICATE KEY UPDATE count = count + 1
    ');

    // 合成回数加算用SQL
    $updateProgress = $pdo->prepare('
        UPDATE game_progress
        SET synthesis_count = synthesis_count + 1
        WHERE id = 1
    ');

    // 合成結果を保存する配列
    $steps = [];

    // 生成されたアイテムの集計
    $generated = [];

    // 消費されたアイテムの集計
    $consumed = [];

    // 今回の処理でクリアしたか
    $isNewClear = false;

    // 実際に合成した回数
    $totalSynthesis = 0;

    // 合成対象のTierを決定
    $targetTiers = $mode === 'auto'
        ? [5, 4, 3, 2]
        : [$tier];

    // 対象Tierごとに合成する
    foreach ($targetTiers as $currentTier) {

        $sourceIds = $tierItems[$currentTier];

        $resultIds = $tierItems[$currentTier - 1];

        // 対象Tierの合計所持数
        $totalOwned = 0;

        foreach ($sourceIds as $id) {

            $totalOwned += $itemMap[$id]['count'];

        }

        // 最大合成可能回数
        $possibleCount = intdiv($totalOwned, 3);

        // 実行する合成回数を決定
        if ($mode === 'count') {

            if ($count > $possibleCount) {

                throw new DomainException(
                    '指定回数分の素材が足りません'
                );
            }

            $executeCount = $count;

        } else {

            $executeCount = $possibleCount;

        }

        // 合成できないTierは飛ばす
        if ($executeCount === 0) {

            continue;

        }

        // 合成先が存在するか確認
        if (empty($resultIds)) {

            throw new RuntimeException(
                '合成先のアイテムがありません'
            );
        }

        // 過剰な合成処理を防止
        if (
            $totalSynthesis + $executeCount
            > $maxOperations
        ) {

            throw new DomainException(
                '一度に合成できる上限は1000回です'
            );
        }

        // 指定された回数だけ合成
        for ($i = 0; $i < $executeCount; $i++) {

            // 今回消費する素材
            $materials = [];

            // 素材ごとの必要個数
            $requiredCounts = [];

            // 素材を3個自動選択
            for ($j = 0; $j < 3; $j++) {

                $selectedId = null;
                $largestCount = 0;

                // 最も所持数が多い素材を探す
                foreach ($sourceIds as $id) {

                    if (
                        $itemMap[$id]['count']
                        > $largestCount
                    ) {

                        $selectedId = $id;

                        $largestCount =
                            $itemMap[$id]['count'];

                    }
                }

                if ($selectedId === null) {

                    throw new RuntimeException(
                        '素材の自動選択に失敗しました'
                    );
                }

                // 演出用に素材情報を保存
                $materials[] = [
                    'id' => $selectedId,
                    'name' => $itemMap[$selectedId]['name'],
                    'tier' => $currentTier
                ];

                // メモリ上の所持数を減らす
                $itemMap[$selectedId]['count']--;

                // 必要個数を集計
                $requiredCounts[$selectedId] =
                    ($requiredCounts[$selectedId] ?? 0) + 1;

                // 全体の消費数を集計
                $consumed[$selectedId] =
                    ($consumed[$selectedId] ?? 0) + 1;

            }

            // データベース上の素材を消費
            foreach ($requiredCounts as $id => $required) {

                $consume->execute([
                    $required,
                    $id,
                    $required
                ]);

                if ($consume->rowCount() !== 1) {

                    throw new RuntimeException(
                        '素材の消費に失敗しました'
                    );
                }
            }

            // 上位Tierから均等な確率で抽選
            $resultId = $resultIds[
                random_int(0, count($resultIds) - 1)
            ];

            // 生成アイテムの情報
            $resultItem = [
                'id' => $resultId,
                'name' => $itemMap[$resultId]['name'],
                'tier' => $currentTier - 1
            ];

            // データベースに生成アイテムを追加
            $insert->execute([$resultId]);

            // メモリ上の所持数も更新
            $itemMap[$resultId]['count']++;

            // 生成アイテムの個数を集計
            $generated[$resultId] =
                ($generated[$resultId] ?? 0) + 1;

            // 合成回数を+1
            $updateProgress->execute();

            $totalSynthesis++;

            // クリア判定
            $stepClear = checkClear($pdo);

            if ($stepClear) {

                $isNewClear = true;

            }

            // 合成1回分の演出データを保存
            $steps[] = [
                'step' => $totalSynthesis,
                'source_tier' => $currentTier,
                'materials' => $materials,
                'result' => $resultItem,
                'is_new_clear' => $stepClear
            ];

        }
    }

    // 一度も合成できなかった場合
    if ($totalSynthesis === 0) {

        throw new DomainException(
            '合成できる素材がありません'
        );
    }

    // 所持数が0になった素材を削除
    $pdo->exec('
        DELETE FROM user_items
        WHERE count <= 0
    ');

    // 生成アイテムの集計結果
    $generatedItems = [];

    foreach ($generated as $id => $amount) {

        $generatedItems[] = [
            'id' => $id,
            'name' => $itemMap[$id]['name'],
            'tier' => $itemMap[$id]['tier'],
            'count' => $amount
        ];
    }

    // 消費素材の集計結果
    $consumedItems = [];

    foreach ($consumed as $id => $amount) {

        $consumedItems[] = [
            'id' => $id,
            'name' => $itemMap[$id]['name'],
            'tier' => $itemMap[$id]['tier'],
            'count' => $amount
        ];
    }

    // 合成後の所持アイテム情報
    $finalItems = array_values($itemMap);

    // すべて成功したら確定
    $pdo->commit();

    // 合成結果を返す
    echo json_encode([
        'status' => 'ok',
        'mode' => $mode,
        'synthesis_count' => $totalSynthesis,
        'steps' => $steps,
        'generated_items' => $generatedItems,
        'consumed_items' => $consumedItems,
        'final_items' => $finalItems,
        'is_new_clear' => $isNewClear,
        'message' => '一括合成成功！'
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    // エラー発生時はすべて取り消す
    if ($pdo->inTransaction()) {

        $pdo->rollBack();

    }

    // 素材不足などのエラー
    if ($e instanceof DomainException) {

        http_response_code(400);

        $message = $e->getMessage();

    } else {

        // 内部エラーはサーバーログに記録
        error_log($e->getMessage());

        http_response_code(500);

        $message = '一括合成処理に失敗しました';

    }

    echo json_encode([
        'error' => $message
    ], JSON_UNESCAPED_UNICODE);
}