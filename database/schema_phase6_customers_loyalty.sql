
CREATE TABLE IF NOT EXISTS customers (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  customer_code VARCHAR(45) NOT NULL UNIQUE,
  full_name VARCHAR(180) NOT NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(160) NULL,
  address VARCHAR(255) NULL,
  birthday DATE NULL,
  loyalty_points INT NOT NULL DEFAULT 0,
  total_spent DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  visit_count INT NOT NULL DEFAULT 0,
  last_purchase_at DATETIME NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_customers_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_customer_name (full_name),
  INDEX idx_customer_phone (phone),
  INDEX idx_customer_email (email),
  INDEX idx_customer_status (status),
  INDEX idx_customer_last_purchase (last_purchase_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_loyalty_ledger (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT NOT NULL,
  sale_id BIGINT NULL,
  points_change INT NOT NULL,
  ledger_type ENUM('earn','redeem','adjustment','expiry') NOT NULL DEFAULT 'earn',
  note VARCHAR(255) NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cll_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_cll_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_cll_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_cll_customer_date (customer_id, created_at),
  INDEX idx_cll_sale (sale_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS customer_notes (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT NOT NULL,
  note VARCHAR(255) NOT NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_customer_notes_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_customer_notes_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_customer_notes_customer (customer_id)
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS migrate_phase6_sales_customer;
DELIMITER $$
CREATE PROCEDURE migrate_phase6_sales_customer()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales' AND COLUMN_NAME='customer_id') THEN
    ALTER TABLE sales ADD COLUMN customer_id BIGINT NULL AFTER branch_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='sales' AND CONSTRAINT_NAME='fk_sales_customer') THEN
    ALTER TABLE sales ADD CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON UPDATE CASCADE ON DELETE SET NULL;
  END IF;
END$$
DELIMITER ;
CALL migrate_phase6_sales_customer();
DROP PROCEDURE migrate_phase6_sales_customer;

INSERT INTO permissions (name, description) VALUES
('customers.view','View customers'),
('customers.create','Create customers'),
('customers.update','Update customers'),
('customers.loyalty','Manage customer loyalty points')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Super Admin','Owner','Manager','Cashier')
AND p.name IN ('customers.view','customers.create','customers.update','customers.loyalty');

INSERT INTO customers (customer_code, full_name, phone, address)
VALUES ('CUS-0001','Walk-in Customer','','Nelukkulam, Vavuniya')
ON DUPLICATE KEY UPDATE full_name=VALUES(full_name);
