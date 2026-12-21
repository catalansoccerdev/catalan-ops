-- Dream Team coins and the coin shop (Matt, 14 Nov 2026).
-- Each child earns their own coins: a class ticked present on the register, Player of the Week, and camp days
-- (plus a top-up for a full camp week). Coins are only ever earned, never bought, and spent on packs in the cards app.
-- Earnings are worked out from the registers every time (cardsapp/coins.php), so unticking a register takes the coins off again.
-- dt_coins only records coins spent in the shop and coins staff give or take.

-- Player of the Week stars are made by controllers/stars.php on first use. Same definition, so it's there for the coins.
CREATE TABLE IF NOT EXISTS stars (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    child_id INT UNSIGNED NOT NULL,
    programme_id INT UNSIGNED NOT NULL,
    session_date DATE NOT NULL,
    awarded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_star (child_id, programme_id, session_date),
    INDEX idx_star_prog (programme_id, session_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kind: shop (coins is negative, pack = the pack bought, code_id = the code that holds its cards) or staff (given or taken in Ops)
CREATE TABLE dt_coins (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    child_id INT UNSIGNED NOT NULL,
    coins INT NOT NULL,
    kind VARCHAR(10) NOT NULL,
    pack VARCHAR(10) NULL,
    code_id INT UNSIGNED NULL,
    note VARCHAR(160) NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dt_coins_child (child_id, created_at),
    UNIQUE KEY uq_dt_coins_code (code_id),
    CONSTRAINT fk_dt_coins_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE,
    CONSTRAINT fk_dt_coins_code FOREIGN KEY (code_id) REFERENCES dt_codes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A pack bought in the shop gets a code like a printed pack, already claimed, in this batch (never printed, hidden from Print batches)
INSERT INTO dt_batches (name, series, quantity, notes) VALUES ('Coin shop', '', 0, 'Packs bought with coins in the cards app. Never printed.');
INSERT IGNORE INTO settings (k, v) SELECT 'dt_shop_batch', MAX(id) FROM dt_batches WHERE name = 'Coin shop';

-- Amounts (changed in Ops: Cards > Coins). A full camp week is the total for the week: its days plus a top-up.
INSERT IGNORE INTO settings (k, v) VALUES
    ('dt_coins_from', '2026-11-16'),
    ('dt_coins_class', '100'),
    ('dt_coins_potw', '200'),
    ('dt_coins_camp_day', '200'),
    ('dt_coins_camp_week', '1200'),
    ('dt_shop_open', '1'),
    ('dt_shop_common_price', '300'),
    ('dt_shop_common_odds', 'common:70,rare:20,elite:5,legend:5'),
    ('dt_shop_rare_price', '500'),
    ('dt_shop_rare_odds', 'rare:75,elite:17,legend:8'),
    ('dt_shop_elite_price', '800'),
    ('dt_shop_elite_odds', 'elite:85,legend:15'),
    ('dt_shop_legend_price', '1200'),
    ('dt_shop_legend_odds', 'elite:70,legend:30');
