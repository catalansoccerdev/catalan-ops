-- A note can be marked as a conversation on WhatsApp (shows the WhatsApp logo in the comms record)
ALTER TABLE notes ADD COLUMN whatsapp TINYINT(1) NOT NULL DEFAULT 0;
