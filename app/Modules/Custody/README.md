# Employee advances and settlements — Phase 4.5

Open Employee advances from Finance accounts. The sidebar fallback appears only when no accessible Finance
parent provides navigation. Settlement lists and actions stay inside Employee advances. Visible linked labels,
scoped references, CSV/XLSX/PDF exports, document PDFs, search and atomic draft imports are included.

## Records and cash

Migration 0028 adds custodies and custody_settlements. Employee identities use active users until HR is built.
Advances use cash safes only, with exact DECIMAL(15,2)/BCMath money in the original account currency. Holder,
account, project and budget line identities remain fixed. Draft terms can change with a reason; reviewed
records retain history, and only never-reviewed drafts can soft delete. Every business write is audited.

Submission requires a handover scan and reserves project capacity without moving cash. Independent Finance
approval repeats current funds and budget checks, then appends custody_advance debit once. Neither requester
nor employee holder may approve. Pending terms and papers freeze. Approved advance papers cannot be removed.

Expense receipts and cash returns are separate settlement documents requiring evidence and independent
Finance approval. Expenses reduce the employee remainder without another debit; cash returns credit the
original safe through custody_return. Current pending plus posted settlements cannot exceed the advance.
The advance closes when approved expenses plus returns equal the released cash. Draft and pending advances
have no outstanding employee cash balance. There is no direct advance reversal: return unused cash instead.

Posted settlements allow additional papers while retaining originals. Reversal needs fresh evidence, a reason
and independent Finance approval. Expense reversal removes expense actual without moving cash; cash return
reversal appends custody_return_reversal debit for cash paid back to the employee. The advance reopens.

## Budgets and concurrency

Lock account → project → advance → settlement children → budget. Current SELECT FOR UPDATE reads cover
stale repeatable-read snapshots. Parent locks serialize competing settlements and cash account locks prevent
overspending. Cash ledger, budget changes, approval decisions and status updates commit or roll back together.

Project advances reserve a stable custody / advance ID / 0 allocation with zero resource quantity. Commitment
is released cash minus approved returns; actual is approved expenses. The budget's count_committed setting
controls normal consumption accounting; its default max(commitment, actual) avoids duplicate costs. Expense
category must match the original approved budget line. Final advance approval explicitly rechecks capacity
even when its pending reservation is unchanged. Cash return reversal must fit current budget and safe funds.
Existing advances can settle on held projects; new advances require active parents. A2 retains failed submission
evidence. This workflow does not create PO or vendor payments.

## Access and reminders

Twelve finance.custodies permissions cover view/create/edit/delete/submit/approve/export/import and settlement
create-edit, submit, approve and reverse. Source-account ownership/custodian scopes intersect independent
finance.view_balances access. Being the employee holder alone does not grant financial access. Shared approval
amounts/actions, files, search, exports, references and conservative audit masking enforce these boundaries.
Imports preview without writes and commit drafts atomically; they never approve or post money.

A22 custody_overdue covers open/partially settled advances after settle_by, critical after the configured seven
overdue days by default. Live authorized CEO/Finance/Accountant and holder recipients require both advance
and balance scope; explicit denies apply. Daily entity/date/recipient keys deduplicate alerts. Fully settled
advances stop alerting. Dashboard deadlines cover outstanding advances due within fourteen days.

## Verification

Run approval fixture suites sequentially because shared actor cleanup can collide:

```sh
docker compose exec -T --user www-data app php tests/custody.php
docker compose exec -T --user www-data app php tests/budgets.php
docker compose exec -T --user www-data app php tests/payments.php
docker compose exec -T --user www-data app php tests/finance_accounts.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Fixtures cover precision, workflow injection, evidence/self-approval/identity guards, immutable cash postings,
partial settlements, pending remainder reservation, fresh reversal, concurrent 6+6 requests against 10 cash,
concurrent settlement claims, project commitments/actual/category/held-project settlement, final budget rollback,
return reversal rollback, A22 dedupe/resolution, scope denies, search, imports, exports/PDFs, CSRF and sidebar
suppression. They never send SMTP mail.

Training: repeat bin/seed-demo.php, sign in as r.samir and follow USER-GUIDE §13.9. Fictional examples include
an overdue 1500 advance with 600 receipts, 200 returned and 700 outstanding, an editable draft and a fully
settled 500 advance. Compare safe ledger and project budget consumption; repeating the seed posts nothing twice.
