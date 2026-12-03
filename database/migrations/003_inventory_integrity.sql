-- JANUSHAN ERP PRO Production Migration 003: inventory integrity for factory/branch/van stock

CREATE TABLE IF NOT EXISTS branch_inventory (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  stock_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 0,
  reorder_level INT NOT NULL DEFAULT 10,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_branch_stock (branch_id, stock_id),
  CONSTRAINT fk_branch_inventory_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_branch_inventory_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_branch_inventory_qty (quantity)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS branch_stock_transfers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  transfer_no VARCHAR(50) NOT NULL UNIQUE,
  from_branch_id INT NULL,
  to_branch_id INT NOT NULL,
  stock_id INT NOT NULL,
  quantity INT NOT NULL,
  transfer_status ENUM('pending','approved','completed','cancelled') NOT NULL DEFAULT 'pending',
  notes VARCHAR(255) NULL,
  created_by INT NULL,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  completed_at DATETIME NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_transfer_from_branch FOREIGN KEY (from_branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_transfer_to_branch FOREIGN KEY (to_branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_transfer_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_transfer_status (transfer_status),
  INDEX idx_transfer_created_at (created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS vans (
  id INT AUTO_INCREMENT PRIMARY KEY,
  van_code VARCHAR(30) NOT NULL UNIQUE,
  vehicle_no VARCHAR(50) NOT NULL UNIQUE,
  van_name VARCHAR(120) NULL,
  driver_name VARCHAR(120) NULL,
  driver_phone VARCHAR(30) NULL,
  assigned_branch_id INT NULL,
  status ENUM('active','maintenance','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_van_branch FOREIGN KEY (assigned_branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_van_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS van_inventory (
  id INT AUTO_INCREMENT PRIMARY KEY,
  van_id INT NOT NULL,
  stock_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 0,
  loaded_qty INT NOT NULL DEFAULT 0,
  sold_qty INT NOT NULL DEFAULT 0,
  returned_qty INT NOT NULL DEFAULT 0,
  damaged_qty INT NOT NULL DEFAULT 0,
  business_date DATE NOT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_van_stock_date (van_id, stock_id, business_date),
  CONSTRAINT fk_van_inventory_van FOREIGN KEY (van_id) REFERENCES vans(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_van_inventory_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_van_inventory_date (business_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS van_collections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  van_id INT NOT NULL,
  business_date DATE NOT NULL,
  cash_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
  card_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
  online_sales DECIMAL(12,2) NOT NULL DEFAULT 0,
  expenses DECIMAL(12,2) NOT NULL DEFAULT 0,
  handed_over_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  notes VARCHAR(255) NULL,
  created_by INT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_van_collection_van FOREIGN KEY (van_id) REFERENCES vans(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_van_collection_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_van_collection_date (business_date)
) ENGINE=InnoDB;

DROP PROCEDURE IF EXISTS migrate_003_stock_movements;
DELIMITER $$
CREATE PROCEDURE migrate_003_stock_movements()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='location_type') THEN
    ALTER TABLE stock_movements ADD COLUMN location_type ENUM('factory','branch','van') NULL AFTER branch_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='location_id') THEN
    ALTER TABLE stock_movements ADD COLUMN location_id INT NULL AFTER location_type;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='source_location_type') THEN
    ALTER TABLE stock_movements ADD COLUMN source_location_type ENUM('factory','branch','van') NULL AFTER location_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='source_location_id') THEN
    ALTER TABLE stock_movements ADD COLUMN source_location_id INT NULL AFTER source_location_type;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='destination_location_type') THEN
    ALTER TABLE stock_movements ADD COLUMN destination_location_type ENUM('factory','branch','van') NULL AFTER source_location_id;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='destination_location_id') THEN
    ALTER TABLE stock_movements ADD COLUMN destination_location_id INT NULL AFTER destination_location_type;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='movement_status') THEN
    ALTER TABLE stock_movements ADD COLUMN movement_status ENUM('draft','posted','reversed','cancelled') NOT NULL DEFAULT 'posted' AFTER note;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='approved_by') THEN
    ALTER TABLE stock_movements ADD COLUMN approved_by INT NULL AFTER created_by;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND COLUMN_NAME='approved_at') THEN
    ALTER TABLE stock_movements ADD COLUMN approved_at DATETIME NULL AFTER approved_by;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND INDEX_NAME='idx_stock_movements_location') THEN
    ALTER TABLE stock_movements ADD INDEX idx_stock_movements_location (location_type, location_id, created_at);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stock_movements' AND INDEX_NAME='idx_stock_movements_status') THEN
    ALTER TABLE stock_movements ADD INDEX idx_stock_movements_status (movement_status);
  END IF;
END$$
DELIMITER ;
CALL migrate_003_stock_movements();
DROP PROCEDURE migrate_003_stock_movements;

CREATE TABLE IF NOT EXISTS inventory_reconciliations (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  reconciliation_no VARCHAR(50) NOT NULL UNIQUE,
  location_type ENUM('factory','branch','van') NOT NULL,
  location_id INT NULL,
  status ENUM('draft','approved','posted','cancelled') NOT NULL DEFAULT 'draft',
  notes VARCHAR(255) NULL,
  created_by INT NOT NULL,
  approved_by INT NULL,
  approved_at DATETIME NULL,
  posted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_recon_created_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_recon_location (location_type, location_id),
  INDEX idx_recon_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS inventory_reconciliation_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  reconciliation_id BIGINT NOT NULL,
  stock_id INT NOT NULL,
  system_qty INT NOT NULL,
  counted_qty INT NOT NULL,
  variance_qty INT NOT NULL,
  reason VARCHAR(255) NULL,
  CONSTRAINT fk_recon_item_recon FOREIGN KEY (reconciliation_id) REFERENCES inventory_reconciliations(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_recon_item_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_recon_item_stock (reconciliation_id, stock_id)
) ENGINE=InnoDB;
