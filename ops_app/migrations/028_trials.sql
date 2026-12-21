-- Trial places: a child booked in for a trial session sits in the class as a trialist (counts towards the class limit, no invoice)
ALTER TABLE enrolments
  ADD COLUMN trial TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN trial_on DATE NULL,
  ADD INDEX idx_trial (trial);
