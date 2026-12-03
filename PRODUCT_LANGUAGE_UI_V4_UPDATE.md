# JIC ERP PRO — UI, logo and multilingual product-name update (v4)

## What changed
- Fixed oversized logo rendering with strict responsive logo bounds and bumped static cache version.
- Refined dashboard cards, panels, tables, controls and modal styling; added subtle entrance/hover motion and respects reduced-motion accessibility preferences.
- Expanded Tamil/Sinhala translations for dashboard labels and common navigation/workflow text. Some less-common module-specific text can still remain English.
- Added separate editable Tamil and Sinhala product-name fields. English remains the canonical product name; POS, inventory, product management and dashboard stock rows display the translated name when provided, otherwise fall back to English.
- Existing data is preserved. No live database was accessed or changed by building this package.

## Required one-time database migration
1. Export/backup the `pos` database in phpMyAdmin first.
2. Open phpMyAdmin → select database `pos` → SQL.
3. Run `database/2026_10_20_multilingual_product_names.sql` once.
4. Copy files from `server_source/janushan_erp_pro/` into your existing app folder, preserving your current `.env`.
5. In Chrome use Ctrl+Shift+R. If an old page remains, open DevTools → Application → Service Workers → Unregister, then reload.
6. Go to Dashboard → Manage Products / Edit / Photos. Edit a product and fill Tamil and Sinhala names, then save. Upload genuine product photos as needed.

## Important
- Do not import a new database or overwrite your existing database.
- Static checks only; the PHP runtime used to prepare this package has no PDO MySQL driver, so a live database smoke test was not possible. Test one product in a backup/local copy first.
- The language selector translates interface strings, not every text in every module yet. Product names use per-product fields above.
