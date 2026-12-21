-- Catalan Dream Team (3 Dec 2026): printed Player of the Week cards, and coins only from the register.
-- A printed card with potw = 1 is a Player of the Week card: the player's front with a Player of the Week band, and a
-- guaranteed Prime or Legend when it's claimed (cardsapp/dream.php dtd_scan_table): with 3 versions Prime 80 / Legend 20
-- (setting dt_scan_odds_potw, default in dream.php), with 2 versions always Prime. Only players with 2+ versions are printed.
ALTER TABLE dt_codes
  ADD COLUMN potw TINYINT(1) NOT NULL DEFAULT 0 AFTER player_id;

-- Player of the Week on the register gives coins only (Matt, 3 Dec 2026): no digital bonus card to open in the app.
-- Set dt_potw_cards to '1' to bring the bonus card back.
INSERT INTO settings (k, v) VALUES ('dt_potw_cards', '0')
ON DUPLICATE KEY UPDATE v = VALUES(v);
