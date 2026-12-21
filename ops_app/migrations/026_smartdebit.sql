-- Smart Debit imports: where a payment came from and the Smart Debit line it was for, so re-uploads aren't recorded twice.
ALTER TABLE invoice_payments ADD COLUMN source VARCHAR(20) NULL, ADD COLUMN ext_ref VARCHAR(80) NULL, ADD INDEX idx_ip_ext (ext_ref);
ALTER TABLE dd_failures ADD COLUMN ext_ref VARCHAR(80) NULL, ADD INDEX idx_ddf_ext (ext_ref);
