-- Each person's own dashboard: which job preset they use and which panels they've switched on
ALTER TABLE users ADD COLUMN dash_preset VARCHAR(20) NULL;
ALTER TABLE users ADD COLUMN dash_panels TEXT NULL;
UPDATE users SET dash_preset = 'accounts' WHERE name LIKE 'Ollie Clarke%';
UPDATE users SET dash_preset = 'sales' WHERE name LIKE 'Olly Blanchflower%' OR name LIKE 'Maki%';
UPDATE users SET dash_preset = 'overview' WHERE name LIKE 'Ben %' OR name = 'Ben';
