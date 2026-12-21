-- "Hot lead" tag on a family. Set from the family page, or automatically when a call is logged as Hot Lead.
ALTER TABLE families ADD COLUMN hot_lead TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE families ADD INDEX idx_hot_lead (hot_lead);
UPDATE families f
  JOIN calls c ON c.family_id = f.id
  JOIN (SELECT family_id, MAX(called_at) AS m FROM calls GROUP BY family_id) last ON last.family_id = c.family_id AND last.m = c.called_at
  SET f.hot_lead = 1
  WHERE c.outcome = 'Hot Lead';
