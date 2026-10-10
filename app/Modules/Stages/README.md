# Project stages — Phase 2.5

Stage plans live on Projects list/detail pages. Users who can view stages but cannot open Projects receive
one Stage plans sidebar fallback. Imports, deadline filters, details and the dashboard calendar add no
secondary sidebar pages. Every editable field has a visible label.

Each project has at most one active plan per registered stage. Plans specify an active project team owner,
planned start, due date and notes. Stages may run in parallel; the project register derives its current
stage from the earliest unfinished plan. Completing every plan does not automatically close the project.
Manual stage changes and project closure with unfinished plans are blocked once plans exist.

Start and completion timestamps come from the server. The due date includes that entire local day.
On-time completion is immediate. Late completion requires a separate scoped permission and a meaningful
reason, then waits for a different Operations approver. Approval preserves the original requested completion
time and marks it late. Rejection or withdrawal restores in-progress status; approval/audit history remains.
Started plans lock dates and identity. Overdue deadlines cannot be moved or deleted to bypass approval.
Only active projects allow planning/start/completion; project and stage locks serialize state changes.

Assigned access follows current project creator/managers/active members and never grants permissions.
Own/department stage scope uses creator or owner. Manager/team changes revoke assigned access immediately.
Lists, search, imports, CSV/XLSX/PDF exports and dashboard deadlines apply the same scopes. Stage owners
must be active project managers, operation managers or team members. Imports create plans only, resolve
project codes and owner usernames/emails/names, support Excel dates and commit atomically.

A11 reminders use `projects.stages.reminder_days` (default 7, 3, 1, 0). Upcoming reminders are warnings;
overdue incomplete stages remain critical even with an empty advance schedule. Active owner/PM recipients
must retain stage view permission and scope. Alarm keys deduplicate and completed stages resolve on sync.
The project detail strip compares planned and actual intervals. Dashboard My deadlines includes overdue
items and the next 14 days, with a calendar inside the existing dashboard. Providers cover stages,
estimation, quotation validity, signed contract ends, asset maintenance/warranties and approvals awaiting
the current user. Explicit approval permission denies remove inbox/deadline visibility.

Verify in local Docker:

```bash
docker compose exec -T --user www-data app php tests/stages.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

The integration checks use disposable fixtures for scopes, labels, workflows, imports, exports, sidebar
fallbacks, private reminder deduplication, dashboard visibility, explicit denies and reassignment. They do
not run the global alarm scan or deliver email.
