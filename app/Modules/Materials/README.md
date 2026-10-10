# Materials (Phase 1.4)

One Materials sidebar entry opens the catalog. Create/import/export actions belong on it; supplier pages
and documents are reached from a material. Both material and supplier imports are reachable from the catalog.

## Catalog

Code/art no., description, category, stock unit and default vendor are required. Codes retain leading zeros,
are unique among live rows, and can be reused after deletion. Inactive status keeps records available for
history/filtering; it does not delete them. Systems and finishes are optional active lookup references.
Colour, die no., glass type and notes are optional. Length is metres; width/thickness are millimetres; weight
is kg/m. These dimensions and stock thresholds accept up to three decimal places and non-negative values.
Reference price/VAT accepts two decimal places, with VAT between 0 and 100. A price requires its basis:
per kg, per stock unit or per metre. Blank price means unknown, distinct from zero.

Each material has one live link per vendor, including the default. Additional suppliers have item code,
optional price/basis/date and lead time (0–3650 days). The default item code stays synchronized in both
directions. Changing the default keeps previous suppliers linked. Supplier offers are independent from the
material's reference price and VAT; changing either does not silently update the other. Removing a supplier
needs a reason; change the default first to remove its link. Material deletion soft-deletes its supplier links
in the same transaction and is blocked by future live business references. Referenced vendors/lookups cannot
be deleted while still used by a live material/link. Writes update audit/search, including all supplier codes.
Documents use the shared storage/attachment pipeline.

## Permissions

View/edit/delete/export use material ownership (`created_by`); supplier actions inherit it. Exports intersect
view/export scope, documents require scoped view/edit. Assigned/department fall back to own until relevant
ownership columns exist. Lookup/vendor names and codes are available as material reference metadata;
viewing full vendor details still requires vendor permission.

`materials.view_prices` grants reference price/basis/VAT and supplier price/basis/date fields. Creating,
editing or importing prices also requires that action's permission. Storekeeper, production and data-entry
defaults exclude prices. Without price permission, forms/list data/CSV/XLSX/PDF omit them, history/audit
exports redact them, and non-empty forged inputs or import price cells are rejected. Blank price cells can
be omitted without that permission. Non-price edits preserve stored prices. Search never indexes prices.
The original audit data remains stored, with display/export redaction via manifest `audit_fields`.

## Imports

Import Materials or Material suppliers from the catalog, using CSV/XLSX and the downloadable templates.
Only the first worksheet is read. Material imports create records; code is required. Category/system use
unambiguous names; unit/finish/vendor accept an existing code or unambiguous name (code takes precedence).
Import lookup/vendor lists first. Blank minimum stock/reorder defaults to 0; blank Active defaults to Yes.
Price basis accepts `per_kg`, `per_unit`, `per_m` and the corresponding readable labels.

Supplier imports add new links to existing editable materials, identified by material code. The default
supplier is already linked; edit its code/offer from material details. Price dates accept YYYY-MM-DD or Excel
numeric dates. Repeated material codes/pairs, deleted references, ambiguous names, excess decimal
precision and invalid fields block import. Preview/commit revalidate; each file commits atomically.

Stock quantities/warehouses supplied in the client's sheet must be loaded with the Phase 3 inventory ledger.
This phase stores minimum/reorder thresholds only. A5 low-stock alerts depend on that ledger. No business
material data is seeded; the real lists still await Phase 1.7.

## Local checks

```bash
docker compose exec app php bin/install.php
docker compose exec -T --user www-data app php tests/materials.php
bash tests/smoke.sh
```

Integration checks cover HTTP CRUD, references/precision, supplier code synchronization and default changes,
price read/write boundaries, history/audit exports, CSV/XLSX/PDF, scopes, documents, import upload/preview/commit,
atomic rollback, deletion/reuse and clean sidebar navigation. Business fixtures are removed; audit records remain.

Manual checks:

1. Create an aluminium profile with system/finish, BAR unit, 6.5 m length, weight/m and minimum stock.
2. Add a second supplier/code/offer, search that code, filter by the supplier and export its links.
3. Switch the default supplier and verify the previous supplier stays linked; try removing the new default.
4. Sign in as Storekeeper and confirm material/supplier prices are absent, including exports.
5. Use an editor without price permission: update specifications and verify original prices remain intact.
6. Import valid material/supplier files, then test duplicate codes, ambiguous/missing references and bad decimals.
7. Verify documents, history/deletion reasons, and that Materials appears only once in the sidebar.

## Brand (migration 0031)

`brand` records the maker (El Sherif, Alumil, Reynaers…), which can differ from the default or additional vendors.
It is optional, searchable, exported and imported like the other specification fields.
