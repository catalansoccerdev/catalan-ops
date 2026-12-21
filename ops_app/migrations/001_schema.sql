-- Catalan Soccer Ops — initial schema
-- MariaDB 10.x / MySQL 8, InnoDB, utf8mb4. Foreign keys protect links between records.

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','staff','coach') NOT NULL DEFAULT 'staff',
  active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(190) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_ip_time (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE venues (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  address VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO venues (name) VALUES ('Kirkstall'), ('Horsforth');

CREATE TABLE families (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  kind ENUM('parent','coach','supplier','other') NOT NULL DEFAULT 'parent',
  name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NULL,
  email2 VARCHAR(190) NULL,
  phone VARCHAR(40) NULL,
  phone2 VARCHAR(40) NULL,
  address1 VARCHAR(190) NULL,
  address2 VARCHAR(190) NULL,
  city VARCHAR(120) NULL,
  postcode VARCHAR(20) NULL,
  membership_status VARCHAR(80) NULL,
  dd_status VARCHAR(20) NULL,
  privacy_consent TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  INDEX idx_name (name),
  INDEX idx_email (email),
  INDEX idx_status (membership_status),
  INDEX idx_kind (kind)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE children (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  family_id INT UNSIGNED NULL,
  first_name VARCHAR(120) NOT NULL,
  last_name VARCHAR(120) NULL,
  date_of_birth DATE NULL,
  status VARCHAR(40) NULL,
  medical_info TEXT NULL,
  ability VARCHAR(120) NULL,
  kit VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  INDEX idx_family (family_id),
  INDEX idx_name (last_name, first_name),
  CONSTRAINT fk_child_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Classes, camps and teams
CREATE TABLE programmes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  name VARCHAR(255) NOT NULL,
  type ENUM('class','camp','team','other') NOT NULL DEFAULT 'class',
  status ENUM('pending','live','complete') NOT NULL DEFAULT 'pending',
  venue_id INT UNSIGNED NULL,
  day_of_week VARCHAR(20) NULL,
  age_band VARCHAR(60) NULL,
  starts_on DATE NULL,
  ends_on DATE NULL,
  capacity INT UNSIGNED NULL,
  price DECIMAL(10,2) NULL,
  archived TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  INDEX idx_list (archived, status, ends_on),
  INDEX idx_type (type),
  INDEX idx_venue (venue_id),
  CONSTRAINT fk_prog_venue FOREIGN KEY (venue_id) REFERENCES venues(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE enrolments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  programme_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  family_id INT UNSIGNED NULL,
  status ENUM('active','left') NOT NULL DEFAULT 'active',
  joined_on DATE NULL,
  left_on DATE NULL,
  hero TINYINT(1) NOT NULL DEFAULT 0,
  flagged TINYINT(1) NOT NULL DEFAULT 0,
  flag_reason VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_prog_child (programme_id, child_id),
  INDEX idx_child (child_id),
  INDEX idx_family (family_id),
  CONSTRAINT fk_enr_prog FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE RESTRICT,
  CONSTRAINT fk_enr_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE RESTRICT,
  CONSTRAINT fk_enr_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per class per date, one attendance row per child per session
CREATE TABLE sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  programme_id INT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  taken_by INT UNSIGNED NULL,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_prog_date (programme_id, session_date),
  CONSTRAINT fk_sess_prog FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sess_user FOREIGN KEY (taken_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attendance (
  session_id INT UNSIGNED NOT NULL,
  child_id INT UNSIGNED NOT NULL,
  attended TINYINT(1) NULL,
  note VARCHAR(255) NULL,
  PRIMARY KEY (session_id, child_id),
  INDEX idx_child (child_id),
  CONSTRAINT fk_att_sess FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_att_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  family_id INT UNSIGNED NULL,
  programme_id INT UNSIGNED NULL,
  enrolment_id INT UNSIGNED NULL,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  status ENUM('paid','not_paid','part_paid','void') NOT NULL DEFAULT 'not_paid',
  method VARCHAR(30) NULL,
  issued_on DATE NULL,
  paid_on DATE NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status_date (status, issued_on),
  INDEX idx_family (family_id),
  INDEX idx_prog (programme_id),
  CONSTRAINT fk_inv_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL,
  CONSTRAINT fk_inv_prog FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE SET NULL,
  CONSTRAINT fk_inv_enr FOREIGN KEY (enrolment_id) REFERENCES enrolments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_lines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  invoice_id INT UNSIGNED NOT NULL,
  description VARCHAR(255) NOT NULL,
  quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
  unit_price DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  INDEX idx_invoice (invoice_id),
  CONSTRAINT fk_line_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  title TEXT NOT NULL,
  board VARCHAR(60) NOT NULL DEFAULT 'General',
  assigned_to INT UNSIGNED NULL,
  assignee_name VARCHAR(120) NULL,
  due_on DATE NULL,
  related_type ENUM('family','child','programme') NULL,
  related_id INT UNSIGNED NULL,
  done_at DATETIME NULL,
  done_by INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_open (done_at, board, due_on),
  INDEX idx_assignee (assigned_to, done_at),
  INDEX idx_related (related_type, related_id),
  CONSTRAINT fk_task_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_task_doneby FOREIGN KEY (done_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_task_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE notes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  related_type ENUM('family','child','programme') NOT NULL,
  related_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  user_id INT UNSIGNED NULL,
  author_name VARCHAR(120) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_related (related_type, related_id, created_at),
  CONSTRAINT fk_note_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE calls (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  legacy_id INT NULL UNIQUE,
  family_id INT UNSIGNED NOT NULL,
  outcome VARCHAR(40) NOT NULL,
  notes TEXT NULL,
  whatsapp TINYINT(1) NOT NULL DEFAULT 0,
  user_id INT UNSIGNED NULL,
  called_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_family (family_id, called_at),
  CONSTRAINT fk_call_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE,
  CONSTRAINT fk_call_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE audit_log (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40) NULL,
  entity_id INT UNSIGNED NULL,
  details TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_entity (entity, entity_id),
  INDEX idx_time (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE import_state (
  step VARCHAR(40) PRIMARY KEY,
  last_legacy_id INT NOT NULL DEFAULT 0,
  rows_done INT NOT NULL DEFAULT 0,
  finished TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
