-- Phase 7.3: expense account and department cost centre on documents without a bill/order; responsible employee on vouchers.
ALTER TABLE payment_vouchers ADD COLUMN gl_account_id INT UNSIGNED NULL, ADD COLUMN department_id INT UNSIGNED NULL,
 ADD COLUMN responsible_user_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_vouchers_gl_account FOREIGN KEY (gl_account_id) REFERENCES gl_accounts(id),
 ADD CONSTRAINT fk_vouchers_department FOREIGN KEY (department_id) REFERENCES departments(id),
 ADD CONSTRAINT fk_vouchers_responsible FOREIGN KEY (responsible_user_id) REFERENCES users(id);
ALTER TABLE vendor_bills ADD COLUMN gl_account_id INT UNSIGNED NULL, ADD COLUMN department_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_bills_gl_account FOREIGN KEY (gl_account_id) REFERENCES gl_accounts(id),
 ADD CONSTRAINT fk_bills_department FOREIGN KEY (department_id) REFERENCES departments(id);
ALTER TABLE custody_settlements ADD COLUMN gl_account_id INT UNSIGNED NULL, ADD COLUMN department_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_settlements_gl_account FOREIGN KEY (gl_account_id) REFERENCES gl_accounts(id),
 ADD CONSTRAINT fk_settlements_department FOREIGN KEY (department_id) REFERENCES departments(id);
