# Working on this repo

- Read `docs/01-MASTER-PLAN.md` first. Docs 02–07 are the spec. Update them when a decision changes.
- The company's Supply Chain Drive (`google-drive/`) is the source of truth; doc 11 records where it changed the plan.
  Its 2025 data is test data only (production starts from zero): `bin/seed-company.php` loads it into a separate
  test database `aluadams_company` (never the screenshot database; browse with
  `docker compose --profile company up -d app-company` on :8092); extraction tools in `database/seeds/company/` (README).
- Plain PHP 8.1+ with no framework. PDO only (`App\Core\DB`). SQL lives only in `*Repository.php`.
- Every feature is a folder in `app/Modules/<Name>/` with a `module.php` manifest (routes, menu, permissions,
  list definitions, settings, alarms). Don't hard-code menu items or permission keys elsewhere.
- Keep the sidebar clean: only main entry pages with no other accessible navigation path. Put secondary pages
  inside their parent and actions (imports, exports, create/edit) on the owning page. No duplicate destinations,
  empty groups or inaccessible links. Declare `parent_routes` for secondary sidebar fallbacks and `entry_route`
  on imports; verify the alternative path works for the current user's permissions. See doc 03 §4.
- Migrations: new numbered file in `database/migrations/` (`YYYY_MM_DD_NNNN_description.sql`). Never edit an
  applied one. `CREATE TABLE IF NOT EXISTS` is fine, but never `ADD COLUMN IF NOT EXISTS` (MySQL 8 lacks it);
  the runner tracks applied files, so plain `ALTER TABLE … ADD COLUMN` is safe. Must run on MariaDB 10.6 and MySQL 8.
- Money `DECIMAL(15,2)`, qty `DECIMAL(14,3)`. Soft deletes. Audit-log every write.
- English UI only, but all UI strings via `t()` and logical CSS properties so it can be translated later. Colours only from `tokens.css`.
- Every business form field needs a persistent visible label linked to its input. Placeholders are not labels;
  compact controls need accessible names. Preserve literal punctuation in `t()`; only humanize identifier keys.
- Uploads only through `Storage` (local now, S3 later). Files live outside `public/`.
- Run locally with `docker compose up -d`. Syntax check: `docker compose exec app php -l <file>`.
- The live server has NO PHP CLI (no `php bin/...`, no SSH). The user deploys by uploading files and running SQL
  in phpMyAdmin. Whenever a change needs a CLI step on the server (`sync-permissions.php`, `migrate.php`, seeders,
  role/user grants), also give: the exact list of changed files to upload, and ready-to-run SQL that does the same
  job (e.g. `INSERT INTO permissions (`key`,module,label,is_sensitive,is_active) … ON DUPLICATE KEY UPDATE`, migration
  SQL plus `INSERT INTO schema_migrations (filename) VALUES ('<file>.sql')`), safe to re-run, with a check query. Never answer with a PHP command alone.
- User guide: `docs/USER-GUIDE.md` is the staff manual (plain English, screenshots). When a step changes what users
  see or do, update its section, screenshots and "Guide changes" table in the same change. Read the agent note at
  the top of that file first. Screenshots: `bin/seed-demo.php` (fictional demo data) then
  `python3 docs/user-guide/screenshots.py [name-filter]`. Extend both for new modules.

RFQs opens from Purchase requests, with one RFQ-only sidebar fallback. Approved PR purchasing remainders
are immutable sourcing demand; invitations require approved suppliers. Manual issue locks currency/deadline/
invite evidence. Current supplier offers support exact discount/VAT, partial coverage and immutable revisions;
whole-RFQ selection requires complete submitted valid quantity coverage. Late recording needs second-person
Supply Chain approval and keeps server request time. Price access gates supplier paper downloads as well as
structured prices/history/export. A17 and dashboard deadlines track missing invitations. Active RFQs protect
PR cancellation; closed/cancelled history permits cancellation. Sourcing creates no extra budget or stock
posting. See `app/Modules/Sourcing/README.md` and `tests/sourcing.php`. PO integration is described below.


Phase 3.6 is implemented in Orders. Open PO navigation from RFQs/Purchase requests; fallback only if neither
is accessible. Immutable selected-offer snapshots support delivery-header drafts/imports, amount-tier approval,
scoped priced/unpriced PDFs and warehouse-manager assigned visibility. Preserve original PR allocation keys:
full requested qty and max(PR estimate, stock estimate + gross order share), restoring estimates on rejection/
withdrawal/cancellation. Never post a second allocation for the same demand. Receiving/issues/payment must
carry these keys and reconcile received_qty. Active PO guards protect selection/PR cancellation; cancelled
history allows replacement. A16/A18 track outstanding approved orders. See app/Modules/Orders/README.md and
tests/purchase_orders.php. Goods receiving and stock reconciliation are described below.


Phase 3.7 Receiving is implemented. GRNs copy approved order lines; accepted stock and PO received_qty post
atomically, rejected units stay outstanding. Preserve original PR budgets and stock reservations; no payment
or project actual consumption on GRN. Keep project→PO→receipt→stock locks and current quantity reads.
Physical count corrections require second-person Supply approval and unchanged on-hand baseline; append a
signed delta, never rewrite ledger. Cached quantities may be restored separately with inventory.reconcile
and reason, preserving valuation. A5 scans initialized available balances only with authorized recipients.
See app/Modules/Receiving/README.md, tests/receiving.php. Run approval fixture regression suites sequentially
to avoid shared approver cleanup collisions. Finance accounts are described below.


Phase 4.1 Finance uses a shared finance_accounts identity for safes/bank accounts, with real account FKs in
adjustments/ledger. Opening (including zero) and later credit/debit adjustments require evidence and Finance
second-person approval. Only the transaction-only append service changes balances; current account/ledger
locks, immutable stable sources and no overdraft. Account CRUD/import never posts money. Currency/identity
locks once a document exists. Balance scope is independent; audit conservatively masks money for non-all
scopes, and shared approval hooks mask amounts/actions per record. A4 scans initialized active accounts and
scoped live Finance/custodian recipients. Keep manifest import metadata free of Auth/Permission lookups:
worker CLIs may load Router before setting their actor. See app/Modules/Finance/README.md and tests/finance_accounts.php.
Phase 4.2 Cheques is implemented. Bank books generate permanent leaves; serial aliases remain reserved
through correction, void and deletion. Activation needs a scan and second-person approval but posts no
money. Delivery/deposit precedes clearance; approved clearance posts through the Finance append boundary.
Cleared bounces append compensating reversals and repeat current-funds checks. Fresh bank evidence is
required for clearance, bounce and resolution; pending workflows freeze terms and files, and activated
papers cannot be removed. Maintain account-before-cheque locking and independent balance/cheque scopes.
A6/A7 cover due/bounced cheques; A30 covers low open books. Cheques lives inside Finance navigation.
See app/Modules/Cheques/README.md and tests/cheques.php. Shared attachment removal supports can_delete.
Phase 4.3 Transfers is implemented. Beneficiaries have scoped directory choices; draft saves copy bank
instructions, and current active details must still match at submission/final approval. Never silently refresh
a pending or posted snapshot. Every transfer needs a scan and second-person Finance approval. Source debit
includes fees; an internal destination receives the amount only, in the same currency. Lock both account IDs
in ascending order before transfer/beneficiary; commit both ledger entries and the approval atomically.
Pending/posted terms and evidence are fixed. Scopes independently cover both accounts and balance access,
including shared approvals/files/search/audit and imports/exports. Accounts with transfer history lock their
identity before opening. See app/Modules/Transfers/README.md and tests/transfers.php.
Phase 4.4 Payments is implemented. Approved bills track liability without cash. Pending vouchers reserve bill/
PO remainder and budget capacity; cash approval posts once, linked transfers/cleared cheques reuse existing
bank debits. Preserve original PR budget source keys/quantity, allocate amount+fees proportionally and record
actual there without duplicate procurement commitment. Use current locked reads for aggregate checks.
Approved reversal restores cash only for cash vouchers; bank-linked reversal releases accounting only and
must precede a linked cheque bounce. Fresh reversal evidence required, original papers retained. A8 tracks
unpaid bill due dates. See app/Modules/Payments/README.md and tests/payments.php. 
Phase 4.5 Custody is implemented. Advances use user employee identities and cash safes. Pending project
advances reserve stable custody/advance ID/0 budgets; cash release repeats current capacity even if the
reservation is unchanged. Expenses turn reservation into actual, returns credit the original safe and release
unused commitment. Pending/posted children share the advance cap via current locks. Fresh-evidence reversal
removes expense actual or debits returned cash again; rollback must include budget, ledger and approval.
Neither holder nor requester may approve. Original papers/identities stay locked. A22 tracks overdue balances;
holders need explicit financial access for reminder links. See app/Modules/Custody/README.md and tests/custody.php.
Client billing is described below.

Phase 4.6 Receivables is implemented. IPCs use signed contract currency/retention/VAT snapshots and certified
cumulative work; one active internal/external review per project. Client submission uses server time and fresh
evidence; full client certification/rejection retains immutable amounts. One invoice per certified IPC, or
standalone invoices, never mixed per project. Pending/approved gross invoices share effective contract capacity.
Collections reserve invoice remainder with current locks; cash/bank appends one credit, cleared received cheques
reuse their clearance. Fresh refund reversal debits original account; cheque-linked reversal releases accounting
before guarded cheque bounce. Project-scoped receivable values remain separate from bank balances; receipt
access intersects both and invoice view. Contracts snapshot base currency at creation (migration 0030).
See app/Modules/Receivables/README.md and tests/receivables.php. Phase 4.7 is implemented in FinanceReports: posted cash movements, current aging and complete immutable
ledger/cache checks. Report/export grants intersect source/value scopes. Cache repair requires account/report/
balance/reconcile scopes and detailed reason; account-before-ledger current locks, exact full-chain/opening
validation, audited cache-only update, no-op replays. Never repair ledger history or create cash through reports.
External statement matching and historical aging are deferred. See app/Modules/FinanceReports/README.md and
tests/finance_reports.php. Phase 3.8 is implemented in StoreIssues: signed independently approved project/department/sample issues,
original-source store/supplier returns and immutable stock postings. Keep original PR reservation/budget keys;
IssueBudgetRepository reconciles physical issues and payment shares without counting purchased stock twice.
Returns restore original reserved units and issue valuation. Supplier returns preserve gross acceptance, reduce
net PO received quantity and reject receipt-bill conflicts without cash/credit postings. Reviewed snapshots lock;
changed cost/coverage requires resubmission. Unknown valuation blocks projects but remains unknown overhead.
Run tests/store_issues.php with purchasing/payment regressions sequentially. See StoreIssues/README.md.
Phase 3.9 is implemented in Processing: approved multi-line available-stock dispatch, source/target SKU pairs,
partial independently approved returns, confirmed scrap and fixed per-line processing fee caps. Same-unit
one-for-one custody accounting; known dispatch cost required, fees capitalize accepted incoming stock only.
No cash or project posting here. Keep order→warehouse→line/receipt→material/ledger locks and current capacity
reads. Original review terms/evidence freeze; stale valuation requires resubmission. A31 scopes overdue
reminders across warehouse/vendor/both SKUs. Costs and cost-changing operations require inventory.view_costs.
Default writers are Supply/Admin; assigned storekeeper read additionally requires vendor scope. Warehouse
stock owns navigation. See Processing/README.md and tests/processing.php; run fixture suites sequentially.
Phase 5.1 WorkOrders is implemented: discipline-specific current draft/pending/approved output capacity,
whole per-location quantities × repeat count, locked source specs, current approved MTO links, independent
review/approval and immutable revision history. Project/current row locks serialize claims and revision
replacement. Work-order-only readers use Technical office; no duplicate sidebar. No stock, money or unit
progress posting. Future production must block revisions after physical work starts. See WorkOrders/README.md
and tests/work_orders.php. Next: Phase 5.2 factory/site indents, linking to existing StoreIssues rather than a
second stock/budget engine (docs 10–11).

Phase 5.2 Indents is implemented. Current approved WO + linked approved PR/MTO supply immutable material
identities and fixed factory/site destination. Total stock-unit quantities, no repeated-location multiplier.
Active plans plus unlinked pending/net posted issues share PR capacity; linked pending/net posted vouchers
share indent capacity. Preserve current project/source locks and existing store reservation/budget keys.
Returns copy indent identities and release the same remainder. Active indents guard WO/MTO revisions and PR
cancellation; reviewed physical history prevents cancellation. No duplicate ledger or budget allocation.
Indents stay inside Work orders/Store issues. See Indents/README.md, tests/indents.php and guide §9.15.

### Phase 5.3 fabrication invariants

Fabrication/README.md describes explicit cut rules versus BOM stock estimates, fixed engineering snapshots,
integer piece multiplication (WO locations included once), bounded integer-mm FFD proposals, explicit glass
layers and independent approvals. Never rewrite approved snapshots when rules change. WO/MTO revision guards
protect live children. Approval posts no stock/cost/cash/unit status. Future physical progress must guard
fabrication revisions before work starts. Import manifest metadata must not invoke Auth/Permission. Keep
fabrication inside Work orders and rules inside Products; maintain guide §9.16 and fictional screenshots.

Phase 5.4 Production is implemented. See Production/README.md. Project/current-source locks and live unique
unit+discipline claims protect WO quantities; plan every discipline before any unit log. Only unstarted,
unlabelled claims release by soft deletion. Physical status is earliest assigned discipline, never infer
missing disciplines. WO/MTO revisions lock on assignment; fabrication mutations/revisions lock on first WO
production log. All current WO fabrication documents must be approved. Late completion uses independent
Operations and original request time. Immutable label snapshots/reprints use permanent unit codes; legacy
label_printed_at means first PDF generation, not printer acknowledgement. No stock/cost posting. Delivery
shipping requires all live assignments ready. Guide §9.17/screenshots 184–193 are fictional.


Phase 5.5 Delivery is implemented. See Delivery/README.md. Drafts exclusively hold ready permanent units;
all live disciplines must be ready on current approved WOs. Project → note → unit current locks plus global
active-unit uniqueness prevent duplicate shipment. Signed independent dispatch atomically sets shipped;
report-specific fresh signed independent acceptance sets received_on_site. Pending reports hold units;
repeat prior-state and shipped-state checks at finalization, with full approval rollback on later-row failure.
Disputed units remain shipped until a NEW signed acceptance report; retain original dispute history. Installation
must require received_on_site, never a ready WO or a dispatched delivery alone. Header fixed at creation,
selections fixed after first review; replace mistaken drafts. Posted evidence and shipments stay fixed. No
raw-stock/budget/cash posting. Delivery stays inside Work orders/Production. A20 covers unreceived/disputed
shipments. Guide §9.18/screenshots 194–202 are fictional. Phase 5.6 installation/handover is described below.

Phase 5.6 SiteWorks is implemented; final validation status lives in docs/PROGRESS.md. Accepted site receipt
and complete source visibility precede installation; posted installation precedes partial/final handover.
Project/current-record/unit locks serialize live claims. Recheck source identities/prior states at every
transition and roll back real approval on any unit failure. Own signed scan and independent inspection;
late completion adds Operations review and preserves server request time. Final coverage is ALL active project
units including earlier partial handovers, never scoped subset; pending/posted final freezes output saves.
No automatic financial/stage closure or stock/budget posting. Retain started and posted records. Projects and
Delivery own navigation; no duplicate sidebar. See SiteWorks/README.md and guide §9.19.

Phase 6.1 Employees is implemented. Employees.user_id is the optional stable login link; no duplicate user
identity or account access mutation. Own/assigned follows employee login/manager, department follows employee.
Signed employment terms and files freeze; employee-first current locks prevent overlapping date periods.
Private identity/files and salary/contract papers require separate ALL-scope sensitive grants, intersected
with record scopes. Never include these values in generic lists/search; conservatively redact audit. Record
signed paper, not payroll or legal-term generation. A26 scopes expiry reminders. Contract/import navigation
stays inside Employees. Preserve login-user identities for Phase 6.2 custody/assets/access clearance.
See Employees/README.md, tests/employees.php and guide §18.

Phase 6.2 clearance is implemented in Employees/ClearanceRepository.php; see Employees/README.md and
tests/resignations.php. Users row anchor precedes linked obligation writers; current unscoped source checks,
separate signed Finance evidence and distinct final HR actor are mandatory. Pending/cleared exits forbid
new obligations; final approval atomically resigns employee, disables linked login and revokes sessions.
Do not reactivate cleared logins, detach beneficiary user identities or invent cheque employee matches.
Cheques/no-login liabilities and final settlement require signed manual Finance review; no cash/payroll posting.
Clearance stays under Employees, with fallback only for clearance-only roles. Maintain guide §18.1.

Phase 6.3 is implemented in Dashboard; see Dashboard/README.md and tests/dashboards.php. Activity metadata
never selects raw audit JSON/reasons/IP; hr.activity.view_all does not imply source or mutation access. KPI
counts reuse ListQuery baseWhere and source view/export scopes plus report scopes. Finance counts require
balance/source grants; no money, salary, scores or combined currencies. Keep exact counting units/definitions
(production is unit+discipline assignments) and role summaries permission-driven. Dashboard owns report links;
Employees also links activity. No new sidebar, snapshot table or posting. Maintain guide §3 and §18.2.

Phase 7 replaces Odoo 12 (docs/PROGRESS.md Phase 7). 7.1–7.2 are in app/Modules/Accounting (locally verified 2026-11-09). Journals balance and post only through JournalRepository: manual entries need second-person approval
and are corrected by approved reversals, never edits; the lock date blocks them at submission and approval.
AutoPostingRepository writes one posted entry per unique source key from finished records only and never changes
the source; cash rows meet documents in the Outstanding payments/receipts clearing accounts, so never journal a
shared transfer or cheque twice. Unpostable sources stay in gl_exceptions and retry. Posting maps live in
Settings → Accounting. Odoo openings exclude safe/bank/stock accounts. See Accounting/README.md, tests/accounting.php.


Finance reference update (2026-11-09): the user explicitly requests logic, no client-data import (decision29).
Migrations 0048–0054 and the delivered workflows are documented in docs/12-FINANCE-WORKFLOWS.md; this supersedes
the old coded/unverified Phase7 note. Preserve source posting idempotency, exact BCMath, scoped financial
visibility and independent approvals. New modules: ClientAdvances and TreasuryStatements. Signed priced
BOQ/deductions are immutable; snapshot calculations and invoice recovery share project/account locks.
Closed statements block new cash postings until approved reopening. Never duplicate cheque cash or vendor
expense when allocating custody. Use fictional seed-demo examples only; run HTTP-related PHP tests as
www-data and approval suites sequentially. Staff guide §§13.14,13.16–13.19 and screenshots233–239 are updated.

Self-approval exception (2026-12-22): `approvals.self_approve` (sensitive, no default role) lets a requester decide
their own request only for types in setting `approvals.self_approve_types` (Phase 1–3 by default), audited as
self_approved/self_rejected. Keep finance/HR/production/delivery/site types out. See docs/05 §4.
