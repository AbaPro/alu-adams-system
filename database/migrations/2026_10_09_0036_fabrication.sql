CREATE TABLE product_cut_rules (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, material_id INT UNSIGNED NOT NULL,
 kind VARCHAR(20) NOT NULL, tag VARCHAR(60) NOT NULL, description VARCHAR(190) NOT NULL,
 length_basis VARCHAR(20) NOT NULL DEFAULT 'width', allowance_mm DECIMAL(14,3) NOT NULL DEFAULT 0,
 pieces_per_unit INT UNSIGNED NOT NULL, bar_length_mm DECIMAL(14,3) NULL, cut_angle VARCHAR(30) NULL, notes TEXT NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY(product_id) REFERENCES products(id), FOREIGN KEY(material_id) REFERENCES materials(id), INDEX(product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE fabrication_plans (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(120) NOT NULL, revision INT UNSIGNED NOT NULL DEFAULT 0,
 previous_id INT UNSIGNED NULL, is_current TINYINT NOT NULL DEFAULT 1,
 work_order_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NOT NULL, kind VARCHAR(20) NOT NULL,
 work_order_item_id INT UNSIGNED NULL, material_id INT UNSIGNED NULL,
 date DATE NOT NULL, finish VARCHAR(190) NULL, notes TEXT NULL,
 measurement_id INT UNSIGNED NULL,
 verified_width_mm DECIMAL(14,3) NULL, verified_height_mm DECIMAL(14,3) NULL,
 actual_width_mm DECIMAL(14,3) NULL, actual_height_mm DECIMAL(14,3) NULL,
 kerf_mm DECIMAL(14,3) NOT NULL DEFAULT 3, trim_mm DECIMAL(14,3) NOT NULL DEFAULT 10,
 glass_description VARCHAR(190) NULL, glass_type VARCHAR(10) NULL,
 outer_thickness_mm DECIMAL(14,3) NULL, spacer_mm DECIMAL(14,3) NULL, inner_thickness_mm DECIMAL(14,3) NULL,
 outer_treatment VARCHAR(190) NULL, inner_treatment VARCHAR(190) NULL, po_id INT UNSIGNED NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 UNIQUE(number,revision), FOREIGN KEY(previous_id) REFERENCES fabrication_plans(id),
 FOREIGN KEY(work_order_id) REFERENCES work_orders(id), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(measurement_id) REFERENCES site_measurements(id),
 FOREIGN KEY(work_order_item_id) REFERENCES work_order_items(id), FOREIGN KEY(material_id) REFERENCES materials(id),
 FOREIGN KEY(po_id) REFERENCES purchase_orders(id), FOREIGN KEY(approval_id) REFERENCES approvals(id), INDEX(work_order_id,kind,is_current)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE fabrication_plan_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, plan_id INT UNSIGNED NOT NULL, work_order_item_id INT UNSIGNED NOT NULL,
 rule_id INT UNSIGNED NULL, material_id INT UNSIGNED NOT NULL, kind VARCHAR(20) NOT NULL,
 tag VARCHAR(60) NOT NULL, description VARCHAR(190) NOT NULL, material_code VARCHAR(100) NOT NULL, unit VARCHAR(30) NOT NULL,
 units INT UNSIGNED NOT NULL, pieces_per_unit INT UNSIGNED NOT NULL, qty INT UNSIGNED NOT NULL,
 length_mm DECIMAL(14,3) NULL, width_mm DECIMAL(14,3) NULL, height_mm DECIMAL(14,3) NULL,
 inner_width_mm DECIMAL(14,3) NULL, inner_height_mm DECIMAL(14,3) NULL, area_m2 DECIMAL(14,3) NULL,
 bar_length_mm DECIMAL(14,3) NULL, cut_angle VARCHAR(30) NULL, dimension_ref VARCHAR(30) NULL, notes TEXT NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY(plan_id) REFERENCES fabrication_plans(id), FOREIGN KEY(work_order_item_id) REFERENCES work_order_items(id),
 FOREIGN KEY(rule_id) REFERENCES product_cut_rules(id), FOREIGN KEY(material_id) REFERENCES materials(id), INDEX(plan_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
