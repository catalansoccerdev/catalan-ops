-- Staff holidays and sickness, replacing the TERM HOLIDAY ALLOCATION AND SICKNESS tab. The rota warns when someone on it is booked off
CREATE TABLE staff_leave (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    staff_id INT UNSIGNED NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    kind ENUM('holiday','sickness','other') NOT NULL DEFAULT 'holiday',
    note VARCHAR(255) NULL,
    source ENUM('manual','sheet') NOT NULL DEFAULT 'manual',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_dates (starts_on, ends_on),
    INDEX idx_staff (staff_id, starts_on),
    CONSTRAINT fk_leave_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
