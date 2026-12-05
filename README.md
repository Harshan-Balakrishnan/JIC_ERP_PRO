# Janushan ERP Pro

The current review branch includes POS, inventory, accounting and online-order foundations. It is under review and has not been approved for production use.

## Runtime and safe setup

- Use an isolated development or staging database and a supported PHP runtime. The online-order code uses `array_is_list`, which requires PHP 8.1 or newer. The local XAMPP PHP 8.0.30 test failed on this requirement; compatibility with a particular PHP version and its extensions must be verified before deployment.
- PDO MySQL and a correctly configured OpenSSL installation are required for the applicable database and Firebase identity checks.
- Start with [the local developer guide](docs/LOCAL_DEVELOPER_GUIDE.md), [staging checklist](docs/deployment/STAGING_DEPLOYMENT_CHECKLIST.md), and [backup and restore strategy](docs/deployment/BACKUP_RESTORE.md). Review the complete schema and migration order against an isolated database before applying anything.
- The web entry point is `public/index.php`, not the obsolete `public/index.html`. Configure the server document root and access controls according to the deployment guide.
- Keep the public catalogue and ordering features disabled until mappings, security, staging tests, and owner approval are complete. Never commit credentials or use a production database for tests.

Green automated checks do not replace a backup restore drill, permission checks, transaction reconciliation, and owner acceptance.
