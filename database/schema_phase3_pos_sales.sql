
DELIMITER $$
CREATE PROCEDURE add_phase3_stock_columns()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='cost_price') THEN
    ALTER TABLE stock ADD COLUMN cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER price;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='barcode') THEN
    ALTER TABLE stock ADD COLUMN barcode VARCHAR(80) NULL AFTER product_name;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='stock' AND INDEX_NAME='idx_stock_barcode') THEN
    ALTER TABLE stock ADD INDEX idx_stock_barcode (barcode);
  END IF;
END$$
DELIMITER ;
CALL add_phase3_stock_columns();
DROP PROCEDURE add_phase3_stock_columns;

CREATE TABLE IF NOT EXISTS customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(160) NULL,
  address VARCHAR(255) NULL,
  loyalty_points INT NOT NULL DEFAULT 0,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_customer_phone (phone),
  INDEX idx_customer_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sales (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  invoice_no VARCHAR(40) NOT NULL UNIQUE,
  branch_id INT NOT NULL,
  customer_id INT NULL,
  cashier_id INT NOT NULL,
  sale_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  balance_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  payment_method ENUM('cash','card','online','credit','mixed') NOT NULL DEFAULT 'cash',
  payment_status ENUM('paid','partial','unpaid','refunded') NOT NULL DEFAULT 'paid',
  sale_status ENUM('completed','cancelled','returned') NOT NULL DEFAULT 'completed',
  notes VARCHAR(255) NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_sales_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_sales_cashier FOREIGN KEY (cashier_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_sales_branch_date (branch_id, sale_date),
  INDEX idx_sales_cashier_date (cashier_id, sale_date),
  INDEX idx_sales_status (sale_status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sale_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  sale_id BIGINT NOT NULL,
  stock_id INT NOT NULL,
  product_name VARCHAR(180) NOT NULL,
  qty INT NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  line_total DECIMAL(12,2) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sale_items_sale FOREIGN KEY (sale_id) REFERENCES sales(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_sale_items_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_sale_items_stock (stock_id),
  INDEX idx_sale_items_sale (sale_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stock_movements (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  stock_id INT NOT NULL,
  branch_id INT NULL,
  movement_type ENUM('opening','stock_in','sale','stock_out','damage','transfer_in','transfer_out','adjustment') NOT NULL,
  qty_change INT NOT NULL,
  balance_after INT NOT NULL,
  reference_type VARCHAR(50) NULL,
  reference_id BIGINT NULL,
  note VARCHAR(255) NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_mov_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_mov_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_mov_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_mov_stock_date (stock_id, created_at),
  INDEX idx_mov_type_date (movement_type, created_at),
  INDEX idx_mov_ref (reference_type, reference_id)
) ENGINE=InnoDB;

INSERT INTO permissions (name, description) VALUES
('pos.view','Open POS billing screen'),
('pos.create_sale','Create POS sales invoices'),
('reports.sales','View sales reports')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Super Admin','Owner','Manager','Cashier')
AND p.name IN ('pos.view','pos.create_sale','reports.sales');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Super Admin','Owner','Manager','Accountant','Auditor')
AND p.name='reports.sales';
