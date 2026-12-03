-- JANUSHAN ERP PRO Production Migration 004: double-entry accounting foundation

CREATE TABLE IF NOT EXISTS chart_of_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  account_code VARCHAR(20) NOT NULL UNIQUE,
  account_name VARCHAR(160) NOT NULL,
  account_type ENUM('asset','liability','equity','income','expense','cogs') NOT NULL,
  parent_id INT NULL,
  normal_balance ENUM('debit','credit') NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_coa_parent FOREIGN KEY (parent_id) REFERENCES chart_of_accounts(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_coa_type (account_type,status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS journal_entries (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  entry_no VARCHAR(50) NOT NULL UNIQUE,
  entry_date DATE NOT NULL,
  branch_id INT NULL,
  reference_type VARCHAR(60) NULL,
  reference_id BIGINT NULL,
  description VARCHAR(255) NOT NULL,
  status ENUM('draft','posted','reversed','cancelled') NOT NULL DEFAULT 'posted',
  total_debit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  total_credit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  created_by INT NULL,
  posted_by INT NULL,
  posted_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  reversed_by INT NULL,
  reversed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_je_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_je_created_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_je_date_status (entry_date,status),
  INDEX idx_je_ref (reference_type, reference_id),
  INDEX idx_je_branch_date (branch_id, entry_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS journal_entry_lines (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  journal_entry_id BIGINT NOT NULL,
  account_id INT NOT NULL,
  line_no INT NOT NULL,
  description VARCHAR(255) NULL,
  debit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  credit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_jel_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_jel_account FOREIGN KEY (account_id) REFERENCES chart_of_accounts(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_jel_entry_line (journal_entry_id, line_no),
  INDEX idx_jel_account (account_id)
) ENGINE=InnoDB;

INSERT INTO chart_of_accounts (account_code, account_name, account_type, normal_balance) VALUES
('1000','Cash and Bank','asset','debit'),
('1200','Accounts Receivable','asset','debit'),
('1300','Finished Goods Inventory','asset','debit'),
('1310','Raw Materials Inventory','asset','debit'),
('2000','Accounts Payable','liability','credit'),
('2100','Payroll Payable','liability','credit'),
('2110','Accrued Production Labour','liability','credit'),
('2120','Accrued Production Overhead','liability','credit'),
('3000','Owner Capital','equity','credit'),
('4000','Sales Revenue','income','credit'),
('5000','Cost of Goods Sold','cogs','debit'),
('6000','Operating Expenses','expense','debit'),
('6100','Production Labour Absorbed','expense','debit'),
('6200','Production Overhead Absorbed','expense','debit'),
('6300','Payroll Expense','expense','debit')
ON DUPLICATE KEY UPDATE account_name=VALUES(account_name), account_type=VALUES(account_type), normal_balance=VALUES(normal_balance);

INSERT INTO permissions (name, description) VALUES
('accounting.journal.view','View general ledger and journal entries'),
('accounting.journal.manage','Create or reverse journal entries')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('accounting.journal.view','accounting.journal.manage')
WHERE r.name IN ('Super Admin','Owner','Accountant');
