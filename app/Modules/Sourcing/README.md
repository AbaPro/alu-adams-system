# RFQs and supplier quotations — Phase 3.5

RFQs opens from the Purchase requests register/detail; one sidebar fallback exists for RFQ-only users.
Supplier offers, revisions, comparison, imports and exports remain inside their owner. All fields have
persistent visible labels. Supplier comparison headers wrap to retain totals on ordinary desktop widths.

## Demand and invitations

Migration 0021 creates five tables. RFQ creation requires scoped approved PR view, active project view/create
and the current approved source MTO. Only positive ordering quantities are copied with PR/material/stock-unit
provenance. Demand is immutable. Unique active PR enforces one draft/open/selected RFQ per request, serialized
under project → MTO series → MTO → PR → RFQ locks. Source checks repeat on every advancing mutation.
Draft header/deadline/currency and approved supplier invitations are editable. Issuance validates required
RFQ evidence and still-approved suppliers, records manual delivery with a server timestamp, and freezes
header/invitations/evidence. It never emails suppliers. Explicit supplier decline requires reason and no
existing quotation. Closed/cancelled RFQs retain history and allow replacement; active RFQs protect PR
cancellation. Historical RFQs do not block cancellation; future business references still do.

## Supplier offers and comparison

Each invitation has one current response, draft → submitted or pending_late → submitted. Revisions retain
submitted predecessors and their evidence. New drafts copy lines/terms but need fresh documents. Project/RFQ
locks and highest-ever locking revision reads prevent branching/reuse, including stale transaction snapshots.
Deleting an unused revision restores the predecessor; reviewed quotations cannot be deleted. Draft line
upsert/delete is audited and guarded; imports update current drafts atomically and repeat scopes at commit.

Paper date cannot be future; validity must follow it. Currency is inherited from the saved RFQ with no
conversion. Offered positive stock-unit quantity cannot exceed demand. Qty DECIMAL(14,3), money DECIMAL(15,2),
BCMath rounds each qty × price to cents, sums lines, subtracts fixed discount, computes VAT on net and rounds
it, then sums net + VAT. Overflow/negative/unsupported precision is rejected. A draft may initially have a
discount before lines; submission requires discount ≤ subtotal. Server totals cannot be supplied by clients.

Submitted offers and files freeze. Partial offers remain readable but cannot be selected for whole demand.
Selection requires independent scoped select and global price access, an approved supplier and current,
submitted, unexpired exact quantity coverage for every RFQ line. Locking coverage reads avoid stale snapshot
selection. No automatic cheapest winner or ranking of partial offers. Comparison shows coverage, delivery,
payment, validity, history and commercial amounts; scoped CSV/XLSX/PDF lists include RFQs, demand, supplier
comparisons and offer lines. Selected quotation revision/by/time/reason is stored once on RFQ. Pending late
responses block selection/closing. Clearing selection needs reason and is blocked by active purchase orders. Cancelled/deleted order history permits clearing.
RFQs do not add budget consumption or stock movements. Later PO integration must retain RFQ→PR line identity
and update the original allocation rather than doubling commitments.

## Late responses, authority and reminders

A response recorded after the full local due day requires justification and the separate late_supplier_quote
approval type. It stores original server request time/by, freezes evidence/lines and requires another Supply
Chain approver. Callback checks approval type/entity/identity and locked current workflow; global approver
authority does not grant HTTP record visibility. Rejection/withdrawal returns draft, including on a held
project or stale source. Approval repeats active/current source checks and retains the actual request timestamp.
Core SLA covers pending approval. First-response receipt is retained through later offer revisions.

Twelve purchases.rfq permissions are registered in module.php. Assigned uses live project assignment;
own/department uses RFQ creator. View/export scopes intersect. Price authority separately masks structured
amounts in details/lists/exports/history/audit and is required for offer mutations/selection. Supplier paper
attachment access requires BOTH scoped RFQ view and price permission. Required evidence uses Storage owner
locks. Configurable RFQ/quote document category lists default to [document]; numbering.rfq defaults to
RFQ-{yyyy}-{seq:4}. Global finance.currency seeds the draft currency only.

A17 emits one info reminder per missing invitation on overdue open RFQs for active projects. Draft/pending
first response remains missing; submitted receipt or explicit decline clears it. Authorized creator and
project responsible staff are filtered by explicit denies and current scopes; keys include invitation,
deadline and recipient set. Dashboard lists/calendar show upcoming 14-day and overdue missing responses.
Selection/closure/cancellation stops reminders. Tests inspect fixture provider output only, never global scans
or SMTP. Separate final user-visible supplier PDFs stay protected by price access.

## Verification

- `docker compose exec -T --user www-data app php tests/sourcing.php`
- `docker compose exec -T --user www-data app php tests/purchase_requests.php`
- `docker compose exec -T --user www-data app php tests/form_labels.php`
- `bash tests/smoke.sh`

Disposable fixtures cover source duplication, supplier approval drift, CSRF/scopes/price masking, evidence,
exact totals, partial offers, immutable/revised responses, concurrent successor creation, atomic import
rollback, late second-person approval, cancellation/history guards, reminders/deadlines and all export formats.
Seed adds two submitted and one editable fictional glass offers to the approved training PR without replacing
staff edits. The guide and seven screenshots describe this workflow. PO navigation and active-order selection guards are implemented in Phase 3.6; GRN belongs to Phase 3.7.
