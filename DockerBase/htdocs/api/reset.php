<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/db.php';

try {
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // トランザクション開始
    $pdo->beginTransaction();

    // プレイ情報をロック
    $progress = $pdo->query('
        SELECT id FROM game_progress
        WHERE id = 1
        FOR UPDATE
    ')->fetch(PDO::FETCH_ASSOC);

    if (!$progress) {
        throw new Exception('プレイ情報がありません');
    }

    // 所持アイテムをすべて削除
    $pdo->exec('DELETE FROM user_items');

    // プレイ情報を初期化
    $pdo->exec('
        UPDATE game_progress
        SET
            gacha_count = 0,
            synthesis_count = 0,
            is_cleared = 0,
            started_at = NOW()
        WHERE id = 1
    ');

    // すべての変更を確定
    $pdo->commit();

    echo json_encode([
        'status' => 'ok',
        'message' => 'リセット完了！'
    ], JSON_UNESCAPED_UNICODE);

} catch (Throwable $e) {

    // エラー発生時は変更を取り消す
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());

    http_response_code(500);

    echo json_encode([
        'error' => 'リセットに失敗しました'
    ], JSON_UNESCAPED_UNICODE);
}
