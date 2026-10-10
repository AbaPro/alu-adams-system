# Work orders — Phase 5.1

Open from Projects (register and project details) or Technical office. The latter is available to work-order-only
readers, so no duplicate Work orders sidebar entry is needed. Each business field has a visible linked label.

Headers use AL/GL/FL/GI/ST/SP/BR disciplines, editable numbering `{project}-{zone}-{discipline}-{seq:2}`,
processing route set, order type, location repeat count, dates and factory/site/other delivery instructions.
Project/zone identity checks and source-view permissions apply to choices. Draft saves snapshot MTO references;
submission and final approval require live current approved MTOs. At least one MTO and output line are required.
One MTO may cover the whole project; zone-specific allocations must match a selected work-order zone.

Output lines snapshot item code, product type, description and scalar dimensions. Whole quantity per location ×
repeat count is capped by the source project output's total pieces **within each discipline**. Current drafts,
pending and approved orders all claim capacity. Distinct disciplines may act on the same output. The project
lock serializes claims, revisions and source edits; output and capacity locking reads remain current even when
another connection began with an older snapshot. No stock, budget, cash or physical-unit status is posted.
FK references trigger the existing output-spec/document lock, conservatively including removed historical lines.
Areas use BCMath and DECIMAL(14,3), rounded per line then summed.

Submission freezes the cover, lines and files. Generic review then Operations approval prevents requester
self-approval and checks independent work-order view/action scopes. Rejection/withdrawal returns to draft.
The creator is the preparer; actual reviewer/approver names and decisions come from the shared approval trail.
The same independent authorized reviewer can perform both review steps, matching the existing MTO policy.

Only the current approved version can create a successor. Project locking ensures one successor. The previous
approved version remains immutable and the copied draft takes over the discipline allocation. Replacement
revisions cannot be deleted (remove lines to release unused quantity); a first draft may be soft-deleted.
Future production/dispatch links **must block revision after physical work starts**, before those modules ship.

Cover and output PDFs use the house frame. Output quantities are per location and explicitly state the repeat
multiplier; cover totals are physical pieces. Contents derives actual output, indent and cutting/glass children. Dates and revisions
are explicit; draft/pending PDFs say NOT APPROVED. Project/manager names follow accessible current project data.
CSV/XLSX/PDF register and output exports, scoped search, papers/history and atomic output imports are supported.
Imports add lines to the current editable revision; they require both import and edit rights. Invalid capacity or
later rows roll back the whole import. Source output code + zone record ID identifies the existing output.

Scalar output dimensions are the current supported source model. Explicit panel tags and pane sizes are supported
by fabrication documents; composite geometry solving and physical-unit assignment/progress remain later work.
No empty or invented future child documents are exposed.

## Validation

Run sequentially (approval fixtures share core resources):

```
docker compose exec -T --user www-data app php tests/work_orders.php
docker compose exec -T --user www-data app php tests/outputs.php
docker compose exec -T --user www-data app php tests/mto.php
docker compose exec -T --user www-data app php tests/projects.php
docker compose exec -T --user www-data app php tests/technical.php
```

Then syntax, `tests/smoke.sh`, `tests/form_labels.php`, install/seed idempotence. The work-order suite covers
per-location totals, duplicate/cross-discipline limits, concurrent stale-snapshot claims (one winner), review,
rejection/withdrawal/revision history, stale MTO finalization, scoped visibility, labels, CSRF and PDF/list exports.
The business-fixture portion runs inside a rollback transaction; a savepoint isolates its expected finalization
failure. The concurrent portion uses separate committed isolated records and cleans them afterward. It also verifies atomic
import rollback and actual outer-transaction rollback on stale-MTO final approval.

Manual check: Projects → Work orders → New work order → choose project → Load project zones and MTOs →
save draft → Add output → attach papers → Submit for review → use another authorized user for both decisions →
print both PDFs → Create revision with reason. Check the approved previous cover and source outputs stay fixed.

Fictional staff examples live in seed-demo.php; screenshots 158–163 and guide §9.14. Company test DB stays separate.

Phase 5.2: structured factory/site indents now connect approved work orders and PRs to existing store vouchers.
Active indents protect source revisions/cancellation. Indent plans and pending vouchers cap original demand;
returns retain both original line keys and reopen the same remainder. No additional budget source or ledger.
See Indents/README.md and tests/indents.php.

Phase 5.3 adds cutting/glass document navigation and actual linked contents. Live fabrication children guard
WO and linked MTO revisions. Indents (5.2) and fabrication (5.3) are implemented; progress, dispatch and site
execution remain later. Future physical progress must guard fabrication revisions. See Fabrication/README.md.

Phase 5.4 Production now assigns permanent physical units and records discipline progress/QR labels inside
Work orders. Live assignments guard WO/MTO revision. All required disciplines must be planned before any
unit starts. Physical progress locks fabrication instructions; future dispatch must require all assignments
ready. See Production/README.md and guide §9.17.

Phase 5.5 Delivery now links finished permanent units from Work orders/Production, retaining unit identity and
independent source scopes. Signed dispatch sets shipped, signed accepted site reports set received_on_site;
disputes stay shipped. All live disciplines must be ready before dispatch. See ../Delivery/README.md and guide §9.18.
