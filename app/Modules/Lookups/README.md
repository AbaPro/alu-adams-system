# Lookups (Phase 1.1)

Settings → Lookups manages departments, units, finishes, systems, material categories, asset categories and
warehouses. The sidebar links directly to Lookups only for users who do not have settings access.

The module uses `lookups.view/create/edit/delete/export/import`. System Admin receives all six permissions;
HR receives view and export. The existing full-access roles retain access. Lookups are shared company-wide.

Units include a quantity precision of 0–3 decimal places. Finishes use powder/anodize/mill types. Material
categories support a parent category and reject ancestor cycles. Departments and warehouses can have an active
user as manager. Warehouses include location and a factory-store flag.

Names (or codes for units and finishes) are unique among live records. Soft deletion requires a reason of at
least `justification.min_length` characters. Referencing live records prevent deletion, including users assigned
to a department and child material categories. Future modules must add foreign keys to these tables so they
participate in the deletion guard. Audit and search updates happen in the save/delete transaction.

Import templates are available for all seven types through the existing import tool. Reference columns take
existing record IDs, visible in detail pages or the optional ID list column. Import parents before children.
Imports add records, with preview validation and commit-time revalidation; they never overwrite existing data.

Only units and categories are seeded from the planning documents; the existing ten departments are retained.
Systems, finishes and warehouses await company data. Phase 1.2 adds optional system-to-vendor links; live
systems block vendor deletion. Lookup records do not need document attachments or deadline alarms.

## Verification

```bash
docker compose exec -T app php bin/install.php
tests/smoke.sh
docker compose exec -T --user www-data app php tests/lookups.php
```

The integration script uses the running app at port 80 inside the local container. It exercises HTTP permissions,
CSRF, details/forms, templates and exports, then repository validation, relationships, audit/search, deleted-name
reuse and atomic imports. Business fixtures are rolled back; temporary users, roles and sessions are removed.
Successful export checks remain in the audit trail.

For a manual check:

1. Sign in as an administrator and open Settings → Lookups. Open each of the seven lists and its New lookup form.
2. Create a finish with code `RAL 9007`, name `Grey aluminium`, and type Powder coating. Edit its name; open History
   and search for the code in the top bar. Export the list in CSV, XLSX and PDF.
3. Create parent and child material categories. Attempt to make the parent a child of its child: validation should
   reject the cycle. Try deleting the parent: the child should block deletion.
4. Assign a test user to a department. Deleting that department with a valid reason should return a conflict.
5. Delete an unused finish with a reason. It disappears from the list and search, and its code can be reused.
6. Download a Units import template. Upload a valid row, preview it, then commit. Repeated/existing codes and
   decimal counts outside 0–3 should be rejected before commit.
7. Use a role with only `lookups.view`. Lists and details load; create/edit/delete, imports and exports return 403.

## Import references

Reference columns (system vendor, warehouse manager, parent category) accept a record ID, a code or name (vendors),
a username, email or name (users) or a name (categories). Ambiguous or unknown values are reported per row.

Phase 7.7 (migration 0047): a warehouse may have a **store category** and a **project**. A categorised store
accepts only materials of that category or its sub-categories, checked by the stock boundary when a material first
enters the store (existing balances stay). A project store issues and takes issue returns only for its own project.
Tests: `tests/store_categories.php`.
