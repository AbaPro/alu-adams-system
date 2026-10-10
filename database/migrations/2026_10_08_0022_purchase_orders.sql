CREATE TABLE purchase_orders (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 project_id INT UNSIGNED NOT NULL, pr_id INT UNSIGNED NOT NULL, rfq_id INT UNSIGNED NOT NULL,
 vendor_quotation_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, warehouse_id INT UNSIGNED NOT NULL,
 date DATE NOT NULL, expected_delivery_at DATE NOT NULL, currency CHAR(3) NOT NULL,
 supplier_reference VARCHAR(100) NOT NULL, payment_terms VARCHAR(2000) NULL, notes TEXT NULL,
 subtotal DECIMAL(15,2) NOT NULL, discount DECIMAL(15,2) NOT NULL, vat_rate DECIMAL(5,2) NOT NULL,
 vat_amount DECIMAL(15,2) NOT NULL, total DECIMAL(15,2) NOT NULL,
 status VARCHAR(24) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 approved_at DATETIME NULL, approved_by INT UNSIGNED NULL, cancelled_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_pr INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND status<>'cancelled' THEN pr_id ELSE NULL END) STORED,
 UNIQUE(active_pr), FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(pr_id) REFERENCES purchase_requests(id),
 FOREIGN KEY(rfq_id) REFERENCES rfqs(id), FOREIGN KEY(vendor_quotation_id) REFERENCES vendor_quotations(id),
 FOREIGN KEY(vendor_id) REFERENCES vendors(id), FOREIGN KEY(warehouse_id) REFERENCES warehouses(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE purchase_order_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, po_id INT UNSIGNED NOT NULL, pr_item_id INT UNSIGNED NOT NULL,
 rfq_item_id INT UNSIGNED NOT NULL, quotation_item_id INT UNSIGNED NOT NULL,
 material_id INT UNSIGNED NOT NULL, budget_line_id INT UNSIGNED NOT NULL, line_no INT UNSIGNED NOT NULL,
 description VARCHAR(2000) NOT NULL, unit VARCHAR(30) NOT NULL, qty DECIMAL(14,3) NOT NULL,
 unit_price DECIMAL(15,2) NOT NULL, total DECIMAL(15,2) NOT NULL, gross_amount DECIMAL(15,2) NOT NULL,
 requested_qty DECIMAL(14,3) NOT NULL, stock_qty DECIMAL(14,3) NOT NULL, stock_estimated_amount DECIMAL(15,2) NOT NULL,
 pr_estimated_amount DECIMAL(15,2) NOT NULL, committed_amount DECIMAL(15,2) NOT NULL,
 required_date DATE NOT NULL, received_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(po_id,pr_item_id), FOREIGN KEY(po_id) REFERENCES purchase_orders(id), FOREIGN KEY(pr_item_id) REFERENCES purchase_request_items(id),
 FOREIGN KEY(rfq_item_id) REFERENCES rfq_items(id), FOREIGN KEY(quotation_item_id) REFERENCES vendor_quotation_items(id),
 FOREIGN KEY(material_id) REFERENCES materials(id), FOREIGN KEY(budget_line_id) REFERENCES budget_lines(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
