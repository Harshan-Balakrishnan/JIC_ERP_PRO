-- JANUSHAN ERP PRO — Control & Monitoring Upgrade v1 safe rollback
-- Use only on staging or before live deployment if UAT fails. Always backup first.

DROP PROCEDURE IF EXISTS rollback_006_control_monitoring_v1;
DELIMITER $$
CREATE PROCEDURE rollback_006_control_monitoring_v1()
BEGIN
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='sales' AND CONSTRAINT_NAME='fk_sales_shift') THEN
    ALTER TABLE sales DROP FOREIGN KEY fk_sales_shift;
  END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='sales' AND COLUMN_NAME='shift_id') THEN
    ALTER TABLE sales DROP COLUMN shift_id;
  END IF;

  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='sms_opt_in') THEN ALTER TABLE customers DROP COLUMN sms_opt_in; END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='whatsapp_opt_in') THEN ALTER TABLE customers DROP COLUMN whatsapp_opt_in; END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='marketing_opt_in') THEN ALTER TABLE customers DROP COLUMN marketing_opt_in; END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='consent_source') THEN ALTER TABLE customers DROP COLUMN consent_source; END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='consent_collected_at') THEN ALTER TABLE customers DROP COLUMN consent_collected_at; END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='consent_collected_by') THEN ALTER TABLE customers DROP COLUMN consent_collected_by; END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='opt_out_at') THEN ALTER TABLE customers DROP COLUMN opt_out_at; END IF;
  IF EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='opt_out_reason') THEN ALTER TABLE customers DROP COLUMN opt_out_reason; END IF;
END$$
DELIMITER ;
CALL rollback_006_control_monitoring_v1();
DROP PROCEDURE rollback_006_control_monitoring_v1;

DROP TABLE IF EXISTS backup_status_logs;
DROP TABLE IF EXISTS customer_consent_logs;
DROP TABLE IF EXISTS alert_rules;
DROP TABLE IF EXISTS system_alerts;
DROP TABLE IF EXISTS daily_closings;
DROP TABLE IF EXISTS cashier_shifts;

DELETE rp FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE p.name IN ('closing.view','closing.manage','closing.approve','shifts.open','shifts.close_own','shifts.view_all','owner.dashboard','alerts.view','alerts.manage','customer.consent.manage','customers.export_phone','audit.view');
DELETE FROM permissions WHERE name IN ('closing.view','closing.manage','closing.approve','shifts.open','shifts.close_own','shifts.view_all','owner.dashboard','alerts.view','alerts.manage','customer.consent.manage','customers.export_phone','audit.view');
