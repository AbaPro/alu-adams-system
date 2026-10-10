# Project budgets — Phase 2.4

Projects → Project budgets contains one live budget per project. Budget-only roles retain a sidebar fallback.
Create a draft, add quantity/cost lines, optionally upload costing papers, then submit for Finance approval.
Initial approval locks the original header/total, lines and documents. Requesters never self-approve. Rejection
can return to draft with a reason; withdrawal unlocks pending drafts. Approved budgets cannot be replaced/deleted.

Lines contain category, optional accessible material, description, quantity/unit, estimated weight, cost amount
and warning percentage. Quantity uses three decimals; amounts two. At least quantity or cost must be positive.
Zero allocated quantity/amount means no consumption in that dimension. Material price permission is independent;
no material prices are fetched. Costs use an agreed project costing basis; contract gross value/VAT is independent.
Units are explicit allocation units; later source workflows must convert to them.

Request extension from an approved line → add positive quantity and/or amount plus a reason → save proposal →
optionally attach supporting papers → submit. Finance approval adds an immutable amendment. Original budget
and line values never change. Only approved amendments affect limits. One proposal can be pending per line;
stale before-limits block submission/approval, and overflow rejects atomically. Withdrawal preserves prior approval
requests and unlocks the proposal; rejection retains history and adds no capacity.

Lists, search, PDF/CSV/XLSX, papers and child records enforce live scopes; exports intersect view/export scopes.
The PDF summarizes original/effective limits and consumption. Assigned means project creator/managers/active
members. Own/department means budget creator. Project/material names still require their own access. Draft line
imports resolve project/material codes, require an existing editable budget, and commit all rows atomically.

## Consumption service contract for later modules

There is no manual ledger-posting UI. Phase 3 purchasing/inventory and Phase 4 payments must wire these APIs
into their source workflows; Phase 3.4 purchase requests now post authoritative commitments; PO/issue/payment fulfillment follows.

`BudgetRepository::recordConsumption($lineId, $allocation, $reason)` requires `projects.budget.consume` scope.
The allocation has `source_type` (pr/po/issue/payment), positive `source_id`, `source_line` (stable key up to 60
characters), and absolute nonnegative `committed_qty`, `committed_amount`, `actual_qty`, `actual_amount` totals.
Carry one original source identity throughout its lifecycle. Derive cumulative totals from source records under
the same transaction/locks; do not create separate PR/PO/payment identities for the same allocation. Split
payments/issues contribute to its cumulative actual totals. This service neither verifies future source tables
nor substitutes for source-module permissions/status checks.

Each dimension counts max(committed, actual) per allocation when `budget.count_committed=true`; otherwise it
counts actual only. This prevents counting commitments and fulfillment twice. Independent amount/quantity
ceilings apply, including zero allocations. Budget/line locks and current locking reads serialize competing
postings. Stable identity makes exact replays idempotent; changing totals/reactivation requires a reason. Keys
cannot silently move to another budget line. Original limits plus approved amendments cap every posting; a
configuration above 100% cannot weaken the hard limit.

Call consumption while posting the actual document in the same `DB::transaction`. On a budget-limit error,
roll back the entire source transaction, then call `recordBlockedAttempt($lineId, $allocation)` to retain the A2
attempt. Top-level consumption calls do this automatically. If a source workflow catches an exception inside
its own transaction, it must rethrow/roll back; nested DB transactions have no savepoints. Do not persist an
unposted document as posted, swallow the guard, or post independently before the budget check.

`releaseConsumption($id, $reason)` soft-deletes a cancelled allocation and audits the release. Source cancellation
must also call `clearBlockedAttempts($lineId, $sourceIdentity, $reason)` if its document never successfully posted.
Release/clear require source-module lifecycle authorization as well as consume scope. The ledger remains auditable;
no source module should directly update or delete its rows. Future posting flows should be idempotent themselves.

A1 warnings use saved per-line percentages; A2 critical alarms use rejected allocations and recompute against
current limits/usage. Sufficient approved amendments/releases or explicit cancellation resolve obsolete blocks.
Recipients are active users with current scoped budget view. Pending requests use generic approval SLA alarms (A3).

## Verification

```bash
docker compose exec -T app php bin/install.php
docker compose exec -T --user www-data app php tests/budgets.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Checks cover CSRF/scopes/navigation, decimal/total overflow, original approval/rejection/withdrawal/reopening,
locked terms/files, extension before-limit guards, additive originals, idempotent consumption, separate quantity/
amount blocks, stable source identity, partial fulfillment without double counting, cancellation, A1/A2 dedupe/
resolution, imports/templates/HTTP preview+commit/atomicity, PDFs/all list exports and rendered field labels.
Two independent processes attempt 6-unit postings against 10 units: exactly one succeeds. Fixtures are removed,
audit trails retained, no company data imported, no global alarm scans or outgoing mail delivery run.


Phase 3.6: Orders reuses PR allocations and conservatively retains the larger estimate/order cost. A live
allocation whose committed/actual quantity and amount all do not increase may decrease even when a later
threshold reduction left the budget over limit. Scope, identity and reason checks still apply; increases and
reactivation remain blocked. This permits safe order rejection/withdrawal without stranding held commitments.
