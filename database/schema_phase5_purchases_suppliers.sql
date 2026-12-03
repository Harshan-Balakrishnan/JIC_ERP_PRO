
CREATE TABLE IF NOT EXISTS suppliers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_code VARCHAR(40) NOT NULL UNIQUE,
  supplier_name VARCHAR(180) NOT NULL,
  contact_person VARCHAR(150) NULL,
  phone VARCHAR(30) NULL,
  email VARCHAR(160) NULL,
  address VARCHAR(255) NULL,
  opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  current_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_suppliers_created_by FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_supplier_name (supplier_name),
  INDEX idx_supplier_phone (phone),
  INDEX idx_supplier_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_orders (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  po_no VARCHAR(45) NOT NULL UNIQUE,
  supplier_id INT NOT NULL,
  branch_id INT NOT NULL,
  ordered_by INT NOT NULL,
  order_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expected_date DATE NULL,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  balance_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  payment_status ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
  po_status ENUM('draft','ordered','received','cancelled') NOT NULL DEFAULT 'draft',
  notes VARCHAR(255) NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_po_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_po_user FOREIGN KEY (ordered_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_po_supplier_date (supplier_id, order_date),
  INDEX idx_po_branch_date (branch_id, order_date),
  INDEX idx_po_status (po_status),
  INDEX idx_po_payment_status (payment_status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS purchase_order_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  purchase_order_id BIGINT NOT NULL,
  stock_id INT NOT NULL,
  product_name VARCHAR(180) NOT NULL,
  qty INT NOT NULL,
  unit_cost DECIMAL(10,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  received_qty INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_poi_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_poi_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_poi_po (purchase_order_id),
  INDEX idx_poi_stock (stock_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS supplier_payments (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT NOT NULL,
  purchase_order_id BIGINT NULL,
  payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  amount DECIMAL(12,2) NOT NULL,
  payment_method ENUM('cash','bank','cheque','online') NOT NULL DEFAULT 'cash',
  reference_no VARCHAR(100) NULL,
  note VARCHAR(255) NULL,
  created_by INT NOT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_sp_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_sp_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_sp_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_sp_supplier_date (supplier_id, payment_date),
  INDEX idx_sp_po (purchase_order_id)
) ENGINE=InnoDB;

INSERT INTO permissions (name, description) VALUES
('suppliers.view','View suppliers'),
('suppliers.create','Create suppliers'),
('purchases.view','View purchase orders'),
('purchases.create','Create purchase orders'),
('purchases.receive','Receive purchase stock'),
('purchases.payments','Record supplier payments')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Super Admin','Owner','Manager','Stock Keeper','Production Manager','Accountant')
AND p.name IN ('suppliers.view','suppliers.create','purchases.view','purchases.create','purchases.receive','purchases.payments');

INSERT INTO suppliers (supplier_code, supplier_name, contact_person, phone, address, created_by)
SELECT 'SUP-0001', 'Default Ice Cream Raw Material Supplier', 'Manager', '', 'Vavuniya, Sri Lanka', u.id
FROM users u WHERE u.username='owner'
ON DUPLICATE KEY UPDATE supplier_name=VALUES(supplier_name);
