-- Failed Direct Debit payments: one row per invoice that failed, open until chased and resolved.
CREATE TABLE dd_failures (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  family_id INT UNSIGNED NULL,
  owed DECIMAL(10,2) NOT NULL DEFAULT 0,
  failed_on DATE NOT NULL,
  reason VARCHAR(120) NULL,
  note VARCHAR(255) NULL,
  task_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  resolved_by INT UNSIGNED NULL,
  resolution VARCHAR(255) NULL,
  INDEX idx_open (resolved_at, failed_on),
  INDEX idx_invoice (invoice_id),
  INDEX idx_family (family_id),
  CONSTRAINT fk_ddf_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
