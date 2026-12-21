-- Daily challenges in the Dream Team app (Matt, 7 Dec 2026): a daily reward with a streak, a penalty shootout, a daily
-- prediction on two coaches' teams, and a stat quiz. One of each a day per child (London date). cardsapp/games.php runs them.
-- Coins they pay go in dt_coins (kinds daily, pens, predict, quiz); coin_id points at that row.
CREATE TABLE IF NOT EXISTS dt_daily (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  child_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  coins INT UNSIGNED NOT NULL DEFAULT 0,
  coin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_daily_child_day (child_id, day),
  CONSTRAINT fk_dt_daily_child FOREIGN KEY (child_id) REFERENCES children (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- kicks: JSON list, one per kick taken: {"z": the corner the child picked 0-5, "k": where the keeper dived, "g": 1 for a goal}
CREATE TABLE IF NOT EXISTS dt_pens (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  child_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  kicks VARCHAR(255) NOT NULL DEFAULT '[]',
  goals TINYINT UNSIGNED NOT NULL DEFAULT 0,
  coins INT UNSIGNED NOT NULL DEFAULT 0,
  coin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_pens_child_day (child_id, day),
  CONSTRAINT fk_dt_pens_child FOREIGN KEY (child_id) REFERENCES children (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- stat: overall, pace, shooting, passing, dribbling, defending or physical; answer: 'a' or 'b' once answered
CREATE TABLE IF NOT EXISTS dt_quiz (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  child_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  a_design INT UNSIGNED NOT NULL,
  b_design INT UNSIGNED NOT NULL,
  stat VARCHAR(12) NOT NULL,
  answer CHAR(1) NULL,
  correct TINYINT(1) NULL,
  coins INT UNSIGNED NOT NULL DEFAULT 0,
  coin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  answered_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_quiz_child_day (child_id, day),
  CONSTRAINT fk_dt_quiz_child FOREIGN KEY (child_id) REFERENCES children (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One fixture a day between two coaches' teams. detail: both team sheets as they were when the fixture was made;
-- result: the events and any shootout once it's played; winner 'a' (home) or 'b' (away).
CREATE TABLE IF NOT EXISTS dt_fixtures (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  day DATE NOT NULL,
  home_staff INT UNSIGNED NOT NULL,
  away_staff INT UNSIGNED NOT NULL,
  home_rating TINYINT UNSIGNED NOT NULL,
  away_rating TINYINT UNSIGNED NOT NULL,
  chance TINYINT UNSIGNED NOT NULL,
  kickoff DATETIME NOT NULL,
  detail MEDIUMTEXT NOT NULL,
  home_goals TINYINT UNSIGNED NULL,
  away_goals TINYINT UNSIGNED NULL,
  home_pens TINYINT UNSIGNED NULL,
  away_pens TINYINT UNSIGNED NULL,
  winner CHAR(1) NULL,
  result MEDIUMTEXT NULL,
  settled_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_fixture_day (day),
  KEY idx_dt_fixture_settle (settled_at, kickoff),
  CONSTRAINT fk_dt_fixture_home FOREIGN KEY (home_staff) REFERENCES staff (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_fixture_away FOREIGN KEY (away_staff) REFERENCES staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dt_predictions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  fixture_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  pick CHAR(1) NOT NULL,
  correct TINYINT(1) NULL,
  coins INT UNSIGNED NOT NULL DEFAULT 0,
  coin_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_prediction (fixture_id, child_id),
  KEY idx_dt_prediction_child (child_id),
  CONSTRAINT fk_dt_prediction_fixture FOREIGN KEY (fixture_id) REFERENCES dt_fixtures (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_prediction_child FOREIGN KEY (child_id) REFERENCES children (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Goes live switched off: Ops > Cards > Coins > Daily challenges switches each game on.
INSERT INTO settings (k, v) VALUES
  ('dt_daily_on', '0'), ('dt_daily_coins', '20'),
  ('dt_pens_on', '0'), ('dt_pens_coins', '10'), ('dt_pens_odds', '100,80,60,35,15'),
  ('dt_predict_on', '0'), ('dt_predict_coins', '50'), ('dt_predict_kickoff', '18:00'),
  ('dt_quiz_on', '0'), ('dt_quiz_coins', '50')
ON DUPLICATE KEY UPDATE k = k;
