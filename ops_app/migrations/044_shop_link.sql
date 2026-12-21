-- Online shop (catalansoccer.com/shop) joined to Ops Kit, 17 Nov 2026.
-- Ops is the master for kit products, prices and stock; the shop reads them and sends its paid orders here.

-- Kids' price (for Y sizes) and the link to the shop's product (its slug). bundle = shop bundle (no stock of its own).
ALTER TABLE products
  ADD COLUMN youth_price DECIMAL(10,2) NULL AFTER price,
  ADD COLUMN shop_slug VARCHAR(80) NULL,
  ADD COLUMN is_bundle TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN sort_order INT NOT NULL DEFAULT 0,
  ADD UNIQUE KEY uq_shop_slug (shop_slug);

-- Where a kit order came from (ops = staff, shop = online shop) and which shop order / bundle it belongs to.
ALTER TABLE kit_orders
  ADD COLUMN source VARCHAR(10) NOT NULL DEFAULT 'ops',
  ADD COLUMN shop_order_id INT UNSIGNED NULL,
  ADD COLUMN bundle VARCHAR(120) NULL,
  ADD INDEX idx_shop_order (shop_order_id);

-- Paid online shop orders, written by the shop when Stripe confirms payment.
-- new = not looked at yet; matched = on a family's account (kit orders + paid invoice); unmatched = on the To match list.
CREATE TABLE shop_orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shop_order_id INT UNSIGNED NOT NULL,
  stripe_session VARCHAR(120) NULL,
  customer_name VARCHAR(190) NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(40) NULL,
  player_name VARCHAR(120) NULL,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  items TEXT NOT NULL,
  paid_at DATETIME NULL,
  status ENUM('new','matched','unmatched') NOT NULL DEFAULT 'new',
  family_id INT UNSIGNED NULL,
  invoice_id INT UNSIGNED NULL,
  matched_by INT UNSIGNED NULL,
  processed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_shop_order (shop_order_id),
  INDEX idx_status (status, created_at),
  CONSTRAINT fk_shoporder_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
