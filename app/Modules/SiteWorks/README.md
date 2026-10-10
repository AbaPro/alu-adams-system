# Installation and handover — Phase 5.6

Open from Projects (register or project detail), Delivery notes or a permanent unit's history. The manifest
provides one sidebar fallback only when neither parent register is accessible. Imports belong to this register.

## Records and physical evidence

Migration 0040 stores `site_work_records` (installation/handover) and one permanent identity per
`site_work_items` row. Installation fixes team, due date, accepted delivery item/report, dimensions, code,
location and prior physical status. Each installation unit deadline is the earlier of header due date and its
source WO's expected installation date, where provided. Handover fixes client representative and links the
posted installation item as well as accepted delivery evidence. No aggregate quantity, new identity or raw-stock
posting. Add 1–200 distinct units per batch; there is no 200-unit total certificate limit.

Current project → record → unit locks serialize overlapping active claims, including transactions with a
previous read snapshot. Draft/in-progress/pending records of the same kind hold their units exclusively.
Installation requires received_on_site plus a posted accepted site report. Handover requires installed plus a
posted installation inspection; final coverage also admits already handed-over pieces. Recheck exact delivery,
acceptance, installation and prior physical state at start, submission and approval. Any later-row failure rolls
back all changes and the shared approval decision. Current project must remain active.

Installation moves draft → in_progress → pending → posted. Start records server time but does not change unit
physical state. Handover moves draft → pending → posted. Each record requires its OWN attachment category scan
at submission and approval; optional photos use shared protected attachments. Inspection name is a declared
paper field; actual independent approver identity comes from shared approval steps. Requester cannot approve.
Normal inspection uses site_work.approve. Server request date after earliest header/item deadline adds a second
Operations step using site_work.approve_late. Original request time becomes completed_at; posted_at remains the
actual approval time. There is no backdating of reported completion.

Approval alone sets installed/handed_over and preserves permanent identities/site locations. Final handover
includes prior partial handovers without double-posting their physical status. No warehouse, valuation, budget,
cash, invoice or automatic project/stage closure effects.

## Fixed scope and final coverage

Project/kind/coverage are fixed at creation. Unstarted, unreviewed draft headers can change only after all units
are removed; overdue header deadlines cannot move later. Start or first submission fixes unit/header snapshots.
Reject/withdraw installation returns in_progress; reject/withdraw handover returns draft with fixed selections.
Files can be corrected in draft/in_progress; pending/posted evidence is immutable. Only unstarted drafts can
be soft-deleted with reason, releasing their claims; posted and started records remain retained.

One live final certificate per project. A final draft may be incomplete, but submission AND final approval
compare its selected IDs with ALL active physical units of ALL active project outputs, without filtering away
restricted units. Every piece must have approved installation or already be handed over. Pending/posted final
certificates guard OutputRepository::save against project output expansion/changes; existing tracked-output
delete guards prevent shrinkage. Project lock is shared by both workflows. Physical final coverage does not
close project finances.

## Permissions, lists and reminders

Nine grants: site_work.view/create/edit/delete/record/approve/approve_late/export/import. Record grants
intersect view, active source scopes, projects.view, delivery.view, technical.work_orders.view and output view.
Every accepted receipt must be visible independently of its delivery note. Handover additionally requires the
ENTIRE source installation record to be visible, including all its delivery evidence. SQL scope protects lists,
search, files, approval links and exports; export/action scopes remain independent. New-record project choices
apply project ownership/assignment, then saved records use record creator ownership. PM/Site/Technical default
to assigned; Admin/Operations/PM/Site prepare/record, Admin/Operations/PM inspect, Admin/Operations review late.

Two lists export CSV/XLSX/PDF; document PDF uses the shared house frame, signed fields, actual authorization
and NOT POSTED for draft/pending. Numbering: INS-{yyyy}-{seq:4}, HO-{yyyy}-{seq:4}. Initial paper version SITE.01;
no company installation/certificate sample has been validated. See docs 07/10–11.

Scoped dashboard deadlines use the earliest header/item due date for unfinished records. Accepted site units
with a WO installation deadline and no active installation claim appear as Installation not planned; adding a
claim suppresses that unit reminder in favor of the plan date. No duplicate alarm provider: existing A11 stage
alarms and approval SLA escalation continue separately. See doc 06 for A19 dashboard coverage.

Import resolves existing record number and permanent unit code, checks import AND edit/source scope and reason,
then adds to unstarted/unreviewed drafts only. Duplicate record/unit pairs are preview errors; a later source
failure rolls back the entire confirmed import. No start/approval/status posting through imports.

## Validation and limits

Run fixture suites sequentially: tests/site_work.php, delivery.php, production.php, fabrication.php,
work_orders.php, mto.php, outputs.php, projects.php, stages.php; then form_labels.php and tests/smoke.sh.
Site tests cover evidence/readiness, overlapping holds, actual stale-snapshot concurrency, atomic add/import/
approval rollback, late independent scopes, partial/final coverage including hidden/new units, output freeze,
receipt and whole-installation visibility, CSRF and exports. Demo seed is fictional and idempotent; it adds a
separate SITE-DEMO output and approved delivery, inspected installation, partial handover, active/draft plans
and intentionally incomplete final draft. Company test DB is untouched.

Explicit limits: no structured snag/punch-list, physical rework, inspection reversal, abandoned-start release,
zone-level final certificate or automatic financial closure. Findings remain notes/evidence and rejection
history. No company-form fidelity claim before actual samples arrive. Current completion status and pending
checks are in docs/PROGRESS.md; do not infer completion from this implementation description.

Manual review (fictional demo only): open Projects → Installation and handover, inspect the draft and active
installation, verify every control label and accepted source link, open approved installation/partial handover
and their permanent-unit history, then inspect the incomplete final draft. It must remain unposted. Export both
approved document PDFs; check all pages, source identities, signatures, authorization and no clipping. Preview
a two-row unit import with a bad second source and confirm that no earlier row is saved. Use separate scoped
requester/reviewer accounts to verify self-approval denial and late Operations step.
