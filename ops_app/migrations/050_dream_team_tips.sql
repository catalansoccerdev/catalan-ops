-- Catalan Dream Team (Matt, 22 Nov 2026): the first-time tour of the cards app, and one-off tips (upgrades, Prestige).
-- One row per family per tip once it has been finished or skipped, so it doesn't show again on any of their phones.
-- tip: 'tour', 'upgrade' or 'prestige'.
CREATE TABLE IF NOT EXISTS dt_tips (
  family_id INT UNSIGNED NOT NULL,
  tip VARCHAR(20) NOT NULL,
  seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (family_id, tip),
  CONSTRAINT fk_dt_tips_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
