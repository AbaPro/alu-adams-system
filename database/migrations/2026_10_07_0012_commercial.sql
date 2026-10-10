CREATE TABLE IF NOT EXISTS leads (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(60) NOT NULL, name VARCHAR(190) NOT NULL,
 client_id INT UNSIGNED NULL, client_snapshot VARCHAR(190) NULL,
 sales_user_id INT UNSIGNED NOT NULL, estimator_user_id INT UNSIGNED NULL,
 location VARCHAR(190) NULL, scope TEXT NULL, source VARCHAR(100) NULL, expected_value DECIMAL(15,2) NULL,
 due_at DATE NULL, status VARCHAR(30) NOT NULL DEFAULT 'new',
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_code VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN code ELSE NULL END) STORED,
 UNIQUE KEY uq_lead_code (active_code), KEY idx_lead_due (due_at),
 CONSTRAINT fk_lead_client FOREIGN KEY (client_id) REFERENCES clients(id),
 CONSTRAINT fk_lead_sales FOREIGN KEY (sales_user_id) REFERENCES users(id),
 CONSTRAINT fk_lead_estimator FOREIGN KEY (estimator_user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS quotations (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(60) NOT NULL, lead_id INT UNSIGNED NOT NULL,
 client_id INT UNSIGNED NULL, revision INT UNSIGNED NOT NULL DEFAULT 1, supersedes_id INT UNSIGNED NULL,
 date DATE NOT NULL, valid_until DATE NOT NULL,
 subtotal DECIMAL(15,2) NOT NULL DEFAULT 0, discount DECIMAL(15,2) NOT NULL DEFAULT 0,
 vat_rate DECIMAL(5,2) NOT NULL DEFAULT 14, vat_amount DECIMAL(15,2) NOT NULL DEFAULT 0, total DECIMAL(15,2) NOT NULL DEFAULT 0,
 notes TEXT NULL, status VARCHAR(30) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, sent_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 UNIQUE KEY uq_quote_number_revision (number, revision), UNIQUE KEY uq_lead_revision (lead_id, revision),
 CONSTRAINT fk_quote_lead FOREIGN KEY (lead_id) REFERENCES leads(id),
 CONSTRAINT fk_quote_client FOREIGN KEY (client_id) REFERENCES clients(id),
 CONSTRAINT fk_quote_previous FOREIGN KEY (supersedes_id) REFERENCES quotations(id),
 CONSTRAINT fk_quote_approval FOREIGN KEY (approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS quotation_items (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, quotation_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NULL,
 description VARCHAR(2000) NOT NULL, unit VARCHAR(30) NOT NULL,
 qty DECIMAL(14,3) NOT NULL, width_mm DECIMAL(14,3) NULL, height_mm DECIMAL(14,3) NULL, area_m2 DECIMAL(14,3) NULL,
 unit_price DECIMAL(15,2) NOT NULL, total DECIMAL(15,2) NOT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 CONSTRAINT fk_qitem_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id),
 CONSTRAINT fk_qitem_product FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
