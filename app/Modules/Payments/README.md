# Vendor bills and payment vouchers — Phase 4.4

Open Vendor bills and Payment vouchers from Finance accounts. Permission-aware fallback entries appear only
when no accessible parent provides navigation. Forms have visible linked labels; references display scoped
human-readable document names. Bills offer a prefilled New payment voucher action.

## Records and approval

Migration 0027 adds vendor_bills, payment_vouchers and voucher_allocations. Exact DECIMAL(15,2)/BCMath money,
soft deletion and audit apply throughout. Supplier invoice number is unique per vendor, including archived
history. VAT rounds half up to cents. Bills may reference an approved PO and posted receipt from that order.
Invoice submission/final approval cap pending + approved liability against PO total and receipt accepted
quantity × gross PO unit value (rounded once). Bill approval requires a scan and second-person Finance
approval, records no cash and posts no project actual. Posted vouchers reconcile paid_amount and status.

Cash vouchers require a safe; transfer vouchers link a whole posted beneficiary transfer; cheque vouchers
link a whole cleared issued cheque with no pending bank action. Payee/account/principal/date/project/currency
must match; transfer fees are copied. Generated unique active source keys prevent multiple live vouchers
per bank payment, even across drafts. Approved accounting reversal releases the source for a correction.
Each voucher needs scanned papers and a different approver. Exact amount + fees selects increasing
Finance-first approval tiers (default <=50000 Finance, above Finance + CEO). Malformed tiers block submission.
Pending terms/evidence lock. Rejection/withdrawal restores draft, releases reservations and regenerates
shares on resubmission after amount edits. Source identities stay immutable. Only never-reviewed drafts delete.

## Cash, allocations and concurrency

Lock source account → project → PO → bill → voucher → budget before current validation. Aggregate queries
use current SELECT ... FOR UPDATE reads, covering stale repeatable-read snapshots. Pending and posted
vouchers together cannot exceed a linked bill remainder or PO principal total. Final cash approval appends
cash_voucher through AccountRepository::append; its ledger integrity/funds checks and budget/approval state
commit atomically. Any failure rolls back all writes, leaving approval pending. Bank-linked approval adds no
ledger entry: the transfer/cheque already posted it. No bank execution API or FX exists.

Project payments must use the budget currency. PO allocations distribute principal + fees by copied line
gross amounts; the final sorted line receives any cent remainder. Each share keeps its original PR source
(request ID/item ID) and full committed quantity. Phase 3.8 reconciles absolute quantities and amounts through
IssueBudgetRepository: actual quantity is net physically issued; actual amount is original reserved-stock issue
value plus max(purchased-stock issue value, posted payment shares). Commitment retains PR/live-PO baseline
and original-stock value plus max(purchased issue value, posted + pending shares). Reversals retain physical
issue actuals. Receipt bill capacity uses accepted minus returned quantity. Other
project expenses require a matching approved budget line and stable payment/voucher ID/0 source. Submission
reserves capacity. Existing budget service guards limits and approved extensions. A2 evidence survives a
failed submission rollback. Original PO/PR source keys must remain stable for future issue/custody work.

Posted vouchers accept new papers but cannot remove originals. Reversal requires fresh evidence, reason
and a second-person amount-tier approval. Cash reversal appends voucher_reversal credit (actual returned
cash); linked-bank reversal releases invoice/project accounting only, never invents a bank refund. A linked
cheque cannot approve a bounce until its posted voucher reversal is approved. Reversal preserves original
PO commitments, releases payment actual and recalculates bill liability. History is immutable and retained.

## Permissions, outputs and reminders

18 permissions cover bill/voucher CRUD, submit, approve, export, import and voucher reverse/approve_ceo.
Bills use owner/project scopes; vouchers source account ownership/custody; finance.view_balances intersects
independently. Parent source choices require their own access. PO price and budget consume permissions
are needed for project posting. Export/import scopes independently intersect ordinary view/create scopes.
Shared approval amounts/actions, files, audit masking, search and PDFs honor financial scopes. Imports preview
without writes and commit atomically, creating drafts only. List CSV/XLSX/PDF and document PDFs require exports.

A8 vendor_bill_due covers approved/partially paid liabilities at 7/3/1/0 days and overdue, critical today or
late. Active authorized CEO/Finance/Accountant recipients require bill and balance scopes with live deny and
membership checks. Keys include bill/due date/window/recipient set. Fully paid bills stop alerting. Scoped
dashboard deadlines cover the next fourteen days. Approval SLA and project A2 reuse existing core rules.

## Verification

Run approval fixture suites sequentially; shared actor cleanup makes parallel suites unsafe:

```sh
docker compose exec -T --user www-data app php tests/payments.php
docker compose exec -T --user www-data app php tests/purchase_orders.php
docker compose exec -T --user www-data app php tests/cheques.php
docker compose exec -T --user www-data app php tests/transfers.php
docker compose exec -T --user www-data app php tests/finance_accounts.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Payment fixtures cover exact VAT, duplicate invoice/evidence/self-approval guards, partial bill payment,
fresh-evidence reversal, pending remainder reservations, competing cash 6+6 against 10 and cross-account
bill submissions with stale snapshots, original PR actual allocation/quantity preservation, partial receipt/
PO caps, budget overrun rollback, final approval rollback after a threshold change, allocation regeneration,
exact approval tier boundary, bank source reuse/reversal/bounce ordering, alarm dedupe/resolution, scopes,
imports, labels, CSRF, exports/PDFs and sidebar suppression. Fixtures never send SMTP mail.

Manual training: run bin/seed-demo.php (fictional, refuses production, idempotent), sign in as r.samir and
follow USER-GUIDE sections 13.7–13.8. Inspect the partially paid PO bill, cash voucher, editable draft and
linked transfer voucher; compare account ledger entries and original project budget allocation. Download
PDFs, try a missing scan or overpayment, and confirm no duplicate debit for the existing bank transfer.
