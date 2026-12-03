<?php

function checkClear(PDO $pdo): bool
{
    // 現在のプレイ情報を取得・ロック
    $stmt = $pdo->query('
        SELECT
            gacha_count,
            synthesis_count,
            is_cleared,
            started_at
        FROM game_progress
        WHERE id = 1
        FOR UPDATE
    ');

    $progress = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$progress) {
        throw new Exception('プレイ情報がありません');
    }

    // すでにクリア済みなら処理しない
    if ((int)$progress['is_cleared'] === 1) {
        return false;
    }

    // 所持しているTier1の種類数を取得
    $stmt = $pdo->query('
        SELECT COUNT(DISTINCT i.id)
        FROM items i
        INNER JOIN user_items u
            ON i.id = u.item_id
        WHERE i.tier = 1
          AND u.count > 0
    ');

    $ownedTier1Count = (int)$stmt->fetchColumn();

    // 3種類集まっていなければ未クリア
    if ($ownedTier1Count < 3) {
        return false;
    }

    // クリア状態に変更
    $pdo->exec('
        UPDATE game_progress
        SET is_cleared = 1
        WHERE id = 1
    ');

    // クリア記録を保存
    $stmt = $pdo->prepare('
        INSERT INTO clear_records (
            gacha_count,
            synthesis_count,
            started_at
        )
        VALUES (?, ?, ?)
    ');

    $stmt->execute([
        $progress['gacha_count'],
        $progress['synthesis_count'],
        $progress['started_at']
    ]);

    // 今回の操作でクリアしたことを返す
    return true;
}
