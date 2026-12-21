-- Family details sidebar (6B-style): tariff, preferred days, payment type, card, who added the family
ALTER TABLE families
  ADD COLUMN tariff VARCHAR(60) NULL,
  ADD COLUMN pref_days VARCHAR(100) NULL,
  ADD COLUMN pay_type VARCHAR(4) NULL,
  ADD COLUMN pays_card TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN created_by INT UNSIGNED NULL;
