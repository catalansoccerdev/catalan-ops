-- Mega Cards: the Christmas collector card shop (public page on catalansoccer.com/megacards,
-- admin in Ops for Ben and Ollie2).

CREATE TABLE IF NOT EXISTS mega_card_sections (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mega_cards (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  section_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL DEFAULT '',
  subtitle VARCHAR(120) NOT NULL DEFAULT '',
  image VARCHAR(190) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_mega_cards_section (section_id, sort_order),
  CONSTRAINT fk_mega_cards_section FOREIGN KEY (section_id) REFERENCES mega_card_sections (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mega_card_settings (
  setting_key VARCHAR(60) NOT NULL,
  setting_value TEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mega_card_orders (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  ref VARCHAR(20) NOT NULL,
  parent_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(40) NULL,
  child_name VARCHAR(120) NOT NULL,
  class_text VARCHAR(120) NULL,
  handover ENUM('parent','child') NOT NULL DEFAULT 'parent',
  status ENUM('awaiting_payment','paid','printed','collected','cancelled') NOT NULL DEFAULT 'awaiting_payment',
  card_count INT UNSIGNED NOT NULL DEFAULT 0,
  unit_price_pence INT UNSIGNED NOT NULL,
  total_pence INT UNSIGNED NOT NULL,
  stripe_session_id VARCHAR(255) NULL,
  stripe_payment_intent VARCHAR(255) NULL,
  paid_at DATETIME NULL,
  printed_at DATETIME NULL,
  collected_at DATETIME NULL,
  staff_note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mega_card_orders_ref (ref),
  KEY idx_mega_card_orders_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mega_card_order_items (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id INT UNSIGNED NOT NULL,
  card_id INT UNSIGNED NULL,
  card_name VARCHAR(120) NOT NULL,
  card_subtitle VARCHAR(120) NOT NULL DEFAULT '',
  section_name VARCHAR(80) NULL,
  qty INT UNSIGNED NOT NULL,
  unit_price_pence INT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY idx_mega_card_items_order (order_id),
  CONSTRAINT fk_mega_card_items_order FOREIGN KEY (order_id) REFERENCES mega_card_orders (id) ON DELETE CASCADE,
  CONSTRAINT fk_mega_card_items_card FOREIGN KEY (card_id) REFERENCES mega_cards (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
