-- Camps, moved in from the old Camp CRM (_team). legacy_id columns hold the old idx so the copy can be re-run
CREATE TABLE IF NOT EXISTS camps (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_id INT NULL,
    title VARCHAR(120) NOT NULL,
    live TINYINT(1) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_camp_legacy (legacy_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_weeks (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    camp_id INT UNSIGNED NOT NULL,
    week_start DATE NOT NULL,
    UNIQUE KEY uq_camp_week (camp_id, week_start),
    INDEX idx_week_start (week_start),
    CONSTRAINT fk_cw_camp FOREIGN KEY (camp_id) REFERENCES camps(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_closed_dates (
    day DATE NOT NULL PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_bookings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_id INT NULL,
    day DATE NOT NULL,
    child_id INT UNSIGNED NULL,
    family_id INT UNSIGNED NULL,
    addon_am TINYINT(1) NOT NULL DEFAULT 0,
    addon_pm TINYINT(1) NOT NULL DEFAULT 0,
    cancelled TINYINT(1) NOT NULL DEFAULT 0,
    paid DECIMAL(8,2) NOT NULL DEFAULT 0,
    pay_method VARCHAR(10) NULL,
    paid_when VARCHAR(10) NULL,
    arrived_at DATETIME NULL,
    free_gift TINYINT(1) NOT NULL DEFAULT 0,
    had_lunch TINYINT(1) NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NULL,
    UNIQUE KEY uq_cb_legacy (legacy_id),
    INDEX idx_cb_day (day),
    INDEX idx_cb_child (child_id),
    INDEX idx_cb_family (family_id),
    CONSTRAINT fk_cb_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE SET NULL,
    CONSTRAINT fk_cb_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_ledger (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_id INT NULL,
    family_id INT UNSIGNED NULL,
    child_id INT UNSIGNED NULL,
    booking_id INT UNSIGNED NULL,
    at DATETIME NOT NULL,
    items TEXT NULL,
    value DECIMAL(10,2) NOT NULL DEFAULT 0,
    method VARCHAR(20) NULL,
    user_id INT UNSIGNED NULL,
    UNIQUE KEY uq_cl_legacy (legacy_id),
    INDEX idx_cl_family (family_id),
    INDEX idx_cl_at (at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_cancel_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_id BIGINT NULL,
    family_id INT UNSIGNED NULL,
    logged_at DATETIME NULL,
    booking_day DATE NULL,
    charge DECIMAL(8,2) NOT NULL DEFAULT 0,
    note TEXT NULL,
    UNIQUE KEY uq_ccl_legacy (legacy_id),
    INDEX idx_ccl_family (family_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_vouchers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_id INT NULL,
    family_id INT UNSIGNED NULL,
    issued_on DATE NULL,
    credit_total DECIMAL(8,2) NOT NULL DEFAULT 0,
    days_purchased TINYINT UNSIGNED NOT NULL DEFAULT 0,
    rate_per_day DECIMAL(6,2) NOT NULL DEFAULT 0,
    notes TEXT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cv_legacy (legacy_id),
    INDEX idx_cv_family (family_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_pos_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20) NOT NULL,
    title VARCHAR(60) NOT NULL,
    cost DECIMAL(8,2) NOT NULL DEFAULT 0,
    class TINYINT NOT NULL DEFAULT 1,
    sort INT NOT NULL DEFAULT 0,
    UNIQUE KEY uq_cpi_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_day_settings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    legacy_id INT NULL,
    day DATE NOT NULL,
    type INT NOT NULL DEFAULT 0,
    name VARCHAR(40) NOT NULL,
    text_value VARCHAR(100) NULL,
    num_value DECIMAL(10,2) NULL,
    long_value BIGINT NULL,
    UNIQUE KEY uq_cds_legacy (legacy_id),
    INDEX idx_cds_day (day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_customer_map (
    legacy_id INT NOT NULL PRIMARY KEY,
    family_id INT UNSIGNED NOT NULL,
    credit DECIMAL(10,2) NOT NULL DEFAULT 0,
    matched_by VARCHAR(10) NOT NULL DEFAULT 'new',
    INDEX idx_ccm_family (family_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS camp_player_map (
    legacy_id INT NOT NULL PRIMARY KEY,
    child_id INT UNSIGNED NOT NULL,
    matched_by VARCHAR(10) NOT NULL DEFAULT 'new',
    INDEX idx_cpm_child (child_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE camp_bookings ADD COLUMN absent TINYINT(1) NOT NULL DEFAULT 0 AFTER arrived_at;

ALTER TABLE families
    ADD COLUMN camp_credit DECIMAL(10,2) NOT NULL DEFAULT 0,
    ADD COLUMN medical_consent_at DATETIME NULL,
    ADD COLUMN camp_terms_at DATETIME NULL,
    ADD COLUMN camp_risk TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN voucher_payer TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN childcare_vouchers TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN camp_notes TEXT NULL;

ALTER TABLE children
    ADD COLUMN camp_member TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN camp_skill TINYINT NOT NULL DEFAULT 0,
    ADD COLUMN camp_prizes INT NOT NULL DEFAULT 0,
    ADD COLUMN camp_last_prize DATE NULL,
    ADD COLUMN camp_raffle_win DATE NULL,
    ADD COLUMN camp_notes TEXT NULL;
