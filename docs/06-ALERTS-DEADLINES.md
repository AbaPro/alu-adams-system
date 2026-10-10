# 06 · Alerts, Deadlines & Notifications

## 1. How it works

```
 event (save/approve/receive…) ──► Notify::event()  ──► notifications (bell) + mail_queue
 cron alarms:scan every 15 min ──► rules from module manifests ──► alarms (deduped) ──► notifications
 cron alarms:escalate hourly   ──► unacknowledged critical / overdue approvals ──► next level
 cron digest:daily 07:00       ──► one email per user: due today, overdue, waiting for my approval
```

- **Events** are immediate ("PO-2026-0107 needs your approval").
- **Alarms** are *conditions* checked by cron ("cheque 100234 due in 2 days"). Each has a `dedupe_key`
  (`cheque_due:100234:2d`), so users get it **once per threshold**, not every 15 minutes. An alarm resolves
  itself when the condition clears.
- **Severity**: `info` (bell only), `warning` (bell + email if the user's preference allows), `critical` (bell +
  email always + escalates if not acknowledged).
- **Recipients** are defined by role and relation (project manager of the project, creator, custodian…), and can
  be adjusted in Settings → Notifications.
- Reminder offsets (e.g. `[7, 3, 1, 0]` days before) are settings, per alarm type.
- Users control in-app/email per type in their profile, except `critical`, which can't be muted.

Materials stores minimum stock/reorder thresholds from Phase 1.4. Phase 3.7 activates A5 against initialized
inventory available-stock balances; no low-stock alarms are inferred from missing stock data.

## 2. Alarm catalogue

| # | Alarm | Condition | Default severity | Recipients | Source |
|---|-------|-----------|------------------|------------|--------|
| A1 | **Budget warning** | Budget line consumption ≥ `warn_pct` (default 80%) | warning | PM, Finance, Supply Chain Mgr | notes |
| A2 | **Budget exceeded / blocked** | Transaction would exceed 100% → blocked, extension requested | critical | PM, Operation Mgr, Finance Mgr, CEO | notes |
| A3 | **Budget extension pending** | Approval waiting > N hours | warning → escalate | Approvers | notes |
| A4 | **Safe/bank below minimum** | Balance < `min_balance` | critical | Finance Mgr, custodian | notes |
| A5 | **Minimum stock** | Available < material `min_stock` | warning | Storekeeper, Supply Chain Mgr | notes |
| A6 | **Cheque due** (issued) | `due_date` in 7/3/1/0 days, unpaid | warning → critical on the day | Finance | notes |
| A7 | **Received cheque due** | Due → deposit reminder; bounced → critical | warning/critical | Finance, Commercial Dir. | notes |
| A8 | **Vendor bill due** | `due_date` approaching / overdue | warning/critical | Finance | notes |
| A9 | **Client invoice overdue** | Not collected by due date | warning | Commercial Dir., Finance, PM | workflow |
| A10 | **Progress billing (مستخلص) submission due** | `submission_due_at` approaching / missed | warning/critical | PM, Commercial Dir. | notes |
| A11 | **Project stage due / overdue** | `project_stages.due_at` | warning/critical | Stage owner, PM | notes ("due dates are important") |
| A12 | **Late completion needs approval** | Stage/doc completed after due date | info → approval | Approver | notes |
| A13 | **Contract ending** | `end_date` within N days, no extension | warning | Commercial Dir., PM | notes |
| A14 | **Quotation expiring** | `valid_until` near, still "sent" | info | Estimation, Sales | workflow |
| A15 | **Submittal response overdue** | Consultant hasn't responded by `response_due_at` | warning | Technical Office | workflow |
| A16 | **MTO line required date** | `required_date` near and PO not yet received | warning | Procurement | MTO |
| A17 | **RFQ response overdue** | Vendor quotes missing by due date | info | Purchasing | workflow |
| A18 | **PO delivery late** | `expected_delivery_at` passed, not fully received | warning | Purchasing, PM | workflow |
| A19 | **WO delivery/installation date** | `expected_delivery_at` / `expected_installation_at` near, units not ready | warning | Production Mgr, PM | WO |
| A20 | **Delivery note not received on site** | DN dispatched > N hours, not confirmed | warning | PM, Production Mgr | workflow |
| A21 | **Delivered > budgeted/MTO qty** | Over-delivery for a project item | warning | PM, Operation Mgr | notes |
| A22 | **Custody (عهدة) not settled** | `settle_by` passed | warning → critical | Holder, Finance | notes |
| A23 | **Approval waiting too long** | Any step older than its SLA | warning → escalate | Approver → their manager | notes |
| A24 | **Missing scan** | Document posted without a required attachment (if allowed as a draft) | warning | Creator | notes |
| A25 | **Asset maintenance / warranty** | `next_maintenance_at` / `warranty_until` near | info | Asset custodian | list #6 |
| A26 | **Employee contract ending** | `end_date` near | info | HR | notes |
| A27 | **Resignation clearance open** | Last working day near, checklist incomplete | warning | HR, Finance | notes |
| A28 | **Blocked IP / brute force** | Rejected IP or N failed logins | critical | System Admin, CEO | notes |
| A29 | **Locked-record edited** | Any `edit_locked` action | info | Record owner, dept manager, HR (digest) | notes |
| A30 | **Cheque book running out** | Unused leaves ≤ N | info | Finance | notes |
| A31 | **External processing overdue** | Dispatched order has outstanding units past expected return | warning | Active users whose processing/store/vendor/all SKU scopes allow the order | Drive, Phase 3.9 |

## 3. Deadlines in the UI

- Every list with a due date has the **deadline chip** (doc 03) and a quick filter: *Overdue · Today · This
  week*.
- Dashboard widget **"My deadlines"**: the next 14 days across all modules the user can see, plus a calendar view.
- Project page: a Gantt-like strip of `project_stages` (planned vs actual).

## 4. Channels

| Channel | Phase |
|---------|-------|
| In-app bell (polls every 60s, cheap endpoint) | 0 |
| Email via SMTP queue | 0 |
| Daily digest email | 0 |
| WhatsApp / SMS | later (pluggable channel interface in `Notify`) |
| Browser push | later |

## Implemented asset rules (A25, Phase 1.6)

`asset_maintenance_due` and `asset_warranty_ending` run through the existing 15-minute scanner. Reminder
settings are `assets.maintenance_reminder_days` (7/1/0) and `assets.warranty_reminder_days` (30/7/1/0).
Each due date/interval/custodian notifies once; missed scans catch the closest eligible interval. Maintenance
becomes a warning after due date; expired warranty reminders resolve. Retired/lost/deleted assets are excluded.
Changing/clearing dates or completing service resolves stale conditions on the next scan. Empty settings
turn the rule off. Valid offsets are whole days 0–365; other entries are ignored.

Recipients are the active custodian with permission/scope to view the asset, or, if unassigned, its creator
and authorized asset editors. Unauthorized/inactive custodians receive no record details. Standard in-app
notifications, preferences and email queue apply. Logging the latest completed maintenance with next due
date updates the asset schedule and audit trail; historical services do not replace its current date.

## Quotation expiry (A14, Phase 2.2)

`quotation_expiring` watches sent revisions at `quotations.reminder_days` intervals (default 7/3/1/0).
Whole-day offsets 0–365 are allowed; invalid entries are ignored and empty disables reminders. Eligible
recipients are active sales owner, assigned estimator and quote creator whose quote view permission/scope
allows the revision. Explicit denies are respected. Revision/date/interval/recipient keys deduplicate alerts.
The hourly `quotations:expire` job marks expired sent revisions expired with audit/search updates; obsolete
conditions resolve in the existing 15-minute alarm scanner. Superseded/accepted/rejected offers do not remind.
Client acceptance checks validity immediately, independently of cron timing. Estimation stage deadline
completion/late approval and dashboard integration follow Phase 2.5.

## Contract reminders (Phase 2.3)

A13 (`contract_ending`) uses signed contracts' effective end dates and
`alarms.reminder_days.contract_end` (default 60/30/7 days). The normal alarm scanner runs this rule.
Recipients are active commercial directors, the current project manager and contract creator, each checked
against current contract view grants, overrides and scope. No inaccessible contract is included. Keys include
contract/date/reminder interval/recipient set; repeated scans deduplicate. Approved time extensions use the
new end date and automatically resolve obsolete reminders. Pending proposals leave reminders active because
they have not changed the legal term. Draft contracts and dates outside the configured window do not alert;
post-end escalation belongs to the later stage/deadline workflow.

## Budget alarms (Phase 2.4)

A1 (`budget_warning`) checks approved lines' effective quantity and amount independently against their saved
warning percentage (default `budget.warn_pct`, 80). Consumption follows `budget.count_committed`. Keys include
line/effective limits/recipients; repeated scans deduplicate and sufficient approved extensions resolve warnings.
A2 (`budget_blocked`) tracks deduplicated rejected source allocations, preserves no over-limit consumption, and
raises critical alarms. The scanner recomputes the attempted replacement allocation against current limits and
usage; increased approved capacity/releases resolve it. Source cancellation explicitly clears its attempts.
Top-level service calls record blocks after rollback; source modules with an outer transaction must call the
block-recording service after rolling back. Purchase-request commitments are integrated in Phase 3.4; PO/payment fulfillment follows later phases.

Recipients are active current project managers, budget creators and Finance/Supply Chain/Operations/CEO roles,
filtered by live budget view permission, user overrides and scope. No inaccessible budget is notified.
A3 pending extension/SLA reminders use the existing generic overdue approvals rule; decision/withdrawal resolves
that condition. Tests synchronize private fixture rules only and do not run all live alarms or send mail.

### Implemented stages and dashboard (Phase 2.5)

A11 `project_stage_due` watches incomplete stages on active projects. Upcoming offsets default to 7/3/1/0
and produce warnings; overdue stages produce critical reminders until completed. Empty offsets disable
advance reminders only. Recipients are active stage owner/PM with current view permission, user overrides
and live scope. Keys include stage/date/window/recipients; completion resolves the alarm on the next sync.
Late completion remains incomplete until Operations approval, and cannot be backdated through form input.

Dashboard My deadlines now aggregates manifest `deadlines` providers: open stages, estimation deadlines,
approved/sent quotation validity, signed contract ends, active asset maintenance/warranties and approval
steps awaiting the current user. It includes overdue records and the next 14 days; a calendar view is inside
the dashboard. Completed stages and inaccessible records are excluded; expired warranties are excluded.
Project details show planned versus actual stage intervals. No separate calendar sidebar page is needed.
Future modules can register scoped deadline providers as their workflows are implemented.

## Consultant response reminders (A15, Phase 3.1)

A15 warns when a current submittal on an active project is submitted or awaiting late response approval and
its DATE response deadline is before today. The deadline includes the full due date. Pending late approval
remains unanswered; a finalized consultant decision resolves the alarm. Authorized creator, project manager,
Operations manager and assigned technical-office members receive notifications, filtered by active users,
explicit denies and live view scopes. Identity includes revision, deadline and recipient set for deduplication
and reassignment synchronization. Dashboard list/calendar providers show scoped upcoming (14 days) and overdue
responses. Core approval SLA reminders cover internal and late-response review. Tests synchronize private
fixtures only and never send SMTP or scan unrelated business alarms.

MTO (Phase 3.2) uses core approval SLA reminders for technical check and Operations approval. Line required
dates record planned material demand and must be current/future when requesting review. Actual supply/receipt
and overdue action handling belongs to the forthcoming purchase request/order/receiving workflows; MTO alone
does not claim receipt or fulfillment and creates no stock alarms.

Phase 3.3 opening stock reviews use core approval SLA reminders. Counts record observation dates rather than
receipt deadlines. Minimum-stock A5 and receiving/issue deadlines remain in the later supply workflows; the
foundation does not activate incomplete stock alarms before goods receiving/reconciliation is implemented.

Phase 3.4 purchase-request submission now posts budget commitments through the budget service. A1 warnings
and A2 blocked-source attempts therefore include actual purchasing demand; source rollback precedes recording
the block. Revised/cancelled allocations clear obsolete attempts; rejection/withdrawal release capacity.
The existing generic approval SLA covers Supply Chain review. Required dates are retained from the MTO;
actual supply/receipt A16 reminders await PO/GRN fulfillment so a purchase request does not claim delivery.


Phase 3.5 activates A17 (rfq_response_overdue): each outstanding invitation on an open RFQ for an active
project alerts after the whole local response due day. Submitted responses or explicit supplier declines
clear that invitation; recording a draft or pending late response does not clear a missing first response.
Creator and project responsible staff receive only authorized scoped notifications; explicit denies apply.
Keys include RFQ, invitation, due date and recipient set. Closing/cancelling/selection ends RFQ reminders.
Scoped dashboard providers include outstanding responses due within 14 days and overdue responses. Late
supplier recording requires justification and separate second-person Supply Chain approval, preserving
server request time; paper dates do not bypass it. Approval SLA uses the existing core engine. Tests inspect
provider results for private fixtures and never globally scan alarms or send SMTP.


## Phase 3.6 implemented: ordered material and delivery reminders

A16 now tracks unreceived lines on approved/partially_received purchase orders for active projects. Required
material dates use purchases.po.material_reminder_days (default [7,3,1,0], whole days 0–365); overdue lines
remain active. This phase covers ordered material, not unsourced MTO demand. A18 warns for past expected
order delivery with outstanding quantity. Dashboard deadlines list delivery within 14 days and overdue.
Cancellation or complete receiving clears these providers; Phase 3.7 will update received_qty through GRNs.
Recipients include authorized project staff/creator, current receiving manager and Supply/Finance staff, filtered
by live view scope and explicit denies. Dedupe includes source, date, bucket and recipient set.

purchase_order.approved notifies warehouse and finance after final approval (email default false). Purchase
order approval uses the core overdue-step SLA. Tests inspect fixture providers without global scans or SMTP.


## Phase 3.7 implemented: minimum available stock

A5 scans existing stock_balances only, for live warehouses and active materials with min_stock>0. Available
(on_hand-reserved) below min_stock warns; equality or recovery resolves. Missing stock data never infers zero.
Recipients are authorized current warehouse managers, Storekeepers and Supply Chain, plus full-access
administrators, intersecting live material and inventory scope/explicit denies. Dedupe includes balance,
threshold and recipient set. Reorder thresholds are informational; no automatic PO is generated.
GRN accepted quantities update PO received_qty and resolve completed A16/A18 and dashboard delivery deadlines.
Rejected material remains outstanding. Physical count corrections use core pending-approval SLA reminders.


### A4 implementation (Phase 4.1)

`minimum_account_balance` scans only approved-opening, active accounts with balance < min_balance and live
active linked banks. Critical recipients are Finance Manager, super-user or current custodian, each with live
account/balance permissions and matching scopes; explicit denies revoke alerts. Account/threshold/recipient
identity forms the dedupe key. Balance reaching the threshold, deactivation or lost permissions resolves the
condition on the next scan. Uninitialized accounts do not imply known zero. Critical in-app/email rules apply.


### A6 / A7 / A30 implementation (Phase 4.2)

Cheque due provider covers issued/received/delivered/deposited at configured reminder windows; today/overdue is
critical, advance warning. Bounced cheques remain critical until approved resolution; final clearance/cancellation/
resolution removes due condition. A30 info fires when blank leaves <= configured count on open books of active
accounts. No blank/draft cheques imply a payment due. Financial obligations still remind on inactive accounts.
Live Finance/account custodian recipients need cheque-view and balance permissions with matching scopes; received
cheques may also notify Commercial Director only with explicit grants. User denies/inactivity revoke recipients.
Entity/date/window/recipient keys deduplicate independently. Dashboard deadlines use current user scope. Isolated
rule tests verify notification dedupe/resolution without scanning unrelated conditions or sending SMTP. Finance A4
now returns the core-required `key`, so separate low-balance accounts no longer collapse into a single alarm.

Phase 4.3 transfers use the existing pending-approval SLA and overdue approval reminders. No new transfer
execution date alarm is introduced: transfer dates are historical document dates, not scheduled bank jobs.

### Implemented vendor bill reminders (Phase 4.4)

A8 `vendor_bill_due` scans approved/partially_paid bills at configured 7/3/1/0-day windows and each overdue day.
Today/overdue is critical; advance reminders are warnings. Draft/pending/fully paid bills do not alert.
Recipients are active CEO/Finance Manager/Accountant users with current bill-view and independent balance
scopes; explicit denies revoke delivery, and owner/project membership is checked. Keys include entity, due
date, reminder window and recipient set. Payment completion resolves due conditions; approved reversal
reopens liability and reminders. Dashboard deadlines show scoped unpaid bills due within fourteen days.
Payment approvals/reversals also use existing approval SLA reminders; project overrun uses existing A2.

### Implemented custody overdue reminder (Phase 4.5)

A22 custody_overdue scans open/partially_settled approved advances with settle_by before today. It is warning
until seven overdue days (configurable), then critical. Daily entity/due date/recipient keys deduplicate scans.
Draft/pending/fully settled advances do not alert. Approved settlement reversal reopens reminders if cash is
outstanding again. Active CEO/Finance Manager/Accountant recipients and the holder need live custody-view
and independent balance scopes; explicit denies and account ownership/custodian changes revoke recipients.
The holder gets no automatic permission elevation. Dashboard deadlines show scoped outstanding advances
due within fourteen days. Pending advances, settlements and reversals use existing approval SLA reminders;
project submission overruns preserve A2 evidence after outer rollback. Settlement after its due date still
requires the same independent Finance approval and scanned evidence.

## Client invoice and IPC submission reminders (Phase 4.6)

A9 client_invoice_due scans approved/partially collected invoice balances. A10 ipc_submission_due scans draft,
pending and ready IPC submission dates, including scheduled future periods. Default reminder windows 7/3/1/0
catch the nearest eligible missed interval; due or overdue is critical. Paid invoices and submitted/certified/
rejected IPCs stop reminding. Empty offsets disable the relevant rule; only whole days 0–365 are accepted.
Live authorized Finance/Commercial/PM recipients require operation view and independent receivable values,
respect explicit denies and current project assignment. Date/window/recipient keys deduplicate alarms; existing
scanner handles resolution, preferences, queue and escalation. Dashboard deadlines include outstanding dates
through the next fourteen days. Actual IPC submission keeps server time, so late submission stays evident.

Phase 3.9 implements A31 via external_processing_overdue. Only sent orders are outstanding; accepted returns and
confirmed scrap complete them when all line quantities are accounted for. Dedupe key includes order/due date/live
recipient set. Completing the order resolves the condition. The dashboard includes accessible outstanding orders
within 14 days; drafts and pending dispatch approvals are excluded. No price is included in reminder text.

Phase 5.4: production assignments feed scoped dashboard deadlines from the WO expected delivery date until
ready. A12 late completion uses independent production.approve_late Operations approval and core approval
notifications/overdue review reminders; completed_at preserves the original server request time. Project-stage
A11 reminders remain the overall project production reminder, without a duplicate production alarm family.


Phase 5.5 implements A20 as `delivery_unreceived`. Dispatched/disputed deliveries trigger after
`delivery.receiving_hours` (24 default), excluding fully received and unposted notes. Live recipients require
independent note/WO/every-output view scopes; explicit denies and project membership apply. Recipient-set keys
deduplicate; full acceptance/deletion/inaccessibility removes the condition through the shared scanner. No
prices appear. Scoped dashboard deadlines use expected site arrival through fourteen days. Dispatch and site
report pending reviews reuse core approval SLA alarms. Disputed units remain outstanding until a new signed
acceptance is independently approved.

Phase 5.6 extends A19 dashboard coverage with installation deadlines: unfinished installation/handover records
use min(header due date, selected unit due dates); installation unit snapshots use an earlier source WO
expected_installation when present. Accepted site units with a WO installation date and no active installation
claim appear individually as Installation not planned. A claim suppresses that unit reminder in favor of the
plan deadline. Dates within 14 days, including overdue dates, are scoped across project/output/WO/delivery/
acceptance/site access. No WO date means no unplanned reminder; the eventual plan still requires a due date.
These are dashboard entries, not a new notification-alarm provider. A11 stage-plan alarms and shared pending
approval SLA remain in force. A20 retains delivery/site-receiving scope. Inspection submitted after the earliest
applicable date needs normal independent review plus Operations late review, retaining the server request time.

Phase 6.1 implements A26 as employee_contract_ending: active employees' signed fixed terms ending today through
hr.contract_reminder_days (30 by default). Employee AND contract recipient scopes must allow the record;
inactive users, explicit denies and expired grants are excluded. Alerts contain reference/end date, no salary.
Keys retain contract/end/recipient identity for deduplication. Indefinite, draft and already expired contracts
are excluded. Dashboard shows signed expiries within 14 days using the same reader scopes. A27 resignation
clearance is implemented in Phase 6.2 below. HR activity and KPI dashboards are implemented in 6.3 below.

### Implemented A27 — incomplete resignation clearance (Phase 6.2)

Draft/pending exits with last_working_day <= today+7 days (overdue included) notify active scoped
hr.resignations.view readers. Own/assigned/department/all, explicit overrides/denies and current recipient
set apply; dedupe key includes record and recipients. No identity/financial amounts in message. Cleared
records disappear and the alarm engine resolves their condition. Dashboard provider uses viewer clearance
scope and today+14-day window, includes overdue incomplete exits and links the protected record.

### Phase 6.3 operational overview

Current workload counts supplement existing Dashboard deadlines; they do not create a second alarm or
notification engine. Employment-expiry KPI is fixed at today..today+30 days, independently of A26 setting
and Dashboard's 14-day deadline window. Finance overdue counts use due < server CURRENT_DATE. No new jobs.
