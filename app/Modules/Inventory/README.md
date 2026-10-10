# Warehouse foundation — Phase 3.3

One Warehouse stock sidebar entry owns balances, movements, reservations and opening counts. Opening-only
users receive one permission-aware fallback. Count lines/imports/forms remain within their owning page.
All business controls have persistent labels. Migration 0019 adds opening headers/items, stock balances,
immutable movements and stable reservation identities. Mutable drafts soft-delete; posted ledger rows are
append-only and expose no edit/delete routes. FKs protect historical material/warehouse/project/MTO references.

## Opening counts

Create a warehouse/date/reference draft, enter positive quantities in material stock units, and attach count
evidence. Future count dates are rejected. Each material appears once per draft. Costs are optional, global
inventory.view_costs authority controls entry/visibility; unknown is NULL, not zero. Non-cost edits preserve
stored costs; direct injection fails. Imports add counted material lines to existing editable draft headers,
resolve material codes, validate quantities/costs/duplicate rows and commit atomically. They never post stock.

Review uses a fixed Supply Chain approval step and blocks requester self-approval. Rejection/withdrawal restores
a draft. Pending/posting locks files and quantities. Approval posts every line inside the approval transaction,
saving ledger rows and cache together. Each material/warehouse can be initialized once, and only with no prior
movements. Duplicate opening approval fails without partial posting or approval finalization. Corrections will
use approved adjustments in Phase 3.7. The count date records the observation; moved_at records server posting.
Core approval SLA reminders apply. Required categories use inventory.opening.required_documents, default
[document]; empty disables requirements. Documents always use scoped Storage with owner locks.

## Ledger and receipt service

stock_movements stores signed physical qty and reserved_delta separately. on_hand = SUM(qty), reserved =
SUM(reserved_delta), available = on_hand - reserved. stock_balances caches those totals under a unique
material/warehouse key. Warehouse→material→balance locks and current FOR UPDATE reads protect concurrent
postings, including older repeatable-read snapshots. New balance rows and every mutation are audited.
Material stock units cannot change once ledger movements exist; positive reservations also reject stale
MTO units rather than treating different units as equal quantities.

StockRepository::receive requires an existing source transaction, positive stock-unit qty, optional two-decimal
unit cost, stable source type/id/line and optional project. Allowed receipt sources are opening/grn/return/
transfer_in. The caller must authorize and validate its actual business record before calling. There is no
arbitrary receipt posting route. Future source modules must share this locking/order and transaction contract.
A unique source event key makes identical replays idempotent; changed material, warehouse, qty, cost or project
fails. Overflow is rejected. Known receipt costs calculate weighted average with BCMath and independent
cent rounding; an unknown cost makes the current weighted valuation unknown. No issue/adjustment/transfer
HTTP routes are supplied yet. Foundation never permits negative on-hand or over-reserved stock, irrespective
of the planned allow_negative_stock setting. Reconciliation compares the cache to the immutable ledger;
it is a diagnostic read, not an automatic rewrite or balance edit.

## Reservations

Select the current approved MTO line with linked accessible material and a permitted warehouse. The MTO view
scope is required independently of inventory permission. Quantities use the material stock unit and may not
exceed available stock or total approved line demand across all warehouses. Reservations reduce available,
not physical on-hand. Project→MTO series→revision→line locks precede stock locks. A stable line/warehouse key
sets the absolute reserved quantity; retries do not allocate twice. Quantity changes append delta events with
increasing event versions. Release sets zero, restores available and is idempotent; it remains possible for
older approved revisions, inactive materials and paused projects. Positive allocations require active projects,
active materials and the current approved MTO. Historical versions keep their own allocation identity. Phase 3.4 purchase requests freeze their checked
allocations; rechecking/cancellation unlocks them for explicit reconciliation, never silent transfers.

Reservations remain allocation only: no stock issue, purchase request or budget consumption is posted. Future
PR/work-order source workflows must validate their source and approved quantity before calling the service.
This module provides MTO allocation now; fulfillment/partial issue will be added by the actual issue module.

## Permissions and visibility

Twelve keys: inventory.view/export/reserve/release/view_costs and
inventory.opening.view/create/edit/delete/submit/approve/import. Warehouse scope all is global; assigned,
own and department restrict to current warehouse.manager_user_id. Stock rows also intersect material view;
reservation rows additionally intersect MTO view and live project visibility. Assigning a warehouse manager
never grants permissions. Explicit denies and current reassignment are respected. Global cost authority grants
no object access; it masks details/forms/list/export/audit/history fields for ordinary warehouse staff.
Defaults: read/export for admin/CEO/Supply Chain/Purchasing/Storekeeper/Operations/Technical Office/PM/Finance/
Accountant; count writes and reservations for admin/Supply Chain/Storekeeper; approval for admin/Supply Chain;
cost authority for admin/Supply Chain/Finance/Accountant. Starting scopes are all; admins may restrict stores.

Balance/movement/opening/count-line/reservation lists export CSV/XLSX/PDF. Opening and reservation global
search use live scopes. Minimum-stock reminders/receipts and reconciliation corrections belong to Phase 3.7;
opening counts alone do not enable A5 prematurely. Real company opening balances are still unavailable.

## Verify

```bash
docker compose exec -T --user www-data app php tests/inventory.php
docker compose exec -T --user www-data app php tests/mto.php
docker compose exec -T --user www-data app php tests/materials.php
docker compose exec -T --user www-data app php tests/lookups.php
docker compose exec -T --user www-data app php tests/projects.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Disposable fixtures test approvals/documents, duplicate posting, idempotency, competing allocations, combined
warehouse demand caps, exact costs, releases, held projects, imports, scope/cost masking and reconciliation.
No SMTP or global alarm scans. Idempotent fictional seed/screenshot additions refuse production.


Phase 3.7 Receiving now provides partial GRNs, approved signed count corrections, scoped cache reconciliation/
repair and A5 minimum-available-stock reminders. Warehouse stock owns their navigation. Receive preserves
reservations; corrections cannot drop on-hand below reserved; repair restores quantity caches from current
ledger reads without physical movements or valuation changes. See ../Receiving/README.md and tests/receiving.php.
