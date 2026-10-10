CREATE TABLE vendor_bills (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 vendor_id INT UNSIGNED NOT NULL, po_id INT UNSIGNED NULL, grn_id INT UNSIGNED NULL, project_id INT UNSIGNED NULL,
 bill_no VARCHAR(100) NOT NULL, date DATE NOT NULL, due_date DATE NOT NULL, currency CHAR(3) NOT NULL,
 subtotal DECIMAL(15,2) NOT NULL, vat_rate DECIMAL(5,2) NOT NULL, vat DECIMAL(15,2) NOT NULL,
 total DECIMAL(15,2) NOT NULL, paid_amount DECIMAL(15,2) NOT NULL DEFAULT 0, purpose VARCHAR(1000) NOT NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL, approved_at DATETIME NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 UNIQUE(vendor_id,bill_no), FOREIGN KEY(vendor_id) REFERENCES vendors(id), FOREIGN KEY(po_id) REFERENCES purchase_orders(id),
 FOREIGN KEY(grn_id) REFERENCES goods_receipts(id), FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE payment_vouchers (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(100) NOT NULL UNIQUE,
 account_id INT UNSIGNED NOT NULL, vendor_bill_id INT UNSIGNED NULL, po_id INT UNSIGNED NULL,
 project_id INT UNSIGNED NULL, budget_line_id INT UNSIGNED NULL, payee VARCHAR(190) NOT NULL,
 method VARCHAR(15) NOT NULL, cheque_id INT UNSIGNED NULL, transfer_id INT UNSIGNED NULL,
 amount DECIMAL(15,2) NOT NULL, fees DECIMAL(15,2) NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL,
 date DATE NOT NULL, purpose VARCHAR(1000) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'draft',
 approval_id BIGINT UNSIGNED NULL, posted_at DATETIME NULL, reversed_at DATETIME NULL,
 pending_action VARCHAR(15) NULL, action_reason VARCHAR(1000) NULL,
 reviewed_attachment_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP, deleted_at DATETIME NULL,
 active_transfer INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND status<>'reversed' THEN transfer_id ELSE NULL END) STORED,
 active_cheque INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL AND status<>'reversed' THEN cheque_id ELSE NULL END) STORED,
 UNIQUE(active_transfer), UNIQUE(active_cheque), FOREIGN KEY(account_id) REFERENCES finance_accounts(id),
 FOREIGN KEY(vendor_bill_id) REFERENCES vendor_bills(id), FOREIGN KEY(po_id) REFERENCES purchase_orders(id),
 FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(budget_line_id) REFERENCES budget_lines(id),
 FOREIGN KEY(transfer_id) REFERENCES transfers(id), FOREIGN KEY(cheque_id) REFERENCES cheques(id), FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE voucher_allocations (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, voucher_id INT UNSIGNED NOT NULL,
 budget_line_id INT UNSIGNED NOT NULL, source_type VARCHAR(15) NOT NULL, source_id INT UNSIGNED NOT NULL,
 source_line VARCHAR(60) NOT NULL, amount DECIMAL(15,2) NOT NULL,
 UNIQUE(voucher_id,source_type,source_id,source_line), FOREIGN KEY(voucher_id) REFERENCES payment_vouchers(id),
 FOREIGN KEY(budget_line_id) REFERENCES budget_lines(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
