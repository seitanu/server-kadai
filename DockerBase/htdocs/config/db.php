<?php
$host = 'mysql'; // docker-compose.ymlのMySQLサービス名に合わせる
$dbname = 'gacha_game';
$user = 'root';  // docker-compose.ymlの設定に合わせる
$pass = 'p@ssword';  // docker-compose.ymlの設定に合わせる

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
        $user,
        $pass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'DB接続エラー: ' . $e->getMessage()]);
    exit;
}
