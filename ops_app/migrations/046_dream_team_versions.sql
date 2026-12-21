-- Dream Team (18 Nov 2026): player versions, Player of the Week bonus cards and the reward ladder.
-- A player (dt_players) can have several cards (dt_designs), one per version: e.g. a rare base card, an elite "Best Season" and a legend edition.
-- dt_designs.version is the version's title (blank for a player's base card). The team rating counts each player once, at their best version.
CREATE TABLE IF NOT EXISTS dt_players (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE dt_designs
  ADD COLUMN player_id INT UNSIGNED NULL AFTER id,
  ADD COLUMN version VARCHAR(40) NULL AFTER tagline,
  ADD KEY idx_dt_design_player (player_id);

-- Every card made so far becomes its own player, with the same id
INSERT INTO dt_players (id, name) SELECT id, name FROM dt_designs;
UPDATE dt_designs SET player_id = id WHERE player_id IS NULL;

-- Player of the Week bonus cards count from the same day as coins. The reward ladder uses its built-in defaults until changed in Ops.
INSERT IGNORE INTO settings (k, v) VALUES ('dt_potw_from', '2026-11-16');
