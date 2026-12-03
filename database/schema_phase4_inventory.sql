
DELIMITER $$
CREATE PROCEDURE add_phase4_inventory_columns()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='branch_id') THEN
    ALTER TABLE stock ADD COLUMN branch_id INT NULL AFTER id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='expiry_date') THEN
    ALTER TABLE stock ADD COLUMN expiry_date DATE NULL AFTER reorder_level;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND COLUMN_NAME='batch_no') THEN
    ALTER TABLE stock ADD COLUMN batch_no VARCHAR(80) NULL AFTER barcode;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND INDEX_NAME='idx_stock_branch') THEN
    ALTER TABLE stock ADD INDEX idx_stock_branch (branch_id);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock' AND INDEX_NAME='idx_stock_batch') THEN
    ALTER TABLE stock ADD INDEX idx_stock_batch (batch_no);
  END IF;
END$$
DELIMITER ;
CALL add_phase4_inventory_columns();
DROP PROCEDURE add_phase4_inventory_columns;

CREATE TABLE IF NOT EXISTS inventory_adjustments (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  adjustment_no VARCHAR(40) NOT NULL UNIQUE,
  stock_id INT NOT NULL,
  branch_id INT NULL,
  adjustment_type ENUM('stock_in','stock_out','damage','expired','correction') NOT NULL,
  qty INT NOT NULL,
  old_stock INT NOT NULL,
  new_stock INT NOT NULL,
  reason VARCHAR(255) NOT NULL,
  created_by INT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_adj_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_adj_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_adj_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_adj_stock_date (stock_id, created_at),
  INDEX idx_adj_type_date (adjustment_type, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stock_transfers (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  transfer_no VARCHAR(40) NOT NULL UNIQUE,
  stock_id INT NOT NULL,
  from_branch_id INT NOT NULL,
  to_branch_id INT NOT NULL,
  qty INT NOT NULL,
  status ENUM('completed','cancelled') NOT NULL DEFAULT 'completed',
  note VARCHAR(255) NULL,
  created_by INT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_trans_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_trans_from FOREIGN KEY (from_branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_trans_to FOREIGN KEY (to_branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_trans_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_trans_stock_date (stock_id, created_at),
  INDEX idx_trans_branches (from_branch_id, to_branch_id)
) ENGINE=InnoDB;

INSERT INTO permissions (name, description) VALUES
('inventory.view','View inventory and stock ledger'),
('inventory.adjust','Add stock in, stock out, damaged, expired, and correction entries'),
('inventory.transfer','Transfer stock between branches'),
('reports.inventory','View inventory valuation and low stock reports')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Super Admin','Owner','Manager','Stock Keeper','Production Manager')
AND p.name IN ('inventory.view','inventory.adjust','inventory.transfer','reports.inventory');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p
WHERE r.name IN ('Cashier') AND p.name='inventory.view';
