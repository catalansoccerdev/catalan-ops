-- A sale can now enrol the child and raise the invoice in one step. Link the sale to what it created
ALTER TABLE sales ADD COLUMN enrolment_id INT UNSIGNED NULL AFTER programme_id;
ALTER TABLE sales ADD COLUMN invoice_id INT UNSIGNED NULL AFTER enrolment_id;
ALTER TABLE sales ADD CONSTRAINT fk_sale_enrolment FOREIGN KEY (enrolment_id) REFERENCES enrolments(id) ON DELETE SET NULL;
ALTER TABLE sales ADD CONSTRAINT fk_sale_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL;
