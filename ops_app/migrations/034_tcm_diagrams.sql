-- Diagrams brought across from The Coaching Manual, converted to the session catalogue format. Sessions refer to them on import.
CREATE TABLE tcm_diagrams (
tcm_id INT UNSIGNED PRIMARY KEY,
data MEDIUMTEXT NOT NULL,
updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
