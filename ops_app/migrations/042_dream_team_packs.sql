-- Dream Team packs (14 Nov 2026): one printed code opens a pack of cards, picked when a parent claims it.
-- dt_codes.pack lists the rarity of each card in the pack, e.g. common,rare,legend. Card codes leave it empty and keep design_id.
ALTER TABLE dt_codes MODIFY design_id INT UNSIGNED NULL, ADD COLUMN pack VARCHAR(60) NULL AFTER design_id;

-- A claimed pack adds one collection row per card, numbered by pack_slot from 1 (single cards stay 0).
-- So one code can now have several rows, but never two in the same slot.
ALTER TABLE dt_collection ADD COLUMN pack_slot TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER code_id, ADD UNIQUE KEY uq_dt_coll_code_slot (code_id, pack_slot), DROP INDEX uq_dt_coll_code;
