# Goods receiving and stock reconciliation — Phase 3.7

Migration 0023 adds goods_receipts, immutable copied goods_receipt_items and stock_adjustments. Fifteen
inventory.grn / inventory.adjustment / inventory.reconcile permissions are registered. Goods receipts opens
from Warehouse stock and Purchase orders; stock corrections opens from Warehouse stock. Only readers with
no accessible parent receive the corresponding sidebar fallback. Reconciliation stays within Warehouse stock.

## Delivery workflow

Create a draft from an approved or partially_received order. Receiving warehouse is inherited and fixed;
choose delivery date (not future or before order), supplier delivery note reference and notes. Every PO line
is copied with immutable material/unit/source identity. Enter accepted and rejected quantities, including zero
for omitted lines; accepted + rejected must not exceed the current remainder. Rejections need a meaningful
reason and remain outstanding. Partial receipts, including entirely rejected deliveries, are supported.

Draft edits and atomic quantity imports require reasons and independently intersect edit/import scopes.
Imports never post stock. Required supplier delivery evidence defaults to [document]. Posting locks project→
order→receipt/PO lines→warehouse→material/balance. It repeats live warehouse/PO/material/unit/quantity/date/
currency checks, requires a reconciled cache, and appends positive stock movements only for accepted units.
Stock and PO quantities/status update in the same transaction; later line failure rolls back all earlier
changes. Competing old-snapshot receipts serialize against current locked remaining quantity. Posted replay
is idempotent; quantities, header and evidence freeze permanently. Only unused drafts may soft-delete.

Receiving requires scoped approved-order view and independent warehouse inventory.view plus the receiving
verb's warehouse scope. Assigned storekeepers are limited to their currently managed warehouses. It does
not revalidate expired supplier offers or demand revisions after order approval; authorized physical delivery
against the approved obligation remains possible on held projects. Cancelled/closed/received orders cannot
receive more. Posted delivery references protect order cancellation even if only rejected units were recorded.

No material reservation is silently created/released. No payment, project actual consumption or duplicate
budget allocation is posted. The original PR commitments remain for later issues/finance recognition. Stock
receipt unit cost is the immutable PO line's gross discounted VAT-inclusive allocation / ordered quantity,
rounded to cents, with no warehouse cost input. Weighted stock valuation uses the existing receipt service;
unknown prior stock valuation remains unknown. This is a gross-cost basis; tax recovery/accounting follows
finance. Order currency must match finance.currency; no FX. Cost authority is inventory.view_costs, including
receipt details, line exports and audit fields. Delivery papers are accessible to scoped warehouse readers.
Dedicated GRN PDFs show accepted/rejected quantities and draft/posted state without financial information.

## Count corrections and reconciliation

Stock corrections record one material/warehouse/date, absolute observed on-hand quantity and reason. Evidence
is required before a fixed second-person Supply Chain approval. Submission stores the current on-hand baseline.
Final approval repeats material/unit, reconciled cache, warehouse approval scope and reserved-stock guards;
changed on-hand since submission blocks finalization. Withdraw/reject, recount and resubmit. Counts cannot
reduce on-hand below reservations. Approval appends the signed delta rather than rewriting prior movements;
reservations remain. Current average cost is preserved, unknown stays unknown; zero stock clears valuation.
Reviewed/posted corrections cannot delete. Posted evidence and quantities are immutable.

Stock reconciliation compares scoped cached on_hand/reserved totals to the immutable movement ledger. A
separate inventory.reconcile permission plus reason permits restoring only those cached quantities under
warehouse/material/balance locks and current ledger reads. It never adds a physical adjustment or replaces
valuation. Invalid negative/overreserved ledgers block repair. Physical count discrepancies use approved
corrections, not cache repair. Missing ledger/cost forensics are not represented as inferred stock.

## A5 and verification

A5 warns when an existing initialized balance's available quantity is below active material min_stock.
No missing material/warehouse row is treated as zero stock. Equality resolves. Scoped warehouse managers,
Storekeepers and Supply Chain (plus full-access administrators) are filtered by inventory/material authority
and explicit denies. Dedupe uses balance/threshold/recipient set; cron auto-resolves when available recovers.
Reorder thresholds remain informational material data; no automatic purchasing or transfer is generated.
PO A16/A18 and delivery deadlines clear as received_qty completes each order line.

```bash
docker compose exec -T --user www-data app php tests/receiving.php
docker compose exec -T --user www-data app php tests/inventory.php
docker compose exec -T --user www-data app php tests/purchase_orders.php
docker compose exec -T --user www-data app php tests/purchase_requests.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Run approval fixture suites sequentially: shared global approver lookup/cleanup can collide if tests run
concurrently. Receipt-worker concurrency is exercised within the isolated receiving suite. Fixtures cover
partial/rejected deliveries, multi-line rollback, stale concurrent receipts, immutable evidence/cost masking,
imports, source/warehouse scope, preserved budget/reservations, stale counts, safe cache repair, A5 recipients,
PDF/CSV/XLSX, labels and sidebar navigation. Seed is fictional, idempotent and refuses production.
