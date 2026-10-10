CREATE TABLE IF NOT EXISTS work_orders (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 number VARCHAR(120) NOT NULL, revision INT UNSIGNED NOT NULL DEFAULT 0,
 previous_id INT UNSIGNED NULL, is_current TINYINT NOT NULL DEFAULT 1,
 project_id INT UNSIGNED NOT NULL, zone_id INT UNSIGNED NULL,
 discipline VARCHAR(2) NOT NULL, date DATE NOT NULL,
 attention_to VARCHAR(190) NULL, location_ref VARCHAR(500) NOT NULL,
 repeat_count INT UNSIGNED NOT NULL DEFAULT 1,
 order_type VARCHAR(20) NOT NULL, routes_json TEXT NOT NULL, other_route VARCHAR(190) NULL,
 deliver_to VARCHAR(20) NOT NULL, other_delivery VARCHAR(190) NULL,
 expected_start DATE NULL, expected_delivery DATE NOT NULL, expected_installation DATE NULL,
 related_glass_ref VARCHAR(190) NULL, notes TEXT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 total_qty DECIMAL(14,3) NOT NULL DEFAULT 0, total_area_m2 DECIMAL(14,3) NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 deleted_at TIMESTAMP NULL,
 UNIQUE KEY wo_revision (number,revision),
 FOREIGN KEY (project_id) REFERENCES projects(id), FOREIGN KEY (zone_id) REFERENCES project_zones(id),
 FOREIGN KEY (previous_id) REFERENCES work_orders(id), FOREIGN KEY (created_by) REFERENCES users(id),
 FOREIGN KEY (approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS work_order_mtos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 work_order_id INT UNSIGNED NOT NULL, mto_id INT UNSIGNED NOT NULL,
 reference VARCHAR(190) NOT NULL,
 UNIQUE KEY wo_mto (work_order_id,mto_id),
 FOREIGN KEY (work_order_id) REFERENCES work_orders(id), FOREIGN KEY (mto_id) REFERENCES mtos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS work_order_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 work_order_id INT UNSIGNED NOT NULL, project_item_id INT UNSIGNED NOT NULL,
 item_code VARCHAR(60) NOT NULL, item_type VARCHAR(300) NOT NULL, description VARCHAR(190) NOT NULL,
 width_mm DECIMAL(14,3) NOT NULL, height_mm DECIMAL(14,3) NOT NULL,
 qty_per_location INT UNSIGNED NOT NULL, qty DECIMAL(14,3) NOT NULL,
 area_m2 DECIMAL(14,3) NOT NULL, notes TEXT NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 deleted_at TIMESTAMP NULL,
 FOREIGN KEY (work_order_id) REFERENCES work_orders(id), FOREIGN KEY (project_item_id) REFERENCES project_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
