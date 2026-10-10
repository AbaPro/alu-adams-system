ALTER TABLE product_bom ADD COLUMN quantity_basis VARCHAR(20) NOT NULL DEFAULT 'fixed' AFTER qty_per_unit;
CREATE TABLE IF NOT EXISTS project_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, zone_id INT UNSIGNED NULL,
 product_id INT UNSIGNED NOT NULL, item_code VARCHAR(60) NOT NULL, description VARCHAR(190) NOT NULL,
 width_mm DECIMAL(14,3) NOT NULL, height_mm DECIMAL(14,3) NOT NULL, qty INT UNSIGNED NOT NULL,
 area_m2 DECIMAL(14,3) NOT NULL, total_area_m2 DECIMAL(14,3) NOT NULL, finish_id INT UNSIGNED NULL,
 glass_spec VARCHAR(190) NULL, notes TEXT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_key VARCHAR(90) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN CONCAT(COALESCE(zone_id,0),':',item_code) ELSE NULL END) STORED,
 UNIQUE KEY uq_output_identity (project_id,active_key),
 CONSTRAINT fk_output_project FOREIGN KEY (project_id) REFERENCES projects(id),
 CONSTRAINT fk_output_zone FOREIGN KEY (zone_id) REFERENCES project_zones(id),
 CONSTRAINT fk_output_product FOREIGN KEY (product_id) REFERENCES products(id),
 CONSTRAINT fk_output_finish FOREIGN KEY (finish_id) REFERENCES finishes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS project_item_units (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_item_id INT UNSIGNED NOT NULL,
 unit_code VARCHAR(190) NOT NULL, serial INT UNSIGNED NOT NULL, status VARCHAR(30) NOT NULL DEFAULT 'planned',
 current_location VARCHAR(190) NULL, label_printed_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 UNIQUE KEY uq_unit_code (unit_code), UNIQUE KEY uq_item_serial (project_item_id,serial),
 CONSTRAINT fk_unit_output FOREIGN KEY (project_item_id) REFERENCES project_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
