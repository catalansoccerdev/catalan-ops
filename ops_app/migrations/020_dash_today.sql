-- New "What I've done today" panel (everyone) and "Team today" (overview): switch them on for people who already customised their panels
UPDATE users SET dash_panels = CONCAT('["today",', SUBSTRING(dash_panels, 2)) WHERE dash_panels LIKE '["%' AND dash_panels NOT LIKE '%"today"%';
UPDATE users SET dash_panels = '["today"]' WHERE dash_panels = '[]';
UPDATE users SET dash_panels = CONCAT('["today","team_today",', SUBSTRING(dash_panels, 10)) WHERE dash_preset = 'overview' AND dash_panels LIKE '["today",%' AND dash_panels NOT LIKE '%"team_today"%';
