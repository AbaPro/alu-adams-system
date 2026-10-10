# Material takeoffs — Phase 3.2

MTO is inside Technical office, reached through Projects. MTO-only users see the Technical office fallback;
there is no additional MTO sidebar item when either parent is reachable. Lines, BOM copying and imports are
child actions. Business fields have persistent visible labels.

Migration 0018 adds mto_series, mtos and mto_items. Series fix project/number. Numbering uses
`numbering.mto` (`{project}/{yy}/{seq}`). Revision starts at zero; series/revision uniqueness includes retired
drafts, and one generated active-series key enforces one current live revision. Project→series→revision locks
serialize state changes, document writes and highest-ever revision allocation. Business FKs protect project,
zone, material, budget and output references. Even removed historical source references remain protected.

Draft headers record optional zone, date, BOQ reference, VAT and notes; project identity cannot move. A zone
change requires an empty draft. Lines store ALU/ACC/GLASS/STEEL/OTHER section, material/output/budget links,
description/art number, quantity/unit, finish, width/length, weight, price basis, required date and remarks.
Linked materials require accessible active material and its exact stock unit. Outputs must be accessible and
in the same project/zone. Budget links must be accessible approved project lines, with compatible material.
Budget-unit conversion is the later posting module's responsibility. MTO itself posts no consumption.

BOM copying locks project/output/product/BOM and reads current locked estimates. It requires the complete BOM
to be accessible, rejects duplicates in a draft and snapshots output dimensions/pieces, BOM basis/coefficient
and original estimated quantity. Quantities round to three decimals through the existing BCMath estimate.
Review sections, waste and stock-unit coefficients before approval. Manual changes retain original source
provenance. MTO source FKs lock output changes; later catalog/BOM edits cannot rewrite MTO snapshots.

Quantity/weight/dimensions use DECIMAL(14,3), money DECIMAL(15,2). Positive quantity required. Use either unit
price or price/kg with positive total weight. VAT applies to exact extended line value before rounding, and
unit price including VAT rounds independently. Overflow and unsupported precision are rejected. Unpriced
lines have NULL totals; header total explicitly includes priced lines only. It is not a complete valuation
when unpriced lines exist. Zero price represents a priced free item, not an unknown price.

`technical.mto.view_prices` is global field authority, like material prices, independent from object access.
It gates forms, details, line history, audits, lists, CSV/XLSX/PDF and PDF totals. Non-price edits preserve stored
prices; forged price fields are rejected. Approval payloads and search contain no financial fields. Uploaded
supporting documents are the business package and must be handled according to their contents.

Review requires nonempty lines, current/future required dates and evidence categories from
`technical.mto.required_documents` (default [document]). Fixed steps are technical check then Operations
approval. Requester cannot approve either step; one authorized nonrequester may hold both steps. Rejection
or withdrawal restores the draft. Approval saves preparer/checker/approver/time and locks header, lines and
files. Core approval SLA reminders apply. Required dates describe material demand, not actual receipt;
purchasing will own supply/receipt deadline actions and alarms.

Only the current approved MTO can produce a successor draft. Lines, prices and provenance copy; supporting
files and approvals do not. Older approved revisions retain immutable signoffs and evidence. They are not
silently changed or reopened. Procurement must resolve the intended approved revision explicitly and use
stable MTO-line source identities; a draft successor is not purchase authority. Deleting an unused draft
restores its approved predecessor and never reuses its revision number. Numbers remain reserved permanently.

Eleven permissions: view/create/edit/delete/submit/revise/export/import/view_prices/check/approve. Assigned
scope follows live project creator/managers/team; own/department follows MTO creator. Creation also requires
project view plus create scope. Exports intersect view/export. Check/approve have global workflow authority
and grant no unrelated object access. Scoped search, protected Storage and history reuse the platform.
Default read/export includes admin/CEO/Operations/Technical Office/PM/Supply Chain/Purchasing/Storekeeper/
Finance/Accountant; writes default admin/Operations/Technical Office/PM, with assigned Technical Office/PM.
Price authority defaults admin/Operations/Technical Office/Supply Chain/Purchasing/Finance/Accountant.

Line imports resolve current draft MTO number and optional material code, preview validation, and commit
atomically through saveLine. Optional output/budget references use record IDs. Headers are created in the UI.
Register and child-line lists export CSV/XLSX/PDF; dedicated landscape MTO PDF groups sections and includes
specifications, signoffs and permitted prices. The exact company paper layout still needs its source sample
in the workspace; this PDF follows the documented columns. Stock availability, reservations and ordering
quantities await Phase 3.3/3.4, and are shown as unavailable rather than fabricated balances.

Verification:

```bash
docker compose exec -T --user www-data app php tests/mto.php
docker compose exec -T --user www-data app php tests/outputs.php
docker compose exec -T --user www-data app php tests/products_assets.php
docker compose exec -T --user www-data app php tests/technical.php
docker compose exec -T --user www-data app php tests/budgets.php
docker compose exec -T --user www-data app php tests/projects.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Tests use disposable fixtures, private notifications and no SMTP/global alarm scan. Fictional seed examples
are idempotent and forbidden in production. Staff guide screenshots include a frozen approved example.

## Paper-form alignment (migration 0031, doc 10 D1)

- Header adds location reference, BOQ type (master/variation), optimization report reference and origin; lines add
  quantity with spare (never below the required quantity), weight per metre (copied from a linked material when
  empty), alloy and drawing reference. Sections add GASKET (gaskets & brushes) and FASTENER (fasteners / fixings).
  These fields are provisional; change or remove them when the company confirms them.
- `numbering.mto` may use `{zone}` / `{zone_compact}` (empty when the MTO has no zone).
- The PDF is the company "Material Allocation" form on the shared frame (`Pdf::document`, `pdf/title`); `?priced=1`
  adds price columns for users who may see prices. Settings `pdf.mto.form_no` and `pdf.mto.version` print on it.

## Company workflow controls (10 October 2026)
Migration 0043 adds mto_submittals. Editable drafts explicitly select accessible same-project current approved/approved_as_noted packages, including at least one shop drawing before release. Submission and final approval require a signed contract and repeat every link's project/current/approval checks under the project lock. Draft link changes are audited; hidden existing links remain preserved. Revisions copy links; old approved evidence remains unchanged. Draft preparation remains allowed before signing. New tests: tests/workflow_prerequisites.php.
