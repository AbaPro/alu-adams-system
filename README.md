# ALU ADAMS — Operations System

Internal web system for **ALU ADAMS (Aluminium & Glass Façade)**: projects, budgets, technical office (MTO / work
orders), supply chain, warehouse, production, delivery, finance, HR, with detailed permissions, approvals,
alarms and full export.

**Status:** Phase 0 (foundation) and Phase 1.1–1.6 (lookups, vendors, contacts, clients, materials, products and assets) complete. Phase 2.1 (projects, zones and team assignments) is complete. Company test imports (1.7a–b) are complete; production starts from zero and fresh master data/counts (1.7c–d) wait for go-live; Phase 2 is complete, including commercial workflows, budgets, stage plans, output dimensions, BOM estimates and permanent physical-unit identities. Phase 3.1 is complete: site visits, measured openings, technical submittals, consultant responses, revisions and late approvals. Phase 3.2 is complete: MTO lines, output/BOM snapshots, approvals, revisions and PDF exports. Phase 3.3 is complete: warehouse stock ledger, approved opening counts and MTO reservations. Phase 3.4 is complete: purchase requests from approved MTOs, warehouse checks, budget commitments and approval. Phase 3.5 is complete: RFQs, supplier offers/revisions, comparison, selection, late approval and overdue reminders. Phase 3.6 is complete: purchase orders from selected supplier offers, amount-tier approval, retained budget commitments, protected PDFs and delivery reminders. Phase 3.7 is complete: partial goods receipts, approved stock corrections, scoped reconciliation and minimum-stock reminders. Phase 3.8 is complete: signed approved project/department/sample issues, original-source store/supplier returns, stock/reservation/budget reconciliation, quantity imports and unpriced vouchers. Phase 3.9 is complete: approved external processing dispatches, partial same/converted-SKU returns, scrap, capitalized processing charges and overdue custody reminders. Phase 4.1 is complete: safes, banks, approved opening balances/adjustments, immutable per-currency ledgers and critical minimum-balance reminders. Phase 4.2 is complete: cheque books, issued/received cheques, protected serials, second-person clearance/bounce workflows and due reminders. Phase 4.3 is complete: saved beneficiaries, protected bank instructions, approved external/internal transfers, exact fees and transfer-order PDFs. Phase 4.4 is complete: vendor bills, partial payments, cash and bank-linked vouchers, retained PO budget allocations, approved reversals and bill due reminders. Phase 4.5 is complete: employee cash advances, expense settlements, cash returns, approved reversals and overdue reminders. Phase 4.6 is complete: progress billing schedules, cumulative work and client certification, client invoices, partial cash/bank/cheque collections, approved refunds and due reminders. Phase 4.7 is complete: current finance reports and aging, exact exports, complete ledger reconciliation and audited balance-cache restoration. Next: Phase 5 production and site, beginning with work orders from the company Drive packs. See [docs/PROGRESS.md](docs/PROGRESS.md) for what is built and what's next.

## Docs
| | |
|---|---|
| [01 Master plan](docs/01-MASTER-PLAN.md) | Business, modules, workflow mapping, roadmap |
| [02 Tech stack & architecture](docs/02-TECH-STACK.md) | Stack, folders, Docker, cPanel deploy, storage, cron |
| [03 Design system](docs/03-DESIGN-SYSTEM.md) · [styleguide.html](docs/design/styleguide.html) | Colours from the logo, type, components |
| [04 Data model](docs/04-DATA-MODEL.md) | Tables + numbering formats |
| [05 Permissions](docs/05-PERMISSIONS.md) | Keys, scopes, roles, approvals, IP whitelist |
| [06 Alerts & deadlines](docs/06-ALERTS-DEADLINES.md) | Alarm catalogue + engine |
| [07 Settings](docs/07-SETTINGS.md) | Everything admins can change |
| [08 Data requests](docs/08-DATA-REQUESTS.md) | What to collect from the client (send to them) |
| [PROGRESS](docs/PROGRESS.md) | Build status per phase/step, how to resume |
| [User guide](docs/USER-GUIDE.md) | How to use the system, with screenshots (for staff) |
| [09 Decisions & open questions](docs/09-OPEN-QUESTIONS.md) | Client answers, assumptions, translated notes |

## Run locally
```bash
cp .env.example .env          # already done once
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php bin/install.php   # migrations + permissions; prints the first admin password
tests/smoke.sh admin '<password>'              # quick health check of every page
docker compose exec -T --user www-data app php bin/seed-demo.php   # optional: fictional demo data for training
```
- App: http://localhost:8090
- phpMyAdmin: http://localhost:8091
- Mailpit (outgoing mail): http://localhost:8025
- MariaDB from host: `127.0.0.1:3307`

## Deploy (cPanel)
`bin/build-release.sh` builds a zip with production `vendor/`. Upload it outside `public_html`, point the
document root at `public/`, create `.env` (from `.env.example`, with a random `APP_KEY`), run
`php bin/install.php`, and add one cron line for `bin/cron.php`. Details: [docs/02-TECH-STACK.md §7](docs/02-TECH-STACK.md).

## Layout
```
public/      web root (front controller + assets)    app/Core     shared engine (DB, auth, permissions…)
app/Modules  one folder per feature + module.php     database/    numbered SQL migrations + seeds
storage/     uploads/logs/exports (not public)       bin/         migrate, cron, sync-permissions
```
