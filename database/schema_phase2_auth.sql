
CREATE TABLE IF NOT EXISTS branches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  type ENUM('factory','retail_shop','van','warehouse') NOT NULL DEFAULT 'retail_shop',
  location VARCHAR(180) NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_branch_type (type),
  INDEX idx_branch_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS roles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id INT NOT NULL,
  permission_id INT NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_rp_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NULL,
  role_id INT NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  username VARCHAR(80) NOT NULL UNIQUE,
  email VARCHAR(160) NULL UNIQUE,
  phone VARCHAR(30) NULL,
  password_hash VARCHAR(255) NOT NULL,
  status ENUM('active','inactive','blocked') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL,
  deleted_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id) ON UPDATE CASCADE ON DELETE RESTRICT,
  INDEX idx_users_role (role_id),
  INDEX idx_users_branch (branch_id),
  INDEX idx_users_status (status)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(120) NOT NULL,
  description TEXT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON UPDATE CASCADE ON DELETE SET NULL,
  INDEX idx_logs_user (user_id),
  INDEX idx_logs_action (action),
  INDEX idx_logs_created (created_at)
) ENGINE=InnoDB;

INSERT INTO branches (id, name, type, location) VALUES
(1, 'Vavuniya Factory', 'factory', 'Vavuniya'),
(2, 'Nelukkulam Retail Shop', 'retail_shop', 'Nelukkulam, Vavuniya')
ON DUPLICATE KEY UPDATE name=VALUES(name), type=VALUES(type), location=VALUES(location);

INSERT INTO roles (name, description) VALUES
('Super Admin','Full system control'),('Owner','Business owner dashboard and approvals'),('Manager','Branch and operational management'),('Cashier','POS billing and sales'),('Stock Keeper','Inventory and stock control'),('Production Manager','Factory production control'),('Accountant','Finance and reports'),('Auditor','Read-only audit access')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT INTO permissions (name, description) VALUES
('dashboard.view','View dashboard'),('products.manage','Manage products'),('inventory.manage','Manage inventory'),('sales.manage','Manage sales'),('reports.view','View reports'),('users.manage','Manage users'),('settings.manage','Manage settings')
ON DUPLICATE KEY UPDATE description=VALUES(description);

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r CROSS JOIN permissions p WHERE r.name IN ('Super Admin','Owner');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.name='Manager' AND p.name IN ('dashboard.view','products.manage','inventory.manage','sales.manage','reports.view');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.name='Cashier' AND p.name IN ('dashboard.view','sales.manage');

INSERT IGNORE INTO role_permissions (role_id, permission_id)
SELECT r.id, p.id FROM roles r JOIN permissions p WHERE r.name='Stock Keeper' AND p.name IN ('dashboard.view','products.manage','inventory.manage','reports.view');

INSERT IGNORE INTO users (branch_id, role_id, full_name, username, email, password_hash, status)
SELECT 2, r.id, 'Janushan Owner', 'owner', 'owner@janushan.local', '$2y$10$EFyQREggqWUycTnfTUdXO.KYkVhON3G2k03KgFOF9ffK2Th1o5oVS', 'active'
FROM roles r WHERE r.name='Owner';

-- Bootstrap owner account is created for initial install; production migration 001 forces password change.
