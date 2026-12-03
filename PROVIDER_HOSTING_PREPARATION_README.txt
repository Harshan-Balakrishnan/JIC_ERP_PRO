JANUSHAN ERP PRO — PROVIDER.LK HOSTING PREPARATION

STATUS: PREPARED FOR DEPLOYMENT; NOT UPLOADED OR LIVE.
Target URL: https://erp.janushanicecream.lk
Application: PHP 8.1+ and MySQL/MariaDB (PDO MySQL required).

IMPORTANT BEFORE UPLOAD
1. Keep your current XAMPP project and database unchanged. Make a full file backup and export the existing `pos` database before any migration.
2. Do not upload your local .env file. This package intentionally excludes it. Create a fresh production .env on the server using .env.example as a template.
3. Do not use the local XAMPP root account or an empty database password in production. Create a dedicated database and database user in DirectAdmin, with a strong unique password and only required privileges.
4. Do not import all SQL schema files into an existing database. The existing `pos` database may already contain tables. Review the schema and apply only approved, necessary migrations after backup.
5. Do not change the domain's nameservers. The public website must remain on Vercel. Create only the ERP subdomain and point its DNS record to the hosting account using the exact values Provider.lk supplies.
6. Set the subdomain document root to this application folder (the folder containing index.php and .htaccess), if DirectAdmin permits it. The root .htaccess routes the app's friendly paths to public/ and blocks direct access to sensitive project folders.
7. After upload, create the .env file in this folder and set: DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS, DB_CHARSET=utf8mb4, APP_ENV=production, APP_DEBUG=false, APP_URL=https://erp.janushanicecream.lk, APP_TIMEZONE=Asia/Colombo. Use the actual database host provided by DirectAdmin; do not assume it is 127.0.0.1.
8. Enable SSL for erp.janushanicecream.lk and force HTTPS after DNS resolves and the certificate is issued.
9. Check permissions, upload limits, PHP version/extensions and error logs before testing. Never leave debug errors visible to staff.
10. Test login/logout, product list, dashboard stats, POS sale, stock update, production, expenses, reports and file uploads with test data before entering real transactions.

PRE-DEPLOYMENT VALIDATION PERFORMED IN PREPARATION ENVIRONMENT
- PHP syntax lint: 112 PHP files passed.
- Static security checks: passed.
- PWA static checks: passed.
- Control/monitoring static checks: passed.
- Live database and full business-workflow tests: NOT RUN. The preparation environment lacks the PDO MySQL driver and does not have access to your XAMPP database or Provider.lk account. Therefore this is not a production certification.

DEPLOYMENT LAYOUT
Upload the contents of this `janushan_erp_pro` folder into the document root configured for erp.janushanicecream.lk. Do not upload the outer ZIP as a public downloadable file. Do not place database exports or backups inside the public document root.

ROLLBACK
If the deployment is faulty, disable the subdomain or restore the previous application backup. Do not restore/overwrite the production database unless a database change was made and the rollback has been reviewed.
