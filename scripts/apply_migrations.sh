#!/usr/bin/env bash
set -euo pipefail
DB_NAME="${DB_NAME:-pos}"
DB_USER="${DB_USER:-janushan_erp_app}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"

echo "Running static security/portability checks before database migration..."
php tests/static_security_tests.php

read -rsp "MySQL password for ${DB_USER}: " DB_PASS; echo
for f in database/migrations/*.sql; do
  echo "Applying $f to ${DB_NAME}"
  mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" < "$f"
done
php tests/production_smoke_tests.php
