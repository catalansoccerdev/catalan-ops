-- Programmes: named, ordered multi-week plans built from catalogue sessions (7 Nov 2026).
-- The item position is the week order (1, 2, 3 ...). Kind is programme (Week N of M) or series (Part N of M).
CREATE TABLE session_programmes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  kind VARCHAR(12) NOT NULL DEFAULT 'programme',
  summary TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  status VARCHAR(10) NOT NULL DEFAULT 'draft',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_programme_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE session_programme_items (
  programme_id INT UNSIGNED NOT NULL,
  position SMALLINT UNSIGNED NOT NULL,
  session_id INT UNSIGNED NOT NULL,
  note VARCHAR(150) NULL,
  PRIMARY KEY (programme_id, position),
  KEY idx_programme_item_session (session_id),
  CONSTRAINT fk_programme_item_programme FOREIGN KEY (programme_id) REFERENCES session_programmes (id) ON DELETE CASCADE,
  CONSTRAINT fk_programme_item_session FOREIGN KEY (session_id) REFERENCES coaching_sessions (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
