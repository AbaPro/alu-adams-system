-- Phase 7.1 general ledger (Odoo replacement): chart of accounts, balanced journal entries and posting exceptions.
-- Account types follow Odoo 12 user types so an Odoo chart export maps one to one.
CREATE TABLE gl_accounts (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(30) NOT NULL UNIQUE, name VARCHAR(190) NOT NULL,
 type VARCHAR(20) NOT NULL, subtype VARCHAR(30) NOT NULL, parent_id INT UNSIGNED NULL,
 finance_account_id INT UNSIGNED NULL UNIQUE, allow_manual TINYINT NOT NULL DEFAULT 1,
 is_active TINYINT NOT NULL DEFAULT 1, odoo_code VARCHAR(60) NULL, notes VARCHAR(2000) NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL,
 INDEX(type,subtype), FOREIGN KEY(parent_id) REFERENCES gl_accounts(id),
 FOREIGN KEY(finance_account_id) REFERENCES finance_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Manual entries need a second-person approval; automatic entries mirror one approved business source each.
CREATE TABLE journal_entries (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(60) NOT NULL UNIQUE,
 journal VARCHAR(20) NOT NULL, origin VARCHAR(10) NOT NULL DEFAULT 'manual', date DATE NOT NULL,
 reference VARCHAR(190) NULL, description VARCHAR(1000) NOT NULL, currency CHAR(3) NOT NULL,
 total DECIMAL(15,2) NOT NULL DEFAULT 0,
 source_type VARCHAR(50) NULL, source_id BIGINT UNSIGNED NULL, source_line INT UNSIGNED NOT NULL DEFAULT 0,
 source_date DATE NULL, reversal_of_id BIGINT UNSIGNED NULL, reversed_by_id BIGINT UNSIGNED NULL,
 status VARCHAR(20) NOT NULL DEFAULT 'draft', approval_id BIGINT UNSIGNED NULL,
 posted_at DATETIME NULL, posted_by INT UNSIGNED NULL,
 created_by INT UNSIGNED NULL, updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL,
 source_key VARCHAR(120) GENERATED ALWAYS AS (CASE WHEN source_type IS NULL THEN NULL ELSE CONCAT(source_type,':',source_id,':',source_line) END) STORED,
 active_reversal BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN deleted_at IS NULL THEN reversal_of_id ELSE NULL END) STORED,
 UNIQUE(source_key), UNIQUE(active_reversal), INDEX(status,date), INDEX(journal,date),
 FOREIGN KEY(reversal_of_id) REFERENCES journal_entries(id), FOREIGN KEY(approval_id) REFERENCES approvals(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE journal_lines (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, entry_id BIGINT UNSIGNED NOT NULL, line_no INT UNSIGNED NOT NULL,
 gl_account_id INT UNSIGNED NOT NULL, description VARCHAR(500) NULL,
 debit DECIMAL(15,2) NOT NULL DEFAULT 0, credit DECIMAL(15,2) NOT NULL DEFAULT 0,
 partner_type VARCHAR(10) NULL, partner_id INT UNSIGNED NULL,
 project_id INT UNSIGNED NULL, department_id INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE(entry_id,line_no), INDEX(gl_account_id), INDEX(partner_type,partner_id), INDEX(project_id), INDEX(department_id),
 FOREIGN KEY(entry_id) REFERENCES journal_entries(id), FOREIGN KEY(gl_account_id) REFERENCES gl_accounts(id),
 FOREIGN KEY(project_id) REFERENCES projects(id), FOREIGN KEY(department_id) REFERENCES departments(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Approved sources that could not be journaled (unknown stock cost, missing mapping, foreign currency...).
CREATE TABLE gl_exceptions (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, source_type VARCHAR(50) NOT NULL, source_id BIGINT UNSIGNED NOT NULL,
 source_line INT UNSIGNED NOT NULL DEFAULT 0, reason VARCHAR(500) NOT NULL,
 first_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 resolved_at DATETIME NULL, UNIQUE(source_type,source_id,source_line)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default chart. Finance may rename, add or deactivate accounts; posting maps use codes from Settings → Accounting.
INSERT INTO gl_accounts (code,name,type,subtype,allow_manual) VALUES
 ('1101','Cash on hand','asset','bank_cash',1),
 ('1102','Banks','asset','bank_cash',1),
 ('1201','Accounts receivable - clients','asset','receivable',1),
 ('1202','Retention receivable','asset','current_assets',1),
 ('1203','Employee advances','asset','current_assets',1),
 ('1204','Input VAT','asset','current_assets',1),
 ('1205','Supplier advances','asset','prepayments',1),
 ('1206','Letter of guarantee cash margins','asset','current_assets',1),
 ('1301','Inventory - materials','asset','current_assets',1),
 ('1302','Stock at external processors','asset','current_assets',1),
 ('1401','Outstanding payments','asset','current_assets',1),
 ('1402','Outstanding receipts','asset','current_assets',1),
 ('1403','Internal transfers in transit','asset','current_assets',1),
 ('1501','Fixed assets','asset','fixed_assets',1),
 ('1502','Accumulated depreciation','asset','fixed_assets',1),
 ('2101','Accounts payable - vendors','liability','payable',1),
 ('2102','Goods received not invoiced','liability','current_liabilities',1),
 ('2103','Output VAT','liability','current_liabilities',1),
 ('2104','Taxes and statutory deductions payable','liability','current_liabilities',1),
 ('2105','Customer advances','liability','current_liabilities',1),
 ('2106','Accrued expenses','liability','current_liabilities',1),
 ('3101','Capital','equity','equity',1),
 ('3201','Retained earnings','equity','equity',1),
 ('3301','Opening balance equity','equity','equity',1),
 ('4101','Project revenue','income','income',1),
 ('4201','Other income','income','other_income',1),
 ('5101','Project material cost','expense','cost_of_revenue',1),
 ('5102','Purchases and direct project costs','expense','cost_of_revenue',1),
 ('5201','Overhead material consumption','expense','expenses',1),
 ('5301','Bank fees','expense','expenses',1),
 ('5302','General and administrative expenses','expense','expenses',1),
 ('5303','Salaries and wages','expense','expenses',1),
 ('5304','Statutory deductions on client billings','expense','expenses',1),
 ('5501','Depreciation','expense','depreciation',1),
 ('5901','Cash differences','expense','expenses',1),
 ('5902','Inventory count differences','expense','expenses',1);
