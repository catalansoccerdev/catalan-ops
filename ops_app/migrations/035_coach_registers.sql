-- Coach registers: coaches submit class registers from the coach area (/coach/registers, shared PIN).
-- A register submitted by a coach is locked for coaches; office staff can still change it in Ops.
-- "No session" marks a date the class didn't run (half term, weather) so it isn't flagged as missing.
ALTER TABLE sessions
  ADD COLUMN source ENUM('ops','coach') NOT NULL DEFAULT 'ops',
  ADD COLUMN coach_name VARCHAR(80) NULL,
  ADD COLUMN submitted_at DATETIME NULL,
  ADD COLUMN no_session TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN no_session_reason VARCHAR(120) NULL,
  ADD INDEX idx_date (session_date);

-- Trial / guest players added to a register by a coach, for office follow-up.
CREATE TABLE register_trials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id INT UNSIGNED NOT NULL,
  programme_id INT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  child_first VARCHAR(120) NOT NULL,
  child_last VARCHAR(120) NULL,
  child_age VARCHAR(20) NULL,
  parent_name VARCHAR(190) NULL,
  phone VARCHAR(40) NULL,
  email VARCHAR(190) NULL,
  family_id INT UNSIGNED NULL,
  child_id INT UNSIGNED NULL,
  task_id INT UNSIGNED NULL,
  new_family TINYINT(1) NOT NULL DEFAULT 0,
  coach_name VARCHAR(80) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prog_date (programme_id, session_date),
  INDEX idx_family (family_id),
  CONSTRAINT fk_rt_session FOREIGN KEY (session_id) REFERENCES sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_rt_prog FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE CASCADE,
  CONSTRAINT fk_rt_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL,
  CONSTRAINT fk_rt_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
