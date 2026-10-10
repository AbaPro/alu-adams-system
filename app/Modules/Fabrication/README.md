# Fabrication documents — Phase 5.3

Migrations 0036–0037 add explicit product_cut_rules, fabrication_plans and fabrication_plan_items. All records
are scoped, audited and soft-deleted; copied engineering identities remain snapshots. Work orders owns the
register, create actions, child documents and imports. Product rules stay inside Products. No duplicate sidebar.

## Engineering quantities

BOM coefficients estimate material in stock units. They cannot identify discrete saw pieces. Explicit product
rules define profile/accessory, tag, material, integer pieces per unit, width/height/fixed length basis, signed
millimetre allowance, bar length, cut angle and notes. Generation requires complete product/material access and
an empty cutting draft. It is atomic: a bad later rule leaves no earlier rows. Rule edits never change snapshots.
Profiles use actual frame dimensions + allowance; fixed uses allowance directly. Accessories ignore length.
Manual rows support additional profiles/accessories/glazing/fly screens and composite panel tags/dimensions.
Quantities = integer pieces per finished unit × complete WO output qty (locations already included once).
They are fabrication pieces, not stock units or a material request. Indents still supply stock demand.

One current cutting list per WO output and one current glass order per WO/glass SKU, including drafts. Correct
instructions through immutable approved revisions. Sources are fixed; frame sizes require removing rows before
change, glass layer/SKU changes likewise. Confirmed optional site measurements must match the same project
output and are checked again on approval; otherwise verified sizes start from the WO snapshot. Actual frame
sizes are explicit engineering inputs. System is snapshotted on creation (0037). Scalar outer frames plus
explicit panel tags are supported; there is no parametric composite-window geometry solver.

## Optimization

Deterministic first-fit decreasing, grouped by material + bar length within a document/finish. Integer thousandths
of a millimetre; kerf for every cut and trim at both bar ends. Each layout accounts exactly for cuts, kerf,
trim and remaining offcut. Cuts that cannot fit are rejected before review. Maximum 10,000 profile pieces
bounds expansion. This is a proposal, not a guaranteed minimum-bar solution. There is no offcut stock reuse,
variable stock lengths, machine toolpath, miter setup simulation or stock posting. Approved terms yield stable
layouts; proposal/PDF show status. Accessories are excluded. No optimization sample exists in the Drive, so
this policy is recorded explicitly rather than presented as the company's existing optimization format.

## Glass

One SKU/specification per order; single/double layer thickness, spacer, both treatments, finish, description,
optimization reference, optional approved matching project/SKU PO (which carries its original RFQ). Every tag
selects an existing WO output and pieces per unit; independent outer/inner dimensions and exact areas are
printed. There is no separate GTO, auto glass-SKU parsing, nesting or procurement/budget posting. SKU text
is not parsed into engineering thickness: the preparer/reviewer explicitly checks the specification.

## Approval, security and papers

Ten technical.fabrication.* grants use WO project membership for assigned and creator for own/department,
intersect WO view and all material visibility; optional PO scope also intersects. Generator needs product view
and all rule materials. Imports require import + edit, exports view + export; template metadata does not load
Auth/Permission. Product rule writes/import/export reuse independent product grants and material visibility.
Shared approvals/files/search use the same scoped identity. Requester cannot self-review. Technical review then
Operations approval freezes terms, pieces and files; rejection/withdrawal returns draft. Finalization repeats
current WO/project/material/unit/site-verification/PO checks. WO and linked MTO revisions are guarded once
fabrication children exist. Production progress must add revision guards before physical work is implemented.
No stock, budget, cash or physical-unit status changes on approval. Reviewed/replacement drafts are retained.

D6 cutting, bar proposal and D7 glass PDFs use the shared company frame, real decisions, explicit source/date/
revision, category tables, frame sizes, layer illustration and optional drawing. First Drawing PNG/JPEG up to
8 MB embeds after hash verification. PDF drawings remain protected downloadable attachments; page rasterization
is not automatic. New revisions require their own drawing upload; previous approved evidence is unchanged.

## Verify

Run sequentially: tests/fabrication.php, work_orders.php, indents.php, mto.php, products_assets.php,
outputs.php, technical.php, purchase_orders.php. Then syntax, smoke, form_labels and idempotent install/seed.
The fabrication suite checks exact bar conservation/determinism/limits, quantity multiplication, duplicate
current plans, rule snapshots and atomic generation/import rollback, freezes/self-review, stale-source approval
rollback, replacement history, pane dimensions/areas, source denies, actual concurrent stale-snapshot revisions,
HTTP labels/CSRF/navigation, all exports and drawing/optimization PDFs. Business fixtures roll back; concurrent
fixtures are removed. Demo uses ordinary repository/approval/file flows and does not modify prior training
work-order drafts. Staff guide 9.16 and screenshots 173–183 use fictional data only.

Manual: Products → Add cut rule → Work orders → approved order → New cutting list → select output and actual
frame sizes → Save fabrication draft → Generate from product cut rules / Add piece → attach Drawing → Submit
fabrication document for review → independent two steps → Document PDF and Bar optimization proposal.
Then New glass order → specification/layers → Add piece with WO output and pane sizes → review/print → Create
revision → verify old paper/files remain fixed. Confirm Warehouse stock and physical output stages do not move.

Phase 5.4 enforces the physical-work guard: any production log on a WO prevents fabrication creation, draft
mutation and revision across that WO. Complete all current instructions before the first unit starts. Approved
WO/output physical-unit assignments and separate discipline progress live in Production; no extra stock posting.
