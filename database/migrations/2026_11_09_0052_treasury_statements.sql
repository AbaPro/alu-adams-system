CREATE TABLE treasury_statements (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(60) NOT NULL UNIQUE, account_id INT UNSIGNED NOT NULL,
 date_from DATE NOT NULL, date_to DATE NOT NULL, opening_balance DECIMAL(15,2) NOT NULL,
 ending_balance DECIMAL(15,2) NOT NULL, description VARCHAR(1000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', pending_action VARCHAR(15) NULL,
 approval_id BIGINT UNSIGNED NULL, closed_at DATETIME NULL, created_by INT UNSIGNED NULL,
 updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY(account_id) REFERENCES finance_accounts(id), FOREIGN KEY(approval_id) REFERENCES approvals(id),
 INDEX(account_id,date_to,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE treasury_statement_lines (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, statement_id INT UNSIGNED NOT NULL, date DATE NOT NULL,
 reference VARCHAR(190) NOT NULL, label VARCHAR(1000) NOT NULL, partner VARCHAR(190) NULL,
 direction VARCHAR(10) NOT NULL, amount DECIMAL(15,2) NOT NULL, ledger_entry_id BIGINT UNSIGNED NULL UNIQUE,
 FOREIGN KEY(statement_id) REFERENCES treasury_statements(id), FOREIGN KEY(ledger_entry_id) REFERENCES ledger_entries(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
