CREATE TABLE IF NOT EXISTS products (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 code VARCHAR(60) NOT NULL, name VARCHAR(190) NOT NULL, category VARCHAR(30) NOT NULL,
 system_id INT UNSIGNED NOT NULL, default_finish_id INT UNSIGNED NULL,
 default_glass VARCHAR(190) NULL, description TEXT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_code VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN code ELSE NULL END) STORED,
 UNIQUE KEY uq_product_code (active_code), KEY idx_product_name (name),
 CONSTRAINT fk_product_system FOREIGN KEY (system_id) REFERENCES systems(id),
 CONSTRAINT fk_product_finish FOREIGN KEY (default_finish_id) REFERENCES finishes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS product_bom (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 product_id INT UNSIGNED NOT NULL, material_id INT UNSIGNED NOT NULL,
 qty_per_unit DECIMAL(14,3) NOT NULL, cut_angle VARCHAR(30) NULL, notes TEXT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_material INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN material_id ELSE NULL END) STORED,
 UNIQUE KEY uq_bom_material (product_id, active_material),
 CONSTRAINT fk_bom_product FOREIGN KEY (product_id) REFERENCES products(id),
 CONSTRAINT fk_bom_material FOREIGN KEY (material_id) REFERENCES materials(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
