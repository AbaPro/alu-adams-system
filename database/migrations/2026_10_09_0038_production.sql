CREATE TABLE production_units (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 work_order_id INT UNSIGNED NOT NULL, work_order_item_id INT UNSIGNED NOT NULL,
 project_id INT UNSIGNED NOT NULL, project_item_unit_id INT UNSIGNED NOT NULL,
 discipline VARCHAR(2) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'planned',
 created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, active_unit INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN project_item_unit_id ELSE NULL END) STORED,
 UNIQUE(active_unit,discipline), INDEX(work_order_item_id),
 FOREIGN KEY(work_order_id) REFERENCES work_orders(id), FOREIGN KEY(work_order_item_id) REFERENCES work_order_items(id),
 FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(project_item_unit_id) REFERENCES project_item_units(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE production_logs (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, production_unit_id INT UNSIGNED NOT NULL,
 stage VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active',
 location VARCHAR(190) NOT NULL, notes TEXT NULL,
 started_at DATETIME NOT NULL, started_by INT UNSIGNED NOT NULL,
 completion_requested_at DATETIME NULL, completed_at DATETIME NULL, completed_by INT UNSIGNED NULL,
 approval_id BIGINT UNSIGNED NULL, created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(production_unit_id,stage), FOREIGN KEY(production_unit_id) REFERENCES production_units(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE production_label_batches (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, work_order_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NOT NULL,
 copies INT UNSIGNED NOT NULL, reason TEXT NOT NULL, created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(work_order_id) REFERENCES work_orders(id), FOREIGN KEY(project_id) REFERENCES projects(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE production_label_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, batch_id INT UNSIGNED NOT NULL, production_unit_id INT UNSIGNED NOT NULL,
 project_item_unit_id INT UNSIGNED NOT NULL, unit_code VARCHAR(190) NOT NULL,
 project_code VARCHAR(60) NOT NULL, project_name VARCHAR(190) NOT NULL, item_code VARCHAR(60) NOT NULL,
 description VARCHAR(190) NOT NULL, width_mm DECIMAL(14,3) NOT NULL, height_mm DECIMAL(14,3) NOT NULL,
 work_order VARCHAR(120) NOT NULL, revision INT UNSIGNED NOT NULL, discipline VARCHAR(2) NOT NULL,
 UNIQUE(batch_id,project_item_unit_id), FOREIGN KEY(batch_id) REFERENCES production_label_batches(id),
 FOREIGN KEY(production_unit_id) REFERENCES production_units(id), FOREIGN KEY(project_item_unit_id) REFERENCES project_item_units(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
