# Client billing and collections — Phase 4.6

Open Progress billings, Client invoices and Collections inside Finance. Projects also provides the IPC entry
path. Permission-aware sidebar fallbacks appear only without an accessible parent. An invoiced IPC links its
existing invoice rather than offering duplicate creation. All controls have visible linked labels.

## IPCs and invoices

Migration 0029 adds progress_billings, client_invoices and receipts; migration 0030 snapshots contracts.currency.
Existing commercial records use their original EGP currency. New contracts capture finance.currency when
created and retain it through settings changes, draft edits, signing and extensions. Contract detail/PDF/form
shows the read-only currency. Billing must match that currency; there is no FX conversion.

IPCs belong to a signed project contract and its project client/sub-client. Drafts may schedule future periods;
internal submission waits until the period ends. Cumulative work is before VAT, previous_amount is the greatest
certified cumulative work, and this_amount is their exact difference. Periods cannot overlap certified periods.
Retention and VAT use signed contract percentages, with exact half-up cent rounding. Advance recovery is an
explicit period deduction bounded cumulatively by the contractual advance allowance on pre-VAT contract value.
It is not inferred from advance collections. Net = this work + VAT - retention - recovery; it must be positive.
Cumulative work + VAT cannot exceed effective signed contract value. Approved extensions increase capacity.

A scan and independent Commercial approval produce ready status without cash. One pending/ready/submitted IPC
per project protects cumulative accounting. Submission needs fresh evidence and records server time, never a
backdated paper date or automatic email. Fresh external decision evidence records full certification or client
rejection. Certification locks original terms/files; changed client amounts require rejection and a new draft.
Rejected IPCs do not add to previous work. Approved internal terms remain immutable during external review.
Scoped project budget comparison shows cost budget/consumption separately; revenue never consumes costs.

A certified IPC can have one live invoice, with copied period work, VAT and retention/recovery deductions.
Standalone invoices use explicit subtotal and VAT; projects cannot mix standalone and IPC invoice bases.
Pending + approved invoices count subtotal + VAT against effective contract value, even when deductions reduce
collection due. Submission and final Finance approval both repeat current capacity checks. Invoice approval
creates receivables without cash. Retention deductions are recorded; automatic retention release, tax authority
integration, client advances accounting and credit notes are not implemented by this increment.

## Collections and reversals

Collections must reference an approved unpaid invoice. Account and invoice currencies match; cash uses safes,
bank receipts use bank accounts. Receipt/bank references are unique per account, including archived history.
Cash/bank approval appends client_receipt credit once. A whole cleared received cheque matches client name,
project, account, currency, amount and clearance date; it reuses the existing cheque_clearance credit. Generated
active cheque uniqueness prevents double linking across drafts. Only eligible cleared cheque choices appear.

Lock account → project → contract/IPC → invoice → receipt, with the account lock also serializing cheque
operations. Current SELECT FOR UPDATE aggregate reads cover old repeatable-read snapshots. Pending and posted
collections reserve the invoice remainder. Finance approval atomically posts cash and updates invoice status/
collected amount; ledger integrity failures roll back the approval too. Source identities cannot move on edit.
Pending terms/papers freeze, original approved papers stay, every business write is audited and soft deletion
is restricted to never-reviewed drafts. Rejection/withdrawal restores draft and releases reservations.

Fresh-evidence independent reversal of cash/bank receipts debits an actual refund from the original account,
requiring current funds; it reopens the invoice. Cheque-linked reversal releases invoice accounting only. A
cleared cheque bounce is blocked while its collection is pending/posted; reverse collection accounting first,
then use the cheque bounce workflow for the compensating bank debit. Original postings are never rewritten.

## Access, exports and reminders

28 permissions cover the three workflows plus independent finance.receivables.view_values. Commercial/PM
values are scoped through projects without granting bank balance access. PM defaults to assigned IPCs/values.
Project ownership/assignment intersects values and operation grants. Receipts additionally require receiving
account ownership/custodian scope, independent finance.view_balances and invoice view scope. Import and export
scopes independently intersect ordinary creation/view; preview writes nothing and commit creates drafts atomically.
Parent client/project/contract/cheque references require their own access. Shared approvals, documents, PDFs,
search and conservative audit masks honor financial scopes. List CSV/XLSX/PDF and three document PDFs are built.

A9 client_invoice_due monitors approved/partially collected invoices; A10 ipc_submission_due monitors unsubmitted
drafts/pending/ready IPCs. Configurable 7/3/1/0 offsets catch the nearest missed window; due/overdue is critical.
Live authorized Finance/Commercial/PM recipients need view plus value scope, with explicit denies and current
project assignment applied. Date/window/recipient keys deduplicate reminders; paid/submitted records resolve.
Scoped dashboard deadlines show the next fourteen days and outstanding overdue records.

## Verification

Run approval fixtures sequentially because shared actor cleanup can collide:

```sh
docker compose exec -T --user www-data app php tests/receivables.php
docker compose exec -T --user www-data app php tests/contracts.php
docker compose exec -T --user www-data app php tests/cheques.php
docker compose exec -T --user www-data app php tests/payments.php
docker compose exec -T --user www-data app php tests/finance_accounts.php
docker compose exec -T --user www-data app php tests/custody.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Tests cover future schedules, precision, fixed deductions, evidence/self-approval guards, immutable history,
period/contract caps, concurrent stale-snapshot IPC/invoice/collection submissions, partial/full cash collection,
duplicate references, ledger integrity rollback, insufficient refund rollback, bank receipts, whole received
cheque reuse, bounce ordering, scope/label/CSRF guards, atomic imports, CSV/XLSX/PDF, search and A9/A10 dedupe.
Fixtures never send SMTP mail. Training seed is fictional, idempotent and refuses production. Sign in as
r.samir; see USER-GUIDE §13.10–13.12 for certified/submitted/draft IPCs, a 9900 invoice with 3000 collected and
6900 outstanding, plus an editable 500 collection draft. Next: finance reports and reconciliation (4.7).

---

## Priced IPCs — 9 November 2026

Migration 0049 adds priced BOQ and deduction masters to draft contracts. Four supply/install weights must
total 100%; quantity has three decimal places and rates two. BOQ value cannot exceed contract value
before VAT, including a repeat check at signing. Signing freezes these terms. Approved header extensions
do not edit priced BOQ lines; structured BOQ variations remain a separate follow-up.

`PricedBillingRepository` recomputes immutable IPC snapshots from cumulative milestone percentages,
subtracts the previous certified snapshot, and rejects regressions, unknown lines, conflicting billing
bases and concurrent live certification. Optional proposals use received/installed physical unit counts;
aluminium and glass initially share those count percentages, so Finance must review them before saving.
Deduction rules specify A/B group, period/contract/fixed basis, four-place rate, once-only flag, account,
analytic allocation, retention/advance/other/release treatment. Releases increase net due and credit the
configured account; this is not a retained-balance release subledger. Current contract VAT and the existing
internal approval → consultant certification → invoice process remain in force. PDF shows priced work,
previous/current/cumulative values and grouped deductions. Aggregate billing stays available but cannot
be mixed with priced certification history.

Detailed invoices consume actual project customer-advance funds for advance recovery, FIFO. Applications
and receipts share invoice reservations and collected totals; both are reversed through approvals.
See ClientAdvances and `tests/finance_workflows.php`. No source workbook data is imported.
