-- JANUSHAN ERP PRO — Control & Monitoring Upgrade v1
-- Staging-only upgrade migration. Import only after migrations 001-005 pass.
-- MySQL/MariaDB-compatible: uses conditional stored procedures instead of ALTER TABLE ... IF NOT EXISTS.

DROP PROCEDURE IF EXISTS migrate_006_control_monitoring_columns;
DELIMITER $$
CREATE PROCEDURE migrate_006_control_monitoring_columns()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales' AND COLUMN_NAME='shift_id') THEN
    ALTER TABLE sales ADD COLUMN shift_id BIGINT NULL AFTER cashier_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales' AND INDEX_NAME='idx_sales_shift') THEN
    ALTER TABLE sales ADD INDEX idx_sales_shift (shift_id);
  END IF;

  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='sms_opt_in') THEN
    ALTER TABLE customers ADD COLUMN sms_opt_in TINYINT(1) NOT NULL DEFAULT 0 AFTER birthday;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='whatsapp_opt_in') THEN
    ALTER TABLE customers ADD COLUMN whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0 AFTER sms_opt_in;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='marketing_opt_in') THEN
    ALTER TABLE customers ADD COLUMN marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0 AFTER whatsapp_opt_in;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='consent_source') THEN
    ALTER TABLE customers ADD COLUMN consent_source VARCHAR(80) NULL AFTER marketing_opt_in;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='consent_collected_at') THEN
    ALTER TABLE customers ADD COLUMN consent_collected_at DATETIME NULL AFTER consent_source;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='consent_collected_by') THEN
    ALTER TABLE customers ADD COLUMN consent_collected_by INT NULL AFTER consent_collected_at;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='opt_out_at') THEN
    ALTER TABLE customers ADD COLUMN opt_out_at DATETIME NULL AFTER consent_collected_by;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='opt_out_reason') THEN
    ALTER TABLE customers ADD COLUMN opt_out_reason VARCHAR(255) NULL AFTER opt_out_at;
  END IF;

  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_loyalty_ledger' AND COLUMN_NAME='reference_type') THEN
    ALTER TABLE customer_loyalty_ledger ADD COLUMN reference_type VARCHAR(60) NULL AFTER sale_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_loyalty_ledger' AND COLUMN_NAME='reference_id') THEN
    ALTER TABLE customer_loyalty_ledger ADD COLUMN reference_id BIGINT NULL AFTER reference_type;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_loyalty_ledger' AND COLUMN_NAME='balance_after') THEN
    ALTER TABLE customer_loyalty_ledger ADD COLUMN balance_after INT NOT NULL DEFAULT 0 AFTER points_change;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_loyalty_ledger' AND COLUMN_NAME='approval_status') THEN
    ALTER TABLE customer_loyalty_ledger ADD COLUMN approval_status ENUM('not_required','pending','approved','rejected') NOT NULL DEFAULT 'not_required' AFTER ledger_type;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_loyalty_ledger' AND COLUMN_NAME='approved_by') THEN
    ALTER TABLE customer_loyalty_ledger ADD COLUMN approved_by INT NULL AFTER created_by;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_loyalty_ledger' AND COLUMN_NAME='approved_at') THEN
    ALTER TABLE customer_loyalty_ledger ADD COLUMN approved_at DATETIME NULL AFTER approved_by;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customer_loyalty_ledger' AND INDEX_NAME='idx_cll_reference') THEN
    ALTER TABLE customer_loyalty_ledger ADD INDEX idx_cll_reference (reference_type, reference_id);
  END IF;

  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND COLUMN_NAME='module') THEN
    ALTER TABLE activity_logs ADD COLUMN module VARCHAR(80) NULL AFTER action;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND COLUMN_NAME='severity') THEN
    ALTER TABLE activity_logs ADD COLUMN severity ENUM('info','notice','warning','critical') NOT NULL DEFAULT 'info' AFTER module;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND COLUMN_NAME='is_sensitive') THEN
    ALTER TABLE activity_logs ADD COLUMN is_sensitive TINYINT(1) NOT NULL DEFAULT 0 AFTER severity;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='activity_logs' AND INDEX_NAME='idx_logs_module_severity_date') THEN
    ALTER TABLE activity_logs ADD INDEX idx_logs_module_severity_date (module, severity, created_at);
  END IF;
END$$
DELIMITER ;
CALL migrate_006_control_monitoring_columns();
DROP PROCEDURE migrate_006_control_monitoring_columns;

CREATE TABLE IF NOT EXISTS cashier_shifts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  shift_no VARCHAR(50) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  cashier_id INT NOT NULL,
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at DATETIME NULL,
  opening_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cash_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  card_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  online_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  refunds_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  expenses_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  expected_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  actual_cash DECIMAL(12,2) NULL,
  variance DECIMAL(12,2) NULL,
  status ENUM('open','closed','reviewed') NOT NULL DEFAULT 'open',
  closed_by INT NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_cashier_shifts_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_cashier_shifts_cashier FOREIGN KEY (cashier_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_cashier_shifts_closed_by FOREIGN KEY (closed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_cashier_shifts_cashier_status (cashier_id, status),
  INDEX idx_cashier_shifts_branch_date (branch_id, opened_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS daily_closings (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  closing_date DATE NOT NULL,
  opening_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cash_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  card_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  online_sales DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  refunds_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  expenses_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  expected_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  actual_cash DECIMAL(12,2) NULL,
  variance DECIMAL(12,2) NULL,
  status ENUM('draft','closed','approved','rejected') NOT NULL DEFAULT 'closed',
  closed_by INT NOT NULL,
  closed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  approval_note VARCHAR(255) NULL,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_daily_closings_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_daily_closings_closed_by FOREIGN KEY (closed_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_daily_closings_approved_by FOREIGN KEY (approved_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  UNIQUE KEY uq_daily_closing_branch_date (branch_id, closing_date),
  INDEX idx_daily_closings_status (status, closing_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS system_alerts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  alert_type VARCHAR(60) NOT NULL,
  severity ENUM('info','notice','warning','critical') NOT NULL DEFAULT 'notice',
  title VARCHAR(160) NOT NULL,
  message VARCHAR(500) NOT NULL,
  branch_id INT NULL,
  related_table VARCHAR(80) NULL,
  related_id BIGINT NULL,
  status ENUM('open','acknowledged','resolved','dismissed') NOT NULL DEFAULT 'open',
  created_by INT NULL,
  acknowledged_by INT NULL,
  acknowledged_at DATETIME NULL,
  resolved_by INT NULL,
  resolved_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_system_alerts_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_system_alerts_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_alerts_status_severity (status, severity, created_at),
  INDEX idx_alerts_type_branch (alert_type, branch_id),
  INDEX idx_alerts_related (related_table, related_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS alert_rules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  rule_code VARCHAR(80) NOT NULL UNIQUE,
  rule_name VARCHAR(160) NOT NULL,
  threshold_amount DECIMAL(12,2) NULL,
  threshold_qty INT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  severity ENUM('info','notice','warning','critical') NOT NULL DEFAULT 'warning',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_consent_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  channel ENUM('sms','whatsapp','marketing','phone_export') NOT NULL,
  action ENUM('opt_in','opt_out','updated','exported') NOT NULL,
  source VARCHAR(80) NULL,
  note VARCHAR(255) NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_consent_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_consent_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_consent_customer_date (customer_id, created_at),
  INDEX idx_consent_channel_action (channel, action, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS backup_status_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  backup_type ENUM('database','files','full') NOT NULL DEFAULT 'database',
  status ENUM('success','failed') NOT NULL,
  backup_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  note VARCHAR(255) NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_backup_status_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_backup_status_time (status, backup_at)
) ENGINE=InnoDB;

INSERT INTO alert_rules (rule_code, rule_name, threshold_amount, threshold_qty, severity) VALUES
('LOW_STOCK','Low stock below reorder level', NULL, NULL, 'warning'),
('CASH_SHORTAGE','Cash closing shortage', 100.00, NULL, 'critical'),
('LARGE_EXPENSE','Large expense requires review', 5000.00, NULL, 'warning'),
('SALE_CANCELLATION','Sale cancellation recorded', NULL, NULL, 'warning'),
('REFUND','Customer refund/return recorded', NULL, NULL, 'warning'),
('FAILED_LOGIN','Failed login attempt', NULL, NULL, 'warning'),
('BACKUP_NOT_COMPLETED','Backup not completed in last 24 hours', NULL, NULL, 'critical'),
('NEGATIVE_STOCK_ATTEMPT','Negative stock attempt blocked', NULL, NULL, 'critical'),
('PRODUCTION_DELAY','Production batch delayed', NULL, NULL, 'warning')
ON DUPLICATE KEY UPDATE rule_name=VALUES(rule_name), threshold_amount=VALUES(threshold_amount), threshold_qty=VALUES(threshold_qty), severity=VALUES(severity);

INSERT INTO permissions (name, description) VALUES
('closing.view','View daily closing records'),
('closing.manage','Create daily closing records'),
('closing.approve','Approve/reject daily closing records'),
('shifts.open','Open own cashier shift'),
('shifts.close_own','Close own cashier shift'),
('shifts.view_all','Review all cashier shifts'),
('owner.dashboard','View owner mobile monitoring dashboard'),
('alerts.view','View operational alerts'),
('alerts.manage','Acknowledge and resolve alerts'),
('customer.consent.manage','Manage customer marketing consent'),
('customers.export_phone','Export eligible customer phone numbers'),
('audit.view','View audit trail dashboard')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Super Admin','Owner')
AND p.name IN ('closing.view','closing.manage','closing.approve','shifts.open','shifts.close_own','shifts.view_all','owner.dashboard','alerts.view','alerts.manage','customer.consent.manage','customers.export_phone','audit.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Manager'
AND p.name IN ('closing.view','closing.manage','closing.approve','shifts.open','shifts.close_own','shifts.view_all','alerts.view','alerts.manage','customer.consent.manage','audit.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Accountant'
AND p.name IN ('closing.view','closing.approve','shifts.view_all','alerts.view','audit.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name='Cashier'
AND p.name IN ('shifts.open','shifts.close_own','customers.view','customers.create');

-- Optional foreign key for sales.shift_id is added only if it does not already exist.
DROP PROCEDURE IF EXISTS migrate_006_control_monitoring_constraints;
DELIMITER $$
CREATE PROCEDURE migrate_006_control_monitoring_constraints()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='sales' AND CONSTRAINT_NAME='fk_sales_shift') THEN
    ALTER TABLE sales ADD CONSTRAINT fk_sales_shift FOREIGN KEY (shift_id) REFERENCES cashier_shifts(id) ON UPDATE CASCADE ON DELETE SET NULL;
  END IF;
END$$
DELIMITER ;
CALL migrate_006_control_monitoring_constraints();
DROP PROCEDURE migrate_006_control_monitoring_constraints;
