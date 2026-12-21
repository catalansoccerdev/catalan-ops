-- Dream Team parents' app lives at www.catalansoccer.com/cards (Matt, 14 Nov 2026), so printed QR codes open
-- https://www.catalansoccer.com/cards/c/<code>. Ops reads this for the printer file (dtc_app_url).
INSERT INTO settings (k, v) VALUES ('dt_app_url', 'https://www.catalansoccer.com/cards')
ON DUPLICATE KEY UPDATE v = VALUES(v);
