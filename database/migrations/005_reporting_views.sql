-- JANUSHAN ERP PRO Production Migration 005: corrected reporting/analytics views

CREATE OR REPLACE VIEW vw_current_stock_value AS
SELECT
  s.id AS stock_id,
  s.product_name,
  COALESCE(c.name, 'Uncategorized') AS category_name,
  COALESCE(s.current_stock, 0) AS current_stock,
  COALESCE(s.price, 0) AS selling_price,
  COALESCE(s.cost_price, 0) AS cost_price,
  COALESCE(s.current_stock, 0) * COALESCE(s.cost_price, 0) AS stock_value,
  COALESCE(s.reorder_level, 0) AS reorder_level
FROM stock s
LEFT JOIN categories c ON c.id = s.category_id
WHERE s.deleted_at IS NULL;

CREATE OR REPLACE VIEW vw_low_stock_products AS
SELECT stock_id, product_name, category_name, current_stock, reorder_level, selling_price, cost_price, stock_value
FROM vw_current_stock_value
WHERE current_stock <= reorder_level;

CREATE OR REPLACE VIEW vw_branch_inventory_value AS
SELECT
  b.id AS branch_id,
  COALESCE(b.branch_name, b.name) AS branch_name,
  COALESCE(b.branch_type, b.type) AS branch_type,
  COALESCE(SUM(bi.quantity * s.cost_price), 0) AS inventory_value,
  COALESCE(SUM(bi.quantity), 0) AS total_units
FROM branches b
LEFT JOIN branch_inventory bi ON bi.branch_id = b.id AND bi.deleted_at IS NULL
LEFT JOIN stock s ON s.id = bi.stock_id
WHERE b.deleted_at IS NULL
GROUP BY b.id, COALESCE(b.branch_name, b.name), COALESCE(b.branch_type, b.type);

CREATE OR REPLACE VIEW vw_van_collection_summary AS
SELECT
  vc.business_date,
  v.id AS van_id,
  v.van_code,
  v.vehicle_no,
  COALESCE(SUM(vc.cash_sales + vc.card_sales + vc.online_sales), 0) AS total_sales,
  COALESCE(SUM(vc.expenses), 0) AS total_expenses,
  COALESCE(SUM(vc.handed_over_amount), 0) AS total_handed_over,
  COALESCE(SUM((vc.cash_sales + vc.card_sales + vc.online_sales) - vc.expenses), 0) AS net_collection
FROM van_collections vc
INNER JOIN vans v ON v.id = vc.van_id
WHERE vc.deleted_at IS NULL
GROUP BY vc.business_date, v.id, v.van_code, v.vehicle_no;

CREATE OR REPLACE VIEW vw_trial_balance AS
SELECT
  coa.account_code,
  coa.account_name,
  coa.account_type,
  COALESCE(SUM(CASE WHEN je.status='posted' THEN jel.debit ELSE 0 END),0) AS debit,
  COALESCE(SUM(CASE WHEN je.status='posted' THEN jel.credit ELSE 0 END),0) AS credit,
  COALESCE(SUM(CASE WHEN je.status='posted' THEN jel.debit - jel.credit ELSE 0 END),0) AS net_balance
FROM chart_of_accounts coa
LEFT JOIN journal_entry_lines jel ON jel.account_id = coa.id
LEFT JOIN journal_entries je ON je.id = jel.journal_entry_id
WHERE coa.deleted_at IS NULL
GROUP BY coa.id, coa.account_code, coa.account_name, coa.account_type;
