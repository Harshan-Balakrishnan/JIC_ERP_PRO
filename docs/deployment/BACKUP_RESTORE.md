# Backup and Restore Strategy

## Daily database backup
Run nightly after business close:

```bash
mysqldump --single-transaction --routines --triggers --events \
  -u janushan_backup -p pos | gzip > /secure_backups/janushan_erp_$(date +%F_%H%M).sql.gz
```

## File backup
Back up:
- `.env`
- `storage/uploads/`
- application release package checksum

## Retention
- Daily backups: 30 days
- Weekly backups: 12 weeks
- Monthly backups: 12 months

## Restore test
At least once per month:
1. Restore the newest backup into staging.
2. Run migrations if needed.
3. Run `php tests/production_smoke_tests.php`.
4. Verify login, dashboard, stock, sales, accounting, and reports.

## Disaster recovery target
- RPO: maximum 24 hours of data loss with daily backups.
- RTO: restore within 4–8 hours depending on hosting provider.

For lower RPO, enable hourly binary log backups or managed cloud point-in-time recovery.
