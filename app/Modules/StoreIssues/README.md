# Store issues and returns (Phase 3.8)

Migration 0032 consolidates the proposed issue/store-return/supplier-return tables into `store_documents` and
`store_document_items`, distinguished by kind. Source identities and cost centres are fixed after creation.
A project, department or sample reference is required for a direct issue. PR, original issue and GRN sources
copy their warehouse, cost centre and immutable line identities with zero draft quantities. Structured WO/indent
links wait for Phase 5; `reference` records their current paper numbers.

Signed evidence and independent Supply Chain approval precede immutable posting. Submission snapshots current
moving-average cost and original reserved quantity; approval repeats scope, evidence, unit, current stock/ledger,
source remainders and budget checks. Changed snapshots require withdrawal/resubmission. Current project →
PR/PO → source document → current voucher → warehouse → material locks serialize shared stock claims.
Stock writes go through transaction-only `StockRepository::documentMovement`, appending stable issue,
issue_return or vendor_return events. Cache, reservation, source quantity, budget and approval commit together.
Returns use original issue costs; reserved units restore the original reservation. Unknown valuation remains
unknown for overhead, and blocks project issues. Supplier returns reduce GRN returned/net PO received quantity,
retain original acceptance and reopen delivery reminders. Existing receipt replays never restore returned stock.
Receipt-linked pending/approved bills must fit remaining accepted value; no automatic credit note or cash refund.

`IssueBudgetRepository` reconciles absolute totals under current locks. PR issues/returns/payment vouchers keep
one original pr/request/item allocation and full requested commitment quantity. Actual quantity is net physically
issued. Actual money is original reserved-stock issue cost plus max(purchased-stock issue cost, posted payment
shares including fees). Commitment is max(PR estimate, live PO commitment, original stock issue value plus
max(purchased issue value, posted + pending payment shares)). This operational budget recognition avoids counting
purchased stock twice, while retaining the cost of stock already held before procurement. Return quantities are
subtracted before rounding, so full returns remove original cents. Direct project issues use issue/voucher/line
sources. Overhead creates no project consumption. PO withdrawal/cancellation retains genuine issue actuals and
returns commitment to the remaining PR/actual/payment requirement; inconsistent historical actuals are rejected.

Eight `inventory.issues.*` permissions intersect independent warehouse inventory, project, material and source
visibility. Storekeepers are assigned by warehouse manager. Price access is independently `inventory.view_costs`;
quantities-only vouchers are safe to hand over. Imports update quantities on existing editable lines only with
reason and atomic preview/save. Lists, exports, shared attachments/approval/search/audit retain scope checks.
Navigation lives inside Warehouse stock, with one fallback only when the parent is inaccessible.

Verification: `tests/store_issues.php`, `tests/payments.php`, `tests/purchase_orders.php`, `tests/receiving.php`,
`tests/inventory.php`, `tests/purchase_requests.php`, `tests/budgets.php`; run approval fixture suites sequentially.
Training examples use ordinary repository/approval/attachment flows in `bin/seed-demo.php`.

Phase 5.2: structured factory/site indents now connect approved work orders and PRs to existing store vouchers.
Active indents protect source revisions/cancellation. Indent plans and pending vouchers cap original demand;
returns retain both original line keys and reopen the same remainder. No additional budget source or ledger.
See Indents/README.md and tests/indents.php.
