CREATE TABLE contract_boq_lines (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contract_id INT UNSIGNED NOT NULL, code VARCHAR(60) NOT NULL,
 description VARCHAR(2000) NOT NULL, unit VARCHAR(30) NOT NULL, qty DECIMAL(15,3) NOT NULL, rate DECIMAL(15,2) NOT NULL,
 project_item_id INT UNSIGNED NULL, supply_aluminium DECIMAL(5,2) NOT NULL DEFAULT 45,
 supply_glass DECIMAL(5,2) NOT NULL DEFAULT 25, install_aluminium DECIMAL(5,2) NOT NULL DEFAULT 20,
 install_glass DECIMAL(5,2) NOT NULL DEFAULT 10, UNIQUE(contract_id,code),
 FOREIGN KEY(contract_id) REFERENCES contracts(id), FOREIGN KEY(project_item_id) REFERENCES project_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE contract_deduction_rules (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, contract_id INT UNSIGNED NOT NULL, code VARCHAR(60) NOT NULL,
 label VARCHAR(190) NOT NULL, deduction_group CHAR(1) NOT NULL, basis VARCHAR(20) NOT NULL,
 rate DECIMAL(7,4) NOT NULL DEFAULT 0, fixed_amount DECIMAL(15,2) NOT NULL DEFAULT 0,
 once_only TINYINT NOT NULL DEFAULT 0, treatment VARCHAR(15) NOT NULL DEFAULT 'other',
 gl_account_id INT UNSIGNED NOT NULL, analytic_account_id INT UNSIGNED NULL,
 UNIQUE(contract_id,code), FOREIGN KEY(contract_id) REFERENCES contracts(id),
 FOREIGN KEY(gl_account_id) REFERENCES gl_accounts(id), FOREIGN KEY(analytic_account_id) REFERENCES analytic_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE progress_billings ADD billing_mode VARCHAR(15) NOT NULL DEFAULT 'aggregate',
 ADD extra_deductions DECIMAL(15,2) NOT NULL DEFAULT 0;
CREATE TABLE progress_billing_lines (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, progress_billing_id INT UNSIGNED NOT NULL, boq_line_id INT UNSIGNED NOT NULL,
 description VARCHAR(2000) NOT NULL, qty DECIMAL(15,3) NOT NULL, rate DECIMAL(15,2) NOT NULL, unit VARCHAR(30) NOT NULL,
 supply_aluminium DECIMAL(5,2) NOT NULL, supply_glass DECIMAL(5,2) NOT NULL,
 install_aluminium DECIMAL(5,2) NOT NULL, install_glass DECIMAL(5,2) NOT NULL,
 progress_supply_aluminium DECIMAL(5,2) NOT NULL, progress_supply_glass DECIMAL(5,2) NOT NULL,
 progress_install_aluminium DECIMAL(5,2) NOT NULL, progress_install_glass DECIMAL(5,2) NOT NULL,
 cumulative_amount DECIMAL(15,2) NOT NULL, previous_amount DECIMAL(15,2) NOT NULL, this_amount DECIMAL(15,2) NOT NULL,
 UNIQUE(progress_billing_id,boq_line_id), FOREIGN KEY(progress_billing_id) REFERENCES progress_billings(id),
 FOREIGN KEY(boq_line_id) REFERENCES contract_boq_lines(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE progress_billing_deductions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, progress_billing_id INT UNSIGNED NOT NULL, rule_id INT UNSIGNED NOT NULL,
 label VARCHAR(190) NOT NULL, deduction_group CHAR(1) NOT NULL, treatment VARCHAR(15) NOT NULL,
 amount DECIMAL(15,2) NOT NULL, gl_account_id INT UNSIGNED NOT NULL, analytic_account_id INT UNSIGNED NULL,
 UNIQUE(progress_billing_id,rule_id), FOREIGN KEY(progress_billing_id) REFERENCES progress_billings(id),
 FOREIGN KEY(rule_id) REFERENCES contract_deduction_rules(id), FOREIGN KEY(gl_account_id) REFERENCES gl_accounts(id),
 FOREIGN KEY(analytic_account_id) REFERENCES analytic_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
ALTER TABLE progress_billings ADD progress_payload LONGTEXT NULL;
