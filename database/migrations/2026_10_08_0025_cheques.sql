CREATE TABLE cheque_books (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, account_id INT UNSIGNED NOT NULL,
 reference VARCHAR(100) NOT NULL UNIQUE, first_serial VARCHAR(20) NOT NULL, last_serial VARCHAR(20) NOT NULL,
 leaves_count INT UNSIGNED NOT NULL, received_at DATE NOT NULL, status VARCHAR(15) NOT NULL DEFAULT 'open',
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, FOREIGN KEY(account_id) REFERENCES finance_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE cheques (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, account_id INT UNSIGNED NOT NULL, cheque_book_id INT UNSIGNED NULL,
 direction VARCHAR(10) NOT NULL, serial_no VARCHAR(20) NOT NULL, serial_key VARCHAR(20) NOT NULL,
 issuer_key VARCHAR(190) NOT NULL, payer_bank VARCHAR(150) NULL, counterparty VARCHAR(190) NULL,
 amount DECIMAL(15,2) NULL, issue_date DATE NULL, due_date DATE NULL, project_id INT UNSIGNED NULL,
 purpose VARCHAR(1000) NULL, status VARCHAR(20) NOT NULL DEFAULT 'blank',
 pending_action VARCHAR(15) NULL, approval_id BIGINT UNSIGNED NULL, action_date DATE NULL, action_reason VARCHAR(1000) NULL,
 reviewed_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0, pending_evidence_id BIGINT UNSIGNED NULL,
 delivered_at DATE NULL, deposited_at DATE NULL, cleared_at DATE NULL, bounced_at DATE NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, FOREIGN KEY(account_id) REFERENCES finance_accounts(id),
 FOREIGN KEY(cheque_book_id) REFERENCES cheque_books(id), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id),
 UNIQUE(direction,issuer_key,serial_key), INDEX(account_id,status,due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Historical aliases retain every corrected serial; audit alone cannot enforce non-reuse.
CREATE TABLE cheque_serials (
 direction VARCHAR(10) NOT NULL, issuer_key VARCHAR(190) NOT NULL, serial_key VARCHAR(20) NOT NULL,
 cheque_id INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(direction,issuer_key,serial_key), FOREIGN KEY(cheque_id) REFERENCES cheques(id), INDEX(cheque_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
