-- Bulk payments (e.g. Direct Debit day): one batch per run, so a whole run can be checked or undone.
CREATE TABLE payment_batches (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  paid_on DATE NOT NULL,
  method VARCHAR(30) NOT NULL,
  rule VARCHAR(60) NOT NULL,
  note VARCHAR(255) NULL,
  invoice_count INT UNSIGNED NOT NULL DEFAULT 0,
  total DECIMAL(12,2) NOT NULL DEFAULT 0,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  undone_at DATETIME NULL,
  undone_by INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE invoice_payments ADD COLUMN batch_id INT UNSIGNED NULL, ADD INDEX idx_batch (batch_id);
