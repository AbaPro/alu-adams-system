-- Phase 7.4 letters of guarantee (خطاب ضمان). Margin and bank commission move cash through the account ledger.
CREATE TABLE letters_of_guarantee (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(60) NOT NULL UNIQUE,
 type VARCHAR(20) NOT NULL, bank_id INT UNSIGNED NOT NULL, account_id INT UNSIGNED NOT NULL,
 project_id INT UNSIGNED NULL, contract_id INT UNSIGNED NULL, client_id INT UNSIGNED NULL,
 beneficiary VARCHAR(190) NOT NULL, bank_reference VARCHAR(100) NULL, currency CHAR(3) NOT NULL,
 amount DECIMAL(15,2) NOT NULL, margin_pct DECIMAL(5,2) NOT NULL DEFAULT 0, margin_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 commission DECIMAL(15,2) NOT NULL DEFAULT 0, requested_at DATE NOT NULL, issue_date DATE NULL, expiry_date DATE NOT NULL,
 purpose VARCHAR(1000) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 activated_at DATETIME NULL, released_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL,
 INDEX(status,expiry_date), INDEX(project_id), FOREIGN KEY(bank_id) REFERENCES banks(id),
 FOREIGN KEY(account_id) REFERENCES finance_accounts(id), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(contract_id) REFERENCES contracts(id), FOREIGN KEY(client_id) REFERENCES clients(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Every amendment, extension, margin change and release is a reasoned, approved change record (the log).
CREATE TABLE guarantee_changes (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, guarantee_id INT UNSIGNED NOT NULL, kind VARCHAR(15) NOT NULL,
 date DATE NOT NULL, new_amount DECIMAL(15,2) NULL, new_expiry DATE NULL, new_margin_pct DECIMAL(5,2) NULL,
 commission DECIMAL(15,2) NOT NULL DEFAULT 0, bank_reference VARCHAR(100) NULL,
 before_json TEXT NULL, margin_delta DECIMAL(15,2) NOT NULL DEFAULT 0, reason VARCHAR(1000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending', approval_id BIGINT UNSIGNED NULL, decided_at DATETIME NULL,
 created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 active_pending INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN status='pending' THEN guarantee_id ELSE NULL END) STORED,
 UNIQUE(active_pending), INDEX(guarantee_id,status),
 FOREIGN KEY(guarantee_id) REFERENCES letters_of_guarantee(id), FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
