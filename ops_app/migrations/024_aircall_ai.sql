-- Aircall AI Assist results per call (summary, topics, sentiment, action items).
ALTER TABLE aircall_calls
    ADD COLUMN ai_summary TEXT NULL,
    ADD COLUMN ai_topics VARCHAR(500) NULL,
    ADD COLUMN ai_sentiment VARCHAR(40) NULL,
    ADD COLUMN ai_actions TEXT NULL;
