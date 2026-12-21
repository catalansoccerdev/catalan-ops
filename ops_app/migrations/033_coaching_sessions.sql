-- Session catalogue: coaching sessions grouped by topic and age group, each with stages (progressions) and pitch diagrams.
CREATE TABLE session_topics (
id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
name VARCHAR(80) NOT NULL,
sort_order INT NOT NULL DEFAULT 0,
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
UNIQUE KEY uq_session_topic_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE coaching_sessions (
id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
topic_id INT UNSIGNED NULL,
title VARCHAR(150) NOT NULL,
subtitle VARCHAR(150) NULL,
age_groups VARCHAR(100) NOT NULL DEFAULT '',
ages_label VARCHAR(40) NULL,
minutes SMALLINT UNSIGNED NULL,
players VARCHAR(40) NULL,
area VARCHAR(60) NULL,
equipment VARCHAR(255) NULL,
summary TEXT NULL,
status VARCHAR(10) NOT NULL DEFAULT 'draft',
created_by INT UNSIGNED NULL,
updated_by INT UNSIGNED NULL,
created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
INDEX idx_cs_topic (topic_id, status),
CONSTRAINT fk_cs_topic FOREIGN KEY (topic_id) REFERENCES session_topics(id) ON DELETE SET NULL,
CONSTRAINT fk_cs_created FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
CONSTRAINT fk_cs_updated FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE session_stages (
id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
session_id INT UNSIGNED NOT NULL,
position SMALLINT UNSIGNED NOT NULL DEFAULT 0,
title VARCHAR(120) NOT NULL,
word VARCHAR(40) NULL,
minutes SMALLINT UNSIGNED NULL,
description TEXT NULL,
cue TEXT NULL,
questions TEXT NULL,
diagram MEDIUMTEXT NULL,
INDEX idx_ss_session (session_id, position),
CONSTRAINT fk_ss_session FOREIGN KEY (session_id) REFERENCES coaching_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
