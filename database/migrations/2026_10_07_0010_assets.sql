CREATE TABLE IF NOT EXISTS assets (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 asset_code VARCHAR(60) NOT NULL, name VARCHAR(190) NOT NULL, category_id INT UNSIGNED NOT NULL,
 serial_no VARCHAR(100) NULL, brand VARCHAR(100) NULL, model VARCHAR(100) NULL, location VARCHAR(190) NOT NULL,
 custodian_user_id INT UNSIGNED NULL, purchase_date DATE NULL, purchase_value DECIMAL(15,2) NULL,
 vendor_id INT UNSIGNED NULL, warranty_until DATE NULL, next_maintenance_at DATE NULL, status VARCHAR(30) NOT NULL DEFAULT 'active', notes TEXT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_code VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN asset_code ELSE NULL END) STORED,
 UNIQUE KEY uq_asset_code (active_code), KEY idx_asset_name (name), KEY idx_asset_maintenance (next_maintenance_at), KEY idx_asset_warranty (warranty_until),
 CONSTRAINT fk_asset_category FOREIGN KEY (category_id) REFERENCES asset_categories(id),
 CONSTRAINT fk_asset_custodian FOREIGN KEY (custodian_user_id) REFERENCES users(id),
 CONSTRAINT fk_asset_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS asset_maintenance (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 asset_id INT UNSIGNED NOT NULL, date DATE NOT NULL, type VARCHAR(100) NOT NULL,
 cost DECIMAL(15,2) NULL, vendor_id INT UNSIGNED NULL, notes TEXT NULL, next_due_at DATE NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 CONSTRAINT fk_maintenance_asset FOREIGN KEY (asset_id) REFERENCES assets(id),
 CONSTRAINT fk_maintenance_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
