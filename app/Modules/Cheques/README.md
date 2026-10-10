# Cheques — Phase 4.2

Open Cheques from Finance accounts. Its register owns Cheque books, leaves, drafts and imports. A single
Cheques fallback appears only when Finance accounts is unavailable. All fields have visible linked labels.
No bank APIs, SMTP delivery, payment vouchers, project budget actuals or double-counted payments are added.
The optional project is a scoped reference only; payee/payer names remain snapshots until beneficiary/voucher
integration. Received documents use an external payer-bank name and a company deposit account of matching
currency; this module performs no FX conversion or mixed-currency totals.

Schema migration 0025 adds cheque_books, cheques and cheque_serials. Books generate 1–5000 leaves with exact
BCMath, 1–20 digit serials and original zero padding. Overlapping ranges fail atomically under the account lock.
Historical serial aliases remain reserved through corrections, cancellation, void and soft deletion. Received
identity is direction + normalized payer bank + numeric serial; distinct bank names remain distinct issuers.
Use consistent payer-bank spelling. Book range/account are immutable; open/close needs reason and permission.
Account currency/identity/deletion guards include cheque history even before its opening is approved.

Issued: blank → draft → approved issue → issued → delivery → delivered → approved clearance → cleared.
Received: draft → approved receipt → received → deposit → deposited → approved clearance → cleared.
A separate second-person Finance approval covers activation, clearance, bounce, cancellation and bounce
resolution. Pending action is separate from the prior lifecycle state; rejection/withdrawal restores that state.
Only unused leaves can be voided; only unreviewed received drafts can be soft-deleted. Draft editors cannot
change serials: finance.cheques.edit_serial + reason is required, and only blank/draft serials may change.
Issued/received terms are immutable. Cancelled/void/resolved are terminal. Clearance must be on/after due date;
action/handover dates cannot precede issue or relevant previous events or be in the future.

Activation/delivery/deposit/cancellation/uncleared bounce/resolution never post cash. Final approval of clearance
posts debit for issued, credit for received using AccountRepository::append. Bounce before clearance posts
nothing; bounce after clearance appends one compensating entry, preserving the first. Received reversal fails
without sufficient funds and leaves its approval pending for Finance investigation/withdrawal. It never creates
an overdraft. Bounced cheques cannot reclear: resolve with evidence and create a replacement record/leaf.
Any replacement or later voucher must reference this settled source, never post the same money twice.

All financial operations lock current account → cheque (approval core locks its approval first). Ledger and
cached balance update atomically with workflow. Stable sources cheque_clearance/cheque_bounce + cheque ID
prevent duplicate money. Draft/book uniqueness races and lock conflicts become a reloadable 409. Independent
view, monetary/balance and export scopes intersect; assigned means account custodian, own/department account
creator. Cheque-only users need finance.view_balances for that account. Global monetary audit redaction follows
Finance. Shared approval amounts, actions and links apply per-record scope hooks. Search excludes amounts.

The cheque scan is required before approval; fresh bank evidence is required for clear/bounce/resolve beyond
the last approved evidence boundary. Pending actions freeze uploads/removals. After activation, evidence can
be appended (including bank return advice after clearing) but never removed. Core attachment can_delete is an
optional backwards-compatible manifest hook, checked in UI, before deletion and again under the owner lock.
This preserves scanned terms while allowing later bank papers. All writes, aliases, actions and exports audit.

A6/A7: configurable advance [7,3,1,0], overdue critical, bounced critical until approved resolution. Due reminders
continue for outstanding cheques even on an inactive account. Recipients are live authorized Finance, current
custodian, and Commercial Director for received only if explicitly granted cheque and balance access. Explicit
denies/scopes and inactive users are honored. A30 info applies at unused leaves <= configured threshold on
open active-account books. Generic alarm keys include entity/date/window/recipients; isolated regression tests
verify repeat dedupe and condition resolution. No global Alarms::scan runs in tests. Scoped dashboard deadlines
show unsettled due cheques. The Finance A4 provider now uses the core's expected key field, fixing its separate
account dedupe/resolution; covered by the finance account suite.

CSV/XLSX/PDF lists and administrative cheque record PDF are scoped and audited. The PDF is not bank cheque
printing. Atomic received-draft imports use bank/project record IDs, never issue or clear. Import columns are
pure metadata: do not read Auth/Permission while loading manifests. Install before web traffic after deployment.

Run tests/cheques.php, tests/finance_accounts.php and tests/receiving.php sequentially in local Docker as
www-data; then smoke, syntax and label audit. Fixtures test concurrent clearance and leaf claiming, source
immutability, bounce overdraft rollback, serial alias persistence, protected scans, dates, scopes, due/low-book
providers, isolated alarm dedupe, atomic imports, exports, pages and labels. Fictional seed data and screenshots
are maintained in bin/seed-demo.php and docs/user-guide/screenshots.py (filter: cheques).
