# Accounting (general ledger) — Phases 7.1–7.2

Replaces the Odoo 12 accounting the Finance team used. Open **Finance → Accounting**. Financial statements
and the chart of accounts sit inside it; each has a permission-aware sidebar fallback only when Accounting
itself is unavailable.

## Records

Migration 0044 adds `gl_accounts`, `journal_entries`, `journal_lines` and `gl_exceptions`, and seeds a basic
chart (1xxx assets … 5xxx expenses). Account types are the Odoo 12 user types (Receivable, Payable, Bank and
Cash, Current Assets, …), so an Odoo chart export imports as is. Codes are unique, including archived ones.
Code, type and the linked safe/bank lock once an account has journal lines. Accounts used by a posting map
cannot be deactivated or deleted until Settings → Accounting points the map elsewhere.

Money is DECIMAL(15,2) with BCMath. Every entry balances (total debit = total credit), has at least two
lines, and each line holds either a debit or a credit. Lines may name a partner (vendor, client or employee
login), a project and a department; these are the cost centres the reports filter by.

## Manual entries

Journals: Miscellaneous and Opening balances. Draft → request approval → a different user with
`gl.journals.approve` approves → posted. Rejection or cancellation returns the draft. Posted entries are
never edited or deleted; **Draft a reversal** copies the lines with debit and credit swapped, and that
reversal needs its own approval. Only one live reversal per entry. Supporting papers are optional unless
`gl.manual.require_documents` is on; they lock on submission.

The lock date (`gl.lock_date`) blocks manual entries on or before it, at submission and again at approval.

## Automatic entries (7.2)

`AutoPostingRepository::sync()` runs every 5 minutes (cron `gl:auto-post`) and from **Post approved documents
now**. It reads only finished records and writes one posted entry per source key
(`source_type:source_id:source_line`, unique), so replays are no-ops. It never changes the source.

| Source | Entry |
|---|---|
| Safe/bank ledger row (`ledger_entries`) | Safe or bank GL account ↔ counter account by source: opening → Opening balance equity; adjustment → Cash differences; transfer out → Internal transfers in transit (internal) or Outstanding payments (external) + Bank fees; transfer in → Internal transfers in transit; issued/received cheque clearance or bounce → Outstanding payments/receipts; cash voucher → Outstanding payments; client receipt → Outstanding receipts; employee advance/return → Employee advances (partner = employee) |
| Approved vendor bill | Dr GRNI (bill on an order) or Purchases, Dr Input VAT / Cr Vendor payables (partner = vendor) |
| Posted payment voucher (line 1 = reversal) | Dr Vendor payables (bill), Supplier advances (order without bill), Purchases (project) or Payments without bill / Cr Outstanding payments |
| Approved client invoice | Dr Client receivables (total), Retention receivable, Customer advances (advance recovery), other deductions / Cr Project revenue, Output VAT |
| Posted collection (line 1 = reversal) | Dr Outstanding receipts / Cr Client receivables |
| Posted advance expense settlement (line 1 = reversal) | Dr Purchases (project) or Employee advance expenses / Cr Employee advances |
| Stock movement with known cost | Inventory ↔ Opening equity (opening), GRNI (receipt, supplier return), Project material cost or Department consumption (issues and returns), Stock at external processors (processing out/in), Inventory count differences (corrections) |

The cash side and the document side meet in the clearing accounts (Outstanding payments/receipts), so a
transfer or cheque linked to a voucher or collection is never counted twice. A balance left on a clearing
account means money moved without a paying document (or the reverse). Bank fees are expensed at the
transfer; voucher fees are not expensed again.

Each safe/bank posts to the GL account linked to it (`gl_accounts.finance_account_id`), otherwise to the
Cash or Banks map. Posting maps (Settings → Accounting) name an account code per role.

A source that cannot post stays in `gl_exceptions` with the reason and is retried every run: unknown stock
cost, a map without an active account, a foreign currency (only the base currency is journaled), or a
missing rule. Alarm `gl_exceptions` reminds holders of `gl.sync`. Fix the cause and post again, or record the
document with a manual entry. Do not do both.

Automatic entries dated on or before the lock date post on the next open day and keep `source_date`.

Known simplifications: GRNI keeps price differences between receipt value and bill subtotal, and processing
fees capitalized into stock leave a difference on Stock at external processors. Finance clears both with
manual entries.

## Odoo migration

1. Set `gl.auto_post_from` to the cut-over date (documents before it are not journaled).
2. Import the Odoo chart (**Import chart of accounts**), or keep the seeded chart and adjust it. Point the
   posting maps at the imported codes.
3. Link each safe/bank to its bank-and-cash account.
4. Create an Opening balances draft and fill it with **Import journal lines** from the Odoo trial balance and
   open partner balances (partner codes, project codes). Leave out safe, bank and stock accounts: their
   openings come from the approved safe/bank openings (Finance) and the physical count (Warehouse), which
   post against Opening balance equity. Approve it.
5. Move the remaining Opening balance equity to Capital/Retained earnings with a manual entry.

## Reports

Trial balance, profit and loss (project/department filters give project profitability and cost-centre
spending), balance sheet (with prior years' undistributed result and current-year result), partner ledger,
account statement with running balance, and the general ledger list. On-screen and CSV/XLSX/PDF exports
use the same figures; exports are audit-logged. GL grants are company-wide: give them to Finance only.

Tests: `tests/accounting.php`. Guide: USER-GUIDE §13.14.

---

## Finance reference workflows — 9 November 2026

Migrations 0048–0054 extend the foundation; no client records are seeded or imported.
`FinanceSetupRepository` maintains independent analytic accounts (operating/management, optional project,
department and client links), finance parties (optional unique vendor/client/employee roles; no login
required) and named journals. Account fields include Arabic display name, report group and
optional/required/forbidden partner and analytic policies. Cost allocation accepts analytic, project or
department; a unique active linked analytic is inferred for existing source postings. Conflicting links
are rejected. Used identities lock; signed deduction allocations also lock analytic links. Memo accounts
must balance in separate entries and never enter the financial balance sheet or P&L.

Manual journal choices now come from active journals allowing manual entries. Source journal families stay
active. Reversals preserve analytic allocations. Detailed running account/partner/analytic statements show
date, journal, reference, partner, account and allocation. Linked finance-party statements include their
legacy client/vendor/login roles. Analytic balance uses credit minus debit; other statements use debit
minus credit. All report exports use the same computed dataset. Journal summary separates workflow states
and counts headers once; its turnover is debit turnover, never cash balance.

P&L classifies material, manufacturing overhead, administration, depreciation, finance expenses/credit interest and tax, with
EBITDA/EBIT/EBT/net result. Balance sheet groups fixed/current assets, liabilities and equity, retained and
current results, working capital and invested funds. Finance must classify accounts before relying on
these subtotals. Reports retain the existing project/department filters and add analytic allocation.

Automatic posting adds customer advances/refunds/applications/reversals, detailed deduction accounts,
custody bank/cheque/held-income funding, holder transfers, loans, salary deductions and vendor bill
settlement. Cash funding and cheque clearing remain separate from allocation; no duplicate cash or
expense posting. Income held by a representative records unrecorded cash-sale revenue and included VAT;
it must never be used for already-invoiced collections. Source reversals can need a second sync pass if
the original source had not yet been journaled at the start of the first pass.

Validation: `tests/accounting.php`, `tests/finance_dimensions.php`, `tests/finance_workflows.php`, plus
payment/receivable/custody/cheque/report regressions. Staff guide §§13.14, 13.16–13.19.
The earlier migration walkthrough is optional tooling, not a request to import the client's reference data.
