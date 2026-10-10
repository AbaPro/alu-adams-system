# Commercial — Phase 2.2

Leads is the main sidebar entry. The Leads page links to Quotations; each lead links to its revisions.
Quotations appears in the sidebar only for users who cannot access Leads. Draft items, imports, documents,
approval actions and PDFs remain on their owning pages. Every business field has a visible label.

## Leads and estimation

Lead codes use `numbering.lead` (`L-{seq:4}`). Enter project name, an existing accessible client or a prospective
client name, sales owner, optional assigned estimator, location/scope/source, expected value and due date.
Assigning an estimator moves a new lead into estimation. Sending an offer moves it to quoted. Won is reserved
for contracts in Phase 2.3. Close as lost requires a reason and no pending/approved/sent/accepted offers.
Statuses cannot be posted as editable fields. Leads with quotations cannot be deleted or change their client.

Sales defaults to own leads (creator or sales owner); estimation defaults to assigned (creator, sales owner,
estimator). Restricted editors preserve the sales owner. The separate leads.assign_estimator permission (Sales defaults to own) allows estimator handoff on leads within its own action scope, on creation or edit. Eligible targets are active users with effective quotations.view and quotations.create access; per-user denials are respected. Restricted editors without this permission preserve the estimator. Unrestricted editors retain full assignment management. New client assignments
require client view scope. Existing restricted links can be preserved; client names are hidden where inaccessible.

## Quotations, prices and revisions

One numbered quotation series per lead, with revisions starting at 1. Initial creation requires a visible open
lead; use a new revision for further offers. Numbering uses `numbering.quotation` (`Q-{yyyy}-{seq:4}`).
Header fields are quotation date, validity, discount amount, VAT percentage and terms. The form uses configured
VAT as its default. Number, client/lead, revision, approval, status and totals are controlled by the workflow.

Items contain optional accessible product, description, unit, billable quantity, unit price and optional paired
width/height in mm. Area per piece is informational; line total is billable quantity × price. Quantity/dimensions
have 3 decimal places, money/VAT 2. BCMath calculates line totals with half-up rounding, sums rounded lines,
subtracts discount before VAT, rounds VAT and adds it to net. Invalid precision, overflow and discounts above
subtotal reject; mutations/imports roll back if their totals would become invalid. No client-supplied total is used.

Draft → pending approval → approved for sending → sent → accepted/rejected by client. Commercial rejection
locks the revision. Submission requires at least one item and current dates; submission locks items/header/files.
Use Approvals to withdraw a pending request, which atomically restores draft status. Requesters cannot approve
their own request. Internal approval permits sending; it does not record client acceptance. Mark as sent is a
recording action, not an email delivery action. Client decisions need details/justification.

Create a revision of the latest approved/sent/rejected/expired offer with a reason. This copies header and lines,
sets fresh dates and recalculates totals. It keeps the number and increments revision. Files stay with the original
revision, accessible via Previous revision; attach current drawings to the draft as needed. Old offers remain
immutable. Sending the latest approved replacement supersedes earlier approved/sent offers. An accepted offer
cannot be revised, and acceptance of an older offer prevents editing/sending its unfinished replacement. Contracts
consume the accepted revision in Phase 2.3; no contract/project is silently created here.

Sent offers expire through the hourly `quotations:expire` job after their validity date; expired/superseded offers
cannot be accepted. A14 reminders use configured intervals (default 7/3/1/0 days), authorized sales/estimator/creator
recipients and per-revision/date/interval/recipient deduplication. Expired conditions resolve on the next alarm scan.
Empty intervals disable reminders; valid whole-day offsets are 0–365. The existing scanner runs every 15 minutes.

## Permissions

`leads.view/create/edit/delete/export/import`; `quotations.view/create/edit/submit/approve/send/export/import`.
Quotation view grants its commercial prices. Sales defaults to own read/export; estimation to assigned
read/edit/send/export; commercial director/system admin manage the workflow. `quotations.approve` is global
workflow authority and gives access to the corresponding approval requests; grant quotation view as well to
review item detail. Approval requester separation still applies. Each API action checks its own permission/scope.

Quote own includes creator or lead sales owner; assigned also includes estimator. Department falls back to own.
Documents/search/lists/items respect quote scope; exports intersect view/export independently. Files are editable
only on open draft quotations. Team or salesperson labels do not grant system permissions. Financial values in
quotes are independent of material price permission; no material reference prices are fetched into quotations.

## Imports, exports and audit

Leads import resolves client code/name and active sales/estimator username/email/name. Blank lead codes generate;
initial workflow status is new/estimating. Draft quotation item import uses existing quotation number/revision and
optional product code; it requires draft edit access and calculates totals. Both have Excel templates, preview and
atomic commits with revalidation. Quotation headers/status/history are created through the workflow, not imported.

Leads, quotations and items export CSV/XLSX/PDF. A separate quotation PDF presents the offered items/totals/status.
Audit and search track lead and quote state; draft item edit pages show their audit history. Locked revisions retain
prices and records. There is no delete action for quotation revisions; retain the commercial record.

## Checks

`docker compose exec -T --user www-data app php tests/commercial.php`

1. Create a prospect/client lead; assign an estimator. Verify owner/assigned restrictions and labeled fields.
2. Create a draft, add items/dimensions, discount and VAT; check rounding, overflow, forged totals and rollback.
3. Submit, reject, withdraw and resubmit. Verify requester separation and locked header/items/files.
4. Approve, mark sent, revise and resend; verify history, superseding and separate client acceptance.
5. Check expired/accepted offers and acceptance while a replacement draft exists.
6. Verify private expiry reminder deduplication/resolution, scope-safe documents/search/export and PDF output.
7. Import leads/items with good/bad references and quantities; verify all-or-nothing commits and templates.
8. Verify one main commercial sidebar entry and a quotation-only fallback for permitted users.

Fixtures are removed after testing; private reminder rules and targeted expiry checks avoid changing real offers.
No test sends queued email. Local PHP requires BCMath (already enabled in Docker).
