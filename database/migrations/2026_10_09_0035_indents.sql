CREATE TABLE material_indents (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(120) NOT NULL UNIQUE,
 work_order_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NOT NULL,
 pr_id INT UNSIGNED NOT NULL, warehouse_id INT UNSIGNED NOT NULL,
 destination VARCHAR(10) NOT NULL, date DATE NOT NULL, required_date DATE NOT NULL,
 location_ref VARCHAR(500) NOT NULL, notes TEXT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL,
 FOREIGN KEY(work_order_id) REFERENCES work_orders(id), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(pr_id) REFERENCES purchase_requests(id), FOREIGN KEY(warehouse_id) REFERENCES warehouses(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id), INDEX(pr_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE material_indent_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, indent_id INT UNSIGNED NOT NULL,
 pr_item_id INT UNSIGNED NOT NULL, material_id INT UNSIGNED NOT NULL,
 section VARCHAR(10) NOT NULL, item_code VARCHAR(100) NOT NULL, description VARCHAR(190) NOT NULL,
 unit VARCHAR(30) NOT NULL, qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 length_mm DECIMAL(14,3) NULL, width_mm DECIMAL(14,3) NULL, notes VARCHAR(1000) NULL,
 created_by INT UNSIGNED NOT NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE(indent_id,pr_item_id), FOREIGN KEY(indent_id) REFERENCES material_indents(id),
 FOREIGN KEY(pr_item_id) REFERENCES purchase_request_items(id), FOREIGN KEY(material_id) REFERENCES materials(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE store_documents ADD COLUMN indent_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_store_indent FOREIGN KEY(indent_id) REFERENCES material_indents(id);
ALTER TABLE store_document_items ADD COLUMN indent_item_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_store_indent_item FOREIGN KEY(indent_item_id) REFERENCES material_indent_items(id);
