-- Catalan Dream Team: each child picks a formation for their starting eleven (24 Nov 2026).
-- Blank means the default, 4-3-3 (cardsapp/dream.php DTD_FORMATION).
ALTER TABLE dt_profiles ADD COLUMN formation VARCHAR(8) NULL AFTER avatar;
