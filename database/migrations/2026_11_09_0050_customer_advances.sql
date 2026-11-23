CREATE TABLE customer_advances (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 project_id INT UNSIGNED NOT NULL, client_id INT UNSIGNED NOT NULL, account_id INT UNSIGNED NOT NULL,
 method VARCHAR(15) NOT NULL, cheque_id INT UNSIGNED NULL, date DATE NOT NULL, reference VARCHAR(190) NOT NULL,
 amount DECIMAL(15,2) NOT NULL, currency CHAR(3) NOT NULL, description VARCHAR(2000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, posted_at DATETIME NULL,
 reversed_at DATETIME NULL, pending_action VARCHAR(15) NULL, action_reason VARCHAR(1000) NULL,
 reviewed_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, UNIQUE(account_id,reference), INDEX(project_id,status),
 active_cheque INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND status<>'reversed' THEN cheque_id ELSE NULL END) STORED,
 UNIQUE(active_cheque), FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(client_id) REFERENCES clients(id),
 FOREIGN KEY(account_id) REFERENCES finance_accounts(id), FOREIGN KEY(cheque_id) REFERENCES cheques(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE customer_advance_applications (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, advance_id INT UNSIGNED NOT NULL, client_invoice_id INT UNSIGNED NOT NULL,
 kind VARCHAR(15) NOT NULL DEFAULT 'payment', date DATE NOT NULL, amount DECIMAL(15,2) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'pending', approval_id BIGINT UNSIGNED NULL,
 pending_action VARCHAR(15) NULL, reason VARCHAR(1000) NOT NULL,
 posted_at DATETIME NULL, reversed_at DATETIME NULL, created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(advance_id) REFERENCES customer_advances(id), FOREIGN KEY(client_invoice_id) REFERENCES client_invoices(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id), INDEX(advance_id,status), INDEX(client_invoice_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
