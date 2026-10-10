CREATE TABLE beneficiaries (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(190) NOT NULL,
 national_id VARCHAR(50) NULL, bank_name VARCHAR(190) NOT NULL,
 account_no VARCHAR(100) NULL, iban VARCHAR(50) NULL, phone VARCHAR(50) NULL,
 type VARCHAR(15) NOT NULL, vendor_id INT UNSIGNED NULL, user_id INT UNSIGNED NULL,
 is_active TINYINT NOT NULL DEFAULT 1, notes TEXT NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, FOREIGN KEY(vendor_id) REFERENCES vendors(id), FOREIGN KEY(user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE transfers (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 from_account_id INT UNSIGNED NOT NULL, destination VARCHAR(15) NOT NULL,
 to_account_id INT UNSIGNED NULL, beneficiary_id INT UNSIGNED NULL,
 beneficiary_name VARCHAR(190) NULL, beneficiary_bank VARCHAR(190) NULL,
 beneficiary_account VARCHAR(100) NULL, beneficiary_iban VARCHAR(50) NULL,
 currency CHAR(3) NOT NULL, amount DECIMAL(15,2) NOT NULL, fees DECIMAL(15,2) NOT NULL DEFAULT 0,
 date DATE NOT NULL, reference VARCHAR(190) NOT NULL, project_id INT UNSIGNED NULL,
 purpose VARCHAR(1000) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft',
 approval_id BIGINT UNSIGNED NULL, posted_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL, FOREIGN KEY(from_account_id) REFERENCES finance_accounts(id),
 FOREIGN KEY(to_account_id) REFERENCES finance_accounts(id), FOREIGN KEY(beneficiary_id) REFERENCES beneficiaries(id),
 FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(approval_id) REFERENCES approvals(id),
 INDEX(from_account_id,status), INDEX(to_account_id,status), INDEX(beneficiary_id,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
