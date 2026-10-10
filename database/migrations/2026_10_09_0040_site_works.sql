CREATE TABLE site_work_records (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(120) NOT NULL UNIQUE,
 project_id INT UNSIGNED NOT NULL, kind VARCHAR(20) NOT NULL, handover_type VARCHAR(20) NOT NULL DEFAULT 'partial',
 due_at DATE NOT NULL, team VARCHAR(190) NULL, client_rep VARCHAR(190) NULL, inspector VARCHAR(190) NULL, notes TEXT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', started_at DATETIME NULL, started_by INT UNSIGNED NULL,
 completion_requested_at DATETIME NULL, completed_at DATETIME NULL, completed_by INT UNSIGNED NULL,
 posted_at DATETIME NULL, approval_id BIGINT UNSIGNED NULL, created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, INDEX(project_id,kind,status), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE site_work_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, record_id INT UNSIGNED NOT NULL, project_item_unit_id INT UNSIGNED NOT NULL,
 delivery_note_item_id INT UNSIGNED NOT NULL, acceptance_receipt_id INT UNSIGNED NOT NULL,
 installation_item_id INT UNSIGNED NULL, unit_code VARCHAR(190) NOT NULL, item_code VARCHAR(60) NOT NULL,
 description VARCHAR(190) NOT NULL, width_mm DECIMAL(14,3) NOT NULL, height_mm DECIMAL(14,3) NOT NULL,
 location VARCHAR(190) NOT NULL, due_at DATE NOT NULL, prior_status VARCHAR(30) NOT NULL,
 created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 INDEX(project_item_unit_id,record_id), INDEX(record_id),
 FOREIGN KEY(record_id) REFERENCES site_work_records(id), FOREIGN KEY(project_item_unit_id) REFERENCES project_item_units(id),
 FOREIGN KEY(delivery_note_item_id) REFERENCES delivery_note_items(id), FOREIGN KEY(acceptance_receipt_id) REFERENCES delivery_receipts(id),
 FOREIGN KEY(installation_item_id) REFERENCES site_work_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
