# Beneficiaries and transfers — Phase 4.3

Open Transfers and Beneficiaries from Finance accounts. A transfers-only role gets one sidebar fallback;
Beneficiaries falls back only when neither parent is accessible. All forms have persistent linked labels.

## Records and workflow

Migration 0026 adds beneficiaries and transfers, with real source/destination account foreign keys and
optional vendor/user/project links. All writes are audited; deletion is soft. References to account identities
and beneficiaries survive deletion and prevent identity changes/deletion. Beneficiaries with history can be
deactivated. Beneficiary CRUD has independent owner scope. Optional vendor links need vendor visibility;
optional employee user links need user visibility and an active user.

A transfer selects an accessible source and either an active saved beneficiary or a different internal account.
Internal currencies must match. Name/account-number search uses the existing searchable select and fills
read-only bank previews. The server ignores previews and copies the current authoritative beneficiary bank
instructions into dedicated snapshot columns when saving. Account/destination identities are immutable on
drafts; amount/fees/date/reference/purpose/project can change with permission and a detailed reason.

Draft → pending → posted requires a scanned paper and a different authorized Finance approver for **every**
transfer, regardless of amount. The approval amount is amount + fees. Rejection/withdrawal returns to draft
without postings. Retain approval history: only never-reviewed drafts may be deleted. Pending and posted
terms/files cannot change. Posted transfers have no direct reversal/delete action; investigate discrepancies
through Finance's separately approved adjustment workflow, retaining the original transfer and evidence.

Beneficiary changes never rewrite saved instructions. Submission and final approval lock and compare current
active bank instructions against the snapshot. Stale details block posting; withdraw, save to refresh, verify
the paper and request again. Deactivation also blocks new postings. Posted snapshots remain fixed.

## Ledger boundary and concurrency

Use exact DECIMAL(15,2)/BCMath amounts. Require amount > 0, fees >= 0, supported total, no future dates,
active accounts and approved openings on both sides. No FX or overdrafts.

Lock account IDs in ascending order **before** the transfer and beneficiary, including edit, submission,
final approval and evidence mutations. The final approval repeats live scope/activity/beneficiary/funds checks.
Call Finance AccountRepository::append inside the approval transaction:

- Source debit: amount + fees, source_type `transfer_out`, source_id = transfer ID.
- Internal destination credit: amount, source_type `transfer_in`, source_id = transfer ID.
- External transfer: no company destination credit.

Both internal postings, status and approval decision commit together. A destination integrity/overflow
failure rolls back the preceding debit. Stable source identity prevents duplicates. Cached balances and
immutable ledger entries must reconcile. Deterministic pair ordering covers simultaneous opposing transfers.
No project budget actual, PO consumption, vendor bill or voucher posting occurs here; Phase 4.4 must reuse
the posted transfer identity instead of debiting the account again.

## Permissions, imports and outputs

13 manifest permissions cover transfers view/create/edit/delete/submit/approve/export/import and beneficiaries
view/create/edit/delete/export. CEO/Finance Manager approve; Accountant prepares and submits. Account scopes
apply independently to the source and internal destination, intersected with finance.view_balances. A user
must see both accounts to access an internal transfer. Beneficiary view scope controls selection and live
validation. Shared approval amount/payload/actions, attachment downloads, audit and global search honor
these scopes. Export/import scopes intersect ordinary visibility/creation scopes independently.

Transfer draft imports preview without writes and commit atomically, repeating live validation and import
scope. No imported record can post or inject workflow/snapshot/currency fields. List CSV/XLSX/PDF and the
transfer order PDF require scoped exports. The PDF identifies draft/pending/posted status and exact fee/total;
bank execution remains external and its paper must be attached. Ledger pages link back only to visible
transfer records. Transfers have no new business deadline alarm; pending approvals use the existing SLA rule.

## Verification

Run approval fixture suites sequentially:

```sh
docker compose exec -T --user www-data app php tests/transfers.php
docker compose exec -T --user www-data app php tests/finance_accounts.php
docker compose exec -T --user www-data app php tests/cheques.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

The transfer suite covers concurrent 6+6 withdrawals against 10, opposing pairs, exact external fees,
rollback on destination ledger mismatch, stale beneficiary instructions, pending/posted locks, self-approval,
opening/identity guards, rejected/withdrawn history, atomic draft imports, independent scopes, pages/labels,
CSV/XLSX/PDF, record PDF, CSRF and sidebar fallbacks. Fixtures are disposable and never send SMTP mail.

For manual training, seed fictional examples with bin/seed-demo.php (refuses production, idempotent), then
use docs/USER-GUIDE.md sections 13.5–13.6. Check searchable selection fills the bank preview, inspect both
ledger sides of the internal example, download its PDF and verify the posted paper cannot be changed.
