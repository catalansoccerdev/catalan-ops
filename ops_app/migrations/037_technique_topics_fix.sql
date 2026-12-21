-- Technique guides imported into topics that already held sessions: give the guides their own technique topics
UPDATE session_topics SET kind = 'session' WHERE name IN ('Passing', 'Shooting & Finishing', 'Ball Mastery & Skills');
INSERT INTO session_topics (name, kind, sort_order) SELECT 'Passing Technique', 'technique', COALESCE(MAX(sort_order), 0) + 10 FROM session_topics;
INSERT INTO session_topics (name, kind, sort_order) SELECT 'Shooting Technique', 'technique', COALESCE(MAX(sort_order), 0) + 10 FROM session_topics;
INSERT INTO session_topics (name, kind, sort_order) SELECT 'Ball Mastery Technique', 'technique', COALESCE(MAX(sort_order), 0) + 10 FROM session_topics;
UPDATE coaching_sessions s JOIN session_topics t ON t.id = s.topic_id AND t.name = 'Passing' JOIN session_topics n ON n.name = 'Passing Technique' SET s.topic_id = n.id WHERE s.video_url IS NOT NULL;
UPDATE coaching_sessions s JOIN session_topics t ON t.id = s.topic_id AND t.name = 'Shooting & Finishing' JOIN session_topics n ON n.name = 'Shooting Technique' SET s.topic_id = n.id WHERE s.video_url IS NOT NULL;
UPDATE coaching_sessions s JOIN session_topics t ON t.id = s.topic_id AND t.name = 'Ball Mastery & Skills' JOIN session_topics n ON n.name = 'Ball Mastery Technique' SET s.topic_id = n.id WHERE s.video_url IS NOT NULL;
