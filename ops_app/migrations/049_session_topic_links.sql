-- Extra topics (23 Nov 2026): a session keeps its main topic and can also show in other topics, e.g. 1v1s.
CREATE TABLE session_topic_links (
  session_id INT UNSIGNED NOT NULL,
  topic_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (session_id, topic_id),
  INDEX idx_stl_topic (topic_id),
  CONSTRAINT fk_stl_session FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_stl_topic FOREIGN KEY (topic_id) REFERENCES session_topics(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO session_topics (name, sort_order, kind) VALUES ('1v1s', 0, 'session')
  ON DUPLICATE KEY UPDATE kind = 'session';

INSERT IGNORE INTO session_topic_links (session_id, topic_id)
  SELECT s.id, t.id FROM coaching_sessions s JOIN session_topics t ON t.name = '1v1s'
  WHERE s.id IN (8, 9, 10, 11, 12, 16, 17, 19, 23, 28, 30, 31, 39, 40, 43, 47, 49, 53, 55, 62, 68, 72, 73, 74, 76, 77, 78, 99, 100, 101, 108, 110, 117, 119) AND (s.topic_id IS NULL OR s.topic_id <> t.id);
