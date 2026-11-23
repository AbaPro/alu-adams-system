ALTER TABLE custodies ADD funding_income_account_id INT UNSIGNED NULL,
 ADD funding_vat_rate DECIMAL(5,2) NOT NULL DEFAULT 0,
 ADD FOREIGN KEY(funding_income_account_id) REFERENCES gl_accounts(id);
