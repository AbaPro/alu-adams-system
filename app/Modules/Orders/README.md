# Purchase orders — Phase 3.6

Open from RFQs or Purchase requests. Only users without either accessible parent receive a sidebar fallback.
Migration 0022 adds purchase_orders and immutable purchase_order_items. Twelve purchases.po permissions,
scoped search, list/line exports, dedicated PDF, attachments, history and draft-header import are registered.

## Source and workflow

Create only from an active project's current approved MTO → approved PR → selected RFQ → complete, current,
submitted, unexpired quotation from an approved supplier. Require independently scoped RFQ/PR/project access,
RFQ and PO price permissions and inventory view for the receiving warehouse. Lock project→MTO series→MTO→PR→
RFQ→PO; locking reads and a generated unique active PR key serialize concurrent creation. One live order covers
all RFQ demand. Cancelled/deleted history permits replacement; received/closed orders retain the uniqueness hold.
Currency must equal finance.currency; no exchange conversion. Numbering is permanent PO-{yyyy}-{seq:4}.

Clone material/unit/quantity/required dates, supplier terms, prices, discount and VAT into immutable snapshots.
Draft edits/imports cover date, expected_delivery_at, warehouse and notes only, with reasons. Order date cannot
be future; expected delivery cannot be past. No manual quantity/price edits or split orders in this phase.
Submission needs configured evidence and starts amount tiers: ≤50,000 Supply; ≤250,000 Supply + Finance;
above that Supply + Finance + CEO. Every step requires another person and PO price access. Steps freeze at
request time; invalid tier configuration blocks submission. Final approval repeats current source, supplier,
offer validity, material/unit, stock reservation, warehouse, delivery date, currency and budget checks.

Pending and approved orders/files freeze. Rejection or withdrawal returns draft and restores the PR estimate,
while preserving physical issue actuals, including on held projects or stale sources. Reviewed records cannot delete. Cancellation requires reason,
restores the remaining PR commitment and preserves genuine issue actuals; received quantities, inconsistent
actual history and later business references block it. Active orders protect RFQ selection and PR cancellation; cancelled/deleted history does not.

## Budget accounting

Money is DECIMAL(15,2), quantity DECIMAL(14,3); BCMath preserves cents. Allocate the VAT-inclusive discounted
order total proportionally by line subtotal, flooring earlier shares to cents and assigning the exact remainder
to the last line. Add the PR estimate for stock-covered quantity. Retained amount is max(original PR estimate,
stock estimate + allocated gross order cost). Keep full requested resource quantity on the original allocation
(source_type=pr, source_id=PR id, source_line=PR item id); no separate PO allocation or duplicate demand.

Submit and budget changes are atomic. A later failing line rolls back all earlier changes and records A2 only
after rollback. Approved budget amendments can supply extra capacity. Restore guards require current scoped
budget.consume authority and unchanged allocation identity. Safe reductions remain possible after a threshold
is lowered; increases and actual postings still enforce limits. No stock movement, receipt, payment or actual
consumption is posted by this phase. Receiving, issues and payments retain these stable source keys. Phase 3.8 reconciles net issues and payment
shares through IssueBudgetRepository; original reservations minus already issued reserved units remain valid
PO coverage. Withdrawal removes only this order baseline, retaining PR estimates and genuine issue/payment needs.

## Authority and reminders

View/export scopes intersect. Assigned scope includes live project assignments OR the receiving warehouse's
current manager. Price access separately gates amounts, papers, history, audit, PDF and shared approval totals/
payload. Global approval authority does not grant record visibility; price-denied users cannot act or appear
in the actionable approval inbox. Warehouse users can export unpriced order PDFs.

Approval notifies authorized creator/project staff, receiving manager and Supply/Finance staff. A16 tracks
unreceived approved order lines by required-date offsets (default [7,3,1,0]) or overdue date. A18 tracks overdue
unreceived approved orders; dashboard deadlines include delivery within 14 days or overdue. Recipients honor
live scopes/denies; keys include source/date/bucket/recipient set. GRN reconciliation is Phase 3.7.

purchase_order_headers imports resolve order_number and warehouse_name, dates, notes and reason; previews
and atomic commits repeat draft, source and permission guards. They never alter demand, prices or approval.

## Verification

```bash
docker compose exec -T --user www-data app php tests/purchase_orders.php
docker compose exec -T --user www-data app php tests/budgets.php
docker compose exec -T --user www-data app php tests/sourcing.php
docker compose exec -T --user www-data app php tests/purchase_requests.php
docker compose exec -T --user www-data app php tests/stages.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Disposable fixtures cover exact gross shares, tiers/boundaries, self-approval, stale sources/suppliers,
multi-line budget rollback, safe restoration, concurrency, documents/PDF/history/approval price boundaries,
assigned warehouse access, atomic imports, reminders, navigation, cancellation and all export formats.
The idempotent fictional seed supplies approved and editable draft orders for six staff-guide screenshots.


Phase 3.7 connects Goods receipts from the register/detail. Posted accepted quantities update received_qty
and derive partially_received/received status atomically with stock. Rejected units remain outstanding.
GRNs preserve PR budget allocations and reservation quantities; A16/A18 resolve as orders complete.
Posted receipts/evidence freeze. Even rejection-only posted delivery references protect PO cancellation.
See ../Receiving/README.md and tests/receiving.php.

## Purchasing representative pickup
Migration 0043 adds purchase_order_collections. The new purchases.po.collect grant defaults to Purchasing/Supply/Admin and intersects PO view plus independent action scope. On an outstanding approved order, create a pickup assignment for an active user with reference, notes and reason. Its own protected scan is required before immutable server-timed collection. Multiple partial pickups retain quantities in their signed papers; GRNs remain quantitative receipt authority. No stock, payment or budget effect. Unused drafts soft-delete; live pickup records block PO cancellation, archived drafts do not. Each entity owns locked attachments and audit history inside its PO; no sidebar entry. Supplier-delivered loads need no representative pickup.
