-- Catalan Dream Team (1 Dec 2026): printed cards by player, and Ballon d'Or cards.
-- Printed cards are one design per player: dt_codes.player_id says which player. design_id stays empty until the card is
-- claimed, when the version is picked (cardsapp/dream.php dtd_scan_roll) and kept in design_id, so a card taken back in Ops
-- and added again gives the same version. Codes for single cards (design_id) and packs (pack) work as before.
ALTER TABLE dt_codes
  ADD COLUMN player_id INT UNSIGNED NULL AFTER design_id,
  ADD KEY idx_dt_code_player (player_id),
  ADD CONSTRAINT fk_dt_code_player FOREIGN KEY (player_id) REFERENCES dt_players (id);

-- Ballon d'Or cards: only from the lucky card in Legend packs. Never printed, never given at scan or by an upgrade.
ALTER TABLE dt_designs
  MODIFY rarity ENUM('common', 'rare', 'elite', 'legend', 'potw', 'ballon') NOT NULL DEFAULT 'common';

-- The Legend pack's lucky card: Elite 69, Legend 30, Ballon d'Or 1 (only if the odds are still the old default).
-- Scan odds (dt_scan_odds_3 = 75,20,5 and dt_scan_odds_2 = 80,20) use the defaults in dream.php until changed on the Coins tab.
UPDATE settings SET v = 'elite:69,legend:30,ballon:1' WHERE k = 'dt_shop_legend_odds' AND v = 'elite:70,legend:30';
