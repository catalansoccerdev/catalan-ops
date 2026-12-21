-- Tags on families and children, like the NEW and GPS tags in 6B. source is 6b for tags that came from a 6B import
CREATE TABLE tags (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(60) NOT NULL UNIQUE,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE taggings (
    tag_id INT UNSIGNED NOT NULL,
    related_type ENUM('family','child') NOT NULL,
    related_id INT UNSIGNED NOT NULL,
    source VARCHAR(10) NOT NULL DEFAULT 'ops',
    user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tag_id, related_type, related_id),
    INDEX idx_related (related_type, related_id),
    CONSTRAINT fk_tagging_tag FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Family credit ledger. Positive rows add credit, negative rows use it up (applied to an invoice)
CREATE TABLE family_credits (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    reason VARCHAR(255) NULL,
    invoice_id INT UNSIGNED NULL,
    payment_id INT UNSIGNED NULL,
    enrolment_id INT UNSIGNED NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_family (family_id, created_at),
    INDEX idx_payment (payment_id),
    INDEX idx_enrolment (enrolment_id),
    CONSTRAINT fk_credit_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kit and merchandise: products, stock per size, and orders for families
CREATE TABLE products (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    category VARCHAR(60) NULL,
    price DECIMAL(10,2) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE product_stock (
    product_id INT UNSIGNED NOT NULL,
    size VARCHAR(30) NOT NULL DEFAULT '',
    quantity INT NOT NULL DEFAULT 0,
    PRIMARY KEY (product_id, size),
    CONSTRAINT fk_stock_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE kit_orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    family_id INT UNSIGNED NULL,
    child_id INT UNSIGNED NULL,
    product_id INT UNSIGNED NOT NULL,
    size VARCHAR(30) NOT NULL DEFAULT '',
    quantity INT UNSIGNED NOT NULL DEFAULT 1,
    price DECIMAL(10,2) NULL,
    status ENUM('ordered','ready','collected','cancelled') NOT NULL DEFAULT 'ordered',
    stock_taken TINYINT(1) NOT NULL DEFAULT 0,
    paid TINYINT(1) NOT NULL DEFAULT 0,
    invoice_id INT UNSIGNED NULL,
    note VARCHAR(255) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ready_at DATETIME NULL,
    collected_at DATETIME NULL,
    INDEX idx_status (status, created_at),
    INDEX idx_family (family_id),
    CONSTRAINT fk_kit_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
    CONSTRAINT fk_kit_family FOREIGN KEY (family_id) REFERENCES families(id) ON DELETE SET NULL,
    CONSTRAINT fk_kit_child FOREIGN KEY (child_id) REFERENCES children(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
