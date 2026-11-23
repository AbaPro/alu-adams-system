# ALU ADAMS — Operations System · Master Plan

> Status: **Implementation in progress — 2026-10-07**. See [Build Progress](PROGRESS.md) for completed steps and the next task.
> This file is the entry point. Each topic has its own doc so it can change on its own:
>
> | # | Doc | What it covers |
> |---|-----|----------------|
> | 01 | **Master Plan** (this file) | Business picture, modules, workflow mapping, roadmap |
> | 02 | [Tech Stack & Architecture](02-TECH-STACK.md) | Stack, folder layout, Docker, cPanel deploy, storage, cron |
> | 03 | [Design System](03-DESIGN-SYSTEM.md) | Brand colors from the logo, type, components, layout |
> | 04 | [Data Model](04-DATA-MODEL.md) | Tables per module, numbering, conventions |
> | 05 | [Permissions](05-PERMISSIONS.md) | Permission keys, data scopes, roles, approvals, IP whitelist |
> | 06 | [Alerts, Deadlines & Notifications](06-ALERTS-DEADLINES.md) | Every alarm, who receives it, how escalation works |
> | 07 | [Settings Catalog](07-SETTINGS.md) | Every value admins can change without code |
> | 08 | [Data Requests to Client](08-DATA-REQUESTS.md) | Exact columns needed for the 8 lists you are waiting for |
> | 09 | [Decisions & Open Questions](09-OPEN-QUESTIONS.md) | Client answers, accepted assumptions, translated notes |
> | 10 | [Printed Documents (PDF)](10-DOCUMENT-TEMPLATES.md) | Company paper forms (MTO, WO packs, stores report) and how every system PDF looks |
> | 11 | [Company Data (Drive)](11-COMPANY-DATA.md) | What the company's Supply Chain Drive shows, plan-vs-reality, new steps, data to load |
>
> **Source of truth:** the company's Supply Chain Drive folder (`google-drive/`). Where it disagrees with an
> assumption in these docs, the Drive wins; doc 11 records each resulting change.

---

## 1. The business in one paragraph

ALU ADAMS (Aluminium & Glass Façade) is an Egyptian contractor that works **project by project**. For each
project it wins a contract, the technical office prepares shop drawings and a **Material Take-Off (MTO)**.
Procurement buys aluminium profiles (bars), glass, accessories, gaskets and screws (plus some iron/steel). The
factory cuts, fabricates and assembles **final products** (windows, doors, cladding panels: `TYPE 103 Sliding
Window`, `TYPE 34A`, and so on). It ships them to site with a **delivery note**, installs them, hands over, invoices
through **progress billings (مستخلصات / IPCs)** and collects payment. Each project has a **budget** that may only be
*extended* (with justification and approval), never silently overridden.

## 2. Goals of the system

1. **One source of truth per project**: contract → budget → MTO → purchases → stock → production → delivery →
   installation → billing → collection, all linked by project code.
2. **Budget control**: every material request and every payment is checked against the project budget. Hitting
   the limit raises an alarm, and going over requires an approved **budget extension**.
3. **Paper trail**: every paper (cheque, transfer, invoice, delivery note, MTO sign-off) is stored as a scanned
   document attached to its record.
4. **Accountability**: detailed permissions, approvals, edits only with permission + justification, full audit
   log. HR can trace what any person did.
5. **Deadlines never slip silently**: due dates on everything, reminders before, alarms after, and approval to act
   after a deadline.
6. **Everything findable and exportable**: global search, strong filters, server-side pagination, and export
   (Excel/CSV/PDF) on every list, all controlled by permission.
7. **Admin-tunable**: VAT, numbering formats, thresholds, reminder days and so on live in a **Settings** page, not
   in code.

## 3. Module map

Grouped by the departments in the company workflow chart. Each module is a self-contained folder (see doc 02).

| Group | Module | Key contents | Source |
|-------|--------|--------------|--------|
| **Core** | Auth & Security | Login, sessions, IP whitelist (CEO exempt), password policy, optional 2FA | notes |
| | Users, Roles & Permissions | Role matrix, per-user overrides, data scopes | notes, list #7 |
| | Settings | Typed key/values with history | request |
| | Audit Log | Every create/update/delete with before/after diff and justification | notes |
| | Approvals | Generic approval engine (budget extension, late action, edit-after-lock, PO, payments…) | notes |
| | Notifications & Alarms | In-app bell + email, rules engine, escalation | notes |
| | Attachments | Scanned docs on any record, local disk now, S3 later | notes |
| | Import / Export | XLSX import with preview; export on every list; full-data export | request |
| | Global Search | One search box across all entities, permission-aware | request |
| **Master data** | Vendors | Commercial register + tax card numbers, contacts, categories, approved-supplier flag | list #2 |
| | Clients & Sub-clients | Parent/child clients, contacts, with *total* (roll-up) and *separate* views | list #4 |
| | Contacts | Shared contact book (vendor/client/other) | list #2 |
| | Materials | Store SKU code (`Alu-101-10611150 - 8040SD - 6500` = brand group, die, colour, bar length), brand, default vendor, finish (RAL), system (Rock 60, Jumbo 100, M9400…), unit, weight/m from catalogues, min stock | Drive stores, doc 11 |
| | Products (catalog) | Product types (TYPE 103 sliding window…), system, default BOM | list #3 |
| | Assets | Machines, vehicles, tools, IT. Custodian, location, maintenance dates | list #6 |
| **Commercial** (Commercial Director) | Leads & Estimation | Client info submitted by sales → estimation → quotation | workflow |
| | Quotations | Revisions, approve/reject | workflow |
| | Contracts | Value, dates, scope docs (Drawing/BOQ/specs), **extensions** | notes, workflow |
| **Projects** (Project Manager) | Projects | Code, client/sub-client, zones/locations (e.g. CLUSTER 10 – B02), team, stage | list #8 |
| | Budget | Budget lines per category, consumption, extensions | notes |
| | Final products | Output list per project (TYPE, W×H, qty, area). Each physical unit gets an ID + project code + printed label | notes, Output List |
| | Progress billings (مستخلصات) | IPC schedule with **submission due dates**, compare with budget, collection | notes |
| | Site: delivery receiving, installation, handover | Per-unit status on site | workflow |
| **Technical Office** (Operation Manager) | Shop drawings & submittals | Revisions, submit/approve dates | workflow |
| | MTO | Exactly mirrors the current MTO sheet (ALU + ACC sections, revision, stores columns) | MTO pdf |
| | Work Orders | WO header, processing route, order type, contents, work summary, authorization | WO image |
| | Output List / Indent / Cutting List / Optimization | Child documents of a WO | images |
| **Supply Chain** (Supply Chain Manager) | Purchase Requests | Created from MTO, stock check by inventory, approve/adjust qty | workflow |
| | RFQ & Supplier quotations | Invite approved suppliers, compare | workflow |
| | Purchase Orders | Approval chain, sent to warehouse + finance | workflow |
| | Warehouse | Two factory stores (aluminium; accessories & tools). Receiving (GRN), stock ledger, **store issue vouchers to a project or department**, returns to store and to supplier, external processing (painting/stripping, possibly changing the SKU), adjustments, **min stock alarm** | workflow, notes, Drive |
| **Production** (Production Manager) | Production tracking | WO stages: cutting → fabrication → assembly → ready | workflow |
| | Labels | Printable product labels (QR/barcode) | notes |
| | Shipping / Delivery notes | DN per shipment, signed scan, site receiving | workflow, notes |
| **Finance** | Safes (cash) & Banks | Balances, **adjustments** with justification, **minimum balance alarm** | notes |
| | Cheque books & Cheques | Add a book = number of leaves + first serial → auto-generate leaves. Serial edit only by permission. Due dates | notes |
| | Transfers | Beneficiary auto-fill from name/number, PDF export | notes |
| | Payment vouchers (اذون صرف) | Any payment with upload | notes |
| | Custody (عهد مالية) | Cash advances to staff and their settlement | notes |
| | Invoices | Vendor bills, client invoices | notes |
| | Reports | Current vendor/client/employee balances and aging; posted cash movements; complete ledger/cache reconciliation with scoped reasoned cache restoration; CSV/XLSX/PDF. Separate currencies. External bank matching and historical aging snapshots remain later scope | notes |
| **HR** | Employees | Linked to user, department, contracts | notes |
| | Contracts | Employment contracts with expiry alarms | notes |
| | Resignation & clearance (استقالة وتخليص حسابات) | Checklist: custody settled, assets returned, account disabled | notes |
| | People tracking | HR read access to everyone's activity | notes |
| **Later** | Email archive | Store the commercial mailbox emails, link them to client/project | notes (deferred) |
| | S3 storage | Swap disk driver | request (deferred) |

## 4. Workflow → system mapping

The company workflow chart translated into records and state changes. Bold = the record that moves.

```
SALES            Lead (client info) ──► ESTIMATION  Quotation (rev n) ──approve/reject──► Contract
                                                                                        │ attach Drawing/BOQ/specs
                                                                                        ▼
PROJECT          Project created (code, client, budget v1, zones, PM)  ◄──────────────────┘
                                                                                        │
TECH OFFICE      Site visit ─► Shop drawings & submittals (rev, approved) ─┬─► MTO (rev n) ─────────► PROCUREMENT
                                                                           └─► Work Order (+Output List, Indent,
                                                                               Cutting List, Optimization) ──► PRODUCTION
PROCUREMENT      Purchase Request (from MTO lines) ─► Inventory stock check
                    approved → full qty   |   rejected → qty reduced by available stock (reserved)
                 ─► RFQ to approved suppliers ─► supplier quotations ─► comparison ─► PO ─► approval
                    ├─► Warehouse: GRN (received qty, scanned delivery note) ─► stock ledger +
                    │      ─► store issue voucher ─► project (factory/site) or department ─► stock ledger −
                    │      ─► return to store / return to supplier · painting & external processing out/in
                    └─► Finance: payment voucher / cheque / transfer ─► release payment
                    ★ budget check at PR, PO and payment
PRODUCTION       WO ─► material issue from warehouse (Indent) ─► cutting ─► fabrication ─► assembly
                 ─► unit ready (label printed) ─► Delivery Note ─► SITE receiving (signed DN scan)
PROJECT TEAM     Erection/installation per unit ─► Handover ─► IPC / invoice ─► payment collection
```

Every arrow is a **status transition**: a timestamp, a user, an optional due date, and possibly an approval. That
gives us due-date alarms and the "timing after deadline needs approval" rule for free.

## 5. Cross-cutting rules (from the notes)

| Rule | How the system enforces it |
|------|----------------------------|
| Budget can't be overridden, only extended | Any transaction that would push a budget line over 100% is blocked and offers "Request budget extension" (justification + approval). Warnings fire at a configurable % (default 80%). |
| Delivery note vs budget | Delivered quantities per project item are compared with budgeted and MTO quantities. Over-delivery is flagged. |
| "50 windows, 80 bars of weight X" | Each final product type has a BOM. The project budget stores expected material qty/weight. Material issues are checked against the remaining project allocation. |
| Edits need permission; edits are logged with justification | Records lock after approval/posting. Editing a locked record needs `*.edit_locked` permission and a mandatory reason, and the audit log stores the before/after diff. |
| Cheque serial editable only with permission | `finance.cheques.edit_serial` permission + justification. |
| Action after deadline needs approval | If a stage is completed after its due date, the completion goes to "pending late approval" with a reason. |
| All papers are scanned docs | Per document type, settings define whether an attachment is **required** before saving or posting. |
| IP whitelist for all except CEO | Global whitelist + per-user `ip_exempt` flag (CEO). Every blocked attempt is logged and alarmed. |
| Notifications to users + emails | Every alarm goes to the in-app bell, and to email if the user's preferences and the rule allow it. |
| Reports for all finance + export | Report pages share the filter + export framework. |

## 6. Roadmap (phases)

Each phase ends with something usable and deployed to the cPanel staging site.

| Phase | Scope | Depends on client data |
|-------|-------|------------------------|
| **0. Foundation** | Skeleton, Docker, deploy pipeline, auth + IP whitelist, roles/permissions engine, settings, audit log, attachments (local disk behind storage interface), notifications core + cron runner, list framework (filters, server pagination, export), global search, import tool, layout + design system (English UI, translation-ready) | No |
| **1. Master data** | Users, vendors + contacts, clients + sub-clients, materials, product catalog, assets, warehouses. Import the client's lists (1.7: importer fixes, Drive master data, projects, go-live physical count — doc 11 §3) | Lists 2–7, Drive |
| **2. Projects & commercial** | Projects, zones, contracts + extensions, quotations, budgets + extensions, stages and due dates, final-products output list | List 8, docs #1 |
| **3. Technical office & supply chain** | Shop drawings/submittals, MTO (+revisions, PDF identical to current sheet), PR, stock check, RFQ, PO, GRN, stock ledger, min-stock alarm; added from the Drive: store issues/returns (3.8), external processing (3.9), shared PDF frame (3.10) | MTO samples, Drive |
| **4. Finance** | Safes, banks, cheque books/cheques, transfers (+PDF), payment vouchers, custody, vendor bills, client invoices, IPCs, finance reports | Finance docs #1 |
| **5. Production & site** | Work orders (disciplines AL/GL/FL/GI/ST/SP/BR) + child docs (output list, indent → store issue, cutting list from product cut rules, glass order), production stages, labels, delivery notes, site receiving, installation, handover | WO samples ✔ (Drive) |
| **6. HR & dashboards** | Employees, contracts, resignation/clearance, HR activity view, role-based dashboards, KPI reports | Users list |
| **7. Odoo replacement** | General ledger (chart, journals, trial balance, P&L, balance sheet, partner ledger), automatic postings, expense accounts/cost centres, letters of guarantee, IPC rework from the real company paper, client advances, store categories/project stores, contract money summary and progress, Odoo cut-over | Odoo exports, Finance answers |
| **8. Later** | S3 storage, email archive, WhatsApp notifications, 2FA for finance if not done earlier | — |

Phase 0 doesn't need any client data, so it can start now while you wait for the lists.

## 7. Definition of done (every module)

- [ ] Migration + seed data, permissions registered in the module manifest
- [ ] List page: server-side pagination, search, filters, sort, column toggle, saved filters, export (permission-gated)
- [ ] Create/edit forms with validation, required attachments, CSRF
- [ ] Locking + justification on edit-after-approval where relevant
- [ ] Audit log entries + search-index updates
- [ ] Alarms/due dates defined in doc 06 wired to the rules engine
- [ ] All labels through `t()` (English now, translation-ready)
- [ ] PDF/print views where the paper form exists today
- [ ] Manual test script in the module README

Phase 3.9 external processing is implemented: signed multi-line dispatch and partial return approvals, fixed
same-unit source/target SKU pairs, known-cost available stock, confirmed scrap, capitalized batch charges,
processor custody limits, A31 overdue reminders, imports/exports and house-frame papers. Warehouse stock owns
navigation. Phase 4 remains complete. Phase 5.1 now implements work-order covers and linked output lists: current approved
MTO references, disciplines/routes, per-location quantities and discipline capacity, independent two-step approval,
revision history, imports/exports and company PDF forms. Projects and Technical office own navigation. Work-order approval posts no stock or physical progress. Phase 5.2 now links independently approved factory/site material indents to partial
store issues and original-source returns, preserving the same reservation/budget ledger. Plan and pending issue
limits prevent duplicate demand; source revisions lock while active indents depend on them. Indents stay inside
Work orders/Store issues navigation. Phase 5.3 cutting/glass is implemented with explicit cut rules, retained snapshots, bar proposals and layer/pane papers. Phase 5.4 progress and physical-unit QR labels is implemented with separate discipline histories and late Operations approval. Phase 5.5 finished-unit delivery notes, signed dispatch, partial signed site receiving and dispute resolution are implemented. Phase 5.6 installation inspection and partial/final handover are implemented, with accepted source evidence, independent/late review and complete final-project coverage. Final validation passed after Docker recovery. Phase 5 is complete; Phase 6 starts with employee records and employment contracts, followed by resignation/clearance and HR activity/dashboards.

Phase 6.1 is complete: employee register, stable optional login links, private documents and salary access, signed employment contracts with non-overlapping periods, renewals, A26 expiry reminders and scoped imports/exports. Employees owns the entry; contracts stay inside. Next: 6.3 HR activity and role dashboards; 6.2 clearance is implemented below. No payroll or attendance in v1.

Phase 6.2 is complete: signed resignation and Finance clearance, independent final HR approval on/after last
working day, full linked obligation checks and atomic account disablement/session revocation. Existing
financial/asset identities are preserved. Cheques and obligations without login links require manual signed
Finance confirmation; no payroll/cash posting. Next: 6.3 HR activity, role dashboards and scoped KPI reports.

Phase 6.3 is implemented: cross-module People activity metadata, source-scoped role dashboards and fourteen
current-count operational indicators with definitions and CSV/XLSX/PDF. Source content/value and export grants
remain independent; HR activity authority never implies financial/private data or mutation rights. No employee
performance scores, attendance, historical trends or combined currency totals. Dashboard owns report navigation,
Employees also links activity. Phase 6 is complete. Phase 7 (2026-11-02) replaces Odoo 12 for Finance: the general ledger (7.1) and automatic postings (7.2) are coded in `app/Modules/Accounting`, verification pending; see docs/PROGRESS.md Phase 7. Optional integrations moved to Phase 8.

## Company workflow review — 10 October 2026
The supplied workflow chart is implemented with signed-contract checks before technical release; explicit current approved drawing/submittal revision links checked at MTO submission and final approval; and fully posted factory-indent handover before new cutting starts. Purchasing representative assignments and signed collection events are recorded inside approved POs, independently of physical GRNs and payments. Interim billing remains contract/certification-based; no unconfirmed discipline, split-supplier or final-billing policies were introduced. See WORKFLOW-SYSTEM-REVIEW.md for the page-by-page workflow and remaining decisions.


## Finance reference completion — 9 November 2026

The Financial Accounts package is a behavior/layout reference, not a data migration request (decision29).
Delivered workflows, local verification evidence and explicit remaining limits are recorded in
[doc12](12-FINANCE-WORKFLOWS.md) and the updated [progress log](PROGRESS.md). The staff guide now covers
analytic/party/journal setup, priced milestone IPCs and deductions, customer advances, expanded custody,
and bank statement/cash-count close and reopen. Production company setup remains a separate go-live step.
