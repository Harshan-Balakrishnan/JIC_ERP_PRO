
CREATE TABLE IF NOT EXISTS raw_material_categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  status ENUM('active','inactive') DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS raw_materials (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category_id INT NULL,
  material_name VARCHAR(180) NOT NULL,
  unit VARCHAR(40) NOT NULL DEFAULT 'kg',
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  current_qty DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  reorder_level DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  status ENUM('active','inactive') DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_raw_material_category FOREIGN KEY (category_id) REFERENCES raw_material_categories(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_raw_material_name(material_name),
  INDEX idx_raw_material_stock(current_qty)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recipes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  stock_id INT NOT NULL,
  recipe_name VARCHAR(180) NOT NULL,
  output_qty DECIMAL(12,3) NOT NULL DEFAULT 1.000,
  output_unit VARCHAR(40) NOT NULL DEFAULT 'unit',
  status ENUM('active','inactive') DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_recipe_stock FOREIGN KEY (stock_id) REFERENCES stock(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_recipe_stock(stock_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recipe_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  recipe_id INT NOT NULL,
  raw_material_id INT NOT NULL,
  qty_required DECIMAL(12,3) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_recipe_item_recipe FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_recipe_item_material FOREIGN KEY (raw_material_id) REFERENCES raw_materials(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  UNIQUE KEY uq_recipe_material(recipe_id, raw_material_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS production_batches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  batch_no VARCHAR(60) NOT NULL UNIQUE,
  recipe_id INT NOT NULL,
  branch_id INT NULL,
  planned_qty DECIMAL(12,3) NOT NULL,
  produced_qty DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  waste_qty DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  material_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  labour_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  overhead_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cost_per_unit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  status ENUM('planned','in_progress','completed','cancelled') NOT NULL DEFAULT 'planned',
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  notes VARCHAR(255) NULL,
  created_by INT NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_prod_recipe FOREIGN KEY (recipe_id) REFERENCES recipes(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_prod_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_prod_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_prod_status(status),
  INDEX idx_prod_date(created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS production_material_usage (
  id INT AUTO_INCREMENT PRIMARY KEY,
  production_batch_id INT NOT NULL,
  raw_material_id INT NOT NULL,
  qty_used DECIMAL(12,3) NOT NULL,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_usage_batch FOREIGN KEY (production_batch_id) REFERENCES production_batches(id) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_usage_material FOREIGN KEY (raw_material_id) REFERENCES raw_materials(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_usage_batch(production_batch_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS raw_material_movements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  raw_material_id INT NOT NULL,
  movement_type ENUM('stock_in','production_use','waste','correction') NOT NULL,
  qty DECIMAL(12,3) NOT NULL,
  reference_type VARCHAR(60) NULL,
  reference_id INT NULL,
  note VARCHAR(255) NULL,
  created_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_rm_move_material FOREIGN KEY (raw_material_id) REFERENCES raw_materials(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_rm_move_user FOREIGN KEY (created_by) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_rm_move_date(created_at),
  INDEX idx_rm_move_type(movement_type)
) ENGINE=InnoDB;

INSERT IGNORE INTO raw_material_categories (id, name) VALUES
(1,'Dairy'),(2,'Sugar & Sweeteners'),(3,'Flavours'),(4,'Packaging'),(5,'Waffle Ingredients');

INSERT IGNORE INTO raw_materials (id, category_id, material_name, unit, unit_cost, current_qty, reorder_level) VALUES
(1,1,'Milk', 'L', 420.00, 100.000, 20.000),
(2,1,'Cream', 'L', 900.00, 40.000, 10.000),
(3,2,'Sugar', 'kg', 330.00, 80.000, 15.000),
(4,3,'Vanilla Flavour', 'L', 1800.00, 5.000, 1.000),
(5,4,'1KG Ice Cream Packet Container', 'unit', 95.00, 200.000, 50.000),
(6,5,'Waffle Mix', 'kg', 750.00, 30.000, 5.000);

INSERT IGNORE INTO permissions (name, description) VALUES
('production.view','View production module'),
('production.manage','Create and complete production batches');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p ON p.name IN ('production.view','production.manage')
WHERE r.name IN ('Owner','Super Admin','Production Manager','Manager');

INSERT IGNORE INTO recipes (id, stock_id, recipe_name, output_qty, output_unit) VALUES
(1, 3, '1KG Vanilla Ice Cream Packet Recipe', 1.000, 'packet'),
(2, 1, 'Waffle Cone Recipe', 1.000, 'unit'),
(3, 2, 'Waffle Cup Recipe', 1.000, 'unit');

INSERT IGNORE INTO recipe_items (recipe_id, raw_material_id, qty_required) VALUES
(1,1,1.200),(1,2,0.250),(1,3,0.180),(1,4,0.020),(1,5,1.000),
(2,6,0.080),(3,6,0.120);
