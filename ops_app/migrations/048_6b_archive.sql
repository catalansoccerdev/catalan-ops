-- Final copy of 6B before 6B Digital takes the 6B site offline (23 Nov 2026).
-- Everything readable from each 6B page is kept here as JSON. See controllers/archive6b.php.

CREATE TABLE IF NOT EXISTS legacy6b_contacts (
  contact_id INT UNSIGNED NOT NULL PRIMARY KEY,
  family_id INT UNSIGNED NULL,
  name VARCHAR(190) NULL,
  status VARCHAR(120) NULL,
  page_data MEDIUMTEXT NULL,
  list_data TEXT NULL,
  page_at DATETIME NULL,
  list_at DATETIME NULL,
  INDEX idx_l6c_family (family_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS legacy6b_children (
  child_id INT UNSIGNED NOT NULL PRIMARY KEY,
  contact_id INT UNSIGNED NULL,
  ops_child_id INT UNSIGNED NULL,
  name VARCHAR(190) NULL,
  page_data MEDIUMTEXT NULL,
  page_at DATETIME NULL,
  INDEX idx_l6ch_contact (contact_id),
  INDEX idx_l6ch_child (ops_child_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS legacy6b_classes (
  project_id INT UNSIGNED NOT NULL PRIMARY KEY,
  programme_id INT UNSIGNED NULL,
  name VARCHAR(255) NULL,
  status VARCHAR(20) NULL,
  list_data TEXT NULL,
  page_data MEDIUMTEXT NULL,
  list_at DATETIME NULL,
  page_at DATETIME NULL,
  INDEX idx_l6cl_prog (programme_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS legacy6b_misc (
  k VARCHAR(120) NOT NULL PRIMARY KEY,
  data LONGTEXT NULL,
  saved_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS legacy6b_files (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  contact_id INT UNSIGNED NULL,
  child_id INT UNSIGNED NULL,
  src VARCHAR(500) NOT NULL,
  name VARCHAR(255) NULL,
  stored VARCHAR(255) NULL,
  bytes INT UNSIGNED NULL,
  saved_at DATETIME NULL,
  UNIQUE KEY uq_l6f_src (src(250)),
  INDEX idx_l6f_contact (contact_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
