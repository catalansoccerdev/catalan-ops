-- Coaches' own Dream Teams (Matt, 4 Dec 2026): 1,600 coins a day (two Elite packs), every day, gone at midnight.
-- Coaches open packs with today's coins in the cards app; their cards are kept apart from children's.
CREATE TABLE IF NOT EXISTS dt_coach_logins (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  staff_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_coach_login_token (token_hash),
  KEY idx_dt_coach_login_staff (staff_id),
  CONSTRAINT fk_dt_coach_login_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dt_coach_devices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  staff_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  label VARCHAR(120) NULL,
  last_seen_at DATETIME NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_coach_device_token (token_hash),
  KEY idx_dt_coach_device_staff (staff_id),
  CONSTRAINT fk_dt_coach_device_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dt_coach_profiles (
  staff_id INT UNSIGNED NOT NULL,
  formation VARCHAR(8) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (staff_id),
  CONSTRAINT fk_dt_coach_profile_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dt_coach_packs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  staff_id INT UNSIGNED NOT NULL,
  pack VARCHAR(10) NOT NULL,
  coins INT UNSIGNED NOT NULL,
  day DATE NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dt_coach_pack_day (staff_id, day),
  CONSTRAINT fk_dt_coach_pack_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dt_coach_collection (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  staff_id INT UNSIGNED NOT NULL,
  design_id INT UNSIGNED NOT NULL,
  pack_id INT UNSIGNED NOT NULL,
  pack_slot TINYINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_dt_coach_coll_slot (pack_id, pack_slot),
  KEY idx_dt_coach_coll_staff (staff_id, design_id),
  KEY idx_dt_coach_coll_design (design_id),
  CONSTRAINT fk_dt_coach_coll_staff FOREIGN KEY (staff_id) REFERENCES staff (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_coach_coll_design FOREIGN KEY (design_id) REFERENCES dt_designs (id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_coach_coll_pack FOREIGN KEY (pack_id) REFERENCES dt_coach_packs (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Goes live switched off (Matt, 4 Dec 2026: "Live but switched off"); switch on in Ops > Cards > Coins.
INSERT INTO settings (k, v) VALUES ('dt_coach_on', '0'), ('dt_coach_daily', '1600') ON DUPLICATE KEY UPDATE k = k;
