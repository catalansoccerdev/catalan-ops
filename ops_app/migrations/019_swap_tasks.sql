-- Each swap request gets a task on the Swap requests board, ticked off when the swap is made
ALTER TABLE swap_requests ADD COLUMN task_id INT UNSIGNED NULL;
