# 07 · Settings Catalog

Everything here is editable in **Settings** (permission `system.settings.manage`). Each change is stored in
`settings_history` with who/when/why. Values are typed (`string`, `int`, `decimal`, `bool`, `json`, `list`,
`secret`, `file`). Read in code with `setting('finance.vat_rate')`. Modules can add their own settings via their
manifest, and they appear automatically on the page under their group.

Secrets (SMTP password, S3 keys) are stored encrypted with the `APP_KEY` from `.env` and are never shown again
after saving.

| Group | Key | Default | Notes |
|-------|-----|---------|-------|
| **Company** | `company.name` | ALU ADAMS | Used on PDFs |
| | `company.logo` | logo.png | Upload |
| | `company.address`, `company.phone`, `company.email` | — | |
| | `company.tax_card_no`, `company.commercial_register_no` | — | Printed on documents |
| **Localization** | `app.default_locale` | `en` | English only for now; translation-ready |
| | `app.timezone` | `Africa/Cairo` | |
| | `app.date_format` | `d-M-Y` | Matches "21-Sep-2026" on current sheets |
| | `finance.currency` | `EGP` | |
| | `finance.vat_rate` | `14` | Used on MTO ACC lines, POs, invoices |
| | `finance.decimal_places` | `2` | |
| **Numbering** | `numbering.mto`, `numbering.wo_al`, `numbering.pr`, `numbering.po`, `numbering.grn`, `numbering.dn`, `numbering.ipc`, `numbering.pv`, `numbering.unit_code` | See doc 04 | Tokens: `{project} {zone} {yyyy} {yy} {mm} {seq:n}` |
| **Budget** | `budget.warn_pct` | `80` | Default per line |
| | `budget.block_at_pct` | `100` | Hard block |
| | `budget.count_committed` | `true` | Count POs (committed), not only payments |
| **Approvals** | `approvals.po.thresholds` | ≤50,000 Supply; ≤250,000 Supply + Finance; higher + CEO | JSON `max`/`steps` tiers; VAT-inclusive total |
| | `approvals.payment.thresholds` | similar | |
| | `approvals.step_sla_hours` | `24` | Before escalation |
| | `approvals.edit_locked_requires_second_person` | `{"cheques":true,"payment_vouchers":true}` | Per document type |
| | `justification.min_length` | `15` | Characters |
| **Deadlines & alarms** | `alarms.reminder_days.cheque_due` | `[7,3,1,0]` | Per alarm type |
| | `alarms.reminder_days.ipc_submission` | `[7,3,1]` | |
| | `alarms.reminder_days.contract_end` | `[60,30,7]` | |
| | `alarms.dn_unconfirmed_hours` | `24` | |
| | `alarms.custody_default_days` | `30` | Default `settle_by` |
| | `alarms.cheque_book_low_leaves` | `5` | |
| | `notifications.digest_time` | `07:00` | |
| | `notifications.recipients.<alarm>` | per doc 06 | Role list per alarm |
| **Inventory** | `inventory.default_warehouse_id` | — | |
| | `inventory.allow_negative_stock` | `false` | |
| | `inventory.costing_method` | `average` | |
| **Uploads** | `uploads.max_mb` | `20` | |
| | `uploads.allowed_types` | `pdf,jpg,jpeg,png,webp,xlsx,docx,dwg` | |
| | `uploads.required_scan` | `{"cheques":"on_issue","transfers":"on_post","payment_vouchers":"on_post","goods_receipts":"on_post","delivery_notes":"on_receive","vendor_bills":"on_post","contracts":"on_sign"}` | "All papers should be scanned docs" |
| **Storage** | `storage.driver` | `local` | `local` / `s3` |
| | `storage.s3.bucket`, `.region`, `.key`, `.secret`, `.endpoint` | — | Secret. Endpoint enables S3-compatible stores (Wasabi, R2) |
| **Mail** | `mail.host`, `mail.port`, `mail.username`, `mail.password`, `mail.encryption`, `mail.from_address`, `mail.from_name` | — | cPanel mailbox |
| **Security** | `security.ip_whitelist_enabled` | `true` (prod) | |
| | `security.ip_whitelist` | managed list | Separate table, edited here |
| | `security.trusted_proxies` | `[]` | |
| | `security.session_idle_minutes` | `60` | |
| | `security.max_failed_logins` | `5` | |
| | `security.password_min_length` | `10` | |
| | `security.require_2fa_roles` | `["ceo","finance_manager","system_admin"]` | |
| **Lists & export** | `lists.default_page_size` | `25` | Choices 25/50/100/250 |
| | `exports.max_rows_sync` | `5000` | Bigger exports run in the background |
| | `exports.retention_days` | `7` | |
| **Lookups** (editable lists) | material categories, finishes, units, systems, expense categories, project stage templates, asset categories, rejection reasons | seeded | Each is a small CRUD under Settings → Lookups |

Phase 1.1 implements departments, units, finishes, systems, material categories, asset categories and warehouses
under Settings → Lookups. Access uses separate `lookups.view/create/edit/delete/export/import` permissions;
lookup changes use the record audit history. Units and categories are seeded; finishes, systems and warehouses
await company data. Expense categories, stage templates and rejection reasons follow their owning modules.

Phase 1.2 adds `vendors.categories` (list, under Vendors; default Aluminium/Glass/Accessories/Steel/Services/Other)
and `numbering.vendor` (string, under Document numbering; default `V-{seq:4}`). Vendor codes are generated when
omitted. Supplier approval uses the separate `vendors.approve` permission and a recorded justification.

Phase 1.3 adds `numbering.client` under Document numbering (default `CL-{seq:4}`). Blank codes are generated;
manual codes must be unique among active clients. Editing with a blank code preserves the existing code.

Phase 1.6 adds `numbering.asset` under Document numbering (default `AST-{seq:4}`). Blank new asset codes
are generated; blank codes on edit preserve the existing code. Under Deadlines & alarms,
`assets.maintenance_reminder_days` defaults to `[7,1,0]` and `assets.warranty_reminder_days` to `[30,7,1,0]`.
These are whole days before the due date (0–365); invalid entries are ignored and empty lists disable the
respective rule. Overdue maintenance remains active; expired warranty reminders resolve.

Phase 2.2 adds `numbering.lead` (`L-{seq:4}`), `numbering.quotation` (`Q-{yyyy}-{seq:4}`), and
`quotations.reminder_days` (alarm settings, default `[7,3,1,0]`; whole days 0–365, empty disables).
Quotation forms use `finance.vat_rate` as their initial VAT default; saved revisions retain their own rate.
Commercial approval uses the registered quotation approval type and the existing approval SLA setting.

Phase 2.3 adds `numbering.contract` (`CON-{yyyy}-{seq:4}`),
`alarms.reminder_days.contract_end` (`[60,30,7]`, whole days 0–365; invalid entries ignored, empty disables),
and `contracts.required_documents` (Uploads & storage, default `["contract"]`). Required category keys are
`contract`, `scan`, `drawing`, `document`, `other`; signing checks each category under a contract lock.
BOQ/specifications can use Document with a descriptive filename/note. Empty requirements disable the
signing check; invalid category configuration blocks signing with a settings error. This module-specific
setting implements contract signing requirements; the wider planned `uploads.required_scan` policy is not
yet wired for other business documents. Supporting extension documents are optional before submission and
lock when submitted. New contract forms initially use `finance.vat_rate`; saved terms retain their rate.

Phase 2.4 implements a Budget controls group: `budget.categories` (default aluminium/glass/accessories/steel/
labour/transport/installation/overhead), `budget.warn_pct` (integer 80, 1–100, initial per-line default),
`budget.block_at_pct` (integer 100, service always caps it at 100 even if stored configuration is larger), and
`budget.count_committed` (boolean true). Disabling commitments counts actual totals only; it never disables
actual-consumption limits. With commitments enabled each allocation counts the larger committed/actual lifetime
total, preventing duplicate recognition during fulfillment. Existing approved line warning percentages remain
fixed. Initial budgets and amendments require Finance approval and use the core approval SLA setting.

Phase 2.5 adds `projects.stages.reminder_days` under Alarms, default `[7,3,1,0]`. Whole offsets from 0–365
are accepted by the reminder service; invalid entries are ignored. Empty disables advance reminders but
keeps overdue incomplete-stage alerts. Stage keys use the existing project stage register; stage-template
management remains a later enhancement. Late completion uses a fixed Operations approval chain and the
core justification minimum length and approval SLA settings.

Phase 3.1 adds `numbering.submittal` (default `SUB-{project}-{yyyy}-{seq:4}`),
`technical.submittals.required_documents` (Uploads & storage, JSON type/category map; defaults shop_drawing:
[drawing], sample: [photo], material_approval: [document], calc: [document]), and
`technical.submittals.required_response_documents` (list, default [document]). Required evidence categories
are checked under the current revision lock. Empty lists disable that evidence requirement; invalid category
configuration blocks the transition with a settings error. Core justification minimum and approval SLA apply;
internal check/Operations and late-response Operations approval chains are fixed in the module manifest.

Phase 3.2 registers numbering.mto (default `{project}/{yy}/{seq}`) and
technical.mto.required_documents (Uploads & storage, list, default [document]). Empty disables that evidence
check; a missing/invalid category blocks review. Initial VAT defaults from finance.vat_rate; saved revisions
retain their rate. Internal check then Operations chain is fixed; core justification and approval SLA apply.

Phase 3.3 registers inventory.opening.required_documents (Uploads & storage list, default [document]). Empty
disables the evidence requirement; missing/invalid categories block review. Core justification minimum and
approval SLA apply. Warehouse choices are explicit and scoped; default_warehouse_id is not used to bypass
selection. Foundation always blocks over-reservation and exposes no negative-stock posting; the planned
allow_negative_stock setting does not override these safeguards.

Phase 3.4 registers numbering.pr (default `PR-{yyyy}-{seq:4}`) and purchases.pr.required_documents
(Uploads & storage list, default [document]). Empty disables evidence requirements; invalid/missing categories
block submission. Supply Chain approval is a fixed second-person step. Core justification/approval SLA apply.
Budget estimates use the approved costing basis; budget.count_committed keeps its existing commitment/actual
semantics. Stock checks choose an explicit accessible warehouse and never use settings to bypass stock limits.


Phase 3.5 registers numbering.rfq (default `RFQ-{yyyy}-{seq:4}`), purchases.rfq.required_documents and
purchases.rfq.required_quote_documents (Uploads & storage lists, default [document]). Empty disables the
corresponding evidence check; missing/invalid categories block issuance/submission. RFQ comparison currency
defaults from finance.currency and becomes immutable on issuance; supplier offers inherit it with no exchange
conversion. VAT defaults to zero on an incoming offer and is entered from the supplier paper. Core justification
minimum and approval SLA apply; late-response Supply Chain approval is a fixed second-person step.


Phase 3.6 implements numbering.po (`PO-{yyyy}-{seq:4}`), purchases.po.required_documents (default [document])
and purchases.po.material_reminder_days (default [7,3,1,0], whole days 0–365; empty disables advance reminders,
overdue remains). Approval tiers use increasing max values and a final unlimited tier, each with nonempty
steps containing permission keys purchases.po.approve_supply, purchases.po.approve_finance or
purchases.po.approve_ceo. Role/user overrides are rejected. For example the first tier is
`{"max":50000,"steps":[{"permission":"purchases.po.approve_supply"}]}`. Invalid configuration blocks submission;
submitted steps retain their snapshot. Supplier quotation VAT is copied, not replaced by the global default.
Order currency must equal finance.currency to match the single budget costing currency; no FX conversion.


Phase 3.7 implements numbering.grn (`GRN-{yyyy}-{seq:4}`) and numbering.stock_adjustment
(`ADJ-{yyyy}-{seq:4}`). inventory.grn.required_documents and inventory.adjustment.required_documents default
to [document]; empty disables their evidence requirements, invalid categories block posting/review.
Material min_stock controls A5 against initialized available balances; reorder_qty remains informational.
Supply Chain stock correction approval is a fixed second-person step using the core approval SLA.
Receipt gross unit costs are copied/derived from approved orders; no warehouse price input or FX conversion.


### Phase 4.1 account settings

`numbering.account_adjustment` defaults to `FIN-ADJ-{yyyy}-{seq:4}`. Account currency defaults to existing
`finance.currency`, but each account retains its own immutable currency after financial history begins.
Money is fixed at two decimal places in this phase. Minimum balance is per-account data, not a global setting.
All opening/adjustment submissions require an attachment and a reason; Finance approval has one fixed step.


### Phase 4.2 cheque settings

`alarms.reminder_days.cheque_due` defaults [7,3,1,0]; empty suppresses advance windows but not overdue or bounce.
`alarms.cheque_book_low_leaves` defaults 5 (minimum 0). Cheque serials come from bank papers/book ranges, not global
numbering. Books accept 1–5000 leaves and 1–20 digit serials with preserved padding. All cheque lifecycle approvals
use one Finance step, required reason and scanned evidence; clear/bounce/resolve require fresh bank evidence.
No locked financial terms editing is offered, so the planned generic locked-edit setting cannot bypass immutability.

### Implemented transfer settings (Phase 4.3)

`numbering.transfer` defaults to `TRF-{yyyy}-{seq:4}`. Every transfer requires an attached scan and a
second-person Finance approval; amount and non-negative fees use two decimal places in source currency.
Internal transfers require matching currency and initialized active accounts; no FX, scheduled posting,
overdraft, direct posted edit or direct reversal is exposed. The approval amount includes fees. Bank details
are copied at draft save and checked again before posting; changed details require withdrawal and refresh.

### Implemented payment settings (Phase 4.4)

- `numbering.vendor_bill`: `BILL-{yyyy}-{seq:4}`; `numbering.payment_voucher`: `PV-{yyyy}-{seq:4}`.
- `alarms.reminder_days.vendor_bill_due`: `[7,3,1,0]`.
- `approvals.payment.thresholds`: up to `50000.00` Finance approval; above it Finance then CEO. Exact BCMath
  comparison includes transfer fees; each tier starts with finance.vouchers.approve, permits payment approval
  permissions only, increases strictly and ends with an unlimited tier. Invalid settings block submission.
- Existing finance.currency defines project budget currency; finance.vat_rate provides bill VAT default.
  Currency mismatch is blocked; no FX is performed. Every invoice/payment requires scanned evidence,
  including fresh papers for reversal. Existing budget thresholds and approved extensions remain enforced.

### Implemented advance settings (Phase 4.5)

- numbering.custody defaults `ADV-{yyyy}-{seq:4}`; numbering.custody_settlement defaults `CST-{yyyy}-{seq:4}`.
- alarms.custody_default_days defaults 30 (1–3650), used by new advance due dates.
- alarms.custody_critical_after_days defaults 7 (1–365), measured from the settlement due date.
- Budget categories provide expense choices. A project expense must match its advance's budget category.
  Existing budget thresholds/commitment counting/approved extensions apply; finance.currency is budget currency.
- Every advance, expense, return and reversal requires scanned evidence and second-person Finance review.
  Neither requester nor holder may approve. Original safe/currency and source budget identities stay fixed.
  Safe openings/current funds and current budget limits are rechecked; no overdraft or direct balance mutation.

## Client billing settings (Phase 4.6)

- numbering.progress_billing defaults IPC-{project}-{seq:3}, using the real project code, not its database ID.
- numbering.client_invoice defaults INV-{yyyy}-{seq:4}; numbering.receipt defaults RCPT-{yyyy}-{seq:4}.
- alarms.reminder_days.ipc_submission and alarms.reminder_days.client_invoice_due default [7,3,1,0].
- finance.currency is captured by new contracts and does not change existing contract/billing currency.
  Existing commercial history is EGP. Invoice/receipt account currencies must match; no FX exists.
- Signed contract VAT and retention determine IPC period values. Advance recovery is explicit and cumulatively
  bounded by the contract advance allowance. Independent internal Commercial/Finance approval requires scans;
  client submission/decision and receipt reversal require new evidence. No approval tiers are inferred here.

## Planned from the company Drive (docs 10–11)

| Key | Type | Default | Purpose |
|-----|------|---------|---------|
| `pdf.<type>.form_no` | string | e.g. `QR 012-8 rev.a` (cutting list) | Form number printed in the PDF footer. **Implemented for `pdf.mto.*`** (Settings → Company) |
| `pdf.<type>.version` | string | e.g. `WO.02`, `In.02` | Form version in the title band |
| `pdf.<type>.retention` | string | `Job Completion · Job File / PDG Office` | Retention note in the footer |
| `numbering.*` tokens | — | — | Add `{client}`, `{project}`, `{zone}`, `{discipline}`, `{rev}` so numbers can follow `WO-June-V002-B-MD-AL-01-00` |
| `numbering.store_document` | string | `ST-{yyyy}-{seq:5}` | Implemented shared store issue/return voucher sequence (3.8) |
| `numbering.processing_order` | string | `PRC-{yyyy}-{seq:4}` | Implemented external processing orders (3.9) |


### Store vouchers (implemented Phase 3.8)

| Key | Type | Default | Purpose |
|-----|------|---------|---------|
| `inventory.issues.required_documents` | list | `["document"]` | Required signed evidence categories at submission and final approval |
| `pdf.store_document.form_no` | string | empty | Company voucher footer form number |
| `pdf.store_document.version` | string | `ST.01` | Company voucher title-band version |

### External processing (implemented Phase 3.9)

| Key | Type | Default | Purpose |
|-----|------|---------|---------|
| `numbering.processing_receipt` | string | `PRR-{yyyy}-{seq:4}` | Partial return batch sequence |
| `inventory.processing.required_documents` | list | `["document"]` | Signed dispatch and return evidence categories |
| `pdf.processing_order.form_no` / `.version` | string | empty / `PRC.01` | Dispatch house-frame form identity |
| `pdf.processing_receipt.form_no` / `.version` | string | empty / `PRR.01` | Return house-frame form identity |


Phase 5.1 implements `numbering.work_order` (default `{project}-{zone}-{discipline}-{seq:2}`),
`pdf.work_order.form_no` / `.version`, and `pdf.work_order_output.form_no` / `.version` (default output version
`WO.02`). Revision numbers are stored separately. These replace the planned per-discipline numbering keys.


Phase 5.2 implements `numbering.indent` (default `{project}-{destination}-{seq:2}`; project context is the
work-order number and destination is IDF/IDS), `pdf.indent.form_no` (empty) and `.version` (`In.02`). Destination
has a separate permanent sequence. Quantities are total stock units, so no location multiplier setting applies.
Signed handover requirements reuse `inventory.issues.required_documents`; indent supporting files are optional.

## Phase 5.3 — Fabrication papers

`numbering.fabrication` defaults to `{project}-{type}-{seq:2}`; project context is the permanent WO number,
type is CUT or GLS. Revisions keep the number. `pdf.cutting_list.form_no` defaults to `QR 012-8 rev.a`;
`pdf.cutting_list.version`, `pdf.glass_order.form_no` and `pdf.glass_order.version` default blank. See the
Fabrication manifest for exact settings keys. Kerf (3 mm) and trim at each end (10 mm) are explicit draft
header defaults, not mutable global engineering rules.

Phase 5.4 labels use fixed 100 × 60 mm PDF pages, 1–10 copies per unit and at most 200 labels per batch.
Company name comes from company.name. This phase has no custom label-template editor, printer integration
or mutable production-stage configuration. WO expected delivery controls late completion; server timestamps
and the shared justification minimum apply.


### Phase 5.5 delivery settings

| Key | Default | Purpose |
|-----|---------|---------|
| `numbering.delivery_note` | `DN-{yyyy}-{seq:4}` | Finished-unit delivery number |
| `numbering.delivery_receipt` | `SR-{yyyy}-{seq:4}` | Site report number |
| `delivery.receiving_hours` | 24 | A20 hours after dispatch before outstanding/disputed reminder (minimum 1) |
| `pdf.delivery_note.form_no` / `.version` | blank / `DN.01` | Delivery paper footer / title version |
| `pdf.delivery_receipt.form_no` / `.version` | blank / `SR.01` | Site report footer / title version |

Signed evidence always requires attachment category `scan` (UI: Scanned paper); it is not disabled by a setting.

### Phase 5.6 site-work settings

`numbering.installation` defaults to `INS-{yyyy}-{seq:4}` and `numbering.handover` to `HO-{yyyy}-{seq:4}`.
`pdf.site_work.form_no` starts blank; `pdf.site_work.version` starts `SITE.01`. Both inspection and handover
use the shared company frame, pending company paper validation. A signed scan per record is mandatory;
there is no setting to bypass independent inspection or final whole-project coverage.

Phase 6.1 adds numbering.employment_contract = EMP-{yyyy}-{seq:4}, and hr.contract_reminder_days = 30
(integer 0–365, A26 alert window). Employee codes are entered explicitly. Draft contract summary PDFs show
NOT SIGNED; initial summary version HR.01 is fixed in the view, with the shared company frame. Salary is
optional monthly recorded value, not payroll. Signed scan requirement and non-overlapping terms are invariants.

### Phase 6.2 resignation numbering

numbering.resignation defaults EXIT-{yyyy}-{seq:4}. Finalization uses server date/time, cannot precede
last_working_day. A27 uses a fixed seven-day reminder window; dashboard window remains 14 days.

### Phase 6.3 derived dashboards and reports

No editable KPI values or new settings. Existing list/export page limits and PDF maximum still apply to
People activity; filters and saved views use the shared list framework. Metrics are current, not historical
as-of reports. All conditions/counting units are explicit in the report; employment expiry fixed at 30 days.

---

## Finance workflow additions — 9 November 2026

| Key | Default | Purpose |
|---|---|---|
| `numbering.customer_advance` | `CADV-{yyyy}-{seq:5}` | Customer advance receipts |
| `numbering.treasury_statement` | `STMT-{yyyy}-{seq:5}` | Bank statements and cash counts |

Analytic accounts, finance parties, named journals, account allocation policies and report groups are
maintained under Accounting, not JSON settings. Priced BOQ and deduction rules are per-contract terms,
frozen at signing. They do not create global client-specific defaults. Currency remains EGP. Existing
accounting posting maps, lock date, cost-centre/paper settings and approval settings continue to apply.
