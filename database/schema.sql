
CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE stock (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NOT NULL,
  product_name VARCHAR(180) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  image_path VARCHAR(255) NULL,
  opening_stock INT NOT NULL DEFAULT 0,
  current_stock INT NOT NULL DEFAULT 0,
  sold_qty INT NOT NULL DEFAULT 0,
  damaged_qty INT NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 10,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_stock_category FOREIGN KEY (category_id) REFERENCES categories(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_category_id (category_id),
  INDEX idx_product_name (product_name),
  INDEX idx_low_stock (current_stock, reorder_level)
) ENGINE=InnoDB;

INSERT INTO categories (name) VALUES ('Ice Cream Specials'),('Ice Treats'),('Ice Cream Cups'),('Waffle'),('Family Pack')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO stock (category_id, product_name, price, opening_stock, current_stock, reorder_level) VALUES
(1,'Normal Sarbath',150.00,0,0,10),(1,'Cream Sarbath',250.00,0,0,10),(1,'Special',250.00,0,0,10),(1,'Mega Special',300.00,0,0,10),(1,'Watermelon Juice',250.00,0,0,10),
(2,'Ice Cone',150.00,0,0,10),(2,'Ice Cup',200.00,0,0,10),(2,'Ice Chock',100.00,0,0,10),(2,'Kulfi Mini',25.00,0,0,20),(2,'Ice Palam Popsicle',50.00,0,0,20),
(3,'1/4 Litre Cup',200.00,0,0,10),(3,'1/2 Litre Cup',350.00,0,0,10),(3,'1 Litre Cup',600.00,0,0,5),(3,'4 Litre Cup',2100.00,0,0,3),
(4,'Waffle Cone',200.00,0,0,10),(4,'Waffle Cup',250.00,0,0,10),(5,'1KG Ice Cream Packet',950.00,0,0,5);

CREATE TABLE IF NOT EXISTS employees (
  id INT AUTO_INCREMENT PRIMARY KEY,
  employee_code VARCHAR(30) NOT NULL UNIQUE,
  branch_id INT NULL,
  user_id INT NULL,
  full_name VARCHAR(160) NOT NULL,
  nic VARCHAR(30) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(160) NULL,
  address TEXT NULL,
  emergency_contact VARCHAR(120) NULL,
  job_title VARCHAR(80) NOT NULL,
  department ENUM('Factory','Retail Shop','Mobile Van','Office','Management') NOT NULL DEFAULT 'Retail Shop',
  employment_type ENUM('Full Time','Part Time','Contract','Temporary') NOT NULL DEFAULT 'Full Time',
  joining_date DATE NOT NULL,
  basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status ENUM('active','inactive','terminated') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_by INT NULL,
  updated_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_emp_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_emp_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_emp_name (full_name),
  INDEX idx_emp_branch_status (branch_id,status),
  INDEX idx_emp_department (department)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  employee_id INT NOT NULL,
  branch_id INT NULL,
  attendance_date DATE NOT NULL,
  check_in TIME NULL,
  check_out TIME NULL,
  status ENUM('present','absent','late','half_day','leave') NOT NULL DEFAULT 'present',
  notes VARCHAR(255) NULL,
  created_by INT NULL,
  updated_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_att_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_att_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  UNIQUE KEY uq_att_employee_date (employee_id, attendance_date),
  INDEX idx_att_date (attendance_date),
  INDEX idx_att_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS leave_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  employee_id INT NOT NULL,
  leave_type ENUM('annual','sick','casual','unpaid','other') NOT NULL DEFAULT 'casual',
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  reason TEXT NULL,
  status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
  approved_by INT NULL,
  approved_at DATETIME NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_leave_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_leave_status (status),
  INDEX idx_leave_dates (start_date,end_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payroll_runs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  payroll_month CHAR(7) NOT NULL,
  branch_id INT NULL,
  status ENUM('draft','approved','paid','cancelled') NOT NULL DEFAULT 'draft',
  total_basic DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_allowance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_overtime DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_deduction DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  net_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_by INT NULL,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_payroll_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  UNIQUE KEY uq_payroll_month_branch (payroll_month, branch_id),
  INDEX idx_payroll_month (payroll_month,status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payroll_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  payroll_run_id INT NOT NULL,
  employee_id INT NOT NULL,
  basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  allowance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  overtime_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  deduction DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  epf_employee DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  etf_employer DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  net_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_payitem_run FOREIGN KEY (payroll_run_id) REFERENCES payroll_runs(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_payitem_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_payitem_run_emp (payroll_run_id, employee_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS employee_documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  employee_id INT NOT NULL,
  document_type VARCHAR(80) NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  uploaded_by INT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_empdoc_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

INSERT INTO permissions (name, description) VALUES
('employees.view','View employees'),('employees.create','Create employees'),('employees.update','Update employees'),
('attendance.view','View attendance'),('attendance.manage','Manage attendance'),
('payroll.view','View payroll'),('payroll.manage','Manage payroll')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('employees.view','employees.create','employees.update','attendance.view','attendance.manage','payroll.view','payroll.manage')
WHERE r.name IN ('Owner','Manager','Super Admin')
ON DUPLICATE KEY UPDATE role_id=role_id;


-- Phase 9 Accounting & Finance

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
