# Build Progress

**How to resume:** read this file top to bottom, then continue at the step named **Next** in the current status (steps marked "go-live" wait for the company). Each step ends in a
working state: Docker runs, migrations apply, and pages load. Update this file when a step is finished.

```bash
docker compose up -d                       # start (app :8090, phpMyAdmin :8091, Mailpit :8025)
docker compose exec app php bin/install.php  # migrations + permission sync (safe to re-run)
tests/smoke.sh                             # signs in and checks every page/endpoint returns 200
docker compose exec app php bin/cron.php --force   # run scheduled jobs now
docker compose exec -T --user www-data app php bin/seed-demo.php   # fictional demo data (training/screenshots)
python3 docs/user-guide/screenshots.py             # regenerate user-guide screenshots
```

**User guide:** `docs/USER-GUIDE.md`. When you mark a step [x] that changes what users see, update the guide
(see the agent note at its top).

**Current status:** Phase 0 and Phase 1 steps 1.1–1.6 complete (2026-10-07). Phase 1.7a–b (Drive-driven field/import fixes and the company test seed) are complete; 1.7c–d happen at go-live, which starts from zero; Phase 2.1 (projects, zones and team assignments) is complete. Phase 2.2 (leads, estimation and quotations) and Phase 2.3 (contracts and approved extensions) are complete. Phase 2.4 (project budgets, approved amendments and consumption guards) is complete. Phase 2.5 (stage plans, late completion approvals and dashboard deadlines) is complete. Phase 2.6 (project outputs, dimensions, BOM estimates and physical identities) is complete. Phase 2 is complete. Phase 3.1 (site visits, measurements and technical submittals) is complete. Phase 3.2 (MTO headers/lines, BOM snapshots, approval and revisions) is complete. Phase 3.3 (warehouse ledger, approved opening counts and MTO reservations) is complete (2026-10-08). Phase 3.4 (purchase requests from MTO, warehouse checks and budget commitments) is complete (2026-10-08). Phase 3.5 (RFQs, supplier quotations, comparison, selection and late-response approval) is complete (2026-10-08). Phase 3.6 (purchase orders, amount-tier approval and retained budget commitments) is complete (2026-10-08). Phase 3.7 (goods receiving, approved stock corrections, reconciliation and minimum-stock reminders) is complete (2026-10-08). Phase 3.9 is complete: approved external processing, SKU conversion, partial returns, scrap, charge capitalization and overdue reminders. Phase 3 is complete; the shared PDF frame (3.10) covers MTO, store and processing vouchers. Phase 4.1 (safes, banks, approved opening/adjustment documents and immutable account ledgers) is complete (2026-10-08). Phase 4.2 (cheque books, issued/received cheques, approval, clearance, bounce and due reminders) is complete (2026-10-08). Phase 4.3 (beneficiaries, approved external/internal transfers, exact fees and transfer-order PDFs) is complete (2026-10-08). Phase 4.4 (vendor bills, payment vouchers, budget/PO allocation, cash postings and approved reversals) is complete (2026-10-08). Phase 4.5 (employee cash advances, settlements, cash returns, approved reversals and overdue reminders) is complete (2026-10-08). Phase 4.6 (progress billing schedules, client certification, invoices, collections, refunds and due reminders) is complete (2026-10-08). Phase 4.7 (current finance reports, exact exports, ledger reconciliation and audited cache restoration) is complete (2026-10-08). The company's Supply Chain Drive is the source of truth (doc 11); the separate company test seed is implemented and production starts from zero. Phase 3.8 (approved issues, store/supplier returns and shared stock/reservation/budget recognition) is complete (2026-10-08). Phase 5.1 (work orders and linked output lists) is complete (2026-10-09). Phase 5.2 (factory/site indents, partial store handovers and original-source returns) is complete (2026-10-09). Phase 5.3 (cutting lists, explicit product cut rules, bar proposals and glass orders) is complete (2026-10-09). Phase 5.4 (physical-unit assignments, discipline progress, late completion approval and retained QR labels) is complete (2026-10-09). Phase 5.5 (signed finished-unit dispatch, partial site receiving and dispute resolution) is complete (2026-10-09). Phase 5.6 (installation inspection and partial/final handover) is complete (2026-10-09). Phase 5 is complete. Phase 6.1 (employee register and employment contracts) is complete (2026-10-09). Phase 6.2 (resignation and clearance) is complete (2026-10-09). Phase 6.3 (HR activity, role dashboards and scoped KPI reports) is complete (2026-10-09). Phase 6 is complete; Phases 4 and 5 remain complete. Phase 7 finance-reference workflows have now been implemented and locally verified (2026-11-09): general ledger, source posting, cost centres, guarantees, priced IPCs, customer advances, category stores and project money summaries. Migrations 0048–0054 add analytic/party/journal masters, detailed deductions, custody operations and treasury statement closure. No client data import is part of this delivery. See doc 12 for evidence and limits. Separate subcontractor workflow and production setup remain follow-ups. Optional integrations remain in Phase 8.

Legend: `[x]` done · `[c]` coded, verification pending · `[~]` in progress · `[ ]` not started

**Active work — 2026-11-09:** Finance workflow completion from the Financial Accounts reference package.
The user wants the logic and polished usable workflows, **not the client's data**. No real chart, partner,
balance or history import is part of this work. See [doc 12](12-FINANCE-WORKFLOWS.md) for the delivery scope.
The implementation and local verification are complete for the delivered scope. Related module/docs and staff guide screenshots 233–239 are updated. Production deployment and company setup are separate from local readiness.
This active-work note supersedes the old automatic “Next” order in the historical status paragraph above.

---

## Phase 0 — Foundation

| Step | Scope | Status |
|------|-------|--------|
| 0.1 | Core runtime: App boot, Router, Request, View + layouts, helpers (`e`, `t`, `url`, `route`, `can`, `setting`), CSRF, flash, Validator, Form helper, error pages, logging | [x] |
| 0.2 | Core tables migration (24 tables) + migration runner that executes statement by statement | [x] |
| 0.3 | Module loader + manifests, `bin/sync-permissions.php`, `bin/install.php`, 18 roles + 10 departments seeded | [x] |
| 0.4 | Auth: login/logout, lockout + rate limit, IP whitelist check, idle timeout, session revocation, forced password change | [x] |
| 0.5 | Layout & design system: self-hosted Bootstrap/DataTables/TomSelect/Flatpickr/Tabler/Plex, `app.css`, sidebar from manifests, top bar, dashboard shell, login page | [x] |
| 0.6 | List framework: `lists` in manifests → `partials/list` (search, filters, sort, column toggle, saved views, URL-synced state) + `/lists/{key}/data` + export XLSX/CSV/PDF (audit-logged, column permissions respected) | [x] |
| 0.7 | Users (CRUD, temp passwords, reset, end sessions, grant/deny overrides with expiry, last-super-admin guard) + Roles (matrix with scopes, duplicate, delete) | [x] |
| 0.8 | Settings page (groups from manifests, typed fields incl. secrets/lists/JSON, min values, history with reason) + IP whitelist (CIDR, self-lockout guards, blocked attempts, exempt users) | [x] |
| 0.9 | Audit log list (filters: user, action, record type/ID, date; export) + entry detail + `partials/record_history` on users and roles | [x] |
| 0.10 | Storage (Flysystem local; S3 settings + adapter hook) + attachments (`partials/attachments`, MIME/extension checks, duplicate warning, soft delete with reason, per-entity permissions via manifest `attachments`) | [x] |
| 0.11 | Notifications (bell, list, per-type preferences) + mail queue (PHPMailer, retries, test email) + cron runner (`bin/cron.php`, locks, Scheduled jobs page) + alarm engine (manifest rules, dedupe, auto-resolve, escalation) + daily digest + cleanup. First rules: blocked IP, brute force | [x] |
| 0.12 | Approvals engine (`Approval::request/decide/cancel`, manifest `approval_types`, chains by permission/role/user, amount thresholds from a JSON setting, `on_approve`/`on_reject`, SLA + overdue alarm) + inbox/detail with step timeline + `Justification` + `data-justify` modal | [x] |
| 0.13 | Global search (`search_index`, FULLTEXT + LIKE, permission-filtered, top-bar suggestions, weekly rebuild) + `Numbering` (format settings, scoped sequences, row locks) + import tool (`Importer`, manifest `imports`, template, header matching, row-level errors, all-or-nothing commit) with Users import + one-time passwords file | [x] |

### Local login
`admin` / `AluAdams#2026x` (local Docker only; first password is printed by `php bin/install.php`).

### Key conventions so far
- Sidebar: main entry pages only. Secondary pages/actions use their accessible parent; avoid duplicate/useless
  links and empty groups. Use manifest `parent_routes` for permission-aware fallbacks and import `entry_route`
  for owning list access. Follow docs/03-DESIGN-SYSTEM.md §4 on every new module.
- Route tuple in manifests: `[METHOD, '/path/{id}', 'Controller@method', access, name]`, where access = `public` | `auth` | permission key.
- Permissions in manifests: `'key' => ['Label', 'roles' => [...default role slugs], 'sensitive' => bool, 'role_scopes' => [role_slug => scope]]`. Run `php bin/install.php` (or `bin/sync-permissions.php`) after adding any.
- Settings in manifests: `'key' => ['group', 'type' => string|text|int|decimal|bool|select|list|json|secret, 'default', 'label', 'help', 'options']`.
- Views: `module::name` → `app/Modules/<Module>/views/name.php`. Shared partials in `app/Views/partials`.
- Every write: `Audit::created/updated/deleted()`.

## Phase 1 — Master data
Can start before the client's files arrive (build screens + import definitions from doc 08 columns), then load
their data through Import data. Each module = manifest (routes, menu, permissions, list, search, attachments,
import) + Repository + Controller + views, following `app/Modules/Users` as the reference implementation.

| Step | Scope | Status |
|------|-------|--------|
| 1.1 | Lookups under Settings: departments, units, finishes (RAL), systems (RAUSCH W50…), material categories, asset categories, warehouses | [x] |
| 1.2 | Contacts (shared) + Vendors (CR / tax card, category, approved flag, contacts, scans) + import | [x] |
| 1.3 | Clients + sub-clients (parent/child, "total" roll-up view) + contacts + import | [x] |
| 1.4 | Materials (art no., vendor + vendor codes, size/colour/finish, bar length, weight/m, min stock, prices behind `materials.view_prices`) + import | [x] |
| 1.5 | Product catalog (TYPE 103 …, system, drawing) + optional BOM | [x] |
| 1.6 | Assets (custodian, location, warranty/maintenance alarms) + import | [x] |
| 1.7 | Load the client's real lists; fix mismatches found in their data | [~] |
| 1.7a | Importer & field fixes from the Drive review: vendor CR/tax optional until approval, lookup imports resolve code/name references, `materials.brand`, new units/categories, budget category cladding (migration 0031) | [x] |
| 1.7b | Company test seed `bin/seed-company.php` (2025 Drive data → test database only: vendors, systems, finishes, stores, 2,756 materials, offers, 29 test projects, posted opening stock) | [x] |
| 1.7c | Go-live master data: the company enters or imports fresh users, vendors, clients, materials and projects (production starts from zero, doc 09 #26) | [ ] go-live |
| 1.7d | Go-live physical stock count per store through approved opening counts | [ ] go-live |

### Known follow-ups
- Lookups have CRUD, lists/exports, search, audit and imports. Units and categories are seeded; company systems, finishes and warehouses await their actual data. Systems can now reference vendors. See `app/Modules/Lookups/README.md` for checks.
- Clients supports nested sub-clients, separate/total views, scoped contacts/documents/search/exports and hierarchy imports. Sales defaults to own clients (`created_by`); department/assigned scopes fall back to own until relevant ownership columns exist. Total currently aggregates client records and contacts; projects and financial roll-ups follow their modules. See `app/Modules/Clients/README.md`.
- Contacts supports vendor/client/other owners; client assignment respects client view scope. The shared contact book independently grants contact details and organization names. Owner deletion guards live contacts; renames refresh contact search. See `app/Modules/Contacts/README.md`.
- Materials includes specifications, default/additional suppliers, stock thresholds, documents, imports and exports. Prices require `materials.view_prices`, including history/audit exports; non-price edits preserve stored prices. Current stock and minimum-stock alarm A5 await the Phase 3 inventory ledger. See `app/Modules/Materials/README.md`.
- Products includes catalog, systems/finishes/glass, protected drawings, optional fixed/dimension-coefficient BOM, imports, scoped search/history and CSV/XLSX/PDF. BOM respects material view scope and contains no prices. Dimension bases now calculate project output estimates in Phase 2.6. See `app/Modules/Products/README.md`.
- Assets includes custodians, location, purchase/warranty dates, maintenance records and A25 reminders. Assigned scope uses custodian or creator; financial values/costs require `assets.view_values`. Latest maintenance manages the schedule; removal/backdating preserves manual overrides. Retired/lost assets do not alert. See `app/Modules/Assets/README.md`.
- Phase 1.7: the company starts from zero (doc 09 #26). The 2025 Supply Chain Drive data is test data only: `bin/seed-company.php` loads it into a separate test database (screenshots must stay on fictional demo data). Extraction/mapping tools and flags: `database/seeds/company/` (README). Go-live needs fresh master data (1.7c) and a physical count (1.7d).
- Release zip is ~62 MB, mostly mPDF fonts; trim unused fonts in `bin/build-release.sh` if the host limits upload size.
- Add a protected web page for migrations (Admin → System) for hosts without SSH (doc 02 §7.5).

## Phase 2 — Projects & commercial

Build the structure while the real project lists/documents are collected. Contracts, budgets and stage
completion remain separate workflows; planned stages now drive the register's current stage.

| Step | Scope | Status |
|------|-------|--------|
| 2.1 | Projects register, client/sub-client links, zones, team assignments, documents, scoped search/import/export | [x] |
| 2.2 | Leads and estimation, quotations/items, revisions and commercial approval | [x] |
| 2.3 | Contracts, signed scope documents, value/time/scope extensions with approval | [x] |
| 2.4 | Project budgets/lines, approved extensions and consumption guards | [x] |
| 2.5 | Stage plans/due dates, completion/late approval, deadline reminders and dashboard | [x] |
| 2.6 | Project output items, dimensions/quantities, BOM estimates and physical unit identities | [x] |

Projects has one sidebar entry; zones/team/documents stay on project details. Assigned access includes
creator, managers and active members; assignment never grants system permissions. Client names remain
subject to client view scope, existing restricted links are preservable, and client reparenting cannot
invalidate live project links. Imports resolve clients/users, zones need existing parents, and files commit
atomically. See `app/Modules/Projects/README.md` and `tests/projects.php`.

Commercial adds Leads with assigned estimation and quotations inside it. Quotations includes decimal totals,
internal approval/withdrawal, immutable revisions, separate client decisions, expiry/reminders, imports and PDFs.
Quotation-only users keep a sidebar fallback. Mark as sent records sending; email delivery is not automatic.
See `app/Modules/Commercial/README.md` and `tests/commercial.php`.

Contracts is reached through Projects, with a sidebar fallback when Projects is inaccessible. One live
contract belongs to each project; an accepted quotation can seed its value and VAT. Signing requires the
configured documents, locks the contract and records the lead as won. Original signed terms remain separate
from effective terms. Extension proposals/documents lock on submission; only second-person approval applies
value/time/scope changes. Withdrawal, rejection, stale proposal guards, A13 reminders and scoped exports are
implemented. Contract changes do not increase budgets or modify project scheduling. See
`app/Modules/Contracts/README.md` and `tests/contracts.php`.

Budgets opens from Projects; budget-only users retain a sidebar fallback. Draft cost/quantity lines support
materials, category/unit/weight, warning thresholds, papers and atomic imports. Finance approval freezes the
original budget; approved amendment records add limits without rewriting originals. Consumption services
serialize postings and count each stable source allocation once across commitments and actuals. A1 warning,
A2 blocked attempts and generic overdue approval reminders are wired. There is no manual consumption posting
screen: purchasing/issue/payment modules must integrate these services in their later phases. See
`app/Modules/Budgets/README.md` and `tests/budgets.php`.

Stage plans opens from Projects and provides one fallback for stage-only users. Planned/actual intervals,
active team owners, immutable started dates, server completion timestamps and second-person late approval
are implemented. A11 scoped reminders deduplicate and resolve on completion. Dashboard My deadlines and
its calendar now aggregate stages, commercial/contract/asset dates and approvals awaiting the user, including
explicit deny overrides. CSV/XLSX/PDF, scoped search and atomic plan imports are available. See
`app/Modules/Stages/README.md` and `tests/stages.php`.

Project output items opens from Projects; output-only users keep a single fallback. Same-project zones,
catalog products, dimensions/whole quantities and derived areas generate permanent per-piece unit identities.
Reduction retires units without serial reuse; renames preserve codes; tracked/labelled/business-linked units
lock specs/documents. Product BOM now supports fixed, width, height, perimeter and area coefficients, with
live scoped planning estimates and no budget/stock posting. Lists, search, documents, atomic imports and
CSV/XLSX/PDF are implemented. Staff guide and fictional screenshots updated. See
`app/Modules/Outputs/README.md` and `tests/outputs.php`.

## Phase 3 — Technical office & supply chain

| Step | Scope | Status |
|------|-------|--------|
| 3.1 | Site visits/measurements, technical submittals and revisions, consultant responses, due dates and documents | [x] |
| 3.2 | MTO headers/lines, revisions, approval and project output/BOM links | [x] |
| 3.3 | Warehouse stock ledger foundation, opening stock and reservations | [x] |
| 3.4 | Purchase requests from MTO, stock checks and budget integration | [x] |
| 3.5 | RFQs, supplier quotations and comparison | [x] |
| 3.6 | Purchase orders, approval and budget commitments | [x] |
| 3.7 | Goods receiving, stock reconciliation and minimum-stock reminders | [x] |
| 3.8 | Store issue vouchers to project/department cost centres, returns to store and to supplier, issue PDF and budget actuals (from Drive, doc 11) | [x] |
| 3.9 | External processing orders (painting/stripping/Abu Zaabal) with SKU conversion, cost and overdue reminders (from Drive) | [x] |
| 3.10 | Shared PDF frame (`Pdf::document`, title band) and MTO "Material Allocation" PDF + MTO paper fields, gasket/fastener sections, zone numbering token; other PDFs move to the frame when next touched | [x] |

## Phase 4 — Finance

The following steps split the Finance scope in the master plan into working increments.

| Step | Scope | Status |
|------|-------|--------|
| 4.1 | Safes, banks/account ledgers, approved balance adjustments and minimum-balance reminders | [x] |
| 4.2 | Cheque books, issued/received cheques, lifecycle and due reminders | [x] |
| 4.3 | Beneficiaries and transfers with approval and PDF | [x] |
| 4.4 | Vendor bills and payment vouchers with budget/PO links and account postings | [x] |
| 4.5 | Employee custody/advances, settlements and overdue reminders | [x] |
| 4.6 | Client invoices, IPC submissions, collections and due reminders | [x] |
| 4.7 | Finance reports and reconciliation | [x] |

## Phase 5 — Production & site

Phase 4 remains complete. Phase 5 follows the Drive WO packs (doc 10 D3–D7, doc 11 §3).

| Step | Scope | Status |
|------|-------|--------|
| 5.1 | Work order headers, AL/GL/FL/GI/ST/SP/BR disciplines, routes, location quantities, MTO links, output snapshots, review/revisions and cover/output PDFs | [x] |
| 5.2 | Factory/site indents linked to work orders and the existing approved store issue engine | [x] |
| 5.3 | Cutting lists, explicit cut rules, bar optimization proposals and glass orders by specification | [x] |
| 5.4 | Production progress and physical-unit labels | [x] |
| 5.5 | Delivery notes, dispatch and site receiving | [x] |
| 5.6 | Installation and handover | [x] |

Work orders opens from Projects and Technical office, without an extra sidebar entry. Whole quantity per
location × identical locations is checked against the project's total output quantity within each discipline;
current drafts claim capacity too. Two independent approval steps freeze the snapshot; replacement revisions
retain previous approved papers. Scalar source dimensions are supported; fabrication adds explicit panel tags and pane dimensions.
No stock, budget, money or physical-unit progress posting is made in 5.1. See WorkOrders/README.md and guide §9.14.

Indents now open from Work orders and Store issues, without a duplicate sidebar destination. Total stock-unit
plans share original approved PR demand; linked pending issues hold the indent remainder and posted returns
reopen it. Physical postings reuse the original stock/reservation/budget engine. Active indents guard WO/MTO
revision and PR cancellation; reviewed voucher history prevents cancellation. No replacement-after-handover
workflow yet. See Indents/README.md and guide §9.15.

Phase 5.3 adds cutting/glass snapshots, explicit product cut rules, integer piece quantities, deterministic
bar proposals and separate single/double pane dimensions, protected drawings and retained revisions. No stock,
cost or physical progress is posted. The optimizer charges per-piece kerf/both-end trim, is bounded to 10,000
profile pieces, does not reuse offcuts and does not guarantee minimum bars. Panel geometry remains explicit;
there is no automatic composite-window solver. All navigation stays inside Work orders/Products. See
Fabrication/README.md and guide §9.16.

Phase 5.4 now assigns permanent physical units to current approved work orders, with one live claim per
discipline and total quantity guards. Plan every required discipline before any unit work starts. Ordered
cutting/fabrication/assembly/quality stages retain server timestamps, reasoned history and independent late
Operations approval. Global physical-unit status is the earliest live discipline; location is last reported.
Immutable 100 × 60 mm QR label batches retain the same unit identity on reprints; first generation is not
printer confirmation. Assignments guard WO/MTO revisions, and any physical start locks fabrication changes
across that WO. Scoped lists/exports/imports/search/dashboard deadlines stay inside Work orders. No stock,
budget or cash posting. See Production/README.md and guide §9.17. Rework, printer/scan integration and custom
label templates remain explicit limits. Phase 5.5 delivery and site receiving is implemented below.

Phase 5.5 adds WO-linked finished-unit delivery notes, globally exclusive draft holds and signed independent
physical dispatch. Every live discipline and the permanent unit must be ready. Separate signed partial site
reports retain receiver, server times and fixed prior states; pending reports share unit capacity. Approved
acceptance changes selected units to received_on_site; disputes remain shipped until a NEW signed acceptance
resolves them. Current locks and final checks roll back all units and the real approval on failure. Scoped
search/files/imports/CSV/XLSX/PDF, A20 overdue receiving and dashboard dates stay inside Work orders/Production.
No raw stock, budget or cash posting. Header/selections are fixed snapshots; mistaken drafts are replaced.
Physical returns, replacement shipping, loss write-offs and acceptance reversals remain later scope. See
Delivery/README.md and guide §9.18. Phase 5.6 implementation and remaining checks follow.

Phase 5.6 is implemented in SiteWorks (migration 0040 applied; nine permissions synchronized): accepted
permanent-unit installation plans, actual starts, own signed inspection evidence, independent approval and
additional late Operations review. Partial handover affects selected installed units; final submission/approval
requires every active project unit, including earlier partial handovers. Pending/posted final certificates
freeze output saves without closing finances or stages. Current project/unit locks serialize competing claims;
stale later units roll back the real approval. Source receipt and whole-installation visibility protect all
records/files/search/imports/exports. Projects/Delivery/unit history own navigation; no duplicate sidebar.
Guide §9.19, module README, architecture docs and nine new/two refreshed fictional screenshots are updated;
all eleven images were visually inspected.

**Passed before the environment failure:** site-work functional/import/scope/concurrency/CSRF/export tests;
sequential delivery, production, fabrication, work-order, MTO, output, project and stage regressions; full PHP
syntax, smoke and form-label audit (194 pages, 2,118 controls plus metadata). Demo seed ran successfully.
Both document PDFs passed HTTP/PDF response checks; their subsequent visual review is recorded below.

**Final verification completed (2026-10-09):** recovered Docker, confirmed install/demo idempotence, passed
all site-work checks including unplanned/claimed/effective deadlines, full PHP syntax, smoke and the 194-page /
2,118-control label audit. Refreshed and inspected both project parent screenshots; visually reviewed both
one-page installation/handover PDFs. The earlier Docker read-only interruption is resolved. Phase 5 is complete;
Phase 4 remains complete and go-live 1.7c–d still waits for company.

## Phase 6 — HR & dashboards

| Step | Scope | Status |
|------|-------|--------|
| 6.1 | Employee register, optional login links, employment contracts, protected HR documents and expiry reminders | [x] |
| 6.2 | Resignation and clearance linked to custody/assets/account access | [x] |
| 6.3 | HR activity view, role dashboards and scoped KPI reports | [x] |

Phase 6.1 adds separate employee identities with optional stable login links, department/manager scopes,
protected private fields/files, exact monthly salary and fixed-term/indefinite contracts. Signed paper recording
freezes terms/files; current employee locks prevent overlapping signed periods even with stale transaction
snapshots. Code/hire date retain contract baselines; no login disablement or payroll posting. Scoped A26 expiry
alerts/dashboard dates, audited atomic employee imports, metadata exports and protected HR.01 summary PDF.
One Employees sidebar entry; contracts/imports stay inside it. Migration 0041/14 permissions applied.
Employee tests (including concurrent signing), affected custody/asset/project regressions, syntax/smoke and
labels pass: 203 pages/2,221 controls plus metadata. Install/demo idempotence verified. Guide §18 and seven
fictional screenshots updated and inspected, plus three dashboard/mobile refreshes; one-page summary PDF visually reviewed. Company test database
untouched. Early termination remains deferred; resignation/clearance is implemented in 6.2 below.
See Employees/README.md.

Phase 6.2 adds scoped resignation drafts, two signed source papers, independent Finance declarations and
independent shared HR final approval on/after the last working day. Live checks cover complete linked custody
using posted children (not cached totals), all assigned assets and unposted beneficiary transfers. Cheques
and no-login obligations require explicit signed manual Finance review; no automatic name matching, payroll
or cash posting. User anchors and current source locks block new pending/cleared obligations even for stale
transaction snapshots. Final approval, employee resigned, linked login disablement/session revocation and
history commit atomically; failed checks preserve approval and account. Full-access role removal is required
before HR finalization; Users cannot reactivate cleared accounts. Reviewed records/identities remain retained.
A27 and scoped dashboard deadlines, protected HR.02 PDF, search and metadata CSV/XLSX/PDF exports. Employees
owns navigation; clearance-only Finance gets one permission-aware fallback. Migration 0042/nine permissions
applied. Resignation workflow/scope/privacy/obligation-and-evidence concurrency/HTTP/export tests and employee, custody, transfer and
asset regressions pass. Full syntax, smoke and labels pass: 209 pages/2,274 controls plus metadata and separate
Finance form check. Install/demo idempotence verified; company database untouched. Guide §18.1, five new/two
refreshed fictional screenshots and one-page clearance PDF visually reviewed. Next: Phase 6.3 HR activity,
role dashboards and scoped KPI reports.

Phase 6.3 adds a scoped People activity timeline containing timestamp, actor, action and record identity only;
source contents, reasons, IP, financial values and private HR fields remain protected. No automatic source
view or mutation grants. Fourteen current workload indicators reuse source list scopes and explicit counting
units/definitions; role dashboards and area-filtered reports intersect report and source view/export scopes.
Finance counts additionally require balance access. CSV/XLSX/PDF exports use the shared audited engine.
Dashboard owns report navigation, with People activity also inside Employees; no new sidebar entries.
Four permissions applied, no migrations/tables/jobs or financial/stock writes. Dashboard scope/privacy/HTTP/
export tests and employee, finance report and stage regressions pass. Full PHP syntax, smoke and visible-label
audit pass (211 pages/2,295 controls plus metadata). Install and fictional demo seed are idempotent; the company
test database is untouched. Guide sections 3 and 18.2, five new/three refreshed screenshots and both one-page
report PDFs visually reviewed. See Dashboard/README.md for definitions and conservative report-scope fallbacks.
Phase 6 is complete. Phases 4 and 5 remain complete; go-live company steps 1.7c–d remain pending.

## Phase 7 — Odoo replacement (Finance team requirements, 2026-11-02)

Finance currently keeps accounts in Odoo 12 and suppliers in Excel. They will move to this system, so the
Odoo basics they use (chart of accounts, journal entries, trial balance, P&L, balance sheet, partner balances)
are built here, together with the gaps from their meeting notes. Their real progress billing (HSR 6 October
station) defines step 7.5; the November reference package contains IPC 01. See doc 12 for the reviewed source coverage and delivered logic.

| Step | Scope | Status |
|------|-------|--------|
| 7.1 | General ledger: Odoo-typed chart of accounts (seeded, importable from an Odoo export), balanced manual journals (configured active named journals) with second-person approval, reversal drafts, lock date, optional papers; trial balance, P&L with project/department filters, balance sheet, partner ledger, account statement, general-ledger list; CSV/XLSX/PDF; journal-line import for Odoo opening balances (migration 0044, `app/Modules/Accounting`) | [x] |
| 7.2 | Automatic journals, once per source: safe/bank ledger rows through Outstanding payments/receipts clearing, approved vendor bills, posted/reversed vouchers, approved client invoices (retention, advance recovery, VAT), collections, advance expenses, valued stock movements (perpetual inventory, GRNI); configurable posting maps, cut-over date, retried posting exceptions + alarm, 5-minute cron | [x] |
| 7.3 | Expense accounts and cost centres: chosen expense account + required project/department cost centre and responsible employee on payment vouchers (ايصال), bills without an order and advance expenses; Settings switch for which document papers are required | [x] |
| 7.4 | Letters of guarantee (خطاب ضمان): bank, type, amount, bank margin % (changeable with history), expiry and renewal reminders, link to project/client/contract, permissions; margin posts to the ledger | [x] |
| 7.5 | IPC rework from the company paper: priced contract BOQ lines linked to output items; supply/installation milestone weights (default aluminium 45, glass 25, aluminium install 20, glass install 10); progress proposed from site receipts and installations; deduction templates (group A/B; % of period, % of contract once, fixed once); optional VAT; previous/this-period PDF | [x] |
| 7.6 | Client advances (wallet): collections on account before an invoice, applied to later invoices, customer-advance liability | [x] |
| 7.7 | Stores by category (aluminium, iron, accessories, glass, tools, wood) and optional project stores (revisits doc 09 #24) | [x] |
| 7.8 | Contract money summary (value → certified → invoiced → collected → remaining) and project progress % split into supply and installation (physical unit counts and certified BOQ value-weighted supply/installation) | [x] |
| 7.9 | Subcontractors (مقاولين الباطن) | [ ] waiting for Finance answers |
| 7.10 | Production company setup: accounts, roles, posting maps and independently approved opening balances; historical client-data migration excluded by decision 29 | [ ] go-live |

Open questions for Finance are in doc 09 §C.

## Phase 8 — Later (S3, email archive, WhatsApp)

**Next after Phase 7:** optional S3 storage integration, followed by email archive and WhatsApp. External service
activation requires the company’s configuration; local storage and existing mail delivery remain the working defaults.

---

## Log
| Date | Step | Notes |
|------|------|-------|
| 2026-10-07 | — | Planning docs + skeleton (Docker, Env, DB, migrate runner) |
| 2026-10-07 | 0.1–0.5 | Core runtime, core tables, modules/permissions, auth, layout. Verified login → forced password change → dashboard |
| 2026-10-07 | 0.6–0.7 | Lists + exports, Users & Roles. Verified as non-admin: only allowed menu items, 403 on other pages/data/export |
| 2026-10-07 | 0.8 | Settings + IP whitelist. Verified: validation, history, enforcement blocks a non-exempt user mid-session and at login |
| 2026-10-07 | 0.9 | Audit log viewer + record History panels |
| 2026-10-07 | 0.10 | Attachments. Verified: .php and fake image rejected, duplicate warning, removal needs reason, view-only user can download but not manage |
| 2026-10-07 | 0.11 | Notifications/alarms/cron/mail. Verified: alarm → notification → email in Mailpit; no repeat on re-scan; auto-resolve when condition clears |
| 2026-10-07 | 0.12 | Approvals + justification. Verified with a temporary module: 2-step vs 1-step by amount, no self-approval, reject needs reason, on_approve runs, requester notified |
| 2026-10-07 | 0.13 | Search, numbering, imports. Verified: engineer never sees role results; 46/26/7 and CL10-B02-AL-01 formats; import blocks bad rows, imports good file, passwords file downloads once |
| 2026-10-07 | 1.1 | Settings → Lookups: seven lookup types, CRUD, lists/filters/export, search, audit, templates/import. Migration and permissions applied. Verified view-only/denied access, CSRF, CSV/XLSX/PDF, duplicate identities, category cycles, in-use deletion guards, soft-delete reuse and atomic imports. |
| 2026-10-07 | 1.2 | Vendors and shared Contacts: CRUD, lists/export, search/history, separate imports, primary contacts, supplier approval permission/reason, CR/tax-card scans and editable vendor categories/code format. Added system-to-vendor links. Verified HTTP workflows and permission boundaries, scan access, owner validation/reassignment, approval bypass guards, deletion references, code reuse and atomic imports. Smoke and lookup regression checks pass. |
| 2026-10-07 | Navigation | Recorded permanent sidebar policy. Removed secondary sidebar duplicates when parent navigation is accessible (Lookups/IP whitelist/Jobs), kept permission-aware fallbacks, moved normal import access to owning list buttons, hid import links for users with no import access, and deduplicated sidebar destinations. |
| 2026-10-07 | 1.3 | Clients and nested sub-clients: CRUD, separate/total views, client contacts/documents, search, CSV/XLSX/PDF, numbering and parent-aware imports. One Clients sidebar entry; secondary pages remain inside it. Sales defaults to own records; view/edit/delete/export/document scopes enforced independently. Migration and permissions applied. Client integration checks pass (including upload/preview/commit, cycles, deletion guards, restricted intermediates and atomic rollback); vendor/contact, lookup and smoke regressions pass. |
| 2026-10-07 | 1.4 | Materials: specifications, lookups, default/additional supplier codes and offers, stock thresholds, active status, documents, scoped lists/search/CSV/XLSX/PDF and separate material/supplier imports. Price permission enforced on display, edits, imports, history and audit exports. Migration/permissions applied. Material integration checks pass, including atomic imports and reference/deletion guards; client, vendor/contact, lookup and smoke regressions pass. One Materials sidebar entry with all secondary actions inside it. |
| 2026-10-07 | Form labels | Fixed translation fallback that treated literal periods as key separators, blanking labels such as Code / Art No. and Die no. and truncating help text. Added labels/names to imports, attachments, reasons, saved views, searches and filters. Added rendered-form audit and literal-text regressions: 58 authenticated pages and 516 controls pass. Documented label requirements in design guidance and CLAUDE.md. |
| 2026-10-07 | 1.5–1.6 | Products and Assets: catalog/drawings/fixed BOM, custodians/location/maintenance/warranty, scoped CRUD/search/documents/imports/CSV/XLSX/PDF, audit and financial field permissions. Applied migrations 0009–0010 and 13 permissions. A25 reminders use authorized recipients, interval dedupe and automatic resolution. Product/asset integration, all master-data regression suites, syntax and smoke checks pass. Label audit passes 65 pages/599 controls plus child forms. One main sidebar entry per module. Phase 1.7 awaits real company files. |
| 2026-10-07 | 2.1 | Projects register with client/sub-client links, managers, dates/location, nested zones, team membership and protected documents. Migration 0011 and six permissions applied. Live assignments drive CRUD/list/export/search/file scope and synchronize user_project_access; removals revoke access. Client reparenting guards project hierarchy. Project integration/client regressions, syntax, smoke and label checks pass (70 pages/646 controls, plus child forms). One Projects sidebar entry. Next: leads and quotations (2.2); company list loading remains pending. |
| 2026-10-07 | 2.2 | Leads/estimation and quotations: scoped sales/estimator ownership, prospective clients, draft items/dimensions, BCMath totals/discount/VAT, commercial approval with withdrawal, immutable revisions, superseding/client acceptance, A14 expiry reminders/hourly expiry, documents, atomic imports and PDF/CSV/XLSX exports. Migration 0012 and 14 permissions applied. Commercial integration and all existing regressions pass; syntax/smoke/label audit pass (75 pages/713 controls plus draft/child forms). Leads owns quotation navigation, with quotation-only fallback. Next: contracts and extensions (2.3). |
| 2026-10-07 | 2.3 | Project contracts with accepted quotation links, scoped clients, VAT/advance/retention, required signed documents, immutable original terms, draft extension proposals/supporting files and commercial approval/withdrawal/rejection. Approved extensions update effective value/end/scope atomically with stale-state guards. A13 end reminders, search/history and PDF/CSV/XLSX exports; one Contracts fallback under Projects. Migration 0013/eight permissions applied. Contract integration, existing regression suites, smoke and syntax pass. Label audit: 77 authenticated pages/753 controls plus proposal forms. Next: budgets and approved budget extensions (2.4). |
| 2026-10-07 | 2.4 | Project budgets and quantity/cost lines with finance approval, locked originals, approved amendment records, withdrawal/rejection, supporting documents and atomic line imports. Consumption service uses current locked data, stable source identity, idempotent totals and separate quantity/amount guards; competing 6-unit postings against a 10-unit line permit exactly one. A1 warning/A2 blocked attempt alarms deduplicate and resolve; overdue approvals use the core engine. Scoped search/list/PDF/CSV/XLSX and Projects navigation with budget-only fallback. Migration 0014 and 11 permissions applied. Budget integration, existing regressions, smoke/syntax pass; label audit: 81 pages/795 controls plus child/proposal forms. Later purchasing/inventory/payment modules will call the service. Next: stages/deadlines/late approvals (2.5). |
| 2026-10-07 | Docs | User guide `docs/USER-GUIDE.md` for Phases 0–2.4 with 36 screenshots from fictional demo data (`bin/seed-demo.php`, `docs/user-guide/screenshots.py`). Agent maintenance note at the top of the guide and in CLAUDE.md. |
| 2026-10-07 | 2.5 | Stage plans with active project owners, planned/actual dates, server timestamps, overdue edit/delete guards, derived project stage and closure protection. Late completion waits for second-person Operations approval and retains the original request time; rejection/withdrawal restores progress. A11 reminders, planned/actual project strip, scoped dashboard deadline list/calendar, stage/commercial/contract/asset/approval providers, atomic imports and PDF/CSV/XLSX exports. Fixed approval inbox visibility for explicit permission denies. Migration 0015 and seven permissions applied. Stage integration, project/contract/budget/commercial/client/material/product/asset regressions, syntax and smoke checks pass; label audit: 84 pages/826 controls plus workflow forms. Stages stays inside Projects with stage-only fallback. Next: project outputs/dimensions/BOM (2.6). |
| 2026-10-07 | 2.6 | Project output items with scoped zones/products, millimetre dimensions, whole-piece quantities, exact-area rounding and permanent physical unit identities. Quantity reductions/deletion retire identities without serial reuse; codes survive renames and tracked/labelled/business-linked specs/documents lock. Product BOM adds fixed/width/height/perimeter/area coefficients, with BCMath details and matching exact-decimal SQL estimates, material/product scope and no prices/stock/budget posting. Atomic imports, output/unit/estimate CSV/XLSX/PDF, scoped global unit search and Projects navigation with output-only fallback. Migration 0016/six permissions applied. Output integration (including stale-snapshot concurrent resizing), product/asset/project/stage/contract/budget/commercial/client/material regressions, syntax and smoke pass. Label audit: 89 pages/867 controls plus workflow forms. Staff guide, idempotent fictional demo additions and screenshots updated. Phase 2 complete; next: site visits and technical submittals (3.1). |
| 2026-10-07 | 3.1 | Site visits and measured openings with expected-dimension snapshots, difference review and confirmation guards; technical submittal series with two-step internal approval, protected package/response evidence, manual submission, consultant decisions, immutable revisions and late-response Operations approval preserving paper/request times. Scoped A15 reminders/dashboard deadlines, search/history, atomic draft/visit imports and CSV/XLSX/PDF exports. Migration 0017/18 permissions applied. Technical integration and output/stage/project/product/asset/contract/budget/commercial/client/material regressions, syntax, smoke and idempotent install pass. Label audit: 96 pages/943 controls plus conditional forms. Staff guide, fictional demo examples and screenshots updated. Technical office stays under Projects with one permission-aware fallback. Next: MTO (3.2). |
| 2026-10-07 | 3.2 | MTO headers/sectioned lines with optional material/output/approved-budget links, retained output/BOM provenance, exact quantity/weight/unit pricing and VAT, explicit unpriced totals, two-step review, immutable approved revisions and protected documents. Generated permanent numbers/revisions, highest-ever serial guards, atomic line imports, scoped search/history/CSV/XLSX/PDF and dedicated sectioned MTO PDF. Stock checks/reservations and budget consumption remain in upcoming phases. Migration 0018/11 permissions applied. MTO integration, affected output/product/asset/technical/budget/project regressions, syntax/smoke/idempotent install and seed pass. Label audit: 99 pages/986 controls plus child forms. Staff guide and fictional screenshots updated; MTO stays inside Technical office/Projects. Exact company PDF layout awaits a source sample in the workspace. Next: warehouse foundation (3.3). |
| 2026-10-08 | 3.3 | Warehouse ledger/cache with approved opening counts, protected count evidence, exact optional weighted costs, atomic posting and stable receipt replay identities. Current approved MTO reservations respect stock and combined demand across warehouses; releases remain available for held projects and older approved revisions. Stock units lock after ledger posting; stale MTO units cannot allocate. Scoped search/history, five CSV/XLSX/PDF lists and atomic draft count imports; one Warehouse stock sidebar entry with opening-only fallback. Migration 0019/12 permissions applied. Inventory concurrency checks (two six-unit allocations against ten stock allow one), MTO/material/lookup/project regressions, syntax, smoke and idempotent install/seed pass. Label audit: 106 pages/1046 controls plus metadata and child forms. Staff guide, fictional seed, five warehouse screenshots and dashboard/mobile sidebar screenshots updated. Next: purchase requests from MTO, stock checks and budget integration (3.4). |
| 2026-10-08 | 3.4 | Purchase requests copy current approved MTO material demand with immutable provenance and permanent numbering; one active request per MTO series prevents duplicate demand across revisions. Warehouse checks atomically reserve explicit stock coverage and calculate purchasing remainder; checked/reviewed requests protect allocations from drift. Full requested resource quantity and exact cost estimates commit against matching approved budget lines at submission; second-person approval retains stable allocations, rejection/withdrawal/cancellation releases them, and cancellation preserves independent MTO stock. Finalization repeats stock/material/unit/current-budget checks. A2 overruns persist after rollback; revisions/cancellation clear obsolete attempts. Scoped search/history, CSV/XLSX/PDF and atomic quantity/estimate imports; parent navigation through Warehouse stock/MTO with one fallback. Migration 0020/11 permissions applied. Purchasing multi-line rollback and competing six-unit requests against ten budget tests pass; inventory/budget/MTO/project regressions, syntax, smoke and idempotent install/seed pass. Label audit: 109 pages/1084 controls plus metadata and child forms. Staff guide, fictional approved/editable examples, six purchasing screenshots and affected warehouse/MTO/budget images updated. Next: RFQs, supplier quotations and comparison (3.5). |
| 2026-10-08 | 3.5 | RFQs copy only approved PR purchasing remainders with immutable line provenance and one active request per source. Approved supplier invitations, manual issue/evidence locks, exact discount/VAT offer totals, immutable responses/revisions, atomic line imports and scoped CSV/XLSX/PDF exports. Whole-demand selection requires a current submitted unexpired complete offer and approved supplier; partial offers remain visible. Independent late-response Supply Chain approval retains server request time and prevents self-approval. A17 scoped missing-response reminders/dashboard deadlines, price restrictions including supplier papers/history/audit, and active RFQ cancellation guards. Concurrent stale-snapshot revisions permit exactly one successor; no extra budget or stock postings. Migration 0021/12 permissions applied. Sourcing, purchase-request and vendor/contact regressions, syntax, smoke, idempotent install/seed pass. Label audit: 112 pages/1128 controls plus metadata and child forms. Guide, fictional offers, seven new screenshots and purchasing parent screenshots updated. RFQs stays inside Purchase requests with one permission-aware fallback. Next: purchase orders, approval and budget commitments (3.6). |
| 2026-10-08 | 3.6 | Purchase orders copy selected complete supplier offers into immutable demand/pricing snapshots, with delivery-header drafts/imports, amount-tier Supply/Finance/CEO approval, protected evidence and priced/unpriced PDFs. Original PR allocations retain full resource quantity and the greater estimate or stock-plus-gross supplier cost; rejection/withdrawal/cancellation restores estimates atomically. Safe budget reductions remain possible after threshold changes. Active orders protect RFQ selection/PR cancellation; cancelled history permits replacement. Assigned receiving managers can read orders without project membership; shared approval amounts/actions honor price denies. A16 ordered-material/A18 overdue-delivery reminders, scoped notifications/deadlines, search/history and CSV/XLSX/PDF implemented. Migration 0022/12 permissions applied. Order, budget, sourcing, request and stage suites, syntax/smoke and idempotent install/seed pass. Label audit: 115 pages/1177 controls plus metadata. Fixed typed settings cache consistency. Staff guide, fictional examples, six new screenshots and purchasing/source/budget screenshots updated. Orders stays inside RFQs/Purchase requests with one fallback. No stock receipt/payment posting yet. Next: goods receiving (3.7). |
| 2026-10-08 | 3.7 | Partial goods receipts copy approved order lines and record accepted/rejected quantities with required supplier delivery evidence. Atomic posting adds accepted stock, updates PO received quantity/status and completes A16/A18 reminders; rejects remain outstanding. Replays are idempotent and competing stale-snapshot receipts cannot overreceive. Warehouse scopes and costs remain independent; delivery preserves stock reservations and original PR budget allocations without project actual/payment posting. Approved count corrections append signed deltas, preserve reservations and block stale pending counts. Scoped reasoned cache repair restores quantities from current ledger; A5 warns only on initialized available balances with live inventory/material permissions and explicit denies. CSV/XLSX/PDF, scoped search/history, atomic draft receipt imports and parent navigation implemented. Migration 0023/15 permissions applied. Receiving/inventory/order/request suites, syntax, smoke and idempotent install/seed pass; label audit: 121 pages/1239 controls plus metadata. Approval fixture regressions run sequentially to avoid shared cleanup collisions. Guide, fictional partial delivery/count examples, eight new screenshots and affected warehouse/purchasing/budget screenshots updated. Phase 3 complete. Next: finance accounts and ledgers (4.1). |
| 2026-10-08 | 4.1 | One Finance accounts entry with safes, bank branches/accounts, protected per-currency balances, approved opening/adjustment evidence and immutable ledger. Zero openings are explicit; no account CRUD/import can post money. Final Finance approval repeats current locked funds/integrity checks, prevents overdrafts and duplicate or altered-source replays. Concurrent six-unit withdrawals against ten allow exactly one. Independent account/balance/export scopes protect pages, documents, shared approvals and audit; Data Entry creates identities only. A4 critical reminders target authorized Finance/custodians, excluding unknown balances and explicit denies. Atomic identity imports, search, CSV/XLSX/PDF and account PDF implemented. Migration 0024/19 permissions applied. Finance/receiving/order suites, syntax and smoke pass; labels: 129 pages/1324 controls plus metadata. Removed early permission lookup during manifest initialization, verified existing concurrent workers. User guide, fictional demo accounts and eight inspected screenshots updated. No payments, FX or budget actual posting yet. Next: cheque books and lifecycle (4.2). |
| 2026-10-08 | 4.2 | Bank cheque books generate permanent numbered leaves; issued/received drafts, serial correction with retained aliases, protected scans, second-person activation/clearance/bounce/cancellation/resolution and manual delivery/deposit are implemented. Issuing never posts cash; clearance appends exact account ledger entries and cleared bounces append compensating reversals, with current-funds checks and no overdraft. Concurrent leaf claims and competing withdrawals permit exactly one winner. Scoped approval amounts, files, search, audit, imports and CSV/XLSX/PDF exports; A6/A7 due and bounce reminders, A30 low-book reminders and dashboard deadlines. Fixed A4 alarm identity keys and verified deduplication/resolution. Cheques and books remain inside Finance accounts with permission-aware fallback navigation. Migration 0025/17 permissions applied. Cheque, finance and receiving suites, syntax, smoke and label checks pass: 134 pages/1402 controls plus metadata. Staff guide, fictional demo, nine inspected cheque screenshots and affected finance screenshots updated. Next: beneficiaries and transfers (4.3). |
| 2026-10-08 | 4.3 | Scoped beneficiary directory with bank instruction auto-fill, optional vendor/employee choices, immutable transfer snapshots and active/history guards. External and same-currency internal drafts require scans and second-person Finance approval; exact fees join the source debit, internal credits and approval decisions commit atomically. Deterministic account-pair locks cover opposing transfers; competing six-unit withdrawals against ten allow one, and destination integrity failure rolls back the source debit. Stale beneficiary details require withdrawal and deliberate draft refresh. Pending/posted terms and papers lock; independent account/balance/import/export scopes protect both sides, shared approvals, audit, search, files and CSV/XLSX/PDF. Migration 0026/13 permissions applied. Transfer, finance and cheque suites, syntax, smoke and label checks pass; labels: 139 pages/1473 controls plus metadata. Staff guide, fictional seed, eight inspected transfer screenshots and affected Finance screenshots updated. Transfers/beneficiaries stay inside Finance with permission-aware fallback entries. No bank API, FX or project actual posting. Next: vendor bills and payment vouchers (4.4), reusing transfer postings without duplicate debits. |
| 2026-10-08 | 4.4 | Approved vendor bills with exact VAT, vendor invoice uniqueness, PO/accepted-GRN caps and partial payment tracking. Cash vouchers append one safe debit; whole posted transfer/cleared cheque links reuse bank postings. Pending vouchers reserve bill/PO remainder and project capacity; exact shares retain original PR quantity/source allocation and post actual without double counting. Fresh-evidence second-person reversals append cash refunds or release bank-linked accounting; linked cheque bounce is guarded. Exact Finance/CEO tiers, current locked aggregates and finalization rollback cover concurrent funds and bill capacity. A8 scoped due reminders/deadlines, protected evidence/history/search, atomic draft imports and CSV/XLSX/PDF implemented. Migration 0027/18 permissions applied. Payment, order, cheque, transfer and finance regressions, full PHP syntax, smoke and labels pass: 145 pages/1557 controls plus metadata. Staff guide, fictional seed, eight new inspected screenshots and affected Finance screenshots updated. Bills/vouchers remain inside Finance with permission-aware fallback. Next: employee custody/advances and settlements (4.5). |
| 2026-10-08 | 4.5 | Employee cash advances with protected handover evidence and independent Finance approval; partial expense receipts and cash returns, exact outstanding balances and fresh-evidence approved reversals. Cash posts once through immutable safe ledger; stable project custody allocations retain commitment and actual without duplicate costs. Current locks prevent competing cash withdrawals and settlement remainder claims; final budget failures roll back ledger and approval together. A22 overdue reminders, scoped deadlines, search/history, atomic draft imports and CSV/XLSX/PDF implemented. Migration 0028/12 permissions applied. Custody, budget, payment and finance suites, full PHP syntax, smoke and idempotent install/seed pass. Label audit: 150 pages/1613 controls plus metadata. Guide, fictional partial/closed examples, nine inspected advance screenshots and affected Finance/budget images updated. Advances stay inside Finance with one permission-aware fallback; settlements have no duplicate sidebar entry. Next: client invoices, IPC submissions and collections (4.6). |

| 2026-10-08 | 4.6 | IPC schedules with cumulative certified work, exact contractual VAT/retention, bounded advance recovery, independent internal approval, actual submission time and fresh client decision evidence. One active review per project and one invoice per certified IPC; standalone invoices use a separate billing basis and share current signed contract capacity. Cash/bank collections post one credit, cleared received cheques reuse clearance; pending receipts reserve invoice remainder. Fresh-evidence refunds and cheque bounce ordering preserve immutable cash and reopen invoices. A9/A10 scoped reminders/deadlines, search/history, atomic draft imports and CSV/XLSX/PDF built. Migrations 0029–0030 and 28 permissions applied; contract currency snapshots survive settings changes. Billing concurrency/rollback, contract/cheque/payment/account/advance regressions, full syntax, smoke and idempotent install/seed pass. Labels: 159 pages/1730 controls plus metadata. Guide, fictional certification/partial collection examples, twelve inspected new screenshots and Finance/contract/project images updated. Navigation stays inside Finance/Projects with permission-aware fallback only. Next: finance reports and reconciliation (4.7). |
| 2026-10-08 | Docs | Reviewed the company's Supply Chain Drive folder (`google-drive/`): MTO and 9 work-order templates, aluminium/accessory store ledgers, glass and Alumil price lists, 32 system catalogues. Added doc 10 (paper house style, per-document PDF specs D1–D9, numbering, gaps, questions) with 11 reference screenshots in `docs/design/paper-forms/`. No code changes. Follow-up: shared PDF frame and MTO restyle (doc 10 §5); load codes/vendors/opening balances in 1.7. |
| 2026-10-08 | Docs/1.7 | Drive declared source of truth. Extracted both store workbooks (2,744 items, 14,483 movements), 1,028 catalogue profile weights (text + OCR of 17 scanned El Sherif and 3 outlined Alumil catalogues), Alumil/glass price lists and all WO/MTO tables into `database/seeds/company/` with reproducible tools. Built importer-ready lookups/vendors/materials/offers/count sheets plus flags and cost-centre mapping; dry run on a DB clone imports all rows once vendor CR/tax and system vendor IDs are supplied. Added doc 11 (plan vs reality), steps 1.7a–d and 3.8–3.10, decisions #20–25; updated docs 01, 04, 08, 09, 10. No application code changed. |
| 2026-10-08 | 1.7a–b, 3.10 | Company decided to start from zero; the Drive data is test data only (doc 09 #26). Migration 0031: material brand, nullable vendor CR/tax with approval guard (edit/approve/import), MTO location/BOQ type/optimization report/origin and line qty-with-spare/weight-per-metre (defaults from material)/alloy/drawing reference, gasket and fastener sections, MTO numbering `{zone}` context, new units/categories, budget category cladding. Lookup imports resolve vendor/manager/parent by code, name, username or email. Shared `Pdf::document` frame and title band; MTO PDF restyled as the company "Material Allocation" form with priced variant and form number/version settings. `bin/seed-company.php` loads the Drive test data through the real importers (clone run: all rows, posted openings, idempotent re-run); old dry-run tool removed. Vendor, lookup and MTO tests extended; materials, purchase request, budget, inventory, product/asset, output, sourcing, order and receiving suites, smoke and label audit (159 pages/1737 controls) pass. Guide sections 8.1/8.2/8.5/9.6 and screenshots 13, 48, 49 updated. |

| 2026-10-08 | 4.7 | Finance report hub with posted cash movements, current vendor/client aging and employee advance remainders; exact decimal display/CSV/XLSX/PDF, source/report/value/export scope intersections and clean parent navigation. Reconciliation checks the entire posting-order ledger, opening history and cached balances; scoped reasoned restoration locks current account/ledger, refuses damaged chains and never posts cash. Concurrent stale-snapshot repair, maximum cents, backdated date endpoints, aging boundaries, commercial/bank separation, CSRF/audit and all exports verified. Finance account/payment/advance/billing/cheque/transfer regressions, syntax, smoke and label audit pass (165 pages/1780 controls plus metadata). Fictional seed reuses posted papers; staff guide, six new and three refreshed inspected screenshots updated. External bank-statement matching and historical aging remain deferred. Next: 3.8 store issues and returns, per the Drive roadmap. |

| 2026-10-08 | 3.8 | Store issue/return/supplier-return drafts with fixed original-source material identities, signed evidence and independent Supply Chain approval. Immutable exact stock postings restore original reservations/valuation on store returns; supplier returns retain gross receipt acceptance, reduce net order receipts and reopen delivery remainders. Receipt-linked bill conflict, stale valuation/coverage, overissue/return and final budget failure roll back all effects. Shared PR actual recognition retains existing-stock cost and avoids double-counting purchased stock/payment shares; PO withdrawal preserves genuine issue actual. Direct project sources and departmental/sample overhead supported, unknown project valuation blocked. Scoped attachments/search/history/imports, CSV/XLSX/PDF exports and unpriced house-frame voucher PDFs; module stays inside Warehouse stock with fallback only if parent inaccessible. Migration 0032/eight permissions applied. Issue/return concurrency, full returns, PO withdrawal/resubmission, billed-return rollback and unknown valuation tests pass; receiving, inventory, request, order, payment and budget regressions, full syntax, smoke and labels pass (168 pages/1822 controls plus metadata). Idempotent install/demo verified; staff guide §9.12, eight new inspected screenshots and three refreshed affected images. Next: Phase 3.9 external processing, then Phase 5. |

| 2026-10-08 | 3.9 | External processing orders with multiple fixed source/return SKU pairs, common stock units, dispatch quantities and agreed line fee caps. Signed independent dispatch/partial-return approvals protect project reservations and preserve immutable processing_out/in postings; original dispatch value plus batch charges capitalize returned stock, confirmed scrap retains separate original value. Current locks reserve pending custody/fees, prevent competing return claims and roll back earlier stock/approval effects on later-line or target-cache failure. Same/converted-SKU and all-scrap returns complete only when every line is accounted for. No cash, bill or duplicate project allocation posting. Scoped search/audit/attachments/imports and CSV/XLSX/PDF exports, unpriced house-frame dispatch/return papers, A31 overdue reminders and dashboard deadlines; clean Warehouse stock parent navigation. Migration 0033/nine permissions applied. Processing, store issues, receiving, inventory, order and payment regressions, syntax, smoke and labels pass (171 pages/1861 controls plus metadata). Idempotent install/demo, staff guide §9.13, eight inspected new screenshots and two refreshed stock images. Same-unit one-for-one conversion and two-decimal unit valuation are explicit limits. Next: Phase 5, starting with work orders and linked output lists. |
| 2026-10-09 | 1.7b | Company test seed completed with products and files: EMF shop drawings extracted from the WO packs, catalogue page images per profile, split supplier catalogues; Alumil price list (2,315), glass types (39) and catalogue profiles (959) as materials; 18 products with 437 BOM lines derived from cutting lists (bars per metre of width/height/perimeter, accessories per piece, gaskets per metre); 42 projects (incl. 2019–2021 codes), zones, 127 outputs; MTO 37/2019/121 allocation and balance as drafts. Loaded into `aluadams_company` (optional compose service `app-company` on :8092); main DB stays demo-only. Fixed MTO line import rejecting numeric spreadsheet art numbers (test added). Release zip now excludes `google-drive/`, `database/seeds/` and seed scripts. |

| 2026-10-09 | 5.1 | Work order covers and per-location output snapshots with discipline-specific physical capacity, exact areas, current approved MTO links, processing routes/order type/delivery dates, independent two-step approval, withdrawal/rejection and immutable revision history. Project/current-row locks permit exactly one competing six-piece claim against ten; stale MTO finalization rolls back real approval status and step. Atomic imports roll back earlier rows on later capacity failure. Scoped search/files/history, CSV/XLSX/PDF exports and two company-frame papers implemented; source outputs lock once linked. Migration 0034/ten permissions applied. Work-order, output, MTO, project and technical suites, syntax, smoke and labels pass (174 pages/1901 controls plus metadata); install/demo idempotence verified. Staff guide §9.14, six inspected new screenshots and three refreshed parent images. Work orders stays inside Projects/Technical office; no new sidebar destination. Next: 5.2 indents, reusing store issues and the shared stock/budget engine. |
| 2026-10-09 | 5.2 | Factory/site material indents from current approved work orders and linked approved PR/MTO sources; immutable copied materials, total stock-unit quantities, independent two-step review and unpriced company-frame D5 PDFs. Draft/pending/approved plans share PR capacity with unlinked issues; linked pending/net posted handovers share indent capacity. Original-source returns reopen the same line while preserving stock reservations, valuation and original budget keys. No duplicate stock/cost posting. Active indents protect WO/MTO revision and PR cancellation; permanent physical voucher history prevents indent cancellation. Scoped files/search/approvals/imports and CSV/XLSX/PDF exports, clean Work orders/Store issues parent navigation. Migration 0035/ten permissions applied. Indent source/freeze/import rollback, partial issue/return, unlinked bypass and actual concurrent stale-snapshot plan tests pass; store issue, work-order, MTO, purchase-request, inventory and payment regressions, syntax, smoke and labels pass (177 pages/1939 controls plus metadata). Install/demo idempotence verified. Guide §9.15, nine inspected new screenshots, five refreshed affected images and visual PDF verification. Phase 4 remains complete; Phase 5.3 cutting lists, optimization and glass orders is next. |

| 2026-10-09 | 5.3 | Explicit scoped product cut rules and immutable cutting/glass snapshots from approved current work orders; complete location quantities, optional confirmed measurement, actual frame dimensions and atomic generation/imports. Deterministic bounded first-fit-decreasing bar proposals account exactly for kerf, both trims and offcuts, without minimum-bar or machine guarantees. Single/double glass specifications, treatments, independent pane dimensions/areas, optional matching approved PO and optimization reference. Independent two-step review, retained revisions/files, WO/MTO revision guards, scoped search/history/export and D6/D7 company-frame PDFs with image drawings/layer diagram; no stock/cost/progress posting. Migrations 0036–0037/ten permissions applied. Fabrication concurrency/source/freeze/rollback/import/quantity/optimizer/export checks and work-order, indent, MTO, product/asset, output, technical and PO regressions pass; syntax, smoke and labels pass (182 pages/1984 controls plus metadata). Install/demo idempotence verified. Guide §9.16, eleven new and six refreshed inspected screenshots, visual PDF review and architecture docs updated. Sidebar remains clean under Work orders/Products. Phase 4 remains complete; next: 5.4 production progress and physical-unit labels. |

| 2026-10-09 | 5.4 | Permanent physical-unit assignments from approved WO outputs, live unit/discipline uniqueness and complete quantity caps; planned unlabelled soft-release, project/current-source locks and actual stale-snapshot concurrent assignment checks with one winner. Separate ordered cutting/fabrication/assembly/quality histories, earliest-discipline physical status, last reported location and independent late Operations completion preserving request time. Started/labelled claims retained; WO/MTO revisions guard on assignment, all fabrication changes guard on physical start and current instructions must be approved. Immutable 100 × 60 mm Endroid QR label snapshots, reasoned bounded reprints and first-generation timestamp without claiming printer confirmation. Scoped imports/search/dashboard deadlines and three CSV/XLSX/PDF lists; no stock/cash/budget posting. Migration 0038/seven permissions applied. Production source/order/capacity/release/late approval/rollback/import/scope/concurrency/CSRF/export/label checks pass; fabrication, work-order, MTO, output, project and stage regressions, full PHP syntax, smoke and labels pass (186 pages/2019 controls plus metadata). Install/demo idempotence verified. Guide §9.17, ten new and six refreshed inspected fictional screenshots, both label PDF pages reviewed; architecture docs updated. Clean Work orders/physical-unit navigation, no duplicate sidebar. Next: Phase 5.5 delivery notes, dispatch and site receiving. |

| 2026-10-09 | 5.5 | Finished-unit delivery snapshots from current approved WOs, exclusive permanent-unit holds, all-discipline readiness and signed independent dispatch. Partial report-specific signed site acceptance/disputes, pending unit holds, new signed dispute resolution and retained prior-state history; full dispatch/site approval rollback on stale later units. No raw-stock/budget/cash posting. Scoped lists/search/files/imports/CSV/XLSX/PDF, company-frame dispatch/site papers, A20 overdue receiving and dashboard dates; clean Work orders/Production navigation. Migration 0039/ten permissions applied. Delivery source/duplicate/freeze/evidence/self-review/reject/withdraw/import/scope/partial/dispute/rollback checks and actual stale-snapshot competing shipment holds pass; production, fabrication, work-order, MTO, output, project and stage regressions pass. Full PHP syntax, smoke and label audit (190 pages/2071 controls plus metadata), idempotent install/demo, visual review of both PDF pages, nine new and four refreshed fictional guide screenshots. Phase 4 remains complete; next: 5.6 installation and handover. |

| 2026-10-09 | 5.6 (verification pending) | Installation inspection and partial/final handover built; accepted source snapshots, exclusive holds, signed independent/late review, whole-project final coverage and output freeze, scoped imports/files/search/exports and parent navigation. Migration 0040 applied. Workflow and affected regressions, syntax/smoke/194-page label audit passed before the last dashboard extension. Nine new/two refreshed fictional images reviewed and guide/specs updated. Docker then became read-only and MySQL disconnected during the deadline recheck; latest deadline validation, install/seed idempotence, two parent screenshots and document PDF visual review remain pending. See Next above. Phase 4 is still complete. |

| 2026-10-09 | 5.6 complete | Docker recovered. Latest deadline assertions, site workflow/concurrency/export checks, install/demo idempotence, full syntax, smoke and labels (194 pages/2118 controls) pass. Both project parent screenshots and both certificate PDF pages visually reviewed. Phase 5 complete; Phase 4 stays complete. Next: 6.1 employee register/contracts. |

| 2026-10-09 | 6.1 | Employee register, stable optional login links, protected national identity/files and exact salary terms; signed fixed/indefinite contracts with own scan, frozen terms/evidence and concurrent inclusive-period protection. Scoped expiry A26/dashboard, search/audit, atomic imports, metadata CSV/XLSX/PDF and protected HR.01 summary. Migration 0041/14 permissions applied. HR workflow/source/scope/privacy/concurrency/import/CSRF/export checks, custody/asset/project regressions, syntax/smoke and labels (203 pages/2221 controls) pass; install/demo idempotent. Seven fictional screenshots and one-page PDF visually reviewed; guide §18 and architecture docs updated. One Employees main entry, child contracts/imports inside. Next: 6.2 resignation/clearance. |

| 2026-10-09 | 6.2 | Signed resignation and separate Finance clearance, five mandatory manual declarations, distinct submitter/HR approval, current global linked obligation guards and atomic employee/login/session finalization. No payroll/cash posting; typed cheque names and no-login sources require signed manual review. Immutable beneficiary user identities, blocked new pending/cleared liabilities and Users reactivation guard. Scoped A27/dashboard/search/files/audit, metadata exports and protected HR.02 PDF; Employees owns navigation with Finance-only fallback. Migration 0042/nine permissions applied. Workflow, actual stale-snapshot source/evidence races, approval rollback, privacy/scope/HTTP/CSRF/export checks and employee/custody/transfer/asset regressions pass; syntax/smoke/209-page label audit pass. Install/demo idempotent; five new and two refreshed fictional guide images plus one-page PDF inspected. Company database untouched. Next: 6.3 HR activity, role dashboards and scoped KPI reports. |

| 2026-10-09 | 6.3 | Metadata-only scoped HR activity, role-aware dashboards and 14 explicitly defined current workload indicators; source/report view and export scopes intersect, Finance requires balance access. CSV/XLSX/PDF, four permissions and clean Dashboard/Employees navigation with no sidebar additions. No tables, snapshot rows or business postings. Dashboard privacy/scope/HTTP/export tests, employee/finance report/stage regressions, full syntax/smoke and label audit (211 pages/2295 controls) pass; install/demo idempotent. Guide sections 3/18.2, five new and three refreshed images plus both one-page PDFs visually reviewed. Company database untouched. Phase 6 complete; Phases 4 and 5 remain complete. Next: Phase 7 optional integrations, starting with S3 storage. |

| 2026-10-10 | Company workflow review | Migration 0043: signed-contract gate at submittal review/final approval/send and MTO release; explicit scoped approved consultant revision links with current-state checks at MTO submission/final approval, draft audit and revision copies; full net posted factory-indent handover before each new cutting start, original-source returns deducted and release evidence retained; purchasing representative pickup assignments and signed immutable collection events inside POs, separate from GRNs/payments, scoped permission and cancellation guards. New workflow_prerequisites suite exercises actual partial approved issues/returns, absent/stale prerequisites, atomic approval/start rollback, pickup evidence/locking/scope and no duplicate stock posting. Updated MTO/technical/production/delivery/site fixtures; all affected technical, MTO, WO, indent, fabrication, production, delivery, site, PR, RFQ, PO, receiving, issue, contract, inventory, output, payment and receivable suites pass. Full PHP syntax, HTTP smoke and form-label audit (211 pages/2297 controls), idempotent migration/permission sync and demo seed pass. Two new fictional guide screenshots inspected; page-by-page workflow/review and staff guide updated. Existing approved history and company test DB untouched; unspecified disciplines, split-supplier policy and interim/final billing rules were not invented. |


| 2026-10-10 | Workflow role testing sheet | Preserved original chart step wording and branch order; added page/action/account instructions, 17 role test emails/passwords, preparation steps and independent technical/finance reviewers. Dedicated wf.* development accounts seeded idempotently with original role permissions and membership only in the fictional code-46 project; personal credentials preserved. All 17 real browser logins and corresponding workflow pages passed; required action permissions and scoped training-project access checked. Nine-page PDF includes the original chart as its final page; credentials and instruction pages visually reviewed. Reproducible PDF renderer and account/permission CLIs added. |


| 2026-10-10 | Sales estimator handoff fix | Fixed workflow-sheet mismatch: new leads.assign_estimator permission defaults Sales to own lead scope, enabling initial and subsequent estimator assignment without changing the sales owner. Eligible targets require active effective quotation view/create permissions; denied/inactive targets and unrelated leads reject. Scoped forms preserve the owner and filter estimator options. Permission synced in development; commercial regression passes with creation/edit handoff, owner protection, missing permission, wrong/inactive target and unrelated-lead assertions. Actual wf.sales/wf.estimation browser handoff verified; guide screenshot, role sheet/PDF, module README and permissions reference updated. |


| 2026-10-10 | Conditional client Total view | Hide Separate/Total navigation when the scoped client family has no accessible descendant; direct /clients/{id}/total links redirect to details. Preserve totals for nested visible descendants under restricted intermediates. Client HTTP/hierarchy/scope/import/export regression and changed-file syntax pass; guide/module docs updated with standalone-client screenshot. |
| 2026-11-02 | 7.1–7.2 (coded) | Finance meeting: they leave Odoo 12, so Phase 7 becomes the Odoo replacement and the old optional integrations move to Phase 8. Added Accounting module: migration 0044 (gl_accounts with Odoo user types and a seeded basic chart, journal_entries with unique source keys, journal_lines with partner/project/department, gl_exceptions), manual journals with second-person approval, reversal drafts and lock date, statements (trial balance, P&L, balance sheet, partner ledger, account statement, general ledger list) with CSV/XLSX/PDF, Odoo chart and opening-line imports, automatic postings from cash ledger rows, bills, vouchers, invoices, collections, advance expenses and valued stock movements via clearing accounts, posting maps in Settings → Accounting, exceptions list + alarm, 5-minute cron. tests/accounting.php and smoke entries written. Not yet run: install/migration, syntax, tests, smoke, labels, guide screenshots. |
| 2026-11-02 | 7.3–7.4 (coded) | 7.3: migration 0045 adds expense account + department cost centre to vouchers, bills and advance expense settlements and a responsible employee to vouchers; a project or department is required where no bill/order carries one (setting); automatic postings use the chosen account and department; voucher and bill papers can be made optional in Settings → Accounting (reversals still need fresh papers). 7.4: Guarantees module (migration 0046): letters of guarantee with bank, account, type, client/project/contract, amount, margin % and commission; second-person activation debits margin and commission through the account ledger; amendments/extensions/releases are reasoned approved change records that move only the margin difference; expiry reminders; ledger rules post margins to the LG margins account. tests/guarantees.php and smoke entries written; nothing run yet. |
| 2026-11-02 | 7.7 (coded) | Migration 0047: warehouses get an optional store category (material category tree, checked when a material first enters the store) and an optional project (project stores issue only to their project). Lookup form/import support project references. tests/store_categories.php (single rolled-back transaction) written; not run. |
| 2026-11-02 | 7.8 (coded) | Project page tab **Money and progress**: physical units produced / supplied (received on site) / installed / handed over with percentages (needs output view), and, for all-scope IPC + invoice readers, contract value, certified to date, billing in review, still to certify, retention held, advance recovered, invoiced, collected, outstanding and active guarantees. Read-only, no new tables. Not run yet. |
| 2026-12-22 | 3 (review) | Browser walk-through of Phase 3 with the wf.* accounts for the Phase 3 client guide (docs/ALU-ADAMS-Phase-3-Procurement-Stores.pdf). Migration 0055 grants Purchasing the declared budget view/export/consume permissions that Permission::sync never added to existing permissions; without them Purchasing saw no budget lines and could not submit a purchase request. Documented that storekeepers act only in warehouses they manage, that unknown opening-stock cost blocks project issues, and that only the Supply Chain Manager selects supplier offers. |

## Finance verification record — 9 November 2026

Local migrations through 0054 installed successfully. PHP syntax checks and `git diff --check` pass.
Sixteen suites pass: accounting, finance_dimensions, finance_workflows, finance_pages, payments,
finance_accounts, cheques, finance_reports, custody, receivables, contracts, resignations, form_labels,
guarantees, store_categories and dashboards. Smoke passes. Form labels: 227 authenticated pages,
2,539 controls plus metadata. New HTTP checks cover scoped records/exports, PDFs, CSRF and independent
balance visibility. Existing approval suites include parallel treasury/settlement/payment reservations;
new rolled-back fixtures cover exact earned value, once-only deductions, wallet reservations and reversals,
custody bank/cheque/income/transfer/loan/salary/vendor accounting and closed-period/reopen behavior.

Fictional idempotent demo examples and seven inspected guide screenshots accompany the workflows.
Tests run as `www-data` so HTTP sessions share ownership with PHP. Earlier root-owned session failures
were environmental; a custody template error discovered by the page regression was fixed and retested.
Doc 12 records operational limits; local checks are not a production deployment or client acceptance sign-off.
