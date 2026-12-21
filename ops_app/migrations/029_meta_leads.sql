-- Meta (Facebook/Instagram) lead ads: each lead is logged in web_enquiries once, keyed by Meta's lead id
ALTER TABLE web_enquiries
  ADD COLUMN meta_lead_id VARCHAR(40) NULL,
  ADD UNIQUE INDEX uq_meta_lead (meta_lead_id);
