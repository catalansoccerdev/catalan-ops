-- Online class booking: parents book a class on the website, a £10 hold is placed on their card (Stripe),
-- and staff confirm (charge) or cancel (release) it in Ops.
ALTER TABLE programmes
  ADD COLUMN online_booking TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN age_label VARCHAR(60) NULL,
  ADD COLUMN public_note VARCHAR(255) NULL,
  ADD COLUMN confirm_info TEXT NULL;

CREATE TABLE online_bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ref CHAR(20) NOT NULL UNIQUE,
  status ENUM('details','checkout','held','confirmed','cancelled','expired','abandoned') NOT NULL DEFAULT 'details',
  parent_name VARCHAR(190) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  postcode VARCHAR(20) NULL,
  emergency_name VARCHAR(190) NULL,
  emergency_phone VARCHAR(40) NULL,
  photo_consent TINYINT(1) NOT NULL DEFAULT 0,
  family_id INT UNSIGNED NULL,
  fee DECIMAL(10,2) NOT NULL DEFAULT 10.00,
  stripe_session VARCHAR(120) NULL,
  stripe_pi VARCHAR(120) NULL,
  checkout_url TEXT NULL,
  checkout_until DATETIME NULL,
  held_at DATETIME NULL,
  confirmed_at DATETIME NULL,
  confirmed_by INT UNSIGNED NULL,
  captured DECIMAL(10,2) NULL,
  cancelled_at DATETIME NULL,
  cancelled_by INT UNSIGNED NULL,
  cancel_reason VARCHAR(255) NULL,
  balance_done TINYINT(1) NOT NULL DEFAULT 0,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_status (status, updated_at),
  INDEX idx_family (family_id),
  INDEX idx_pi (stripe_pi),
  CONSTRAINT fk_ob_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE online_booking_children (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  booking_id INT UNSIGNED NOT NULL,
  removed TINYINT(1) NOT NULL DEFAULT 0,
  first_name VARCHAR(120) NOT NULL,
  last_name VARCHAR(120) NULL,
  date_of_birth DATE NOT NULL,
  age_group VARCHAR(60) NULL,
  medical TEXT NULL,
  programme_id INT UNSIGNED NULL,
  first_session DATE NULL,
  child_id INT UNSIGNED NULL,
  enrolment_id INT UNSIGNED NULL,
  invoice_id INT UNSIGNED NULL,
  INDEX idx_booking (booking_id),
  INDEX idx_prog (programme_id),
  CONSTRAINT fk_obc_booking FOREIGN KEY (booking_id) REFERENCES online_bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_obc_prog FOREIGN KEY (programme_id) REFERENCES programmes(id) ON DELETE SET NULL,
  CONSTRAINT fk_obc_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (k, v) VALUES
  ('booking_groups', "Ninos | 4-5 | MINI\nSuper Ninos | 6-8 | SUPER\nMaestros | 9-16 | MAESTRO"),
  ('booking_fee', '10.00'),
  ('booking_max', '14'),
  ('booking_from', 'bookings@catalansoccer.com');
