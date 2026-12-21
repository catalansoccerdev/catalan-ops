-- Catalan Dream Team (Matt, 18 Nov 2026): coins wait for a switch in Ops, every child starts with starter coins,
-- upgrades (3 swaps of a card for that player's next version up) and Prestige (archive a full eleven at the end of a term).
--
-- A row in dt_collection is now either in the child's team (state 'team'), traded in for an upgrade ('traded', trade_id =
-- the upgraded card's row), or archived when the child reached a prestige level ('archived', archived_level = that level).
-- Rows are never deleted for these, so used codes, opened packs and Player of the Week awards stay used.
ALTER TABLE dt_collection
  ADD COLUMN state VARCHAR(10) NOT NULL DEFAULT 'team' AFTER source,
  ADD COLUMN state_at DATETIME NULL AFTER state,
  ADD COLUMN trade_id INT UNSIGNED NULL AFTER state_at,
  ADD COLUMN archived_level SMALLINT UNSIGNED NULL AFTER trade_id,
  ADD KEY idx_dt_coll_state (child_id, state, design_id);

-- Rewards can be won again at each prestige level (the prize can be different after the first time, e.g. a shirt).
ALTER TABLE dt_rewards
  ADD COLUMN prestige SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER milestone,
  DROP INDEX uq_dt_reward,
  ADD UNIQUE KEY uq_dt_reward_level (child_id, milestone, prestige);

-- One row per prestige level a child reaches. season = the date Prestige opened (setting dt_prestige_from), so a child
-- can prestige once each time it opens.
CREATE TABLE IF NOT EXISTS dt_prestige (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_id INT UNSIGNED NOT NULL,
  level SMALLINT UNSIGNED NOT NULL,
  season VARCHAR(10) NOT NULL,
  season_name VARCHAR(60) NULL,
  rating SMALLINT UNSIGNED NULL,
  players SMALLINT UNSIGNED NOT NULL,
  cards SMALLINT UNSIGNED NOT NULL,
  coins INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dt_prestige_level (child_id, level),
  UNIQUE KEY uq_dt_prestige_season (child_id, season),
  CONSTRAINT fk_dt_prestige_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The reward ladder is saved as JSON in one setting; with "after prestige" prizes it no longer fits in 255 characters.
ALTER TABLE settings MODIFY v TEXT NULL;

-- Coins and Player of the Week bonus cards are off until Matt switches them on (Cards > Coins), which sets dt_coins_from.
INSERT IGNORE INTO settings (k, v) VALUES
  ('dt_coins_on', '0'),
  ('dt_coins_starter', '2000'),
  ('dt_upgrade_swaps', '3'),
  ('dt_prestige_from', ''),
  ('dt_prestige_name', ''),
  ('dt_prestige_coins', '300');
