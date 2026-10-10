# External processing (Phase 3.9)

Migration 0033 adds processing_orders, processing_order_lines and processing_receipts. One order has a fixed
warehouse/approved processor, service, dispatch date, expected return, currency and instructions. Each line fixes
source and target SKU, common stock unit, positive dispatch quantity and agreed total processing cost limit.
Same-SKU and changed-finish returns use the same workflow. Conversion is one-for-one in the same stock unit;
different units/yields require a future explicit conversion rule. Each source SKU appears once per order.

Drafts move no stock. Signed dispatch evidence and independent Supply Chain approval snapshot/recheck known
moving-average source cost, source/target units, supplier approval, ledger/cache integrity and available stock.
Other projects' reservations stay protected. Changed valuation during review requires withdrawal/resubmission.
Dispatch posts immutable processing_out/order/line movements; terms, quantities and dispatch evidence freeze.
Only never-reviewed drafts delete. Wrong physical dispatches are accounted for by approved return batches,
including same-SKU processing, rather than rewriting ledger history.

A return batch references one immutable dispatched line. Positive accepted + confirmed scrap quantity accounts
for processor custody. Partial drafts have no effect; pending batches reserve quantity and fee capacity under
current locks. Signed inspection/scrap evidence and independent approval precede processing_in/receipt/line.
Cumulative accepted + scrap <= dispatched; cumulative charges <= agreed line cap. All-scrap returns are allowed
with zero processing charge. Known original unit value of scrap is retained for review but never capitalized into
returned stock. Incoming unit cost = original dispatch unit cost + batch processing charge / accepted quantity,
rounded to 2 decimals; incoming weighted-average costing retains unknown existing destination valuation.
Cost-per-unit rounding follows the existing DECIMAL(15,2) ledger convention, not an exact total-value subledger.
Quantity, valuation, receipt/order state and approval commit atomically. Completion requires every line accounted
for. Replays cannot add stock. Dates are document dates; actual posting timestamps are separate.

Lock order: order -> warehouse -> child/line -> material/balance -> ledger, with current reads for aggregates and
unit/active checks. The warehouse lock serializes cross-order stock claims and prevents source/target inversion.
Dispatch lines process in source material order. No project budgets, cash, bills, payment allocations or VAT
entries are posted: processing capitalizes warehouse inventory; normal store issues later recognize project cost.
Record real vendor bills and payments separately in Finance; agreed cost limits include all charges intended for
capitalization, and may not be increased after dispatch. Record zero charges on an unprocessed same-SKU return.

Nine inventory.processing.* permissions intersect independent inventory.view, supplier and both material scopes.
Non-all supplier scope is conservatively limited to creator-owned suppliers. Whole orders hide if any SKU is
inaccessible. Cost access is independent inventory.view_costs across screens, exports and audit. Preparing,
submitting or approving costs additionally requires this grant. Default writers are Admin/Supply Chain; storekeeper
read/export is assigned and still requires supplier access explicitly. Dispatch/return PDFs are always unpriced
and use the house frame with preparation/approval names. Drafts/pending papers say NOT POSTED.

A31 external_processing_overdue scans sent orders past due, only for active recipients whose independent scopes
cover warehouse, vendor and every SKU; deduplicates and resolves on completion. Dashboard includes scoped
outstanding returns within the next 14 days. Draft material-pair imports add to existing editable orders only;
preview is read-only, duplicate source rows rejected, whole import atomic. Navigation stays inside Warehouse
stock, with one fallback only if the parent cannot be accessed. Return batches have no sidebar entry.

Run tests/processing.php plus store_issues, receiving, inventory, purchase_orders and payments sequentially.
Tests cover source reservations, fixed review snapshots, multiple lines, rollback, SKU conversion, exact charges,
scrap, competing stale-snapshot return submissions, scope/price boundaries, reminders, imports, CSRF, labelled
pages and CSV/XLSX/PDF. Fictional seed/screenshots accompany USER-GUIDE §9.13; never use company test data there.
