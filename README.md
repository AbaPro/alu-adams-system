# ALU ADAMS — Operations System

Internal web system for **ALU ADAMS (Aluminium & Glass Façade)**: projects, budgets, technical office (MTO / work
orders), supply chain, warehouse, production, delivery, finance, HR, with detailed permissions, approvals,
alarms and full export.

**Status:** Phases 0–6 are complete. The 10 October 2026 workflow review adds signed-contract technical release controls, approved consultant revision links on MTOs, posted factory handover before cutting, and purchasing representative pickup records. Fresh company master data and opening counts still wait for go-live. Optional integrations begin with S3 storage. See [build progress](docs/PROGRESS.md) and the [system workflow](docs/WORKFLOW-SYSTEM-REVIEW.md).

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
| [12 Finance workflow completion](docs/12-FINANCE-WORKFLOWS.md) | Finance logic and polish scope; reference files are not imported |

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
