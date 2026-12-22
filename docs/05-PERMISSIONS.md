# 05 · Permissions, Data Scopes, Approvals & Security

## 1. Model

A user's ability to do something = **permission key** + **data scope**, possibly further limited by
**field visibility**, **record lock state** and **IP rules**.

```
can(user, 'purchases.po.approve', $po)
  1. IP allowed?                       (whitelist or user.ip_exempt)
  2. user_permissions deny?            → NO
  3. user_permissions grant (not expired) or role_permissions has key?
  4. scope check against the record:   own | assigned (project member) | department | all
  5. record locked?                    → needs '<module>.edit_locked' + justification
  6. amount limits?                    (e.g. PO approval ≤ role limit in settings, else next approval step)
```

### Permission key pattern
`<module>.<resource>.<action>`. Standard actions on every resource:

| Action | Meaning |
|--------|---------|
| `view` | See list + details (within scope) |
| `create` | Create |
| `edit` | Edit while still draft/unlocked |
| `edit_locked` | Edit after approval/posting. **Always requires a justification** and is audit-logged with a diff |
| `delete` | Soft delete (with reason) |
| `approve` | Act on approval steps for this resource |
| `export` | Export lists/PDFs |
| `import` | Bulk import |
| `view_audit` | See the record's history tab |

Plus **special keys** taken from the notes:

| Key | Why |
|-----|-----|
| `finance.cheques.edit_serial` | "Make sure there is permission to edit serial number" |
| `finance.view_balances` | Hide safe/bank balances from non-finance users |
| `materials.view_prices`, `purchases.view_prices` | Warehouse/production see quantities, not prices (applies to exports too) |
| `projects.budget.view`, `projects.budget.request_extension`, `projects.budget.approve_extension` | Budget is extend-only |
| `projects.stages.complete_late` / `approvals.late_action.approve` | "Timing after deadline, approval" |
| `contracts.extend` | Contract extensions |
| `finance.safes.adjust`, `finance.safes.approve_adjustment` | Safe adjustments |
| `inventory.adjust`, `inventory.approve_adjustment` | |
| `hr.activity.view_all` | Read-only cross-module activity metadata; source content and sensitive values need separate permissions |
| `system.settings.manage`, `system.roles.manage`, `system.users.manage`, `system.ip_whitelist.manage`, `system.migrations.run`, `system.export_all` | Admin |
| `security.ip_exempt` | Set on the CEO user, not on a role, so it can't spread by accident |

Permissions are **declared in each module's `module.php`**. `bin/sync-permissions.php` inserts new keys, and
the Role editor shows them grouped by module as a matrix (rows = keys, columns = view/create/edit/…, plus a
scope dropdown per row).

## 2. Data scopes

| Scope | Meaning | Typical roles |
|-------|---------|---------------|
| `own` | Records the user created or is assigned to | Sales rep, site engineer |
| `assigned` | Records of projects where the user is a project member | Project manager, technical office engineer |
| `department` | Records owned by the user's department | Department managers |
| `all` | Everything | CEO, HR (view), Finance, Supply Chain Manager |

Scopes are enforced **in SQL** by `Permission::scopeSql('projects.view', 'p')`, which appends a `WHERE` clause.
Lists, exports, global search and reports all use the same function, so nothing can leak through one of them.

### Clients (implemented in Phase 1.3)

`clients.view/create/edit/delete/export/import` guard the module. Sales defaults to `own` for view/create/edit;
other default grants are declared in the Clients manifest. `role_scopes` sets per-role defaults when a permission
is first installed; permission sync preserves administrator changes on subsequent runs.
Client ownership is `created_by`. With no department/project assignment columns yet, `department` and
`assigned` use the platform's own-record fallback. Lists, detail/total views, parent choices, imports and
search enforce view scope. Updates/deletion enforce their action's scope; exports intersect view and export
scope. Client document reads require view scope, and upload/removal additionally require edit scope.
Total views filter each descendant, including visible descendants below restricted intermediate clients.
Contacts remains a company-wide book under its own permissions, including organization names; assigning a
contact to a client requires access to that client. Client pages show contacts only with `contacts.view`.

### Materials (implemented in Phase 1.4)

`materials.view/create/edit/delete/export/import` guard the catalog, supplier links and documents. View,
edit, delete and export scopes use material `created_by`; assigned/department fall back to own while no
project/department ownership columns exist. Supplier management and exports inherit their material's scope.
Export intersects view/export scope. Documents require scoped view to read and scoped edit to manage.

`materials.view_prices` is the field permission for reference price/basis/VAT and supplier price/basis/date.
It is required to view or enter those values, together with the appropriate edit/create/import action.
Warehouse/production and data-entry defaults exclude it. Without it, forms and list/export columns omit
prices, forged non-empty price input and imports are rejected, and ordinary edits preserve stored prices.
Price values never enter the search index. Manifest `audit_fields` metadata redacts these fields in record
history, audit entry detail and audit exports while retaining the original stored audit data. HR defaults
include price access for financial activity review.

## 3. Starting roles (to confirm against the users list #7)

| Role | Main access |
|------|-------------|
| **CEO** | Everything, `all` scope, final approvals, IP-exempt |
| **System Admin** | Users, roles, settings, IP whitelist, migrations. No finance approvals |
| **Commercial Director** | Leads, quotations, contracts (+approve), clients, project overview, IPCs |
| **Sales** | Leads, clients (own), quotations (view) |
| **Estimation** | Leads (assigned), quotations (create/edit), materials/products (view, prices) |
| **Operation Manager** | Technical office, MTO approve, WO approve, project stages |
| **Technical Office Engineer** | Submittals, MTO/WO/cutting lists (assigned projects) |
| **Supply Chain Manager** | PR/RFQ/PO all + approve, vendors, materials, warehouse view |
| **Procurement / Purchasing** | PR, RFQ, vendor quotations, PO (create), vendors |
| **Storekeeper / Warehouse** | GRN, stock, material issues, stock check on PRs. **No prices** |
| **Production Manager** | Work orders, production logs, labels, delivery notes |
| **Production Supervisor** | Production logs, labels (assigned WOs) |
| **Project Manager** | Projects (assigned), budget view + request extension, site receiving, installation, handover, IPCs (prepare) |
| **Site Engineer / Erection** | Site receiving, installation, photos (mobile) |
| **Finance Manager** | All finance + approve, budget view, reports, balances |
| **Accountant** | Vouchers, cheques, transfers, invoices (create), no approval |
| **HR** | Employees, contracts, resignations, `hr.activity.view_all` (cross-module activity metadata) |
| **Data Entry** | Create/edit drafts in master data and finance entry. No approve, no delete, no export |

Roles are data, not code. Admins can clone, rename and edit them. Per-user grants/denies (optionally with an
expiry) cover exceptions such as "Ahmed covers the storekeeper for 2 weeks".

## 4. Approvals

Generic engine (`approvals` + `approval_steps`). Each approval **type** declares:
- who can request it, which **steps** it has (role or user per step), and optional **amount thresholds** (from
  settings), for example: PO ≤ 50k → Supply Chain Manager; ≤ 250k → + Finance Manager; > 250k → + CEO
- what happens on approve/reject (a handler in the module's service)
- **due time** per step. Past it, an alarm fires and the step escalates to the next level

| Approval type | Trigger |
|---------------|---------|
| `budget_extension` | Request more qty/amount on a budget line |
| `budget_overrun` | A PR/PO/issue/payment that would exceed the budget, with a justification |
| `late_action` | Completing a stage/document after its due date |
| `edit_locked` | Optional: edits of certain locked docs need a second person's approval, not only permission (set per type in settings) |
| `contract_extension` | Time/value/scope extension |
| `purchase_order` | Every PO, using the thresholds above |
| `payment` | Payment vouchers / transfers above a threshold |
| `safe_adjustment`, `stock_adjustment` | Any adjustment |
| `quotation`, `mto`, `work_order`, `submittal` | Internal sign-off chains (Prepared → Checked → Approved) |
| `employee_resignation` | Independent HR final clearance after separate Finance confirmation |

Users approve from a single **"My approvals"** inbox, from the record itself, or from a link in the email (which
still requires a login).

**Self-approval (decision 2026-12-22).** Requesters never approve their own request, with one controlled
exception: holders of the sensitive `approvals.self_approve` permission (no default role; granted to the
`phase_1_3_manager` role by `bin/seed-phase-manager.php`) may decide their own requests of the types listed
in the setting `approvals.self_approve_types` (Settings → Approvals). The default list is the Phase 1–3 types:
`quotation`, `contract_extension`, `project_budget`, `budget_extension`, `late_action`, `submittal`,
`late_submittal_response`, `mto`, `stock_opening`, `purchase_request`, `late_supplier_quote`, `purchase_order`,
`store_document`, `stock_adjustment`, `processing_dispatch`, `processing_return`. Every self-decision writes a
`self_approved`/`self_rejected` audit entry. Finance, accounting, HR, production, delivery and site types are
not in the list and keep strict second-person approval; do not add them. The step permissions still apply.
Statements below that a phase "rejects self-approval" describe the default for users without this grant.

## 5. Edit control & justification

1. Each document type has states. After `approved`/`posted`/`sent` the record is **locked** 🔒.
2. "Edit" on a locked record opens the **Justification modal**: reason (required, minimum length from settings)
   and an optional attachment.
3. Saved as a new audit entry with `before_json`/`after_json` and the reason. The record's **History** tab shows
   a field-level diff.
4. Some fields are **never editable** after posting (amounts on cleared cheques, posted ledger entries). They can
   only be fixed with a reversing entry.
5. Deletions are soft, need a reason, and are logged. Restore needs a permission.

## 6. IP whitelist

- Middleware runs on every request after login.
- If the IP isn't in `ip_whitelist` and the user isn't `ip_exempt`, the request is rejected and the session ends.
  A `login_attempts` row is written and the security alarm is raised to System Admin (throttled).
- The whitelist is managed in **Settings → Security**. It supports CIDR ranges. The admin's current IP is shown,
  and the admin can't save a list that would lock themselves out.
- A setting `security.ip_whitelist_enabled` lets you switch it off for local Docker.
- Behind Cloudflare or a proxy: the trusted-proxy setting decides whether to read `X-Forwarded-For`.

## 7. Other security

- Optional **TOTP 2FA**, which can be forced per role (recommended: CEO, Finance, Admin).
- Session idle timeout and absolute timeout from settings. "Log out all devices".
- Password policy from settings. Account lock after N failed attempts.
- Sensitive views (balances, salaries, audit log) can be logged as `view_sensitive` in the audit log.

## Product and asset permissions (Phase 1.5–1.6)

Products registers `products.view/create/edit/delete/export/import`. BOM and drawings are secondary actions
under product view/edit; imports of BOM require edit access to their existing products and view access to
active materials. BOM displays/exports also enforce material view scope and expose no prices. Product own
scope uses creator; assigned/department fall back to creator until ownership columns are available.

Assets registers `assets.view/create/edit/delete/export/import` and sensitive `assets.view_values`. Purchase
values and maintenance costs use this field permission in forms, writes, imports, list data, exports and
history/audit exports. Non-financial updates preserve values, while forged values reject. Documents follow
asset permissions; attachment contents are not field-redacted.

Assets assigned scope means creator **or custodian**. Own uses creator; department falls back to creator.
Production manager/supervisor, storekeeper and technical office default to assigned view/export. Operations,
supply chain, system admin and data entry can edit by default. Values default to operations, supply chain,
system admin, finance manager, accountant and HR. Deletion defaults to system admin and operations. List
exports intersect independently granted view/export scopes, including custodian assignments. Search,
documents, CRUD and child records enforce the corresponding record scope. Reminder recipients must be
active users with view access to that asset; explicit user denies and scopes are respected.

## Project register permissions (Phase 2.1)

`projects.view/create/edit/delete/export/import` are independent. Zones, team and documents use their
owning project's view/edit scopes. Assigned scope includes creator, project manager, operation manager or
active team membership; own uses creator, and department falls back to creator. Project manager, technical
office, site engineer and production supervisor default to assigned view/export. Project managers default
to assigned edit; system admin, operations and data entry edit all by default. Create defaults to system
admin, commercial director and data entry; delete defaults to system admin and operations.

Assignment never grants system permissions. Removing/changing managers/members refreshes live access and
the derived `user_project_access` mirror. List, search, documents and children all enforce scope; exports
intersect view and export scopes independently. New client/sub-client assignments require accessible client
records and ancestry. Existing restricted links may be preserved on edit, but names are hidden. Team role
labels are descriptive and do not modify security roles. Child imports require import plus project edit.

## Commercial permissions (Phase 2.2)

Leads registers view/create/edit/delete/export/import. Sales defaults to own (creator or sales owner), estimation
to assigned (also assigned estimator). Only unrestricted editors may change the sales owner. The separate `leads.assign_estimator` permission defaults to Sales (`own`), Commercial Director and System Admin (`all`); it permits estimator handoff within its own action scope to active users with effective quotation view/create access. Editors without it preserve the assigned estimator. Quotes registers
view/create/edit/submit/approve/send/export/import. Own includes quote creator or lead sales owner; assigned
also includes estimator. Department falls back to own. View grants quotation prices; material prices remain
separately protected and are not fetched into quotes. Exports intersect view/export independently; draft-only
edit rules protect items, headers and documents. Accepted/closed leads and their unfinished replacement offers
cannot bypass locks. Search, downloads and child IDs enforce record scope.

`quotations.approve` is a global commercial approval authority, defaulting to commercial director/system admin;
its holders may review/decide quotation approval requests. Quotation view is additionally needed to open item
details. Requesters never approve their own request. Internal approval allows recording sending; client acceptance
is separate and needs a reason. Revision creation requires quote edit scope plus create permission. Item imports
require import plus draft edit access. Quotations is accessible through Leads or a permission-aware sidebar fallback.
The approval core now runs cancellation with the module `on_cancel` callback atomically under a request lock.

## Contract permissions (Phase 2.3)

`contracts.view/create/edit/delete/sign/extend/approve_extension/export` are independent. View includes
contract values and extension terms. Create/edit/delete/sign default to system admin and commercial director;
view/export also include operations, project manager (assigned), finance manager and accountant. Extend
also defaults to project manager (assigned). Own/department use contract creator; assigned uses live project
creator/managers/active members. Reassignment revokes access immediately. Exports intersect view/export scopes;
search, papers, extension IDs and PDF respect their owning contract scope. Client/project/quotation names
need their separate view scope; existing restricted links can be retained without displaying names.

`contracts.approve_extension` grants global commercial workflow authority, including approval payload review;
opening contract details additionally requires contract view. Requesters never approve their own proposals.
Only draft contracts can be edited/deleted; signing freezes terms and papers. Extension drafts can be edited
with extend scope, then submission freezes proposals/papers. Approval alone applies changes; rejection leaves
terms intact and requester withdrawal returns the proposal to draft. Document mutations lock the owning
contract/proposal inside a transaction, preventing removal during signing or approval submission.

Contracts is secondary to Projects, whose list links to it. Users without Projects retain a Contracts sidebar
fallback. Extension screens remain inside contracts. Accepted quotation details offer contract creation.

## Budget permissions (Phase 2.4)

Budgets registers `projects.budget.view/create/edit/delete/submit/approve/request_extension/approve_extension/
export/import/consume`. View exposes budget quantities, costs, amendments and source totals. Assigned scope
uses live project creator/managers/active members; own/department use budget creator. Assignment changes
immediately affect detail, line/proposal IDs, files, search, lists and exports. Exports independently intersect
view/export scope. Project/material names still require their own record view scope; material prices are not
fetched automatically into the budget. Restricted existing material references can be preserved on draft edits.

Operations/system admin and assigned project managers prepare drafts, submit and request extensions. Finance
manager/system admin have global initial/extension approval authority; requesters cannot self-approve. Opening
budget detail still needs budget view even when the approval payload is accessible. Rejected initial budgets
can return to draft with a reason. Pending and approved originals lock; approved budgets only increase through
approved amendments. Submitted proposal documents also lock. Delete is limited to draft budgets and defaults
to system admin/operations. Imports require import permission plus edit access to an existing draft budget.

View/export defaults additionally include commercial director, Finance/accountant, supply chain and CEO.
`projects.budget.consume` defaults to system admin, operations, supply chain, storekeeper, Finance/accountant;
it authorizes internal service posting/release, and adds no manual HTTP route or sidebar page. Future source
modules must additionally enforce their own document permissions and lifecycle. Without consume scope the
service cannot access the target line. Consumption changes/cancellation require recorded justification.

Project list/details owns budget navigation, with a budget-only sidebar fallback. Lines, amendments, imports
and consumption remain within the budget; there are no duplicate sidebar links.

### Implemented stage permissions (Phase 2.5)

Stages registers `projects.stages.view/plan/complete/complete_late/export/import` and
`approvals.late_action.approve`. Planning/import defaults to admin, Operations and assigned PMs. Starting
and completing defaults to admin, Operations and assigned PM/Technical Office/Site/Production Manager.
Late completion additionally requires the scoped `complete_late` permission and justification. The fixed
Operations approval step has global workflow authority and rejects self-approval; permission does not
expose unrelated project details. Explicit user denies are respected by approval inbox/dashboard queries.
Assigned stage access follows live project ownership/managers/team; own/department uses stage creator or
owner. Imports also require planning access. Export scope intersects view scope. Stage plans stay under
Projects navigation with one stage-only sidebar fallback; no calendar or import sidebar duplicate is added.

### Implemented output permissions (Phase 2.6)

Outputs registers `projects.items.view/create/edit/delete/export/import`. View grants output specifications,
physical identities and tracking fields; BOM estimates additionally intersect product/material view scopes.
Financial data is excluded. Create/edit/import defaults to admin, Operations and assigned PM/Technical Office;
delete defaults to admin, Operations and assigned PM. Assigned access uses current project creator/managers/
active members; own/department uses output creator. Creation/import requires accessible project plus create
scope and accessible new product references. Restricted existing product links remain preservable.
Exports independently intersect export scope with view scope. Drawings require output edit, live scope and
untracked active-project state. Tracked/labelled/business-linked output specifications and documents lock.
Outputs is reached from Projects with one output-only fallback; unit/estimate/import pages have no sidebar
entries. Future physical-unit transitions must enforce the source workflow's own permissions and locking.

## Technical office permissions (Phase 3.1)

Visits register `technical.visits.view/create/edit/delete/export/import`. Submittals register
`technical.submittals.view/create/edit/delete/submit/respond/respond_late/revise/export/import/check/approve`.
Assigned follows live project creator/managers/team; own/department uses technical-record creator. New records
and imports also require project view plus independent create scope. Assignment never grants permissions.
All mutations require active projects; scoped file, list, export, search, history and dashboard access follows
current assignments. Export scope intersects view. Internal check/approve are global workflow authority and
do not expose unrelated technical records. The requester cannot approve either step. One nonrequester holding
both permissions can complete both steps. Late responses additionally require scoped respond_late and a
separate fixed Operations approval using `approvals.late_action.approve`, under `late_submittal_response`.

View/export defaults to admin, CEO, Operations, Technical Office, PM, Site, Estimation and Production Manager;
write defaults to admin, Operations, Technical Office, PM and Site; deletion to admin, Operations and PM.
Technical Office/PM/Site/Estimation default to assigned scope. Technical check defaults to admin/Technical
Office/Operations; final internal approval defaults to admin/Operations. Technical office is reachable through
Projects list/details with one sidebar fallback if Projects is unavailable. Visits, measurements, submittals
and imports add no duplicate sidebar pages. See the Technical module README for file/workflow locks.

Site measurements are observational links: output specifications/documents may be corrected with an audited
reason while expected measurement snapshots stay unchanged; referenced outputs remain protected from deletion.

## MTO permissions (Phase 3.2)

Registers technical.mto.view/create/edit/delete/submit/revise/export/import/view_prices/check/approve.
Assigned follows live project creator/managers/team; own/department follows MTO creator. Creation requires
project view plus create scope. Exports intersect view/export. Price permission is global field authority,
independent of object scope; it gates forms, lists, details, audits, history and all exports. Non-price edits
preserve prices; direct price injection fails. Fixed technical check/Operations approval have global workflow
authority, reject self-approval and do not grant unrelated record visibility. New revisions require fresh
review/evidence. MTO is inside Technical office/Projects; only the existing Technical office fallback appears
for MTO-only actors. See the MTO module README for default roles and locking.

## Warehouse foundation permissions (Phase 3.3)

Inventory registers view/export/reserve/release/view_costs and opening.view/create/edit/delete/submit/approve/
import under inventory.*. Warehouse all scope is global; assigned/own/department follows current manager.
Stock rows intersect material view; reservations additionally intersect MTO view. Warehouse assignments grant
no permissions. Cost authority is global field access, independent of record scope; Storekeeper has no cost
permission. Opening Supply Chain approval rejects self-approval. Posted/pending evidence and counts lock;
positive reservations require current approved MTO and active project, while release can free historical/held
allocations. One Warehouse stock sidebar entry owns all pages, with opening-only fallback. Defaults and API
source authorization/transaction requirements are in the Inventory README.

## Purchase requests — implemented Phase 3.4

Eleven purchases.pr permissions: view/create/edit/delete/check/submit/approve/cancel/export/import/view_costs.
Assigned scope follows live project assignments; own/department follows request creator. Lists/search/export
use current scopes; cost authority separately masks estimate fields in forms/details/export/history.
Stock checking independently requires accessible MTO/material and scoped inventory view/reserve/release;
warehouse staff never need cost access. Submission and commitment release require projects.budget.consume
for the matching project budget. Purchasing now defaults to budget view/consume for this workflow; custom
roles still need independent source and budget scopes. Global PR approve authority gives no direct record
read access; reviewers approving or releasing commitments also need budget consume. Supply Chain defaults include both.
Warehouse stock and MTO register provide the parent links; the sidebar shows Purchase requests only when
neither parent is accessible. Imports enter from the owning request register.


## RFQs and supplier offers — implemented Phase 3.5

Twelve purchases.rfq permissions: view/create/edit/delete/issue/close/manage_quotes/select/approve_late/
view_prices/export/import. Assigned scope uses current project membership; own/department uses RFQ creator.
View and export scopes intersect independently. Default readers include Supply Chain, Purchasing, Operations,
Technical Office/PM (assigned), Finance and accounting, CEO and admin; writes default to admin/Supply Chain/
Purchasing. Selection and global second-person late approval default to admin/Supply Chain. Approval authority
alone grants no record visibility. Price authority is separate and required to write offers, import prices,
select, or read supplier papers; structured prices are masked from details/lists/exports/audit/history.
Creation also needs scoped PR view and project view/create access. RFQs stay inside Purchase requests with
one RFQ-only sidebar fallback. Offer/comparison/import actions remain on the owning RFQ/register.


## Phase 3.6 implemented: purchase orders

purchases.po.{view,create,edit,delete,submit,cancel,view_prices,export,import,approve_supply,approve_finance,
approve_ceo} are registered. View/export defaults include supply, finance, operations and assigned technical,
project-manager/storekeeper roles. Assigned includes live project membership OR current receiving-warehouse
management. Create/edit/import/submit require independent source, warehouse and price scopes; posting and
restoration require independently scoped projects.budget.consume. Default Supply/Purchasing can prepare
orders; Supply, Finance and CEO approval authorities are distinct, with no self-approval.

Price permission gates financial fields, supplier evidence, audit/history, PDFs and shared approval amount/
payload. It is also required to act on a PO approval; explicit price denies remove it from actionable inboxes.
Global approvers gain no HTTP source visibility. Default amount tiers are ≤50,000 Supply; ≤250,000 Supply +
Finance; higher Supply + Finance + CEO. Approval steps snapshot at submission. Warehouse staff can read and
export unpriced assigned orders. Parent navigation is RFQs/Purchase requests, with one permission-aware
sidebar fallback only when both are inaccessible.


## Phase 3.7 implemented: receiving and stock reconciliation

inventory.grn.{view,create,edit,delete,post,export,import}, inventory.adjustment.{view,create,edit,delete,submit,
approve,export} and inventory.reconcile are registered. Default warehouse/Supply users prepare and post
receipts/counts; Supply approves corrections and repairs caches. Storekeeper scopes default assigned to
current warehouse management. Receipt reads intersect purchases.po.view and receiving warehouse scope; writes additionally require
inventory.view; exports separately intersect view and export scopes. Corrections also require
material visibility. No price permission is needed to receive; inventory.view_costs masks derived costs in
details/exports/audit. Supplier delivery evidence uses receipt visibility and freezes on posting. Posted
records have no correction/delete routes; physical corrections require separate second-person approval.

Goods receipts stays under Warehouse stock/Purchase orders; Stock corrections stays under Warehouse stock.
Each has one permission-aware sidebar fallback when its parent routes are inaccessible. Reconciliation is
an inventory action, with a separate scoped permission and reason for restoring cached ledger quantities.


### Phase 4.1 Finance account permissions

Implemented prefixes: `finance.accounts.{view,create,edit,delete,export,import}`,
`finance.banks.{view,create,edit,delete,export}`, `finance.adjustments.{view,create,edit,delete,submit,approve,export}`
and sensitive `finance.view_balances`. These replace the proposed safe-specific adjustment keys for both kinds.
CEO/Finance Manager can approve; Accountant can draft/submit but cannot approve. Data Entry can create/edit/import
identities only, with no delete/export/balance access. System Admin has no default Finance approval grant.
Assigned scope follows current account custodian; own/department follows creator. Financial document/evidence
access intersects independent balance scope. Per-record balance SQL masks list/export fields. Global audit hides
monetary fields for restricted balance scopes; shared approvals mask amounts and forbid out-of-scope decisions.
No self-approval, including openings. Banks/adjustments use parent navigation with permission-only fallbacks.


### Phase 4.2 cheque controls

`finance.cheques.{view,create,edit,edit_serial,delete,submit,approve,deliver,deposit,clear,bounce,cancel,void,export,import}`
and `finance.cheque_books.{create,manage}`. Finance Manager/CEO approve, correct serials, void leaves and open/close
books; Accountant can draft, request actions and record handover, but never self-approve. System Admin receives no
Finance approval defaults. Every document/book scope intersects finance.view_balances for its bank account; assigned
follows current custodian, own/department account creator. Global audit masks money for restricted balance scopes.
Activation, clearance, bounce, cancellation and bounce resolution require separate second-person approval. Cleared
terms never edit; reversals append ledger. Attachments support optional can_delete: cheque papers can be appended
after activation, but only unactivated drafts may remove evidence; pending actions lock all mutations. Controller
and transaction checks both enforce the delete hook. Serial correction requires a reason and blank/draft state;
both old/new identities stay reserved. Imports create received drafts only. Cheques has one parent-aware fallback.

### Implemented beneficiaries and transfers (Phase 4.3)

`finance.transfers.{view,create,edit,delete,submit,approve,export,import}` and
`finance.beneficiaries.{view,create,edit,delete,export}` are registered in Transfers. CEO/Finance Manager
approve; Accountant prepares/submits. Every amount requires second-person approval, including fees.

Transfer scopes apply to account ownership/custody and independently intersect `finance.view_balances`;
internal transfers require scope access to both source and destination. Export/import scope is independently
intersected. Beneficiary owner scope controls saved bank instructions and selection. Optional vendor/user
links need access to the corresponding directory. Shared approval amounts/payload/actions, audit, search,
PDFs and protected papers respect these scopes. Pending/posted transfer evidence cannot be modified.
Beneficiaries and Transfers open inside Finance accounts, with permission-aware sidebar fallback only.

### Implemented bills and payment permissions (Phase 4.4)

Payments registers `finance.bills.{view,create,edit,delete,submit,approve,export,import}` and
`finance.vouchers.{view,create,edit,delete,submit,approve,export,import,reverse,approve_ceo}` (18 permissions).
CEO/Finance Manager approve; Accountant prepares/submits. Bills use owner/project scopes; vouchers use source
account ownership/custody. Both independently intersect finance.view_balances. Related vendor/project/order/
receipt/bill/budget/transfer/cheque choices and document links require their own record scopes. PO prices and
budget consume rights are required to allocate order costs. Independent export/import grants intersect view.
Shared approvals, evidence, audit redaction, search and PDFs respect financial scopes; audit masks monetary
fields conservatively for restricted view/balance scopes. Bill approval always requires a different Finance
approver. Voucher and reversal tiers begin with Finance and may add CEO permission steps. Self approval is
prohibited. Pending terms and files are immutable; posted vouchers accept fresh reversal papers but never
remove original evidence. Bills/vouchers open inside Finance, with one permission-aware fallback per entry.

### Implemented advance permissions (Phase 4.5)

Custody registers 12 keys: finance.custodies.{view,create,edit,delete,submit,approve,export,import,settle,
settle_submit,settle_approve,settle_reverse}. CEO/Finance Manager approve advances and settlements; Accountant
prepares/submits. `settle` permits child draft creation/edit and never-reviewed deletion, `settle_reverse`
requests corrections. Every amount uses a different approver; the holder also cannot approve their own
advance, receipts or return, regardless of who requested it.

Scopes follow source account ownership (own/department) or current safe custodian (assigned), independently
intersecting finance.view_balances. Holders do not automatically gain Finance access; authorized holder
reminders require matching live record/balance grants. Employee selection exposes active names only under
advance creation authority. Project/budget sources and reference links require their own scope; budget consume
rights are required for project reservations/settlements. Export/import scopes intersect independently.
Parent matching protects nested settlement URLs. Shared approvals, protected papers, audit money masking,
advance/settlement global search and PDFs use record financial scopes. Pending terms/evidence freeze;
posted settlements accept fresh correction evidence but cannot remove originals. Advances live inside
Finance navigation; the combined settlement list lives inside Advances, with no extra sidebar entry.

## Client billing and collection access (Phase 4.6)

Finance adds finance.ipcs and finance.invoices view/create/edit/delete/submit/approve/export/import, IPC send/certify,
and finance.receipts view/create/edit/delete/submit/approve/export/import/reverse: 27 operation permissions.
Independent finance.receivables.view_values adds the 28th permission. IPC preparation defaults to CEO/Finance/
Commercial Director/PM, with PM assigned scopes. Internal approval defaults to CEO/Commercial Director/Finance,
excluding the requester. Invoice preparation defaults to Finance/Commercial, Finance approval to CEO/Finance;
collections default to Finance with independent CEO/Finance approval. External client certification records
scanned evidence and a dated decision; it does not replace internal approval or silently alter certified amounts.

Billing operation and value scopes both follow project creator/manager/team assignment. They grant commercial
billing values without bank balances. Collections additionally intersect receiving-account operation scope,
independent finance.view_balances and invoice view scope. Parent project/client/contract/cheque references require
their own grants. Import scope independently intersects creation, export scope independently intersects view.
Files, PDFs, global search, shared approval amounts/actions and conservative audit masks honor these boundaries.
Only never-reviewed drafts delete; reviewed history, original posted papers and ledger postings stay retained.
Sidebar routes fall back only when no accessible Finance/Projects parent supplies navigation.

### Finance reports (Phase 4.7)

`finance.reports.view` and `.export` default to CEO, Finance Manager and Accountant. They intersect source view/export and value scopes; report grants alone reveal no financial rows. Account/cash/advance report scopes use current custodian for assigned and creator for own/department. Bill/invoice report scopes use creator/project; receivable value access stays independent of account balances. Export intersects view, report export, source export and value scopes. `finance.accounts.reconcile` defaults to CEO/Finance Manager; repair also requires account view, report view and balance scopes. It restores only a derived cache, records the reason, and cannot change cash history. Navigation remains inside Finance with one reports-only fallback.

### Store issues and returns (Phase 3.8)

`inventory.issues.view/create/edit/delete/submit/approve/export/import` are eight independent grants.
Writes default to System Admin, Supply Chain Manager and assigned Storekeeper; approval to System Admin/
Supply Chain Manager with requester self-approval prohibited. Read/export include purchasing, operations,
project managers and Finance. Every document intersects operation warehouse scope, independent inventory.view,
project visibility, all material visibility and original PR/GRN/PO visibility. Assigned storekeepers use the current
warehouse manager. Costs independently require inventory.view_costs across detail/export/audit. Whole documents
are hidden when any material is outside scope. Imports also require edit, exports view; evidence and shared
approvals/search follow document visibility. Only never-reviewed drafts delete. Parent navigation is Warehouse
stock; one sidebar fallback is allowed only when that parent is inaccessible.

### External processing (Phase 3.9)

Nine inventory.processing.view/create/edit/delete/submit/approve/receive/export/import grants. Default writers
are System Admin and Supply Chain Manager; readers include purchasing, storekeeper, operations and Finance.
Assigned stockkeeper view/export uses current warehouse manager and still needs independent supplier/material
access. Every scope intersects inventory.view, supplier visibility (non-all limited conservatively to creator)
and every source/target material. Preparing/reviewing charges additionally requires inventory.view_costs;
quantities-only detail/export/PDF remain available without it. Requester cannot approve dispatch or return.
Posted/pending documents lock terms and evidence. Imports intersect edit and cost access; exports intersect view.
Whole documents hide if one SKU is denied. Scoped alerts, approvals, search and audit preserve these boundaries.
One Warehouse stock fallback only; return batches are accessed from their order.


Phase 5.1 work-order permissions: `technical.work_orders.view/create/edit/delete/submit/revise/export/import`,
plus independent `check` and `approve`. Technical office/project manager and site/supervisor readers use assigned
project scope by default. Writers must see project/output/product/MTO choices; snapshots are subsequently read
through the work order's own scope. Shared approval actions intersect view and the current step's action scope;
requesters never self-approve. Work-order-only readers can use Technical office; secondary output lists have no
sidebar entry. Header/line/files freeze during pending or approved states. Creator is preparer and the same
independent authorized person may review and approve, matching MTO policy.


### Factory and site indents (Phase 5.2)

Ten `technical.indents.view/create/edit/delete/submit/cancel/export/import/check/approve` grants use work-order
project scope for assigned and creator for own/department. View/export default to work-order staff plus Supply
Chain/storekeeper; writers to Admin/Operations/Technical office/Project manager. Technical office checks within
assigned projects; Operations approves. Every action also requires WO view, PR view and all copied materials.
Shared review intersects view and the current step action; self-review is prohibited. Files freeze on review;
imports require edit and import; exports intersect view/export. Linked store vouchers also intersect indent
visibility independently of warehouse/material/cost permissions, so Finance users need explicit WO/indent access
for those source documents. Indent progress reveals quantities for its own plan; voucher details remain under
independent store scope. Work orders and Store issues own navigation, with one fallback when both are absent.

## Phase 5.3 — Fabrication documents

Ten `technical.fabrication.*` grants: view/create/edit/delete/submit/revise/export/import/check/approve.
Assigned uses the work-order project, own/department the creator. Every action intersects WO view, all source
material visibility and optional PO visibility. Generation additionally requires product access and complete
rule-material visibility; hidden rules cannot silently produce an incomplete document. Imports require import
and edit; exports require export and view. Files/search/lists/approvals use the same scoped identity. Requesters
cannot self-review; Technical review and Operations approval freeze instructions/files. Product cut rules reuse
product view/edit/import/export grants and material scope. No duplicate sidebar entry is added.

## Phase 5.4 — Production

Seven grants: production.view/assign/record/labels/export/import/approve_late. Assigned uses WO project
membership; own/department uses the WO creator conservatively. Every source/action/export intersects WO and
output view and production view. Label batches additionally intersect batch-creator scope and every item's
source/action scope. Production Manager/Supervisor, Operations and Admin record/assign/print/import; readers
include Technical/Project/Site/Store staff. Independent late approval is Operations/Admin, never requester.
Unstarted unlabelled assignment release uses assign plus reason; physical history cannot be edited/deleted.
Labels is the print authority; ordinary list exports use export. Imports require import and assign.


## Phase 5.5 delivery permissions

`delivery.view/create/edit/delete/submit/receive/approve_dispatch/approve_receipt/export/import` independently
intersect note view, source WO view and every output view. Receipt actions also intersect report creator/project
scope. Assigned uses live project owner/managers/membership; own/department use creator. Even empty draft lists
require global WO/output view. Files, PDFs, list exports, approvals, search and dashboard obey the same scopes.
Admin/Operations/Production prepare notes; Admin/Operations/PM/Site record site reports; Admin/Operations/PM
review dispatch and site reports independently. PM/Site/Technical/Production Supervisor defaults are assigned.
Core prevents requester self-approval. Signed scans required at submission/finalization; pending and posted
files fixed. Rejection/withdrawal restores draft, with selections retained. Imports require import AND edit;
CSV/XLSX/PDF require independent export scope. All writes are audited. No extra sidebar if Work orders or
Production progress is accessible. See Delivery/README.md.

## Phase 5.6 installation and handover

`site_work.view/create/edit/delete/record/approve/approve_late/export/import` are independent grants.
Admin/CEO/Operations/PM/Site/Technical/Production Manager view/export; Admin/Operations/PM/Site prepare and
record. Admin/Operations/PM inspect; Admin/Operations provide the additional late review. PM/Site/Technical
use assigned scope. Requester cannot approve; late normal review does not replace the Operations step.

All saved-record actions intersect record view/action, project view, delivery/WO/output view and every source
acceptance report's scope. Handover also intersects the entire source installation's visibility, including its
other units' evidence. Export, import and approval permission alone never bypass sources. Files/search/lists/
approval links reuse the same scope. New project choices use project ownership/assignments before a record
exists. Final coverage checks all physical project units, never a permission-filtered subset. Navigation opens
from Projects/Delivery notes, with one fallback only when neither is accessible. See SiteWorks/README.md.

### Phase 6.1 employees and employment contracts

hr.employees.view/create/edit/delete/export/import/view_private and
hr.contracts.view/create/edit/delete/sign/export/view_salary are registered. HR/Admin write; CEO additionally
reads/exports metadata. Own = linked employee user; assigned = that user or reporting manager; department =
employee department. All action/export scopes intersect view; contracts additionally intersect employee view
and contract view/action. Creates/updates cannot move records outside their write/view scope.

Private national identity/employee documents require all-scope view_private. Salary, contract notes, all
contract papers/PDFs and contract writes require all-scope view_salary; narrower sensitive grants deliberately
show nothing. Those grants still require record scope. Lists/exports contain metadata only. Search excludes
identity/salary. Audit masks private fields conservatively; file callbacks repeat scope and freeze signed
papers. Ordinary contract signing records an already signed scan with reason and actor, without approval or
payroll effects. Employees owns navigation; contract pages/import have no duplicate sidebar. HR activity metadata authority is implemented in 6.3 below and is independent of HR CRUD.

### Phase 6.2 resignation permissions and review boundaries

hr.resignations.view/create/edit/submit/finance/approve/delete/export/documents are separate scoped keys.
Own = employee.user_id, assigned = login or reporting manager, department = employee department. Clearance
view does not require employee-register view; Finance can receive only clearance metadata. Creation/editing
terms also intersects employee view/write scope. Default Finance manager: view/export/documents/finance;
HR: view/create/edit/submit/approve/delete/export/documents. Sensitive documents require ALL plus record view;
scoped export independently intersects view. Lists/search omit reasons/settlement notes, audit redacts them
without document access. Two file owners enforce HR-edit versus Finance management and freeze on confirmation.

Finance confirmation is performed by neither creator nor departing employee, covers five explicit declarations
and requires both signed scans. A different submitter requests employee_resignation shared approval. Final HR
actor differs from requester, Finance confirmer and employee, needs scoped approve and document access, and
cannot finalize before last working day. Withdrawal/rejection resets Finance confirmation. Current source
checks cover full linked records, showing counts only regardless of financial scope. HR cannot disable any
full-access account; administrators first remove its role using existing last-active-super guard. Cleared
accounts cannot reactivate. No automatic payroll, cash or settlement entries.

### Phase 6.3 read-only HR activity and operational reports

hr.activity.view_all and hr.activity.export select cross-module accountability metadata only, not raw audit
payloads or implicit module view. This intentionally narrows the early read-everything shorthand: seeing who
acted does not grant document contents, salary, finance values or mutation rights. Existing system.audit.view
is independent and unchanged. Default HR/Admin; own follows actor, department follows actor's current department,
assigned conservatively follows own; filter options share view scope. Export intersects view/export scopes.

dashboard.kpis.view/export defaults support role summaries based on existing source permissions, never role
name bypass. Every current indicator reuses source list joins/base scopes; source and report view intersect.
Exports additionally need source export key/scope and report export scope. Own report scopes follow source
creator except HR uses employee login; unsupported department/assignment relationships conservatively follow
owner. Finance indicators require source view, reports view and balance rights; source export separately required.
Explicit denies and expired overrides remain enforced. No salary/money values in cards/report/export.
Both pages open from Dashboard; Employees also links activity. No new sidebar entry, approval or mutation endpoint.

## Workflow review additions (10 October 2026)
purchases.po.collect defaults to system_admin, supply_chain_manager and purchasing; action scope intersects ordinary PO view scope. It grants pickup assignment/collection/unused-draft deletion and management of draft pickup evidence, without granting PO prices. Pickup evidence reads follow scoped PO view. MTO approval links use technical.mto.edit plus scoped technical.submittals.view for selections; restricted existing links remain preserved and their titles stay hidden. Signed-contract/material-handover eligibility checks expose no contract values, stock costs or unrelated source documents.

---

## Finance workflow extensions — 9 November 2026

- Finance setup uses `gl.accounts.view/create/edit`, company-wide. Journal and report grants remain
  company-wide and should be assigned only to Finance.
- `finance.client_advances.view/create/edit/submit/approve/reverse/apply/export`: default CEO/Finance
  manager/Accountant; approve/reverse default CEO/Finance manager. Intersect live project visibility,
  receivable-value access, account access and `finance.view_balances` for all read/export paths.
- `finance.statements.view/create/edit/submit/approve/reopen/export`: same operational defaults;
  approve/reopen default CEO/Finance manager. Intersect account scope and balance visibility.
- Existing `contracts.view/edit/sign` scopes cover priced terms; existing IPC approval/certification grants
  remain in force. Site-derived proposals additionally require `projects.items.view`.
- Custody keeps existing grants and budget scope. Login holder and linked employee holder cannot approve
  their own funding or transfers. Finance-party roles do not grant logins or system permissions.
- New approval types enforce independent review; amounts, evidence, direct downloads and audit changes
  retain the live financial scope checks. Menu parent suppression is only presentation, never authorization.
