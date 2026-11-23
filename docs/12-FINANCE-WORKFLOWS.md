# Finance workflow completion

## Scope agreed 9 November 2026

The Financial Accounts package is a **behaviour and presentation reference**, not a migration request.
Build the logic so Finance can start entering its own records in a polished system. Do not import the
client's chart, partners, analytic balances, journal history or spreadsheet transactions. Do not seed real
names or amounts into demos, tests or application defaults. Source inconsistencies must not become defaults.

The [source review](finance-review/2026-11-09-review.md) records the evidence as received. Its migration and
data-cleanup suggestions are outside this implementation scope. Generic chart classification and manual
opening workflows remain available for the company's own setup; historical migration is not a prerequisite.

## Delivery requirements

| Workstream | Required behaviour | Completion evidence |
|---|---|---|
| Accounting foundation | Balanced approved journals, immutable posted history, reversals, locks, reliable source posting, account policies and bilingual account names | Existing accounting and dependent finance regression suites, fixtures and visible pages |
| Analytic accounting | Independent analytic identities, project/department links, operating/management groups, line allocation, account-level rules and drill-down statements | Create/edit/disabled-reference checks, posting and filtered report reconciliation |
| Progress billing | Priced BOQ/output lines; contract-specific supply/install weights totalling 100%; previous/cumulative/current work; approved certification | Two-period fixture, precision/capacity/overlap guards and inspected document PDF |
| Deductions and invoicing | Group A/B, percentage of period or contract, fixed/once-only charges, separate accounts and analytic allocations, optional contract VAT | Amounts recomputed on approval, one-time deduction concurrency, balanced invoice journal and matching totals |
| Customer advances | Approved receipts before invoices, customer liability, allocations and refunds/reversals without duplicate cash | Partial/full application, capacity race and reversal tests; invoice/payment reports agree |
| Custody | Cash/bank/cheque funding, transfer between holders, returns, expenses, replenishment, approved noncash loan/salary settlement and third-party bill settlement | Holder balances and cash/GL/payable reconciliation; no duplicate expense/cash |
| Finance identities | Link customer/vendor/employee roles without requiring every person to have a login; preserve distinct legal parties | Permissions, duplicate prevention and individual party statement tests |
| Treasury reconciliation | Statement opening/ending figures, line matching, close/reopen controls and differences | No double postings; reviewed reconciliation and printable receipt |
| Financial reporting | Account groups, material/MOH/G&A, EBITDA/EBIT/EBT/tax, balance-sheet classes, working capital and complete running statements | Fixture figures agree across screen/CSV/XLSX/PDF |
| Journal navigation | Named journal families, references, filters/group totals and transaction drill-down | Permission-aware navigation and inspected views |
| Readiness | Migrations, validation, approval/scoping/concurrency regressions, usable forms, examples and documentation | Mark complete only after checks run; keep pending items explicit |

Currency remains EGP under the existing agreed scope. The reference's USD account names do not authorize a
currency-conversion or revaluation subsystem. Full payroll, automated tax submissions, loan amortisation and
asset depreciation schedules remain separate scope decisions; approved manual accounting must remain usable.

## Documentation contract

Update `PROGRESS.md`, the owning module README, the data model/settings/permissions documents when affected,
and the staff user guide alongside each delivered behaviour. Add fictional training examples/screenshots for
visible workflows. Preserve the historical source review; record subsequent delivery status here and in
`PROGRESS.md`, without claiming all gaps are closed merely because source code exists.

## Delivered and verified — 9 November 2026

All ten supplied files (seven workbooks/nine sheets and three screenshots) were reviewed as both content
and images; see the historical source review. The principal behavioral gaps are now implemented:

- Accounting setup: bilingual account names, financial classifications, line policies, operating/management
  analytic accounts, no-login finance parties with shared roles and configurable named journals.
- Detailed running account, party and analytic statements; analytic/cost-group filters; classified P&L and
  balance sheet; journal turnover by family/state, retaining the existing CSV/XLSX/PDF exports.
- Priced signed-contract BOQ, four milestone weights, reviewed site-count proposals, cumulative/prior/current
  IPC work, A/B rule deductions and per-rule GL/analytic allocation; detailed invoice journals and PDF.
- Customer advances before invoicing, reservations, applications/reversals and unused-whole refunds;
  detailed invoice recovery consumes actual funds without duplicate cash.
- Bank/cheque funding, no-login holders, transfer/reversal, replenishment, loan/salary conversion and
  vendor-bill settlement for custody; held unrecorded cash-sale proceeds with included VAT.
- Bank statement and signed cash-count matching, draft correction, independent close/reopen and a global
  guard against new cash postings dated in closed periods.
- Project summaries reconcile certified work before VAT and show certified priced supply/installation
  value and completion within each weighted BOQ share.

Migrations 0048–0054 were installed locally. Sixteen suites pass: accounting, finance_dimensions,
finance_workflows, finance_pages, payments, finance_accounts, cheques, finance_reports, custody,
receivables, contracts, resignations, form_labels, guarantees, store_categories and dashboards. Smoke,
PHP syntax and diff checks also pass. The form-label suite covers 227 pages and 2,539 controls.
HTTP tests verify new pages, PDFs/list exports, CSRF, anonymous denial and balance-scope restrictions.
Calculation fixtures run with rollback; demo examples are fictional and the seed refuses production.
The staff guide and seven new screenshots were updated and visually inspected, including the priced IPC PDF.

## Remaining limits and setup

These are explicit boundaries, not hidden completed features:

| Area | Current boundary / follow-up |
|---|---|
| Signed priced variations | BOQ and deduction terms lock at signing. Header time/value/scope extensions work; a structured approved BOQ variation editor is not included. |
| Specialist subcontractors | Vendor bills/payments, shared finance parties and a named subcontractor journal are available. A separate subcontractor measurement/certification workflow still requires the business rules requested in doc 09. |
| Bank matching | Manual external lines and exact one-to-one matches; no bank feed, imported statement parser, split or many-to-one matching. |
| Customer advance refunds | Entire unused balance only; applications can be reversed, but partial refunds and cross-project wallet transfers are not included. |
| Custody supplier payment | Approved bills without a purchase order only. PO-linked bills continue through the normal voucher workflow. |
| Site proposals | Unit-count suggestions; aluminium/glass share proposed counts and must be reviewed. Consultant certification remains authoritative. |
| Retention release / held-sale correction | Configured release deductions and approved manual journals are available. No retained-balance release register or automatic held-sale cancellation is included. |
| Currency, payroll and assets | EGP only. Full payroll, loan schedules, automated tax submissions and depreciation schedules remain outside agreed scope; manual accounting remains available. |
| Production start | Enter company-owned masters, review chart/report groups/posting maps and roles, approve openings and acceptance-test the real operating process. This work did not deploy production or import client data. |

No source account codes, counterparties, balances or transaction history were loaded into the application.
The original source-review artifacts remain evidence; their historical migration recommendations are superseded
by decision 29 for this task.
