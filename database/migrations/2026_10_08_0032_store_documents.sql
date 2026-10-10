CREATE TABLE store_documents (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 kind VARCHAR(20) NOT NULL, warehouse_id INT UNSIGNED NOT NULL,
 project_id INT UNSIGNED NULL, department_id INT UNSIGNED NULL, sample_ref VARCHAR(190) NULL,
 pr_id INT UNSIGNED NULL, original_id INT UNSIGNED NULL, grn_id INT UNSIGNED NULL,
 date DATE NOT NULL, currency CHAR(3) NOT NULL, received_by_name VARCHAR(190) NOT NULL,
 reference VARCHAR(190) NULL, notes VARCHAR(2000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, posted_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY(warehouse_id) REFERENCES warehouses(id), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(department_id) REFERENCES departments(id), FOREIGN KEY(pr_id) REFERENCES purchase_requests(id),
 FOREIGN KEY(original_id) REFERENCES store_documents(id), FOREIGN KEY(grn_id) REFERENCES goods_receipts(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id), INDEX(project_id,kind,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE store_document_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, document_id INT UNSIGNED NOT NULL,
 material_id INT UNSIGNED NOT NULL, unit VARCHAR(30) NOT NULL, qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 budget_line_id INT UNSIGNED NULL, pr_item_id INT UNSIGNED NULL,
 original_item_id INT UNSIGNED NULL, grn_item_id INT UNSIGNED NULL,
 unit_cost DECIMAL(15,2) NULL, reserved_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY(document_id) REFERENCES store_documents(id), FOREIGN KEY(material_id) REFERENCES materials(id),
 FOREIGN KEY(budget_line_id) REFERENCES budget_lines(id), FOREIGN KEY(pr_item_id) REFERENCES purchase_request_items(id),
 FOREIGN KEY(original_item_id) REFERENCES store_document_items(id), FOREIGN KEY(grn_item_id) REFERENCES goods_receipt_items(id),
 UNIQUE(document_id,pr_item_id), UNIQUE(document_id,original_item_id), UNIQUE(document_id,grn_item_id), INDEX(pr_item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE goods_receipt_items ADD COLUMN returned_qty DECIMAL(14,3) NOT NULL DEFAULT 0;
