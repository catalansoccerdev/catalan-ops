-- Aircall: every call made or received through Aircall, sent to /api/aircall by Aircall's webhook.
-- Calls matched to a family are also written to `calls`, so they show on the family page and in staff dashboards.
ALTER TABLE calls
    ADD COLUMN aircall_id BIGINT NULL,
    ADD COLUMN direction VARCHAR(10) NULL,
    ADD COLUMN talk_seconds INT NULL,
    ADD UNIQUE KEY uq_calls_aircall (aircall_id);

CREATE TABLE IF NOT EXISTS aircall_calls (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    aircall_id BIGINT NOT NULL,
    direction VARCHAR(10) NULL,
    status VARCHAR(20) NULL,
    missed_reason VARCHAR(40) NULL,
    number VARCHAR(40) NULL,
    phone10 VARCHAR(10) NULL,
    line_name VARCHAR(120) NULL,
    started_at DATETIME NULL,
    answered_at DATETIME NULL,
    ended_at DATETIME NULL,
    talk_seconds INT NULL,
    agent_name VARCHAR(120) NULL,
    agent_email VARCHAR(190) NULL,
    user_id INT UNSIGNED NULL,
    family_id INT UNSIGNED NULL,
    call_id INT UNSIGNED NULL,
    tags VARCHAR(255) NULL,
    comments TEXT NULL,
    voicemail TINYINT(1) NOT NULL DEFAULT 0,
    recorded TINYINT(1) NOT NULL DEFAULT 0,
    asset_url VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_ac_aircall (aircall_id),
    INDEX idx_ac_started (started_at),
    INDEX idx_ac_phone (phone10),
    INDEX idx_ac_family (family_id),
    INDEX idx_ac_user (user_id, started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aircall_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    event VARCHAR(60) NULL,
    aircall_id BIGINT NULL,
    ok TINYINT(1) NOT NULL DEFAULT 1,
    note VARCHAR(255) NULL,
    INDEX idx_ae_received (received_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
