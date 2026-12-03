# Security Endpoint Matrix

All write endpoints must be authenticated, authorized, CSRF-protected, and audited where business data changes.

| Endpoint | Method | Required Permission | CSRF | Audit |
|---|---:|---|---:|---:|
| api/insert_stock.php | POST | products.manage | Yes | Yes |
| api/pos/create_sale.php | POST | pos.create_sale | Yes | Yes |
| api/pos/cancel_sale.php | POST | pos.create_sale | Yes | Yes |
| api/pos/return_items.php | POST | pos.create_sale | Yes | Yes |
| api/inventory/adjust.php | POST | inventory.manage | Yes | Yes |
| api/inventory/transfer.php | POST | inventory.manage | Yes | Yes |
| api/inventory/reconcile.php | POST | inventory.manage | Yes | Yes |
| api/purchases/create.php | POST | purchases.create | Yes | Existing |
| api/purchases/receive.php | POST | purchases.receive | Yes | Yes |
| api/production/create_batch.php | POST | production.manage | Yes | Existing |
| api/production/complete_batch.php | POST | production.manage | Yes | Yes |
| api/expenses/create.php | POST | expenses.create | Yes | Yes |
| api/payroll/generate.php | POST | payroll.manage | Yes | Existing |
| api/payroll/post.php | POST | payroll.manage | Yes | Yes |
| api/branch_van/branches.php?action=create | POST | branches.manage | Yes | Yes |
| api/branch_van/vans.php?action=create | POST | vans.manage | Yes | Yes |
| api/branch_van/vans.php?action=save_collection | POST | vans.manage | Yes | Yes |

Read endpoints require a valid authenticated session and appropriate view/report permission.
