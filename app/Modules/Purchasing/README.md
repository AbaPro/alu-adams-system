# Purchase requests — Phase 3.4

Warehouse stock and the MTO register link to Purchase requests. One sidebar fallback appears only when
neither parent is accessible; forms, imports, line estimates and stock checks stay inside the request.
Migration 0020 creates purchase_requests and purchase_request_items. Eleven permissions are registered.
Lists, scoped search, CSV/XLSX/PDF, protected evidence, persistent form labels and audited writes are included.

## Demand and stock workflow

Create from a current approved MTO on an active, accessible project. Copy its linked material lines with
immutable MTO identities, descriptions, units, required dates and maximum quantities. Unlinked descriptive
lines are excluded. Every copied material must be active and accessible; no MTO prices are imported.
Generated PR numbers are permanent. Only one non-cancelled, non-deleted request may exist per MTO series,
including across revisions. Zero requested quantity explicitly excludes a copied line; positive quantities
cannot exceed that line's approved demand. This phase uses one request to plan a series' material demand;
partial fulfillment and ordering against that allocation belong to subsequent PO/receiving modules.

Draft/checked estimates and header edits require permission and justification. Editing invalidates all stock
coverage/ordering snapshots and returns to draft, but preserves separate MTO reservations. Current project
and MTO checks are repeated under project→series→revision→request locks. Source fields, workflow states,
calculated ordering quantities and totals cannot be supplied by HTTP/import input.

Warehouse staff choose one warehouse, see unreserved quantities and existing reservations for the MTO,
and enter explicit stock coverage per copied line. Each absolute allocation uses ReservationRepository::set
with the user's independently scoped inventory reserve/release permissions. Other warehouse allocations
must be reconciled first, never silently stolen or ignored. Required coverage cannot exceed requested demand
or available stock. Saving every reservation and snapshot is one transaction: a later failure rolls back all.
ordering_qty = requested_qty - stock_qty. Stock coverage changes reservations, not physical stock.

Checked/pending/approved requests freeze related MTO reservations. Standalone allocation forms exclude those
lines, and their detail explains the hold. Manual writes still enforce the guard, even with forged requests.
A recheck temporarily unfreezes inside its transaction; failure restores the prior state and allocations.
Request cancellation unlocks reservations but does not release them: they belong to the independent MTO and
warehouse staff explicitly release/reuse them. Source revision changes require cancellation/reconciliation;
final approval cannot accept an outdated MTO. Held projects cannot progress, but may withdraw/cancel.

## Budget authority and commitments

Every positive requested line needs an approved same-project budget line, matching stock unit and optional
material identity, plus an explicit estimated unit cost in that budget's costing basis. Tax inclusion is agreed
in the estimate; the request does not silently convert units, infer prices or mix the MTO's VAT pricing basis.
BCMath rounds qty × estimated_unit_cost to cents and rejects overflow. Unknown costs remain NULL. Global
purchases.pr.view_costs gates form/detail/list/export/history fields; non-cost editors preserve saved costs
and cannot inject even zero through the price field. Warehouse checking never needs budget/cost access.

Submission requires count evidence (purchases.pr.required_documents, default [document]), a live stock check,
current approved MTO and independently scoped projects.budget.consume authority. It posts commitments for
full requested resource qty and estimated amount, including stock-covered demand; purchasing qty is separate.
This conservative estimate accounts for the project's resources before material issues and purchase costs
are known. budget.count_committed controls when commitments count; its existing actual-only mode remains
respected. There is no physical issue, PO, payment or actual budget posting in this phase.

Stable allocation identity is source_type=pr, source_id=request_id, source_line=the copied PR line id. Future
PO/issue/payment workflows MUST carry that identity, lock their actual sources and derive cumulative actual/
committed totals. They must not create separate ledger allocations for the same request demand. Existing
budget max(committed,actual) accounting prevents duplicate recognition during partial fulfillment.

Commitments and generic second-person Supply Chain approval request save atomically. Rejection/withdrawal
releases commitments and returns to checked; approval rechecks source, stock, materials/units and current budget limits, then retains the same rows without reposting. Cancellation
releases commitments, blocks fulfilled/later-business-linked requests, preserves approval/audit history and
permits a replacement request. Unused drafts soft-delete; reviewed requests must cancel. Budget overruns roll
back all request/approval/commitment changes, then persist A2 attempts after rollback. Quantity/cost/budget
revision clears obsolete attempts for the old source allocation; cancellation also clears them. A1/A2 use the
existing budget scanner; overdue approval uses the core SLA. Material supply A16 awaits actual PO/GRN tracking.

Final approval checks and budget release/blocked-attempt cleanup require independently scoped consume authority, including for
rejection/withdrawal callbacks. Default Supply Chain approvers have it; custom roles must receive the scopes
needed for their source workflow. Global approval permission gives no direct request, stock or budget read access.
Default Purchasing now has budget view/consume authority for request submission; scoped overrides remain live.

## Import and verification

purchase_request_lines updates existing editable copied lines by request_number/line_no, requested_qty,
budget_line_id (record number), optional estimated_unit_cost and reason. Preview validates identity, precision,
permissions, quantity caps, matching approved budget and duplicates; commit repeats guards and is atomic.
Imports never stock-check, reserve budget, alter provenance or approve documents. The core importer reports
processed rows; these rows update existing line estimates rather than creating request headers.

```bash
docker compose exec -T --user www-data app php tests/purchase_requests.php
docker compose exec -T --user www-data app php tests/inventory.php
docker compose exec -T --user www-data app php tests/budgets.php
docker compose exec -T --user www-data app php tests/mto.php
docker compose exec -T --user www-data app php tests/projects.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Disposable tests cover lifecycle/CSRF/forged fields, demand caps and exact costs, current MTO/paused projects,
scope/search/export/price boundaries and menu fallback, stock holds, multi-line stock/budget/import rollback,
A2 attempt persistence/clearance, approval rejection/withdrawal/cancellation and immutable provenance.
Two fresh processes with older repeatable-read snapshots submit six units each against ten budgeted units:
exactly one succeeds. Audit history remains; fixtures are removed. No global alarm scans or SMTP delivery.
Idempotent fictional seed includes approved and editable request examples for six staff-guide screenshots.


Phase 3.5 integration: RFQ register/detail/create navigation stays inside Purchase requests. Draft/open/
selected RFQs protect their PR from cancellation; close/cancel them first (clear selection and withdraw
pending late responses before closure). Closed/cancelled RFQs retain provenance and allow PR cancellation;
future business FKs continue to protect it. A New RFQ button is shown on a request only when it is eligible
and has no active RFQ. Sourcing copies ordering_qty only and creates no additional budget consumption.


Phase 3.6: Purchase orders opens from this register/detail. Active orders independently protect request
cancellation; cancelled/deleted order history permits cancellation after sourcing is closed. Orders retain
full requested qty on the original PR allocations and increase amounts only as needed for stock estimates
plus supplier gross costs. Rejection/withdrawal/cancellation restores the PR estimates; stock remains reserved.
A16 now covers unreceived approved order lines (not unsourced MTO demand). See Orders/README.md.
