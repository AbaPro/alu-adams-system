# Delivery — Phase 5.5

Work orders → Delivery notes (also Production progress). Only a permission-aware fallback appears in the
sidebar. Receipt creation/details live inside the owning delivery; imports open from its register.

Finished physical units only. Raw materials use StoreIssues; shipping posts no stock, budget, cash or costs.
One current approved WO per note, active project, required destination, vehicle, driver, expected arrival.
Header is a fixed snapshot: replace a mistaken draft rather than silently changing the signed destination.
Add up to 200 permanent identities assigned to that WO; all live disciplines must be ready on current approved
WOs and the global unit must be ready. Production plans required disciplines before the first physical start;
shipping cannot infer an omitted discipline. Never create, renumber or split physical identities here.

`delivery_notes` keeps header, creator, approval and actual server dispatch timestamp. `delivery_note_items`
copies output identity/specification and one unit per row. Nullable generated `active_unit` uniquely holds a
physical unit across drafts/pending/dispatched/received notes. Draft removal/deletion soft-releases a claim;
dispatched identities remain claimed permanently. Project → note → unit/assignment locks plus current reads
serialize overlapping claims, even after a prior transaction snapshot. No aggregate quantities circumvent
physical WO capacity. Header/unit snapshots stay fixed after first submission, including rejection/withdrawal.
Delete a rejected draft and prepare a replacement to change units; soft history remains in the database.

Signed attachment category `scan` is required for dispatch submission and finalization. Shared independent
`delivery_dispatch` approval changes all selected units to `shipped` atomically; original requester is the
dispatch operator, approver and server dispatch time remain in the review/audit trail. Failure on any unit rolls
back all earlier unit changes and the actual approval decision. Pending/posted files are locked; only draft
files are manageable. Paper PDFs are available before signing and clearly mark unposted documents.

`delivery_receipts` is an immutable receiving report header with server report time, named receiver, accepted
or disputed outcome, approval and posting time; `delivery_receipt_items` fixes selected delivery rows and their
prior site state. One outcome per report; mixed loads use separate partial reports. Draft reports do not hold
units, pending reports do. Current project/note/line locks prevent duplicate pending claims. Submission and
final approval repeat previous-state, shipped-state, pending-claim and signed scan checks. Every report owns
new evidence; a previous dispatch/receipt scan cannot satisfy another report's evidence check. Rejection or
withdrawal returns the same fixed report to draft. To correct details/units or a stale baseline, delete that
draft and create a fresh report. Receiving may acknowledge an already-dispatched load while a project is held.

Independent `delivery_receiving` approval changes accepted units to `received_on_site` at the fixed destination.
A dispute records line status `disputed` and leaves the physical unit `shipped`; installation must require
`received_on_site`, never just a WO's ready status or dispatch timestamp. Resolve a dispute by a NEW accepted
report with new signed inspection/acceptance evidence. Original dispute remains posted. Note status derives
from all live items: any dispute → disputed, outstanding → dispatched, otherwise received. No replay/duplicate
acceptance, acceptance reversal, physical return, loss write-off or replacement shipping in this phase.

`delivery.view/create/edit/delete/submit/receive/approve_dispatch/approve_receipt/export/import` are independent.
View and each action intersect own-note scope, source WO view and EVERY physical output view; receipts also
intersect their own creator/project scope. Empty draft lists still require the global source view grants.
Assigned scopes use live project ownership/managers/membership; own/department scopes use record creator.
Files, PDFs, list exports, search, approvals and dashboard follow the same visibility. Default writers are
Admin/Operations/Production, site reporters Admin/Operations/PM/Site, approvers Admin/Operations/PM; requester
cannot approve even if they have the grant. PM/Site/Technical/Production Supervisor use assigned defaults.

A20 `delivery_unreceived` flags dispatched/disputed notes after `delivery.receiving_hours` (24 default), with
live authorized recipients intersecting note/WO/output scopes, recipient-set dedupe and automatic resolution.
Scoped dashboard deadlines use expected arrival through fourteen days; pending reviews use core SLA reminders.
Numbering and PDF form/version settings are in module.php. CSV/XLSX/PDF lists expose notes, unit snapshots and
site reports; atomic imports add existing ready permanent codes to drafts only, requiring import AND edit.

Verify: `php tests/delivery.php` as www-data in Docker; then production, fabrication, work_orders, mto, outputs,
projects and stages sequentially. Covers unfinished units, overlap/capacity, later-unit/import rollback, signed
proof/freeze, self-review, reject/withdraw, stale dispatch finalization/approval rollback, partial receiving,
pending duplicate/stale reports, dispute/fresh resolution, separate source/export scopes, A20, actual competing
stale-snapshot holds, CSRF, navigation, visible labels, CSV/XLSX/PDF and both paper PDFs. Full syntax, smoke,
form_labels, idempotent install/demo and visual paper/screenshots supplement it. Guide §9.18 and screenshots
194–202 use fictional SP production/dispatch units; earlier production examples stay intact.

Phase 5.6: Installation and handover opens from the delivery register. Installation requires a posted accepted
site report and received_on_site identity; dispatch alone is insufficient. Source receipt visibility is checked
independently of note visibility. See SiteWorks/README.md and guide §9.19.
