# Asset register — Phase 1.6

Assets has one main sidebar entry. Maintenance, documents and imports stay inside its list/detail pages.
The URL is `/asset-register`, avoiding the static `/assets` directory. Every form field has a visible label.

## Records and imports

Asset code (generated as `AST-{seq:4}` if empty), name, category and location; optional serial, brand/model,
custodian, purchase date/value, vendor, warranty end, next maintenance date and notes. Status is active,
under maintenance, retired or lost. Categories come from Settings → Lookups. Documents use protected
attachments; lists, search, history and CSV/XLSX/PDF exports use existing shared services.

Import templates resolve category names, vendor codes/unambiguous names and custodian username/email/
unambiguous name. Custodians must be active. Dates accept ISO dates or Excel serials; blank status defaults
to active. Codes must be unique among active assets. Preview and commit both validate; imports are atomic.

## Maintenance and reminders

Log completed maintenance with date, type, optional cost/vendor/notes and next due date. Future completed
maintenance and next dates before the service date are rejected. Latest means service date, then record ID.
A next due date on the latest service updates the asset schedule; older service entries leave it alone.
Removing/backdating the latest service or clearing its next due date restores the remaining latest date
(or clears the schedule), only if the current schedule still matches the removed/changed service. Manual
schedule overrides survive removal/backdating. Directly editing the asset can set its schedule independently.
All changes, including automatic schedule updates, are audited. Asset deletion soft deletes maintenance too.

A25 uses the existing 15-minute alarm scan, with separate `asset_maintenance_due` and `asset_warranty_ending`
rules. Defaults are 7/1/0 days before maintenance and 30/7/1/0 before warranty expiry. A delayed scan catches
the closest eligible interval; each due date/interval/custodian notifies once. Overdue maintenance remains a
warning; expired warranties, retired/lost/deleted assets are excluded. Clearing/changing dates resolves stale
conditions on the next scan. Empty reminder settings disable that rule; non-integer/out-of-range entries
are ignored. Valid days are 0–365.

Recipients are the active custodian if they can view this asset. With no custodian, use the creator and
asset editors whose permissions/scopes allow it. Unauthorized/inactive custodians receive no notification.
The generic notification preferences and email queue apply.

## Permissions

`assets.view/create/edit/delete/export/import/view_values` are independent. Purchase values and maintenance
costs require `assets.view_values`, including forms, writes, imports, list JSON, exports and audit history.
Non-financial edits preserve stored values; forged non-empty values are rejected. Files themselves follow
asset view/edit permissions, so an invoice uploaded as a document is visible to permitted asset viewers.

Assigned scope allows assets created by the user or assigned to them as custodian; own uses creator and
department currently falls back to creator. CRUD, maintenance, documents, search and exports enforce scopes;
exports intersect view and export scopes. Production manager/supervisor, storekeeper and technical office
default to assigned view/export. Editing defaults to system admin, operations, supply chain and data entry;
financial values to system admin, operations, supply chain, finance, accountant and HR. Permissions remain
editable by administrators. References prevent deleting categories/vendors still in use.

## Checks

Automated: `docker compose exec -T --user www-data app php tests/products_assets.php`.
Use `tests/form_labels.php` for rendered labels, and `tests/smoke.sh` for main pages/lists.

1. Create an asset, assign a custodian and dates; verify generated/manual codes and persistent field labels.
2. Log current/historical services and edit/remove them; verify schedule chronology and manual overrides.
3. As a custodian, verify assigned access in lists, details, documents, search, maintenance and exports.
4. As a non-financial editor, verify hidden values, preserved stored values and rejected forged input/imports.
5. Verify reminder deduplication, rescheduling/resolution and retired/unauthorized custodian exclusions.
6. Import good/bad CSV/XLSX files and export all formats; bad references must leave no partial records.
7. Delete an asset with a reason; confirm child maintenance/search disappear and its code can be reused.

Integration tests use temporary fixtures and a private alarm rule; they never scan real application rules.
