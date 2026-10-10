# Technical office — Phase 3.1

Site visits and Submittals are direct, permission-aware entries under the Technical office sidebar group.
Project details retain filtered links. Measurements and imports stay within their owning register. The old
Technical office hub URL redirects to the first permitted visits/submittals/MTO/work-order register, or denies
access when none is permitted. All business fields have persistent visible labels.

## Visits and measurements

Visits belong to an active project, optionally a same-project zone, and an active project manager/team visitor.
Future visit dates are rejected. Measurements record a unique opening reference within the visit, positive
millimetre dimensions (0.001–1,000,000, three decimals), whole-piece quantity (1–10,000), notes and an optional
accessible project output. Expected dimensions are saved from the locked output at measurement recording;
client-supplied snapshots are rejected. Differences are flagged, never applied to output specifications.
Changing measurements clears visit confirmation. Confirmation requires at least one recorded measurement.

Site measurements are observational references: they allow reviewed output edits and protect output deletion,
including historical measurements. Existing measurement snapshots remain unchanged by an output correction.
Editing a measurement refreshes its expected dimensions if the linked output is accessible; audits retain the
earlier values. Later committed business references/tracking continue to lock output edits/documents.

## Submittal workflow

Types are shop drawing, sample, material approval and calculation. A series fixes project/type/number. Numbers
use `numbering.submittal` (default `SUB-{project}-{yyyy}-{seq:4}`); first revision is 0. Drafts store title,
consultant/reviewer, response due date and notes. Workflow fields are server controlled.

`draft → pending_review → ready → submitted → approved / approved_as_noted / rejected / resubmit`.
Review requires active package evidence by configured category and a non-expired due date. The fixed chain
uses technical check then Operations approval. Neither step permits the requester to approve; one authorized
nonrequester can hold both steps. Review rejection/withdrawal returns the package to draft. Approval history
remains. Ready packages can return to draft for correction and must be reviewed again.

Submission records manual delivery with a meaningful reference/reason and server timestamp; it does not
transmit files or email. Package attachments freeze from review onward. Response evidence is a separate
attachment entity, writable only while the current revision is submitted. Decisions require evidence and a
paper date between submission day and today. Non-approved decisions require meaningful consultant comments.

The due date includes the whole local day. Recording after it requires both scoped `respond_late` permission
and justification: `submitted → pending_late_response → final decision`. The separate
`late_submittal_response` approval type uses `approvals.late_action.approve` and blocks self-approval. It
preserves the original recording request time/user separately from the paper date. Rejection/withdrawal
returns to submitted; approval finalizes the retained decision/time. Pending and final response evidence locks.

Only the current answered revision can create a successor. The previous version remains immutable with its
decision/evidence. New drafts need fresh files and internal review; attachments are not copied. The series
lock and highest-ever revision read prevent branching and number reuse, including deleted drafts. Deleting
an unused revision restores the previous answered revision as current. Original deleted series numbers also
remain reserved. Project→series→revision locks serialize workflow and document mutations.

## Scope and integration

The manifest registers 18 permissions: visits view/create/edit/delete/export/import; submittals
view/create/edit/delete/submit/respond/respond_late/revise/export/import/check/approve. Assigned scope uses
live project creator/managers/active members; own/department uses record creator. Creation/import additionally
requires project view and independent create scope. Assignment grants no permission. Check/approve are global
workflow authority and do not grant object visibility. Explicit permission denies remain effective.

View/export defaults to admin, CEO, Operations, Technical Office, PM, Site, Estimation and Production Manager.
Writes default to admin, Operations, Technical Office, PM and Site; deletion defaults to admin, Operations and
PM. Technical Office/PM/Site/Estimation use assigned scope; other starting scopes are all. Check defaults to
admin/Technical Office/Operations; approve defaults to admin/Operations. Exports intersect view and export
scope. Search, histories, files, project panels and dashboard deadlines use live object scopes.

A15 warns for current submitted/pending-late-response packages past their due date on active projects.
Authorized creator, PM, Operations manager and assigned technical-office team receive deduplicated reminders;
final response resolves them. Dashboard exposes upcoming (14 days) and overdue responses. Imports atomically
create new visits or draft series only, resolve project/zone/visitor codes, and reject workflow injection.
Measurements are entered inside visits. CSV/XLSX/PDF lists include visits, measurements and revisions.

Migration 0017 adds four tables. All business writes are audited and deletions are soft; future business FKs
protect referenced records. Storage handles protected package, response and visit files with owner locks.

## Verification

```bash
docker compose exec -T --user www-data app php tests/technical.php
docker compose exec -T --user www-data app php tests/outputs.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Disposable integration fixtures cover measurements/snapshots, scopes, immutable workflow/revisions, two-step
approval, late responses, evidence locks, alarms/deadlines, atomic imports, exports and navigation. Tests never
globally scan alarms or send SMTP. `bin/seed-demo.php` supplies idempotent fictional training examples and
refuses production. Real company technical sheets and document templates remain unavailable. MTO is next.

## Signed-contract release prerequisite
Internal submittal review, final internal approval and consultant submission now require a live signed contract under the project lock. Draft preparation and site observations remain available earlier. No contract price/read grant is needed for this internal eligibility check. MTOs explicitly retain approved consultant revision links; see Mto/README.md.
