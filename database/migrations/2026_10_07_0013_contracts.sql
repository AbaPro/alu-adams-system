CREATE TABLE IF NOT EXISTS contracts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(60) NOT NULL,
 project_id INT UNSIGNED NOT NULL, client_id INT UNSIGNED NOT NULL, sub_client_id INT UNSIGNED NULL, quotation_id INT UNSIGNED NULL,
 value DECIMAL(15,2) NOT NULL, vat_rate DECIMAL(5,2) NOT NULL DEFAULT 14,
 advance_payment_pct DECIMAL(5,2) NOT NULL DEFAULT 0, retention_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
 start_date DATE NOT NULL, end_date DATE NOT NULL, scope TEXT NOT NULL, notes TEXT NULL,
 signed_date DATE NULL, status VARCHAR(30) NOT NULL DEFAULT 'draft',
 original_value DECIMAL(15,2) NULL, original_end_date DATE NULL, original_scope TEXT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_number VARCHAR(60) GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN number ELSE NULL END) STORED,
 active_project INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN project_id ELSE NULL END) STORED,
 active_quotation INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN quotation_id ELSE NULL END) STORED,
 UNIQUE KEY uq_contract_number (active_number), UNIQUE KEY uq_contract_project (active_project), UNIQUE KEY uq_contract_quote (active_quotation), KEY idx_contract_end (end_date),
 CONSTRAINT fk_contract_project FOREIGN KEY (project_id) REFERENCES projects(id),
 CONSTRAINT fk_contract_client FOREIGN KEY (client_id) REFERENCES clients(id),
 CONSTRAINT fk_contract_subclient FOREIGN KEY (sub_client_id) REFERENCES clients(id),
 CONSTRAINT fk_contract_quote FOREIGN KEY (quotation_id) REFERENCES quotations(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS contract_extensions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contract_id INT UNSIGNED NOT NULL, type VARCHAR(20) NOT NULL,
 old_end_date DATE NOT NULL, new_end_date DATE NULL, old_value DECIMAL(15,2) NOT NULL, new_value DECIMAL(15,2) NULL,
 old_scope TEXT NOT NULL, new_scope TEXT NULL, reason VARCHAR(1000) NOT NULL,
 status VARCHAR(30) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 CONSTRAINT fk_extension_contract FOREIGN KEY (contract_id) REFERENCES contracts(id),
 CONSTRAINT fk_extension_approval FOREIGN KEY (approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
