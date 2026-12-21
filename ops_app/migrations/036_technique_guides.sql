-- Technique guides: topics can be a session topic or a technique topic; guides carry a YouTube video.
ALTER TABLE session_topics ADD COLUMN kind ENUM('session','technique') NOT NULL DEFAULT 'session' AFTER name;
ALTER TABLE coaching_sessions ADD COLUMN video_url VARCHAR(255) NULL AFTER summary;
