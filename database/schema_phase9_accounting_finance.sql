
CREATE TABLE IF NOT EXISTS expense_categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cash_accounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NULL,
  account_name VARCHAR(120) NOT NULL,
  account_type ENUM('cash','bank','mobile_wallet','online') NOT NULL DEFAULT 'cash',
  opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  current_balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_cash_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_cash_branch (branch_id,status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS expenses (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  expense_no VARCHAR(45) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  category_id INT NOT NULL,
  cash_account_id INT NULL,
  expense_date DATE NOT NULL,
  title VARCHAR(180) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  payment_method ENUM('cash','bank','card','online','credit') NOT NULL DEFAULT 'cash',
  reference_no VARCHAR(80) NULL,
  notes VARCHAR(255) NULL,
  attachment_path VARCHAR(255) NULL,
  created_by INT NOT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_exp_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_exp_cat FOREIGN KEY (category_id) REFERENCES expense_categories(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_exp_cash FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_exp_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_exp_branch_date (branch_id,expense_date),
  INDEX idx_exp_cat_date (category_id,expense_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS finance_transactions (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NULL,
  cash_account_id INT NULL,
  transaction_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  transaction_type ENUM('income','expense','transfer_in','transfer_out','supplier_payment','customer_payment','payroll','adjustment') NOT NULL,
  reference_type VARCHAR(60) NULL,
  reference_id BIGINT NULL,
  description VARCHAR(255) NOT NULL,
  debit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  credit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  balance_after DECIMAL(14,2) NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_fin_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_fin_cash FOREIGN KEY (cash_account_id) REFERENCES cash_accounts(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_fin_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_fin_date_type (transaction_date, transaction_type),
  INDEX idx_fin_ref (reference_type,reference_id),
  INDEX idx_fin_branch_date (branch_id, transaction_date)
) ENGINE=InnoDB;

INSERT INTO expense_categories (name) VALUES
('Rent'),('Electricity'),('Water'),('Fuel'),('Vehicle Maintenance'),('Salary'),('Marketing'),('Packaging'),('Factory Maintenance'),('Other')
ON DUPLICATE KEY UPDATE name=VALUES(name);

INSERT INTO cash_accounts (branch_id, account_name, account_type, opening_balance, current_balance)
SELECT b.id, CONCAT(b.name, ' Cash Drawer'), 'cash', 0, 0 FROM branches b
WHERE NOT EXISTS (SELECT 1 FROM cash_accounts ca WHERE ca.branch_id=b.id AND ca.account_name=CONCAT(b.name, ' Cash Drawer'));

INSERT INTO permissions (name, description) VALUES
('expenses.view','View expenses'),('expenses.create','Create expenses'),('accounting.view','View accounting reports'),('accounting.manage','Manage accounting')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('expenses.view','expenses.create','accounting.view','accounting.manage')
WHERE r.name IN ('Owner','Manager','Super Admin','Accountant')
ON DUPLICATE KEY UPDATE role_id=role_id;
