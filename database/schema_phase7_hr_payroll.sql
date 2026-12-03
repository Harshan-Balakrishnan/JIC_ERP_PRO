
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
