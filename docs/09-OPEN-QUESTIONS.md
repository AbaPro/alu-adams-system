# 09 · Decisions & Open Questions

## A. Decisions (answered 2026-10-07)

| # | Question | Decision | Effect on the plan |
|---|----------|----------|--------------------|
| 1 | Language | **English only**, with a clean layout. Translation may come later | No RTL/Arabic in v1. All strings still go through `t()` and CSS uses logical properties, so Arabic can be added without a rewrite |
| 2 | "QS?" (quantity surveying) | **Ignored**, together with anything related to cameras, quality and AI | No QS module. **No QC/quality-inspection module** (the `qc_inspections` table, QC role and QC alarm are removed). Production goes cutting → fabrication → assembly → ready |
| 3 | "Track cameras" | **Ignored** | No camera features. Cameras aren't an asset category |
| 4 | "Work on project by commission" | **Ignored for now** | Nothing built. Revisit later |
| 5 | GTO (glass take-off) | **Skipped for now** | No separate glass take-off document or `GL` numbering. Glass can still appear as lines in an MTO, and the WO keeps a free-text "glass ref" field |
| 6 | Budget model | **As assumed** | Per category with optional material lines. Extensions approved by Operation Mgr + CEO |
| 7 | Budget timing | **As assumed** | v1 from estimation, re-baselined after first POs (with approval) |
| 8 | Warehouses | **As assumed** → superseded by #24 | Two factory stores (aluminium; accessories & tools). Site stores optional |
| 9 | Partial deliveries / returns | **As assumed** | Both supported |
| 10 | Labels | **As assumed** | 100×50 mm, QR + project, type, size, zone |
| 11–18 | Cheques both directions, beneficiary search by any number, HR without payroll/attendance, IMAP email archive later, PHP 8.2 / MariaDB 10.6+ hosting, ~30–60 users with mobile use on site, EGP only, retention/advance as % | **As assumed** (see table B) | Built as described in docs 01–07 |
| 19 | Sidebar (2026-10-07) | **Keep it clean: main pages with no other accessible entry path only** | Secondary pages/actions belong under their parent; no duplicate/useless links. Keep permission-aware fallback access. Follow doc 03 §4 for all future modules |
| 20 | Source of truth (2026-10-08) | **The company's Supply Chain Drive folder is the source of truth** | Where it conflicts with an assumption, the Drive wins. Findings and plan changes are in doc 11. Data is extracted to `database/seeds/company/` |
| 21 | Material identity (from #20) | **Keep the company's SKU pattern**: one material per die × colour × bar length | Die, colour, finish, length and brand are attributes |
| 22 | Opening stock (from #20) | **Physical count at go-live** | Entered through opening counts; nothing is carried over from the Excel stores (#26) |
| 23 | Store flows (from #20) | **Store issues/returns (3.8) and external processing (3.9) are added** before Phase 5 | Issues go to a project or a department cost centre; painting/stripping can change the SKU |
| 24 | Site stock (from #20) | **Material sent to site is an issue**; site stores are optional, not created at go-live | Replaces assumption #8 for v1 |
| 25 | Vendor registration (from #20) | **CR and tax card are optional at creation, required before approved-supplier status** | Implemented (migration 0031) |
| 26 | Old data (2026-10-08) | **The company starts from zero; the 2025 Drive data is test data only**. Add provisional fields now and change or remove them later | `bin/seed-company.php` loads it into a test database; go-live gets fresh master data and a physical count |
| 27 | Accounting (2026-11-02) | **Finance leaves Odoo 12; accounting moves into this system** (Finance meeting) | Phase 7: general ledger with Odoo-typed chart, approved manual journals, statements and automatic postings from approved documents; Odoo balances enter as an approved opening journal at cut-over, excluding safe/bank/stock accounts (their openings come from approved openings and the physical count) |
| 28 | Progress billing format (2026-11-02) | **The company IPC paper is the target** (HSR 6 October station, IPC no. 2) | Step 7.5: priced BOQ lines, supply/installation weights (45/25/20/10), previous vs this period, group A/B deductions incl. one-time final guarantee and fixed stamps, no VAT on that job |
| 29 | Finance reference files (2026-11-09) | **Implement their finance logic and polished workflows; do not import their data** | The Financial Accounts package defines behaviour and output requirements. Real partner/chart/balance/history imports and source-data cleanup are outside this work. See doc 12. Missing source amounts do not block implementing or testing workflows with fictional fixtures. |

## B. Accepted assumptions (11–18), to re-check when the data arrives

| # | Topic | Assumption |
|---|-------|------------|
| 11 | Cheques | Track both **issued** and **received** cheques. Cheque books per bank account |
| 12 | Transfer auto-fill | Search beneficiaries by name, account number, IBAN, phone or national ID |
| 13 | HR | Employees, contracts, resignation clearance, activity tracking. **No payroll/attendance** in v1 |
| 14 | Email archive | Phase 7: IMAP fetch from the commercial mailbox, linked to clients/projects |
| 15 | Hosting | cPanel with PHP 8.2 and MariaDB 10.6+ / MySQL 8, no SSH. **Still need the real host details before the first deploy** |
| 16 | Users | ~30–60 users. Site and warehouse staff use phones |
| 17 | Currency | EGP only. Currency fields kept on financial documents for later |
| 18 | Contracts / IPCs | Retention and advance payment stored as % on the contract, applied in IPCs |

## C. Still open

- Hosting provider details (#15): PHP/MySQL versions, whether the document root can point at `public/`, SMTP
  limits.
- Office and factory public IPs for the whitelist (requested in doc 08).
- Paper-form questions from the Supply Chain Drive folder (2026-10-08): MTO Origin/Opt. report fields, separate
  gasket/fastener sections, qty-with-spare rule, optimization report sample, paper PO/GRN/voucher/DN samples,
  signature images, numbering style. See [doc 10 §6](10-DOCUMENT-TEMPLATES.md#6-questions-for-the-company-from-these-files).
- Design questions from the Drive (answers change features, not data; the 2025 data itself is test-only, #26):
  1. Are the aluminium and accessories stores two physical stores? Where, and who keeps each?
  2. Colour suffixes `SD`, `SDF`, `A` (e.g. 7024SD vs 7024SDF): separate finishes or one finish?
  3. "Switch" movement: only goods returning from external processing (Abu Zaabal), or other uses?
  4. Accessory sales to outside customers ("Accessory sales (October)"): a regular business to support?
  5. Typical villa repetition (`QTY=12 VILLA, NO.(1,4,6…)`): one zone with a multiplier, or one zone per villa?
  6. Department issues (production, workshop, HR, security…): charge them to departments as overheads?

- Finance meeting (2026-11-02), needed for Phase 7:
  1. Is the 45/25/20/10 supply/installation split fixed for every contract or negotiated per contract?
  2. Is the IPC deduction list (retention, final guarantee, stamps, advance recovery, withholding tax, Tahya Misr,
     insurance, water/electricity, contractors' union, engineering stamps) standard for government clients? What do
     private clients use (VAT, fewer deductions)?
  3. Who decides the progress % today: site engineer, client consultant or Finance?
  4. Does a bank letter of guarantee replace the 5% final-guarantee cash deduction? Which LG types are used, and
     does the bank's margin come out of a bank account as cash?
  5. Cost centre: project only, or departments too? Which document papers are truly optional?
  6. Subcontractors: paid like suppliers, or with their own progress billings against a sub-contract?
  7. Odoo cut-over date, and exports of the chart of accounts, trial balance and open partner balances.

### Finance reference decisions applied — 9 November 2026

Questions1–3 and5 are supported through configurable per-contract milestone weights/deduction rules,
reviewed site-count proposals followed by consultant certification, project/department/independent
analytic cost centres and the existing paper settings. No tax rates or client deduction amounts are
assumed to be statutory defaults. Finance still selects the correct terms for each contract.
Question4's commercial substitution of a bank guarantee for retention is not automatic; configure the
signed deductions explicitly and record guarantee activity separately. Question6 remains open for a
specialist subcontractor workflow. Question7's historical data imports are excluded from this task by
user decision29; company setup/opening approval remains a go-live responsibility.

## D. Translated notes (Arabic parts of the notes file)

| Original | Translation | Where it went in the plan |
|----------|-------------|---------------------------|
| كل بروجيكت يتعمله بدجت | Every project gets a budget | Budget, doc 04 §4 |
| مثلا ٥٠ شباك في مشروع، ٨٠ عود مثلا بوزن كذا، جه قال عايز منهم >> اتاكد ان المشروع وموارده مضبوطه | E.g. 50 windows in a project, 80 bars of a given weight. When someone requests from them, make sure the project and its resources add up | Budget consumption check on PR / material issue (doc 01 §5) |
| دفتر شيكات، متسجلة علي السيستم | Cheque books registered in the system | `cheque_books` + auto-generated leaves |
| When adding "شيك" enter number of papers and first serial | When adding a cheque book: number of leaves + first serial | Same |
| مواعيد رفع المستخلصات | Submission dates of progress billings (IPCs) | `progress_billings.submission_due_at` + alarm A10 |
| اعواد الومنيوم | Aluminium bars/profiles | Materials (unit BAR, bar length, weight/m) |
| استقالة من السيستم وتخليص حسابات | Resignation from the system and settling accounts | HR `resignations` clearance checklist |
| واضافة عقود علي النظام | Adding contracts to the system | Contracts (commercial + HR) |
| مصنع | Factory | Production group |
| فواتير، شيكات، تحويلات، اذون صرف، عهد مالية | Invoices, cheques, transfers, payment vouchers, financial custodies | Finance module |
| مشتريات | Purchases | Supply chain |
| ڤيندور (سجل و بطاقة ضريبية) + contact person | Vendor (commercial register + tax card) + contact person | `vendors`, `contacts` |
| منتجات | Products | Product catalog |
| كلاينتس وصب كلاينتس | Clients and sub-clients | `clients.parent_client_id` |
| ماتريال | Material | `materials` |
| منتجات مصنعة (ليها id وكود للمشروع) | Manufactured products (each has an ID and a project code) | `project_item_units.unit_code` + labels |
| اسيتس | Assets | `assets` |
| مستخلصات | Progress billings / interim payment certificates | `progress_billings` |

Phase 6.3 implementation decision: HR's “read everything to track people” means cross-module accountability
metadata (actor/time/action/record), not automatic source-content or sensitive-value grants. Source permissions
remain explicit. Operational KPIs mean current scoped workload counts with definitions; historical trends,
profitability, attendance and employee productivity scores remain outside v1. No new client-data assumptions.
