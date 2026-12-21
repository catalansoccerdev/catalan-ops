-- Who can see full financial figures (Direct Debit totals, paid invoices). Switched on per person under Admin → Staff logins.
ALTER TABLE users ADD COLUMN finance_access TINYINT(1) NOT NULL DEFAULT 0;
