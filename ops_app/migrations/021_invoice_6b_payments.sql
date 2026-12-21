-- Each payment line from the 6B invoices export (Payment 1, Payment 2 and so on), refreshed on every import
CREATE TABLE IF NOT EXISTS invoice_6b_payments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT UNSIGNED NOT NULL,
    n TINYINT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    paid_on DATE NULL,
    method VARCHAR(30) NULL,
    UNIQUE KEY uq_inv_n (invoice_id, n),
    CONSTRAINT fk_6bpay_inv FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
