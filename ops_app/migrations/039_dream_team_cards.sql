-- Catalan Dream Team cards (13 Nov 2026).
-- Physical class cards each carry a unique single-use code (QR on the back plus a typed code).
-- Parents log in to the cards app (cards.catalansoccer.com) with an emailed code or link, no passwords,
-- and claim cards for their children. The team rating only shows once a child holds 5 or more cards.
-- Player of the Week (stars table) can add a bonus shiny card. Rewards link to gift vouchers for free camp days.
-- Tables use the dt_ prefix so they are never confused with card payments (RC, Stripe).

-- Card designs: one row per card in a series (e.g. Series 1, card 7 of 40).
-- line drives the squad builder. rarity potw = Player of the Week shiny (never printed).
-- status: draft (staff only), live (claimable and shown in the app), retired.
CREATE TABLE dt_designs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  series VARCHAR(60) NOT NULL DEFAULT 'Series 1',
  card_no SMALLINT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  tagline VARCHAR(120) NULL,
  position VARCHAR(4) NOT NULL,
  line ENUM('GK','DEF','MID','FWD') NOT NULL,
  era ENUM('current','icon','legend') NOT NULL DEFAULT 'current',
  rarity ENUM('common','rare','elite','legend','potw') NOT NULL DEFAULT 'common',
  overall TINYINT UNSIGNED NOT NULL,
  pace TINYINT UNSIGNED NOT NULL DEFAULT 0,
  shooting TINYINT UNSIGNED NOT NULL DEFAULT 0,
  passing TINYINT UNSIGNED NOT NULL DEFAULT 0,
  dribbling TINYINT UNSIGNED NOT NULL DEFAULT 0,
  defending TINYINT UNSIGNED NOT NULL DEFAULT 0,
  physical TINYINT UNSIGNED NOT NULL DEFAULT 0,
  image VARCHAR(255) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dt_design_no (series, card_no),
  KEY idx_dt_design_status (status, series)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Print runs. Each batch gets its own set of codes and one export file for the printer.
CREATE TABLE dt_batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  series VARCHAR(60) NOT NULL,
  quantity INT UNSIGNED NOT NULL DEFAULT 0,
  notes VARCHAR(500) NULL,
  exported_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dt_batch_series (series)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per printed card. code is random and single use (e.g. DT-7K4P-Q9XM).
-- status: unclaimed, claimed, void (lost or misused).
CREATE TABLE dt_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL,
  design_id INT UNSIGNED NOT NULL,
  batch_id INT UNSIGNED NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'unclaimed',
  claimed_child_id INT UNSIGNED NULL,
  claimed_at DATETIME NULL,
  void_reason VARCHAR(160) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dt_code (code),
  KEY idx_dt_code_batch (batch_id, status),
  KEY idx_dt_code_design (design_id),
  KEY idx_dt_code_child (claimed_child_id),
  CONSTRAINT fk_dt_code_design FOREIGN KEY (design_id) REFERENCES dt_designs(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dt_code_batch FOREIGN KEY (batch_id) REFERENCES dt_batches(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_code_child FOREIGN KEY (claimed_child_id) REFERENCES children(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What each child owns. A scanned card has code_id. A Player of the Week card has star_id (stars.id).
-- source: scan, typed, potw, staff.
CREATE TABLE dt_collection (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_id INT UNSIGNED NOT NULL,
  design_id INT UNSIGNED NOT NULL,
  code_id INT UNSIGNED NULL,
  star_id INT UNSIGNED NULL,
  source VARCHAR(10) NOT NULL DEFAULT 'scan',
  added_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dt_coll_code (code_id),
  UNIQUE KEY uq_dt_coll_star (star_id),
  KEY idx_dt_coll_child (child_id, design_id),
  CONSTRAINT fk_dt_coll_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE,
  CONSTRAINT fk_dt_coll_design FOREIGN KEY (design_id) REFERENCES dt_designs(id) ON DELETE RESTRICT,
  CONSTRAINT fk_dt_coll_code FOREIGN KEY (code_id) REFERENCES dt_codes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rewards a child has unlocked. Each milestone unlocks once per child.
-- status: unlocked, claimed, expired, void. Free camp days can be issued as a gift voucher (gift_vouchers.id).
CREATE TABLE dt_rewards (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  child_id INT UNSIGNED NOT NULL,
  milestone VARCHAR(40) NOT NULL,
  reward VARCHAR(40) NOT NULL,
  description VARCHAR(160) NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'unlocked',
  unlocked_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_on DATE NULL,
  gift_voucher_id INT UNSIGNED NULL,
  claimed_at DATETIME NULL,
  claimed_by INT UNSIGNED NULL,
  claimed_note VARCHAR(255) NULL,
  UNIQUE KEY uq_dt_reward (child_id, milestone),
  KEY idx_dt_reward_status (status, reward, expires_on),
  CONSTRAINT fk_dt_reward_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- App profile for a child (children themselves stay in Ops). Nickname is set by the parent. Avatar is from a fixed set.
CREATE TABLE dt_profiles (
  child_id INT UNSIGNED NOT NULL PRIMARY KEY,
  nickname VARCHAR(30) NULL,
  avatar VARCHAR(40) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_dt_profile_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Parent login: a six-digit code and a one-tap link are emailed. Only hashes are stored. Short expiry, single use.
CREATE TABLE dt_login_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  family_id INT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  link_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  tries TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dt_login_link (link_hash),
  KEY idx_dt_login_family (family_id, created_at),
  CONSTRAINT fk_dt_login_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phones that stay logged in for months. Staff can sign a family out by revoking a device.
CREATE TABLE dt_devices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  family_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  label VARCHAR(120) NULL,
  last_seen_at DATETIME NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_dt_device_token (token_hash),
  KEY idx_dt_device_family (family_id),
  CONSTRAINT fk_dt_device_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Rate limiting for login requests and card claims (stops people guessing codes).
CREATE TABLE dt_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind VARCHAR(10) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  family_id INT UNSIGNED NULL,
  ok TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dt_attempt_ip (kind, ip, created_at),
  KEY idx_dt_attempt_family (kind, family_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
