# Production progress and physical-unit labels — Phase 5.4

Migration 0038 adds production_units, production_logs and retained label batches/items. Work orders owns the
entry/buttons, with a production-only permission-aware fallback. Physical unit details link to discipline
assignments. There is no duplicate sidebar page and no stock, financial or procurement posting.

## Identity and planning

Assign existing permanent project_item_units to an approved current WO output. Total assignment count cannot
exceed its complete quantity (repeat locations are already included). A physical unit can serve one live WO
per discipline. Different disciplines share its identity but keep separate progress. Project → source WO/output
→ unit locks and current locking reads serialize claims, including callers with stale repeatable-read snapshots.
A generated nullable active_unit key enforces live uniqueness. Batches contain at most 200 assignments.

Plan all required disciplines before any work starts on the physical unit. No assignment can be added after
any production log exists for that unit. Unstarted, unlabelled assignments may be released with a reason;
release soft-deletes the assignment, preserves its audit and allows a new live claim. Labels/logs prevent
release; a stage in any discipline prevents dropping another assignment. Any live assignment guards WO and MTO revisions; starting any unit guards fabrication changes and
revisions across the entire WO. Finish every current cutting/glass document before the first physical start.
Source output edits/files are already protected by business FKs and tracking/label flags.

## Progress

Start/complete four sequential stages: cutting, fabrication, assembly/glazing, final quality check.
Cutting becomes visible at start; subsequent states advance only on completion. One active/pending stage;
no skipping, backdating, repeated completion or destructive history edits. Notes/location are recorded at
start; completion and every mutation need a 15–1000 character reason. Server timestamps/actors are fixed.
WO, active project, current approved MTOs and all existing current WO fabrication documents (including
empty drafts) are checked at each start/completion and final late approval. No fabricated instructions are
inferred where no fabrication documents exist; the approved WO governs that workflow.

Completing after WO expected_delivery waits for independent production.approve_late Operations approval.
Requester cannot self-approve. Original request timestamp becomes completed_at after approval; the approver's
decision timestamp stays in the approval trail. Rejection/withdrawal returns the stage to active, retaining
request/decision history in audit. A later retry records a new request. Pending steps cannot advance.

The physical unit status is the earliest state across all its live discipline assignments. Missing/unplanned
disciplines are NOT inferred: staff must plan them first. Current location is the last reported production
location, not a cross-discipline location inventory. There is no rework/reversal workflow or machine scheduling.
Four generic stages are deliberate; external coating/galvanizing remains in Processing. Future shipping must
require every live assignment ready and preserve these identities. Production deadlines feed the dashboard;
project-stage reminders and the core late-approval notifications remain the reminder mechanisms.

## Labels and permissions

POST creates an immutable batch and snapshot items. 100 × 60 mm PDF pages print one permanent unit ID and
Endroid-generated QR per label; QR encodes the unit code, never a public data URL. 1–10 copies/unit, maximum
200 labels/batch. Reprints require a reason and a new batch; redownloading an existing PDF is an audited export,
not another batch. Legacy label_printed_at now means first label generation, explicitly not confirmed physical
printing. Generating labels changes no production state. Labels snapshot WO revision/project/output/dimensions
and cannot be deleted. Printer integration, custom template editor, barcode scan workflow and rework are deferred.

Seven grants production.view/assign/record/labels/export/import/approve_late. Assigned uses WO project
membership; own/department conservatively uses the WO creator. Independent WO and output view scopes always
intersect production scope. Label batches additionally restrict batch creator for own/department, and every
item's source/action visibility. Action/export scopes intersect view; import requires import and assign.
Default operators are Production Manager/Supervisor, Operations and Admin. Independent late approval is
Operations/Admin. No financial field is exposed. Import metadata performs no Auth/Permission reads.

## Verification

Run sequentially tests/production.php, fabrication.php, work_orders.php, mto.php, outputs.php, projects.php,
stages.php. Production tests cover whole capacity, same-discipline uniqueness, cross-discipline aggregation,
soft-release/reassignment, atomic later-row/import failures, order/freeze/replay guards, source revision locks,
late self-review/stale-source rollback/rejection/timestamp preservation, scope denies, actual concurrent
stale-snapshot assignment claims (one winner), CSRF, labels, navigation, CSV/XLSX/PDF and label PDF rendering.
Then syntax, smoke, form_labels and idempotent install/demo. Fixtures roll back; committed race records clean up.

Manual: Work orders → Production progress → Assign physical units → choose WO/output → Load physical units →
select IDs and reason → Assign selected units. Plan every discipline before starting. Open assignment → Start
stage → Complete stage → repeat in order → final quality → Ready. Try duplicate/out-of-order actions and a
late completion with an independent approver. Generate labels → choose assigned IDs/copies/reason → Label PDF;
check permanent IDs/QR, page dimensions and unchanged physical status. Open unit to see all assignments.
Guide §9.17/screenshots 184–193 use isolated fictional WO, approved cutting instructions and three units.

Phase 5.5 Delivery now links finished permanent units from Work orders/Production, retaining unit identity and
independent source scopes. Signed dispatch sets shipped, signed accepted site reports set received_on_site;
disputes stay shipped. All live disciplines must be ready before dispatch. See ../Delivery/README.md and guide §9.18.

## Posted factory handover before physical start
Every new cutting start requires at least one active approved factory indent on its WO and full net posted issue coverage for every positive line of every active factory indent. Pending issues/reservations are insufficient; posted original-source returns reduce coverage. Project/current-WO locking serializes handover and returns with start. The first cutting log retains material_indent_id as release evidence (migration 0043). This checks the declared engineering batch's material handover, not a new BOM-to-physical-unit allocation engine. Later stages preserve already-started history and do not recalculate consumed material. Prepare later batches on separate WOs. Existing history is not backfilled.
