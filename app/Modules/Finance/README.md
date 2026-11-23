# Finance accounts — Phase 4.1

One Finance accounts sidebar entry owns banks, balance adjustments, ledgers and imports. Bank-only and
adjustment-only users retain one permission-aware fallback. All fields use visible linked labels.

`finance_accounts` stores both `safe` and `bank` identities, with mandatory active custodian, currency,
minimum threshold and cached balance. This deliberately replaces separate polymorphic safe/bank account IDs
in the planning catalogue: every ledger/adjustment now has an actual account FK. `banks` is the branch master.
Account codes and bank account numbers remain reserved across archived history. Account identity/currency
locks once an adjustment exists; metadata updates require a reason. History prevents deletion; use deactivation.
Data Entry may create/edit identities and import them but cannot set thresholds or submit monetary documents.

Opening is an `account_adjustments.kind=opening` document, including a zero opening, with evidence and
second-person Finance approval. No account CRUD/import silently posts money. Normal adjustments use positive
amounts with credit/debit direction. All dates must be today or earlier. Pending documents/evidence freeze.
Rejection/cancellation restores draft; posted documents and ledger entries cannot change. One pending opening
per account; final approval checks opening and funds again. No overdraft policy or FX is implemented.

Account operations serialize on the current account row before adjustment and ledger reads. Approval core
locks its approval first. `AccountRepository::append` is an internal transaction-only posting boundary for
future approved sources: lock/current-read account, stable source uniqueness, exact BCMath, compare cached
balance against current locked ledger, append entry, update balance and audit in the same transaction. An
identical replay returns its entry; altered source data fails. Concurrent stale-snapshot withdrawals cannot
both spend the same cash. A mismatch blocks money posting; investigation/repair tooling is implemented by FinanceReports (Phase 4.7).
Never call this service from an unauthenticated route or use it to bypass business approval.

Amounts are DECIMAL(15,2), validated to two places and thirteen integer digits. Never total distinct currencies.
No budget/PO actual or vendor payment posting happens in this phase. Later vouchers, collections, custody and
transfers must use this account identity and posting boundary with their own validated approval workflows.

Scopes: assigned means current account custodian; own/department means creator (no account department).
Balance permission is independently intersected with account/adjustment scopes. Lists use CASE expressions to
mask each account outside the user's balance scope; ledger and adjustment/evidence lists filter those accounts.
CSV/XLSX/PDF intersect independent export scope. Shared approvals have per-record visibility/action hooks and
SQL masking. Audit's optional manifest redactor conservatively hides financial fields for all non-all balance
scopes in global history/export. Search indexes identity text only. Bank options are reference data available
to account creation; bank CRUD/list/export have independent permissions.

A4 critical alarms scan initialized active accounts below a positive threshold, with live active banks,
Finance Manager/super-user/custodian recipients authorized for both account and balance scope; explicit denies
and inactive users are excluded. Generic alarm dedupe/resolution and critical notification preferences apply.
Tests call the provider only: no global alarm scan or SMTP delivery. Account import preview writes no records;
commit creates identities atomically, with custodian usernames and bank IDs; no opening/balance fields.

Run `php tests/finance_accounts.php` inside the local Docker app as www-data. Disposable fixtures cover money
precision, evidence, self-approval, opening uniqueness, immutable source replay, two-process stale-snapshot
withdrawals, rollback, thresholds/denies, scoping, shared approvals, exports, atomic imports, pages and labels.
Run approval fixture suites sequentially, then smoke and form-label checks. Training data and eight screenshots
are maintained by bin/seed-demo.php and docs/user-guide/screenshots.py (filter: finance).

---

## Treasury closure — 9 November 2026

`AccountRepository::append` enforces closed statement periods under the account lock for all new cash
postings, while preserving idempotent replay. An approved statement reopening is required before adding
a document dated in a closed period. Statement reconciliation itself never posts cash; see
TreasuryStatements README. Finance navigation also links customer advances and bank statements/cash counts.
