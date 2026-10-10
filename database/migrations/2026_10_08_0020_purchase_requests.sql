CREATE TABLE purchase_requests (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 project_id INT UNSIGNED NOT NULL, mto_id INT UNSIGNED NOT NULL, series_id INT UNSIGNED NOT NULL,
 date DATE NOT NULL, notes TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft',
 warehouse_id INT UNSIGNED NULL, checked_by INT UNSIGNED NULL, checked_at DATETIME NULL,
 approval_id BIGINT UNSIGNED NULL, approved_at DATETIME NULL, cancelled_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_series INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND status <> 'cancelled' THEN series_id ELSE NULL END) STORED,
 UNIQUE(active_series), FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(mto_id) REFERENCES mtos(id),
 FOREIGN KEY(series_id) REFERENCES mto_series(id), FOREIGN KEY(warehouse_id) REFERENCES warehouses(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id), FOREIGN KEY(checked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE purchase_request_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, request_id INT UNSIGNED NOT NULL,
 mto_item_id INT UNSIGNED NOT NULL, material_id INT UNSIGNED NOT NULL, line_no INT UNSIGNED NOT NULL,
 description VARCHAR(2000) NOT NULL, unit VARCHAR(30) NOT NULL, mto_qty DECIMAL(14,3) NOT NULL,
 requested_qty DECIMAL(14,3) NOT NULL, stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 ordering_qty DECIMAL(14,3) NOT NULL DEFAULT 0, required_date DATE NOT NULL,
 budget_line_id INT UNSIGNED NULL, estimated_unit_cost DECIMAL(15,2) NULL, estimated_amount DECIMAL(15,2) NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 UNIQUE(request_id,mto_item_id), FOREIGN KEY(request_id) REFERENCES purchase_requests(id),
 FOREIGN KEY(mto_item_id) REFERENCES mto_items(id), FOREIGN KEY(material_id) REFERENCES materials(id),
 FOREIGN KEY(budget_line_id) REFERENCES budget_lines(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
