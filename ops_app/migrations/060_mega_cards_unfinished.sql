-- Mega Cards: unfinished checkouts. Records when a parent left the payment page and when staff emailed them a reminder.

ALTER TABLE mega_card_orders ADD COLUMN abandoned_at DATETIME NULL AFTER collected_at, ADD COLUMN reminded_at DATETIME NULL AFTER abandoned_at, ADD COLUMN reminder_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER reminded_at;

UPDATE mega_card_orders SET abandoned_at = created_at WHERE status = 'cancelled' AND abandoned_at IS NULL AND staff_note LIKE '%Left the Stripe page without paying.%';
