-- Matches against the coaches' teams (Matt, 5 Dec 2026): one match a day, any coach with a team, penalties after a draw,
-- trophies plus coins for a win. cardsapp/match.php plays them; detail holds both team sheets, the events and the shootout.
CREATE TABLE IF NOT EXISTS dt_matches (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  child_id INT UNSIGNED NOT NULL,
  staff_id INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  kid_rating TINYINT UNSIGNED NOT NULL,
  coach_rating TINYINT UNSIGNED NOT NULL,
  kid_goals TINYINT UNSIGNED NOT NULL,
  coach_goals TINYINT UNSIGNED NOT NULL,
  kid_pens TINYINT UNSIGNED NULL,
  coach_pens TINYINT UNSIGNED NULL,
  won TINYINT(1) NOT NULL,
  chance TINYINT UNSIGNED NOT NULL,
  coins INT UNSIGNED NOT NULL DEFAULT 0,
  detail MEDIUMTEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dt_match_child_day (child_id, day),
  KEY idx_dt_match_staff (staff_id),
  CONSTRAINT fk_dt_match_child FOREIGN KEY (child_id) REFERENCES children (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_match_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Goes live switched off: Ops > Cards > Coins > Matches switches it on.
INSERT INTO settings (k, v) VALUES ('dt_match_on', '0'), ('dt_match_per_day', '1'), ('dt_match_win_coins', '50') ON DUPLICATE KEY UPDATE k = k;
