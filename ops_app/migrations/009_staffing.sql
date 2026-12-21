-- Staffing: staff, weekly rota and wage bill. Replaces the rota grid and Staff Rates tabs in Operations Master.

CREATE TABLE staff (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  aliases VARCHAR(500) NULL,
  pay_type ENUM('freelance','salaried','trial') NOT NULL DEFAULT 'freelance',
  lead_rate DECIMAL(8,2) NULL,
  assistant_rate DECIMAL(8,2) NULL,
  rate_note VARCHAR(255) NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(40) NULL,
  qualification VARCHAR(60) NULL,
  dbs VARCHAR(60) NULL,
  first_aid VARCHAR(60) NULL,
  available_days VARCHAR(40) NULL,
  notes TEXT NULL,
  user_id INT UNSIGNED NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  UNIQUE KEY uq_staff_name (name),
  CONSTRAINT fk_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- One row per person per class slot. rate is the pay for that session, fixed when the shift is added
-- (and refreshed when the person's rates change from a chosen date). NULL rate = rate not set yet.
CREATE TABLE rota_shifts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  week_start DATE NOT NULL,
  shift_date DATE NOT NULL,
  start_time TIME NOT NULL,
  pitch VARCHAR(10) NOT NULL DEFAULT '',
  programme_id INT UNSIGNED NULL,
  staff_id INT UNSIGNED NOT NULL,
  role ENUM('lead','assistant') NOT NULL DEFAULT 'lead',
  rate DECIMAL(8,2) NULL,
  status ENUM('planned','absent') NOT NULL DEFAULT 'planned',
  note VARCHAR(255) NULL,
  source ENUM('manual','import','copy') NOT NULL DEFAULT 'manual',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shift (shift_date, start_time, pitch, staff_id),
  INDEX idx_week (week_start),
  INDEX idx_staff_date (staff_id, shift_date),
  INDEX idx_prog (programme_id),
  CONSTRAINT fk_shift_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE RESTRICT,
  CONSTRAINT fk_shift_prog FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE settings (
  k VARCHAR(60) PRIMARY KEY,
  v VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO settings (k, v) VALUES
  ('wage_budget_min', '1200'),
  ('wage_budget_max', '1500'),
  ('max_sessions_week', '10'),
  ('max_kids_per_coach', '12');

-- Starting staff list, from the Staff Rates tab and the Sep-Dec 26 grid. Rates per session.
INSERT INTO staff (name, aliases, pay_type, lead_rate, assistant_rate, rate_note) VALUES
  ('Ally', 'Alessandro', 'salaried', 0, 0, 'Salaried — not in the wage bill'),
  ('Ben', NULL, 'salaried', 0, 0, 'Salaried — not in the wage bill'),
  ('Maki', 'Maki Ditta', 'salaried', 0, 0, 'Salaried — not in the wage bill'),
  ('Ollie', 'Ollie2, Ollie 2, Ollie2 Clarke, Ollie Clarke', 'salaried', 0, 0, 'Salaried — not in the wage bill'),
  ('Olly', NULL, 'salaried', 0, 0, 'Salaried — not in the wage bill'),
  ('Sami', NULL, 'salaried', 0, 0, 'Salaried — not in the wage bill'),
  ('Chris', NULL, 'freelance', 20, 15, 'Enhanced rate — travel costs'),
  ('Ben 3', 'Ben3, Ben Mcbride, Ben3 Mcbride', 'freelance', 15, 12.50, NULL),
  ('Ben Kelly', 'Ben K', 'freelance', 15, 12.50, NULL),
  ('Blake', 'Blake Mellor', 'freelance', 15, 12.50, NULL),
  ('Charlie Reed', 'Charlie', 'freelance', 15, 12.50, NULL),
  ('Charlotte', 'Charlotte Hewitt, Chalotte', 'freelance', 15, 12.50, NULL),
  ('Christian', NULL, 'freelance', 15, 12.50, NULL),
  ('Freddie', 'Freddie Rothery', 'freelance', 15, 12.50, NULL),
  ('Josh H', 'Josh Herstell', 'freelance', 15, 12.50, NULL),
  ('Jude', NULL, 'freelance', 15, 12.50, NULL),
  ('Mags', NULL, 'freelance', 15, 12.50, NULL),
  ('Rhys Evans', 'Rhys', 'freelance', 15, 12.50, NULL),
  ('Sam Mac', NULL, 'freelance', 15, 12.50, NULL),
  ('Tom', NULL, 'freelance', 15, 12.50, NULL),
  ('Will', 'Will Gray', 'freelance', 15, 12.50, NULL),
  ('Seth', 'Seth Mashumba', 'trial', 0, 0, 'Trial — unpaid'),
  ('Jay', NULL, 'trial', 0, 0, 'Trial — unpaid'),
  ('Calum', NULL, 'freelance', NULL, NULL, 'Rate not set yet'),
  ('Ali Naeem', 'Ali N', 'freelance', NULL, NULL, 'Rate not set yet'),
  ('James Robertshaw', 'James R, Robertshaw, Robetshaw', 'freelance', NULL, NULL, 'Rate not set yet'),
  ('Noah Garvey', 'Noah', 'freelance', NULL, NULL, 'Rate not set yet'),
  ('Caleb Knight', 'Caleb', 'freelance', NULL, NULL, 'Rate not set yet'),
  ('Lucas Knight', 'Lucas', 'freelance', NULL, NULL, 'Rate not set yet'),
  ('Ellie Whittaker', 'Ellie', 'freelance', NULL, NULL, 'Rate not set yet');
