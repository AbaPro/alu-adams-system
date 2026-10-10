CREATE TABLE delivery_notes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(120) NOT NULL UNIQUE,
 project_id INT UNSIGNED NOT NULL, work_order_id INT UNSIGNED NOT NULL,
 date DATE NOT NULL, expected_at DATETIME NOT NULL, destination VARCHAR(190) NOT NULL,
 vehicle VARCHAR(190) NOT NULL, driver_name VARCHAR(190) NOT NULL, driver_phone VARCHAR(60) NULL, notes TEXT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', dispatched_at DATETIME NULL, dispatched_by INT UNSIGNED NULL,
 approval_id BIGINT UNSIGNED NULL, created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(work_order_id) REFERENCES work_orders(id), FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE delivery_note_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, delivery_note_id INT UNSIGNED NOT NULL,
 project_item_unit_id INT UNSIGNED NOT NULL, unit_code VARCHAR(190) NOT NULL, item_code VARCHAR(60) NOT NULL,
 description VARCHAR(190) NOT NULL, width_mm DECIMAL(14,3) NOT NULL, height_mm DECIMAL(14,3) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'outstanding', created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_unit INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN project_item_unit_id ELSE NULL END) STORED,
 UNIQUE(active_unit), FOREIGN KEY(delivery_note_id) REFERENCES delivery_notes(id),
 FOREIGN KEY(project_item_unit_id) REFERENCES project_item_units(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE delivery_receipts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(120) NOT NULL UNIQUE,
 delivery_note_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NOT NULL,
 receiver_name VARCHAR(190) NOT NULL, outcome VARCHAR(20) NOT NULL, notes TEXT NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', reported_at DATETIME NOT NULL, posted_at DATETIME NULL,
 approval_id BIGINT UNSIGNED NULL, created_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY(delivery_note_id) REFERENCES delivery_notes(id), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE delivery_receipt_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, receipt_id INT UNSIGNED NOT NULL,
 delivery_note_item_id INT UNSIGNED NOT NULL, prior_status VARCHAR(20) NOT NULL,
 UNIQUE(receipt_id,delivery_note_item_id), FOREIGN KEY(receipt_id) REFERENCES delivery_receipts(id),
 FOREIGN KEY(delivery_note_item_id) REFERENCES delivery_note_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
