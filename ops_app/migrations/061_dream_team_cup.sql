-- The Catalan Champions Cup (17 Dec 2026, cardsapp/cup.php): a child takes their starting eleven through a group of four and
-- the knockouts (last 16, quarter-final, semi-final, final) against teams made from real cards. One run at a time per child.
CREATE TABLE IF NOT EXISTS dt_cup_runs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  child_id INT UNSIGNED NOT NULL,
  run_no INT UNSIGNED NOT NULL DEFAULT 1,
  started_on DATE NOT NULL,
  kid_rating TINYINT UNSIGNED NOT NULL,
  status ENUM('group', 'knockout', 'won', 'out') NOT NULL DEFAULT 'group',
  stage TINYINT UNSIGNED NOT NULL DEFAULT 0,
  finish VARCHAR(8) NULL,
  teams MEDIUMTEXT NOT NULL,
  toss INT UNSIGNED NOT NULL DEFAULT 1,
  coins INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_dt_cup_runs_child (child_id, status),
  CONSTRAINT fk_dt_cup_runs_child FOREIGN KEY (child_id) REFERENCES children (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dt_cup_games (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  run_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  stage TINYINT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  opp TINYINT UNSIGNED NOT NULL,
  kid_rating TINYINT UNSIGNED NOT NULL,
  opp_rating TINYINT UNSIGNED NOT NULL,
  kid_goals TINYINT UNSIGNED NOT NULL,
  opp_goals TINYINT UNSIGNED NOT NULL,
  kid_pens TINYINT UNSIGNED NULL,
  opp_pens TINYINT UNSIGNED NULL,
  result ENUM('win', 'draw', 'loss') NOT NULL,
  chance TINYINT UNSIGNED NOT NULL,
  coins INT UNSIGNED NOT NULL DEFAULT 0,
  detail MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_cup_games_stage (run_id, stage),
  KEY idx_dt_cup_games_child_day (child_id, day),
  CONSTRAINT fk_dt_cup_games_run FOREIGN KEY (run_id) REFERENCES dt_cup_runs (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_cup_games_child FOREIGN KEY (child_id) REFERENCES children (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Switched off until it's turned on in Ops > Cards > Coins (test children can play it straight away)
INSERT IGNORE INTO settings (k, v) VALUES ('dt_cup_on', '0'), ('dt_cup_per_day', '1'), ('dt_cup_win_coins', '20'), ('dt_cup_bonus', '300');
