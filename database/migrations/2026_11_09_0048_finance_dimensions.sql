-- Generic finance logic only; no client records or opening balances.
CREATE TABLE analytic_accounts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(30) NOT NULL UNIQUE, name VARCHAR(190) NOT NULL,
 kind VARCHAR(20) NOT NULL, cost_group VARCHAR(20) NOT NULL, project_id INT UNSIGNED NULL,
 department_id INT UNSIGNED NULL, client_id INT UNSIGNED NULL, is_active TINYINT NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, FOREIGN KEY(project_id) REFERENCES projects(id),
 FOREIGN KEY(department_id) REFERENCES departments(id), FOREIGN KEY(client_id) REFERENCES clients(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE finance_parties (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(30) NOT NULL UNIQUE, name VARCHAR(190) NOT NULL,
 email VARCHAR(190) NULL, client_id INT UNSIGNED NULL UNIQUE, vendor_id INT UNSIGNED NULL UNIQUE,
 employee_id INT UNSIGNED NULL UNIQUE, is_active TINYINT NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, FOREIGN KEY(client_id) REFERENCES clients(id), FOREIGN KEY(vendor_id) REFERENCES vendors(id),
 FOREIGN KEY(employee_id) REFERENCES employees(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE finance_journals (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(20) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL,
 allow_manual TINYINT NOT NULL DEFAULT 1, is_active TINYINT NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO finance_journals(code,name,allow_manual) VALUES
 ('general','Miscellaneous',1),('opening','Opening balances',1),('cash','Cash and treasury',1),
 ('bank','Bank statements',1),('petty_cash','Petty cash',1),('cheques','Cheques',1),
 ('purchases','Purchases',1),('sales','Sales',1),('stock','Inventory valuation',0),('subcontractors','Subcontractors',1);
ALTER TABLE gl_accounts ADD name_ar VARCHAR(190) NULL,
 ADD partner_policy VARCHAR(12) NOT NULL DEFAULT 'optional', ADD analytic_policy VARCHAR(12) NOT NULL DEFAULT 'optional',
 ADD report_group VARCHAR(30) NULL;
ALTER TABLE journal_lines ADD analytic_account_id INT UNSIGNED NULL,
 ADD FOREIGN KEY(analytic_account_id) REFERENCES analytic_accounts(id);
