-- All classes run at Kirkstall: venues are no longer tracked
ALTER TABLE programmes DROP FOREIGN KEY fk_prog_venue;
ALTER TABLE programmes DROP INDEX idx_venue;
ALTER TABLE programmes DROP COLUMN venue_id;
DROP TABLE venues;
