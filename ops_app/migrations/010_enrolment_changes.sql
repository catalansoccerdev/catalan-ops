-- Moving, removing and "not renewing" for a child's place in a class
ALTER TABLE enrolments
  ADD COLUMN left_reason VARCHAR(255) NULL AFTER left_on,
  ADD COLUMN moved_to INT UNSIGNED NULL AFTER left_reason,
  ADD COLUMN not_renewing TINYINT(1) NOT NULL DEFAULT 0 AFTER moved_to,
  ADD COLUMN not_renewing_reason VARCHAR(255) NULL AFTER not_renewing,
  ADD COLUMN not_renewing_on DATE NULL AFTER not_renewing_reason,
  ADD INDEX idx_not_renewing (not_renewing);
