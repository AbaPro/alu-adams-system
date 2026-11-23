# Finance reports — Phase 4.7

Open from Finance navigation. The manifest declares one sidebar fallback only if no accessible finance
parent actually supplies the link. Reports have no create/import/search entries and create no cash postings.

Five standard lists support saved filters, columns and CSV/XLSX/PDF: posted cash movements, complete
account reconciliation, current vendor payables, current client receivables and outstanding advances.
All monetary display/export paths retain decimal strings; never total different currencies.
Cash lists include internal transfer legs, openings, adjustments, fees and reversals and make no operating
cash-flow/profit claim. Original transfer/cheque postings are reused, never joined into duplicate cash rows.
Document-date filters validate real calendar dates and include both DATE endpoints; running balances use
posting order. Aging uses current date (due today is current), with 1–30, 31–60, 61–90 and >90-day buckets.
These are current approved outstanding balances, not historical as-of reports. Draft/pending/deleted rows
are excluded. Aging buckets are available in Columns and exports.

Report view/export scopes intersect underlying source view/export and value scopes. Account/cash/advance
report assignment means account custodian; invoices preserve commercial project/value scope without
requiring bank balances. No report grant widens the underlying record scope. Export checks intersect view
and export independently, including scope changes between viewing and downloading.

Reconciliation derives the complete signed ledger total and checks each `balance_after` in posting-ID
order with SQL window functions (MariaDB 10.6/MySQL 8). It distinguishes uninitialized, intact, cached
mismatch and damaged ledger/opening history. All currencies remain per account; zero approved openings
are valid. This proves internal ledger/cache consistency, not external bank/cash agreement or source-paper
authenticity. External statement ingestion/matching, historical aging and double-entry P&L remain deferred.

`ReportRepository::repair` requires report/account/balance/reconcile scopes, detailed reason and CSRF over
HTTP. It locks the current account before current ledger rows, repeats exact BCMath chain/range/opening
validation, and restores only the cached balance. No ledger, initialization, budget or approval changes.
Concurrent stale snapshots serialize; repeat repairs are no-ops. Actual cash corrections still need the
existing adjustment evidence and independent approval. Ledger errors are investigated, never rewritten.

Run `php tests/finance_reports.php` inside Docker as www-data. Disposable fixtures cover maximum cents,
backdated dates, aging boundaries, scoped commercial/account exports, chain damage, reason/CSRF/audit,
concurrent cache repair, labels, navigation and all export formats. Run approval regressions sequentially.
`seedFinanceReportDemo` reuses existing fictional posted papers without introducing additional balances.

---

## Finance-reference reporting — 9 November 2026

Advance aging resolves login and no-login finance-party holders. Vendor paid totals include approved
custody settlements; customer collected totals include posted advance applications and exclude reversed
applications. Source ledgers stay immutable and reconciliation continues to derive cash independently.
Rich GL statements, analytic/partner running ledgers and classified P&L/balance sheet live in Accounting.
