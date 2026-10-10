# Project outputs — Phase 2.6

Outputs is reached from Projects list/details. Only output-only users get a sidebar fallback. Physical units,
material estimates, imports and edit/create remain inside Outputs. All business controls have visible labels.

## Output items and identities

An output specifies a live project, optional same-project zone, accessible catalog product, item code,
description, width/height in mm, whole-piece quantity, optional finish/glass and notes. Item code is unique
within project/zone (including the general/no-zone location). Width/height support three decimal places,
0.001–1,000,000 mm; quantity supports 1–10,000 pieces. Areas use BCMath: width × height / 1,000,000. Per-piece
and total areas round independently to three decimals from unrounded dimensions. Workflow/area fields are
server controlled. Active projects only; output project identity cannot move.

Saving atomically creates one `project_item_units` row per piece. Codes contain normalized project, zone and
item segments plus the globally unique output ID and serial. Each segment is capped at 32 ASCII characters;
non-ASCII/empty segments fall back to ITEM. IDs prevent sanitized-code collisions. Existing codes are never
rewritten on project/zone/item renames. Reductions soft-retire highest planned serials; increases allocate
above the highest serial ever used, including retired units. Deletes soft-retire the entire planned output
and all active identities. Unit code and item/serial uniqueness include deleted rows, so no identity is reused.

Project→output→unit locks and current serial reads serialize resizing, including callers with earlier
repeatable-read snapshots. Any active unit beyond planned, printed label or business FK to outputs/units
locks edits/deletion/documents. Phase 3.1 site measurements are observational: they allow reviewed output
edits/document changes but protect deletion, retaining expected-dimension snapshots for technical review.
Future production/work-order/shipping writers must acquire these same locks
and update unit state/search/audit in their source transaction. Production transitions, printing and delivery
are Phase 5 work; this module exposes planned identities and read-only tracking fields, not manual posting.

## Estimates and visibility

Product BOM adds `quantity_basis`: fixed (legacy default), width_m, height_m, perimeter_m or area_m2.
`qty_per_unit` is the coefficient in the material stock unit. The estimate multiplies that coefficient by
the selected dimension of one piece, then by output quantity; per-piece and total round independently to
three decimals. BCMath details and exact-decimal SQL list/export calculations agree. Unsupported arbitrary
formula text is rejected. Coefficients must reflect stock units (e.g. bar conversion/waste); there is no
implicit unit conversion, price retrieval, stock reservation, budget consumption or approved MTO generation.
Estimates are live against the current catalog BOM, not approval snapshots. Phase 3.2 MTO copies these estimates into independently approved quantity/provenance snapshots. Unsupported/overflowing detail estimates show an explanatory message.

View/create/edit/delete/export/import use independent `projects.items.*` permissions. Assigned scopes follow
live project creator/managers/members; own/department uses output creator. Creation/import also requires
project view and create scope. Assignment never grants permissions. Existing restricted product links are
preservable on edits, but names, selectors, estimates and BOM lines require product view. Material rows
require material view. Export scope intersects output view. No financial fields are returned. Physical-unit
and output search apply current scopes; drawings use scoped Storage and lock with their output.

Imports create only, resolve project/zone/product/finish codes, validate whole quantities and commit items,
units and audit/search atomically. Lists provide readable project/item/zone filters, pagination and
CSV/XLSX/PDF exports; unit lists additionally filter status. Estimate row IDs combine output/BOM identities.

## Verify

```bash
docker compose exec -T --user www-data app php tests/outputs.php
docker compose exec -T --user www-data app php tests/products_assets.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Output checks use disposable fixtures for five bases, rounding, duplicate/forged fields, scopes, Storage,
search, unit retirement, stale-snapshot concurrency, atomic imports, exports, locks and reassignment.
`bin/seed-demo.php` adds fictional output/stage examples idempotently for staff-guide screenshots and refuses
production. Company output sheets remain unavailable; no real company data has been loaded.

Phase 5.4 now links permanent units to production assignments, separate discipline progress and retained QR
label batches. Physical status is the earliest assigned discipline; location is last reported. Legacy
label_printed_at now displays as First label generated at, not confirmation of physical printing. Assignment
FKs and existing tracking/document guards freeze source identity/specifications. See Production/README.md.

Phase 5.5 Delivery now links finished permanent units from Work orders/Production, retaining unit identity and
independent source scopes. Signed dispatch sets shipped, signed accepted site reports set received_on_site;
disputes stay shipped. All live disciplines must be ready before dispatch. See ../Delivery/README.md and guide §9.18.

Phase 5.6: permanent-unit pages link scoped installation/handover history. Pending/posted final project
handover guards output saves under the shared project lock; tracked-output deletion guards retain certificate
coverage. Draft final certificates do not freeze scope but must recheck all project units before submission.
See SiteWorks/README.md; no automatic project financial closure.
