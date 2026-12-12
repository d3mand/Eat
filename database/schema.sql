CREATE TABLE IF NOT EXISTS orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_number VARCHAR(40) NOT NULL,
    customer_name VARCHAR(160) NOT NULL,
    customer_phone VARCHAR(60) NOT NULL,
    customer_email VARCHAR(190) NULL,
    notes TEXT NULL,
    menu_title VARCHAR(255) NOT NULL,
    total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    status ENUM('new','accepted','preparing','ready','completed','cancelled') NOT NULL DEFAULT 'new',
    email_status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    email_error TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_orders_order_number (order_number),
    KEY idx_orders_created_at (created_at),
    KEY idx_orders_status (status),
    KEY idx_orders_email_status (email_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    product_id VARCHAR(100) NOT NULL,
    item_kind ENUM('product','addon') NOT NULL,
    item_name VARCHAR(220) NOT NULL,
    parent_name VARCHAR(220) NULL,
    quantity INT UNSIGNED NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    line_total DECIMAL(10,2) NOT NULL,
    PRIMARY KEY (id),
    KEY idx_order_items_order (order_id),
    CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Централно меню, достъпно еднакво за всички посетители.
CREATE TABLE IF NOT EXISTS menu_settings (
    id TINYINT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    subtitle TEXT NULL,
    deadline TEXT NULL,
    contact TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menu_products (
    id VARCHAR(100) NOT NULL,
    name VARCHAR(220) NOT NULL,
    weight VARCHAR(100) NULL,
    price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    category VARCHAR(120) NULL,
    description TEXT NULL,
    image LONGTEXT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_menu_products_active_sort (active, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS menu_addons (
    id VARCHAR(100) NOT NULL,
    product_id VARCHAR(100) NOT NULL,
    label VARCHAR(220) NOT NULL,
    price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_menu_addons_product_sort (product_id, sort_order),
    CONSTRAINT fk_menu_addons_product FOREIGN KEY (product_id) REFERENCES menu_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_auth (
    id TINYINT UNSIGNED NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS site_content (
    id TINYINT UNSIGNED NOT NULL,
    eyebrow VARCHAR(255) NOT NULL,
    heading VARCHAR(255) NOT NULL,
    intro VARCHAR(600) NOT NULL,
    footer_note VARCHAR(600) NOT NULL,
    banner LONGTEXT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
