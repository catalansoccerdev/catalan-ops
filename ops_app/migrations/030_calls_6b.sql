-- Call history copied from 6B: who made the call (6B staff name) and the 6B note it came from (so it's never copied twice)
ALTER TABLE calls
  ADD COLUMN caller_name VARCHAR(80) NULL,
  ADD COLUMN source_ref VARCHAR(40) NULL,
  ADD UNIQUE INDEX uq_call_source (source_ref);
