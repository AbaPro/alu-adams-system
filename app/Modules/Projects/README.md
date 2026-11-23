# Projects — Phase 2.1

Projects has one sidebar entry. Zones, team, documents, create/edit and imports are accessed through its
list/detail pages. Stage plans, deadlines, completion and late approvals are implemented in Phase 2.5;
see `../Stages/README.md`. Once plans exist, current stage derives from their progress and unfinished plans
block project closure. Contracts and budgets have their own workflows. Phase 2.6 output lists now provide dimensions, whole-piece
quantities, material estimates and permanent unit identities; see `../Outputs/README.md`.

## Project register

Required project code/name, client and active project manager; optional descendant sub-client, operation
manager, site address, HTTP/HTTPS map link, start/planned end dates and notes. Dates must be chronological.
Code is unique among active projects; deletion allows reuse. Both selected client and the ancestor chain
must be accessible when assigning a new sub-client. Existing restricted client links may be preserved on
edit; their names are hidden in details, lists, search and exports. Client reparenting is rejected if it would
invalidate a live project client/sub-client relationship. Client/project writes share the hierarchy lock.

## Zones and team

Zone codes are unique within each project. Parent zones must belong to the same project; self/ancestor
cycles reject. Remove children first, or reassign them; business references also guard deletion. Team records
link active users to a responsibility label. This label does not change the user's role/permissions. Only one
active membership per user/project; editing/removing members and changing managers refresh assigned access.

Project deletion audits/soft deletes zones and members, removes search and clears derived access. Future
business records referencing the project prevent deletion. Documents use the protected attachment pipeline.

## Permissions and scopes

`projects.view/create/edit/delete/export/import` are independent. Create defaults to system admin,
commercial director and data entry; new client choices additionally require client view scope. Edit defaults
to system admin, operations, data entry and assigned project managers. Delete defaults to system admin and
operations. Project managers, technical office, site engineers and production supervisors default to assigned
view/export. Administrators may change these defaults in Roles.

Assigned scope includes creator, project manager, operation manager and active team members. Own uses creator;
department falls back to creator until department ownership exists. These rules cover details, mutations,
children, documents, search, lists and exports; export scopes intersect view scopes. Assignment never grants
permission. The derived `user_project_access` table mirrors managers and active members for future project
modules; the project repository checks live assignments directly. Removing a manager preserves access if
that user still has a separate active team membership. Existing user grants/denies still apply.

## Imports and exports

Project templates resolve accessible client codes/unambiguous names and active manager username/email/
unambiguous name. ISO dates and Excel date serials work; blank status/stage defaults to active/estimation.
Contracts and values are not part of this register import. Import clients/users first, then projects.

Separate zone/team templates require existing editable projects. Parent zone codes must already exist in
the same project: import root zones first, then child zones in a subsequent file. Team templates resolve
active user identities. Preview and commit both validate; each file commits atomically. Duplicate codes,
users or invalid references leave no partial records. Child imports need both import and edit access.

All three lists export CSV/XLSX/PDF. Child exports are on project details. Audit histories appear on the
project and child edit forms. Every business form field has a visible label.

## Checks

`docker compose exec -T --user www-data app php tests/projects.php`

1. Create a project for a client/sub-client, choose managers and dates; verify duplicate/date/map validation.
2. Add nested zones; reject cycles, foreign parents and deletion of a parent still in use.
3. Add/edit/remove members and managers; verify access appears/disappears in detail, lists, search and files.
4. Test view-only, denied, own and assigned accounts, including export scope narrower than view scope.
5. Verify client names stay restricted and existing links remain editable; reject new inaccessible clients.
6. Import projects, root/child zones and team; invalid rows must leave no partial writes. Export all formats.
7. Upload documents; only permitted viewers can download and editors can manage them.
8. Delete a project with a reason; verify children, access and search disappear, and its code can be reused.

Tests use temporary records and clean them up. Global form-label audit and smoke tests include Projects.

Phase 5.6: Installation and handover opens from the project register and scoped detail panel. Final handover
covers every active project physical unit including previous partial handovers. Pending/posted final freezes
output saves; physical handover never automatically closes finances or stage plans. See SiteWorks/README.md.

Phase 7.8: the **Money and progress** tab (`ProjectSummaryRepository`, read-only) counts physical units by
production/supply/installation/handover status and, only for users with all-scope progress billing and invoice
access, summarises contract value, certified cumulative work, billing in review, remaining, retention, advance
recovery, invoiced, collected, outstanding and active letters of guarantee.


## Priced finance summary — 9 November 2026

Contract summary requires company-wide IPC, invoice and receivable-value grants. Certified work and remaining
work compare VAT-exclusive values. Certified BOQ snapshots additionally show earned supply/installation value
and completion within each milestone share; physical-unit progress stays separate. Covered in
`tests/finance_workflows.php` and dashboard regression; staff guide §§13.16 and13.14.
