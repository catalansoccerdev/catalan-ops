-- 6B invoice exports have no single unique id: rows are keyed by "Ref" + "Parent Ref"
ALTER TABLE invoices ADD COLUMN legacy_key VARCHAR(60) NULL;
ALTER TABLE invoices ADD UNIQUE KEY uq_legacy_key (legacy_key);
