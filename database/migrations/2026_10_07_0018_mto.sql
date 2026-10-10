CREATE TABLE mto_series (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, project_id INT UNSIGNED NOT NULL, number VARCHAR(100) NOT NULL UNIQUE,
 created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY (project_id) REFERENCES projects(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE mtos (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, series_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NOT NULL,
 zone_id INT UNSIGNED NULL, revision INT UNSIGNED NOT NULL DEFAULT 0, is_current TINYINT NOT NULL DEFAULT 1,
 supersedes_mto_id INT UNSIGNED NULL, date DATE NOT NULL, boq_ref VARCHAR(190) NULL, notes TEXT NULL,
 vat_rate DECIMAL(5,2) NOT NULL DEFAULT 14, total_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', prepared_by INT UNSIGNED NOT NULL, checked_by INT UNSIGNED NULL,
 approved_by INT UNSIGNED NULL, approved_at DATETIME NULL, approval_id BIGINT UNSIGNED NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_series INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN is_current=1 AND deleted_at IS NULL THEN series_id ELSE NULL END) STORED,
 UNIQUE (series_id,revision), UNIQUE (active_series),
 FOREIGN KEY (series_id) REFERENCES mto_series(id), FOREIGN KEY (project_id) REFERENCES projects(id),
 FOREIGN KEY (zone_id) REFERENCES project_zones(id), FOREIGN KEY (supersedes_mto_id) REFERENCES mtos(id),
 FOREIGN KEY (approval_id) REFERENCES approvals(id), FOREIGN KEY (prepared_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE mto_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, mto_id INT UNSIGNED NOT NULL, line_no INT UNSIGNED NOT NULL,
 section VARCHAR(10) NOT NULL, material_id INT UNSIGNED NULL, project_item_id INT UNSIGNED NULL,
 budget_line_id INT UNSIGNED NULL, description VARCHAR(190) NOT NULL, art_no VARCHAR(100) NULL,
 unit VARCHAR(30) NOT NULL, finish VARCHAR(100) NULL, qty DECIMAL(14,3) NOT NULL,
 width_m DECIMAL(14,3) NULL, length_m DECIMAL(14,3) NULL, total_weight_kg DECIMAL(14,3) NULL,
 price_per_kg DECIMAL(15,2) NULL, unit_price DECIMAL(15,2) NULL, price_with_vat DECIMAL(15,2) NULL,
 total_price DECIMAL(15,2) NULL, required_date DATE NOT NULL, remarks TEXT NULL,
 source_snapshot JSON NULL, created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY (mto_id) REFERENCES mtos(id), FOREIGN KEY (material_id) REFERENCES materials(id),
 FOREIGN KEY (project_item_id) REFERENCES project_items(id), FOREIGN KEY (budget_line_id) REFERENCES budget_lines(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
