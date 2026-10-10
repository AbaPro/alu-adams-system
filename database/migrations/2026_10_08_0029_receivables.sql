CREATE TABLE progress_billings (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 project_id INT UNSIGNED NOT NULL, contract_id INT UNSIGNED NOT NULL, client_id INT UNSIGNED NOT NULL,
 currency CHAR(3) NOT NULL, period_from DATE NOT NULL, period_to DATE NOT NULL, submission_due_at DATE NOT NULL,
 gross_amount DECIMAL(15,2) NOT NULL, previous_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 this_amount DECIMAL(15,2) NOT NULL, retention_pct DECIMAL(5,2) NOT NULL, retention DECIMAL(15,2) NOT NULL,
 advance_recovery DECIMAL(15,2) NOT NULL DEFAULT 0, vat_rate DECIMAL(5,2) NOT NULL, vat DECIMAL(15,2) NOT NULL,
 net_amount DECIMAL(15,2) NOT NULL, description VARCHAR(2000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 submitted_at DATETIME NULL, client_approved_at DATE NULL, decision_at DATE NULL, decision_reason VARCHAR(1000) NULL,
 reviewed_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 INDEX(project_id,status), FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(contract_id) REFERENCES contracts(id),
 FOREIGN KEY(client_id) REFERENCES clients(id), FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE client_invoices (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 project_id INT UNSIGNED NOT NULL, client_id INT UNSIGNED NOT NULL, progress_billing_id INT UNSIGNED NULL,
 date DATE NOT NULL, due_date DATE NOT NULL, currency CHAR(3) NOT NULL,
 subtotal DECIMAL(15,2) NOT NULL, vat_rate DECIMAL(5,2) NOT NULL, vat DECIMAL(15,2) NOT NULL,
 deductions DECIMAL(15,2) NOT NULL DEFAULT 0, total DECIMAL(15,2) NOT NULL,
 collected_amount DECIMAL(15,2) NOT NULL DEFAULT 0, description VARCHAR(2000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, approved_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_ipc INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN progress_billing_id ELSE NULL END) STORED,
 UNIQUE(active_ipc), INDEX(project_id,status), FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(client_id) REFERENCES clients(id), FOREIGN KEY(progress_billing_id) REFERENCES progress_billings(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE receipts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 client_invoice_id INT UNSIGNED NOT NULL, account_id INT UNSIGNED NOT NULL,
 method VARCHAR(15) NOT NULL, cheque_id INT UNSIGNED NULL, date DATE NOT NULL, reference VARCHAR(190) NOT NULL,
 amount DECIMAL(15,2) NOT NULL, currency CHAR(3) NOT NULL, description VARCHAR(2000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, posted_at DATETIME NULL,
 reversed_at DATETIME NULL, pending_action VARCHAR(15) NULL, action_reason VARCHAR(1000) NULL,
 reviewed_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_cheque INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND status<>'reversed' THEN cheque_id ELSE NULL END) STORED,
 UNIQUE(active_cheque), UNIQUE(account_id,reference), INDEX(client_invoice_id,status), FOREIGN KEY(client_invoice_id) REFERENCES client_invoices(id),
 FOREIGN KEY(account_id) REFERENCES finance_accounts(id), FOREIGN KEY(cheque_id) REFERENCES cheques(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
