-- Individual payments against an invoice, so part payments are recorded one by one.
-- Invoices imported from 6B keep their paid_amount; payments recorded in Ops add to it.
CREATE TABLE invoice_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT UNSIGNED NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  paid_on DATE NOT NULL,
  method VARCHAR(30) NULL,
  note VARCHAR(255) NULL,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_invoice (invoice_id),
  CONSTRAINT fk_pay_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE invoices ADD COLUMN description VARCHAR(255) NULL AFTER enrolment_id;
ALTER TABLE invoices ADD COLUMN updated_at DATETIME NULL;
ALTER TABLE invoices ADD INDEX idx_issued (issued_on);
