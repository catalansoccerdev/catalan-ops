-- Mega Cards: all Leeds United cards in one group (special editions first, then the current squad, then the legends).

UPDATE mega_cards SET sort_order = sort_order + 1000 WHERE section_id = (SELECT id FROM mega_card_sections WHERE name = 'Leeds United' ORDER BY id LIMIT 1);

UPDATE mega_cards SET sort_order = sort_order + 2000, section_id = (SELECT id FROM mega_card_sections WHERE name = 'Leeds United' ORDER BY id LIMIT 1) WHERE section_id = (SELECT id FROM mega_card_sections WHERE name = 'Leeds United Legends' ORDER BY id LIMIT 1) AND EXISTS (SELECT 1 FROM mega_card_sections WHERE name = 'Leeds United');

UPDATE mega_cards SET section_id = (SELECT id FROM mega_card_sections WHERE name = 'Leeds United' ORDER BY id LIMIT 1) WHERE section_id = (SELECT id FROM mega_card_sections WHERE name = 'Leeds United Special Editions' ORDER BY id LIMIT 1) AND EXISTS (SELECT 1 FROM mega_card_sections WHERE name = 'Leeds United');

UPDATE mega_card_sections SET sort_order = (SELECT so FROM (SELECT sort_order AS so FROM mega_card_sections WHERE name = 'Leeds United Special Editions' ORDER BY id LIMIT 1) x) WHERE name = 'Leeds United' AND EXISTS (SELECT 1 FROM (SELECT id FROM mega_card_sections WHERE name = 'Leeds United Special Editions') y);

DELETE FROM mega_card_sections WHERE name IN ('Leeds United Special Editions', 'Leeds United Legends') AND id NOT IN (SELECT section_id FROM (SELECT DISTINCT section_id FROM mega_cards WHERE section_id IS NOT NULL) z);
