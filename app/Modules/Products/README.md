# Product catalog — Phase 1.5

Products is the main sidebar entry. Create/edit, drawings, BOM and imports stay on the list/detail pages.
Every field has a visible label. Shared catalog persistence is in `app/Core/CatalogRepository.php`.

## Records and imports

- Products: required code (e.g. TYPE 103), name, category and existing system; optional default finish,
  glass specification and description. Drawings/documents use the existing protected attachment pipeline.
- Optional BOM: one active row per product/material, positive quantity to three decimal places, cut ends
  and notes. Coefficients use fixed or dimension bases for one product, in the material's stock unit. No material prices appear
  in BOM displays/exports. Fixed/dimension coefficients now calculate project output estimates in Phase 2.6.
- Product import accepts system names, finish codes/unambiguous names and category keys/labels.
  Import systems and finishes first; templates and preview are available on the Products page.
- Separate BOM import accepts existing product code and material code/art no.; import products and
  materials first. Products must be editable, materials visible and active. Commits are atomic and revalidate.
- Lists/export: CSV, XLSX and PDF; product/category/system/finish filters; BOM exports on product details.
  Global search, audit history and protected drawings are included. Soft deletion also removes active BOM
  rows and the product search entry, with audit records; active codes may then be reused.

## Permissions

`products.view/create/edit/delete/export/import` are independent. Product data scopes apply to CRUD,
BOM, documents, search, list data and exports. Own uses creator; assigned/department fall back to creator
until project/department ownership exists. Exports intersect view and export scopes. BOM also respects
`materials.view` scope; it never grants access to material records/prices. BOM imports require product edit
access. Product editing defaults to technical office, estimation, operations, data entry and system admin;
deleting defaults to operations and system admin. Lookups/materials in use cannot be deleted.

## Checks

Automated: `docker compose exec -T --user www-data app php tests/products_assets.php`.

1. Create a TYPE product, choose a system and finish, attach its drawing, then open its details.
2. Add/edit/remove a BOM material; verify unit, decimal quantity, required removal reason and duplicate guard.
3. Try an inactive/invisible material, foreign child ID and missing system. Verify rejection.
4. Use a view-only/scoped account; check forms, documents, search and all export formats.
5. Download/import templates. Duplicate codes and missing references must reject without partial writes.
6. Delete the product with a reason; confirm its BOM/search disappears and its code is reusable.

Phase 2.6 adds a labelled Quantity basis selection: fixed per piece (legacy default), width, height,
perimeter in metres, or area in m². `qty_per_unit` is the stock-unit coefficient. Existing imports without a
basis retain fixed behavior. Output estimates use unrounded dimensions and are planning quantities only;
see `../Outputs/README.md`. Product BOM edits do not post budgets, move stock or rewrite approved MTOs.

Phase 5.3 adds explicit profile/accessory cut rules inside product detail, with scoped imports/exports.
These are discrete saw-piece instructions, separate from BOM stock estimates. Generation copies immutable
snapshots; rule edits do not alter existing fabrication plans. See Fabrication/README.md and guide §9.16.
