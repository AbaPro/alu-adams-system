CREATE TABLE custodies (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 user_id INT UNSIGNED NOT NULL, account_id INT UNSIGNED NOT NULL, project_id INT UNSIGNED NULL,
 budget_line_id INT UNSIGNED NULL, currency CHAR(3) NOT NULL, amount DECIMAL(15,2) NOT NULL,
 given_at DATE NOT NULL, settle_by DATE NOT NULL, purpose VARCHAR(1000) NOT NULL,
 settled_amount DECIMAL(15,2) NOT NULL DEFAULT 0, returned_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 status VARCHAR(24) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, posted_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 FOREIGN KEY(user_id) REFERENCES users(id), FOREIGN KEY(account_id) REFERENCES finance_accounts(id),
 FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(budget_line_id) REFERENCES budget_lines(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE custody_settlements (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 custody_id INT UNSIGNED NOT NULL, kind VARCHAR(16) NOT NULL, date DATE NOT NULL,
 amount DECIMAL(15,2) NOT NULL, expense_category VARCHAR(60) NULL, description VARCHAR(1000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 pending_action VARCHAR(16) NULL, action_reason VARCHAR(1000) NULL, reviewed_attachment_id INT UNSIGNED NULL,
 posted_at DATETIME NULL, reversed_at DATETIME NULL, created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, INDEX(custody_id,status), FOREIGN KEY(custody_id) REFERENCES custodies(id),
 FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
