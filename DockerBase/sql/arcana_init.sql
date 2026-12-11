SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS gacha_game CHARACTER SET utf8mb4;
USE gacha_game;

CREATE TABLE IF NOT EXISTS items (
    id INT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    tier INT NOT NULL,
    weight INT NOT NULL DEFAULT 10
);

-- プレイヤーの所持アイテム
CREATE TABLE IF NOT EXISTS user_items (
    item_id INT PRIMARY KEY,
    count INT NOT NULL DEFAULT 0,
    FOREIGN KEY (item_id) REFERENCES items(id)
);

-- 全15種類のアイテムと重み（weight）を登録
-- 合計weight = 1000（Tier5: 600, Tier4: 250, Tier3: 100, Tier2: 40, Tier1: 10）
INSERT INTO items (id, name, tier, weight) VALUES
-- Tier 5：日常・素朴な装備（各200 = 計600 / 60.0%）
(501, '錆びた短剣', 5, 200),
(502, '旅人のマント', 5, 200),
(503, '欠けた魔石', 5, 200),

-- Tier 4：精鋭・上質な武具（各83〜84 = 計250 / 25.0%）
(401, '黒鋼のロングソード', 4, 84),
(402, '白銀のバックラー', 4, 83),
(403, '蒼穹のサファイア', 4, 83),

-- Tier 3：英雄・魔法の秘宝（各33〜34 = 計100 / 10.0%）
(301, '紅蓮の魔導書', 3, 34),
(302, '雷鳴のハルバード', 3, 33),
(303, '月光のペンダント', 3, 33),

-- Tier 2：伝説・竜や精霊の遺産（各13〜14 = 計40 / 4.0%）
(201, '竜王の逆鱗', 2, 14),
(202, '熾天使の翼刃', 2, 13),
(203, '深淵のオーブ', 2, 13),

-- Tier 1：神話・世界を創る究極の神器（各3〜4 = 計10 / 1.0%）
(101, '創世の聖剣エクスカリバー', 1, 4),
(102, '終焉の魔槍ロンギヌス', 1, 3),
(103, '星屑の王冠アストラル', 1, 3) ON DUPLICATE KEY UPDATE id = items.id;

CREATE TABLE IF NOT EXISTS game_progress (
    id INT PRIMARY KEY,
    gacha_count INT UNSIGNED NOT NULL DEFAULT 0,
    synthesis_count INT UNSIGNED NOT NULL DEFAULT 0,
    is_cleared TINYINT(1) NOT NULL DEFAULT 0,
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS clear_records (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    gacha_count INT UNSIGNED NOT NULL,
    synthesis_count INT UNSIGNED NOT NULL,
    started_at DATETIME NOT NULL,
    cleared_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
INSERT INTO game_progress (id) VALUES (1)
ON DUPLICATE KEY UPDATE id = game_progress.id;

SELECT COUNT(*) AS item_count FROM items;
