-- Every form submission received from catalansoccer.com, kept for checking and re-processing.
CREATE TABLE web_enquiries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  form_type VARCHAR(60) NULL,
  lead_type VARCHAR(60) NULL,
  parent_name VARCHAR(190) NULL,
  parent_email VARCHAR(190) NULL,
  outcome VARCHAR(30) NOT NULL DEFAULT 'received',
  family_id INT UNSIGNED NULL,
  child_id INT UNSIGNED NULL,
  payload TEXT NOT NULL,
  error VARCHAR(255) NULL,
  INDEX idx_received (received_at),
  INDEX idx_family (family_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
