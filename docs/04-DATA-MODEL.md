# 04 · Data Model

First-pass schema to build migrations from. Columns are indicative, so adjust once the client's real lists arrive
(doc 08). Unless stated otherwise, every business table also has
`id, created_at, created_by, updated_at, updated_by, deleted_at` (soft delete).

Legend: **FK** foreign key · `?` nullable · ★ drives an alarm (doc 06) · 🔒 locks after approval/posting · 📎 attachments expected

---

## 1. Core / platform

| Table | Key columns | Notes |
|-------|-------------|-------|
| `users` | name, username, email, phone, password_hash, role_id FK, department_id FK?, employee_id FK?, locale (default `en`), is_active, **ip_exempt**, totp_secret?, last_login_at, last_login_ip, password_changed_at | CEO gets `ip_exempt = 1` |
| `roles` | slug, name, description, is_system | |
| `permissions` | key (`finance.cheques.create`), module, label, is_sensitive | Synced from manifests |
| `role_permissions` | role_id, permission_id, **scope** (`own`, `assigned`, `department`, `all`) | |
| `user_permissions` | user_id, permission_id, effect (`grant`/`deny`), scope?, expires_at? | Per-user overrides, including temporary grants |
| `user_project_access` | user_id, project_id | Used by the `assigned` scope |
| `departments` | name, manager_user_id | Commercial, Operation, Supply Chain, Production, Projects, Finance, HR |
| `ip_whitelist` | cidr, label, is_active | Single IPs or ranges |
| `login_attempts` | username, ip, success, reason, user_agent, created_at | ★ blocked-IP and brute-force alarms |
| `settings` | key, value, type, group, is_secret, updated_by, updated_at | Doc 07 |
| `settings_history` | setting_key, old_value, new_value, changed_by, reason, created_at | |
| `audit_log` | user_id, ip, entity_type, entity_id, action (`create/update/delete/approve/export/login/view_sensitive…`), **before_json, after_json**, reason?, created_at | Append-only. HR and Admin can read it |
| `approvals` | type (`budget_extension`, `late_action`, `edit_locked`, `po`, `payment`, `safe_adjustment`, `contract_extension`, `stock_adjustment`…), entity_type, entity_id, payload_json, requested_by, reason, status, current_step, decided_by?, decided_at?, decision_note?, due_at ★ | |
| `approval_steps` | approval_id, step_no, approver_role_id? / approver_user_id?, status, decided_by, decided_at, note | Multi-level chains come from settings (e.g. PO > 100k → CEO) |
| `attachments` 📎 | entity_type, entity_id, category (`scan`, `drawing`, `photo`, `signed_dn`…), **disk** (`local`/`s3`), path, original_name, mime, size, sha256, uploaded_by | Polymorphic |
| `notifications` | user_id, type, severity (`info/warning/critical`), title, body, url, entity_type, entity_id, read_at?, emailed_at? | |
| `notification_preferences` | user_id, type, in_app, email | |
| `alarms` | rule_key, entity_type, entity_id, **dedupe_key** (unique), severity, first_raised_at, last_raised_at, resolved_at?, acknowledged_by?, escalation_level | One open alarm per condition |
| `mail_queue` | to, cc, subject, html, attempts, last_error, send_after, sent_at | |
| `cron_jobs` | key, last_run_at, last_status, locked_until | |
| `search_index` | entity_type, entity_id, title, subtitle, keywords, url, permission_key, project_id? | FULLTEXT(title, subtitle, keywords) |
| `saved_filters` | user_id, list_key, name, query_json, is_default | |
| `number_sequences` | key (`mto`, `po`, `dn`…), scope (e.g. project 46 / year 2026), last_value | Row-locked when getting the next number |
| `schema_migrations` | filename, applied_at | |

## 2. Master data

| Table | Key columns | Notes |
|-------|-------------|-------|
| `vendors` | code, name, category (aluminium, glass, accessories, steel, services…), **commercial_register_no?, tax_card_no?** (optional at creation, required before approval — doc 09 #25), vat_no?, address, city, phone, email, website, payment_terms_days, credit_limit?, is_approved_supplier, rating?, notes | 📎 copies of CR + tax card |
| `contacts` | owner_type (`vendor`/`client`/`other`), owner_id, name, position, phone, mobile, whatsapp, email, is_primary | Shared contact book |
| `clients` | code, name, **parent_client_id?** (sub-client), type (developer, contractor, individual, government), tax_card_no?, commercial_register_no?, address, phone, email, notes | "Total info" view = parent + all children aggregated |
| `material_categories` | name, parent_id? | Aluminium profile, Glass, Accessory, Gasket, Screw/fixing, Iron/steel, Sheet metal… |
| `systems` | name (RAUSCH W50, S70…), vendor_id?, notes | Profile system families |
| `finishes` | code (RAL 9007, RAL 9010, anodized…), name, type (powder, anodize, mill) | |
| `units` | code (BAR, PCS, SET, L/M, M2, KG, SHEET), name, decimals | |
| `materials` | **code / art_no** (= company store SKU: die × colour × bar length, doc 09 #21), die_no?, **brand?** (El Sherif, Alumil, Reynaers… — not the supplier), name, category_id, system_id?, unit_id, **default_vendor_id**, vendor_item_code, finish_id?, colour?, **width, length (bar length m), thickness**, weight_per_m (kg), glass_type? (clear/reflective/laminated/double), **min_stock** ★, reorder_qty, last_price, price_unit (`per_kg`/`per_unit`/`per_m`), vat_rate, is_active | Matches the MTO columns |
| `material_vendors` | material_id, vendor_id, vendor_item_code, last_price, last_price_date, lead_time_days | More than one vendor per material |
| `products` (catalog) | code (TYPE 103), name (Sliding Window), category (window/door/curtain wall/cladding/skylight/railing), system_id, default_finish_id, default_glass?, description, drawing 📎 | "Final product" types |
| `product_bom` | product_id, material_id, qty_per_unit, quantity_basis (fixed/width_m/height_m/perimeter_m/area_m2), cut_angle?, notes | Stock-unit coefficient for the selected one-piece dimension |
| `warehouses` | name, location, manager_user_id, is_factory_store | |
| `asset_categories` | name | Machine, Vehicle, Tool, IT, Furniture; referenced by assets.category_id |
| `assets` | asset_code, name, category_id, serial_no, brand, model, location, custodian_user_id?, purchase_date, purchase_value, vendor_id?, warranty_until ★, next_maintenance_at ★, status (active/maintenance/retired/lost), notes | 📎 invoice, photos |
| `asset_maintenance` | asset_id, date, type, cost, vendor_id?, notes, next_due_at | |

Phase 1.2 adds vendor approval metadata (`approved_by`, `approved_at`) and active-only unique vendor codes.
Contacts has `organization` for other contacts, required mobile, optional notes, and one live primary contact
per linked owner. Vendor/client/other owners are installed.
Owner IDs are polymorphic and validated/locked by repositories. Vendor/client deletion is blocked by live contacts and
foreign-key references, including systems. CR/tax-card scans use separate attachment categories and stay optional
when unavailable, as requested in doc 08.

Phase 1.3 installs `clients` with a nullable self-FK `parent_client_id` and active-only unique codes.
Name and type are required; registration numbers and contact/address fields are optional. Empty codes use
`numbering.client` (default `CL-{seq:4}`). Any client may have sub-clients; self/ancestor cycles are rejected,
and hierarchy writes are serialized using an internal `number_sequences` row (`client_hierarchy/global`).
Deletion is soft and blocked by live children, contacts and future foreign-key references. Separate views show
one client's details, documents and direct contacts; Total shows the root plus all descendants permitted by
client view scope and their contacts. Traversal can cross a restricted intermediate without revealing it.
Projects/contracts/finance aggregates will be added when those modules exist. Imports resolve parents by
code or unambiguous name, support same-file parents in any order and commit parents first atomically.

Phase 1.4 installs `materials` and `material_vendors`. Material code/art no., description, category, stock
unit and default vendor are required. Optional references use existing systems/finishes; dimensions and
quantities use `DECIMAL(14,3)` (length in metres, width/thickness in millimetres, weight in kg/m). Active-only
unique material codes allow reuse after soft deletion. Inactive is a reversible status, distinct from deletion.
`notes` is optional. Minimum stock and reorder quantity default to zero; current stock balances and alarm A5
follow the Phase 3 inventory ledger, so catalog import does not create stock movements.

Each material has one active supplier link per vendor (including its default vendor). Default item codes are
kept in sync with the supplier link. Changing the default keeps the former supplier linked. Supplier removal
needs a reason and is blocked for the current default. Supplier offers add `price_unit`, price date and lead
time; they remain independent of the material's reference `last_price`/basis and VAT. Supplier links and the
material are soft-deleted together if no other live business records reference the material. Live materials
and supplier links block deletion of referenced lookup/vendor rows. Every write is audited.

## 3. Commercial

| Table | Key columns |
|-------|-------------|
| `leads` | client_id?, client_snapshot (if not created yet), sales_user_id, project_name, location, scope, source, expected_value, status (new → estimating → quoted → won/lost), due_at ★ |
| `quotations` 🔒📎 | number, lead_id, client_id, revision, date, valid_until ★, subtotal, discount, vat_rate, vat_amount, total, status (draft/sent/approved/rejected/expired) |
| `quotation_items` | quotation_id, product_id?, description, unit, pricing_basis (area/length/perimeter/piece/manual, migration 0056), pieces, width_mm, height_mm, length_mm, area_m2 (per piece), min_area_m2, calculated_qty, qty_override + override_reason, qty (billed = override ?? calculated; typed for manual), unit_price, total |
| `contracts` 🔒📎 | number, project_id, client_id, sub_client_id?, quotation_id?, value (including VAT), currency, vat_rate, advance_payment_pct, retention_pct, start_date, end_date ★, scope, notes, signed_date, status (draft/signed), original_value, original_end_date, original_scope |
| `contract_extensions` 🔒📎 | contract_id, type (time/value/scope), old_end_date, new_end_date?, old_value, new_value?, old_scope, new_scope?, reason, status (draft/pending/approved/rejected), approval_id? |

Phase 2.3 stores one live contract per project and at most one per accepted quotation (generated active
keys preserve soft-delete reuse). Client/sub-client are copied from the project; a live contract locks project
client changes. An existing-client quotation must match the project's client or sub-client. An accepted
prospect quotation may be connected to the chosen registered project without rewriting its client snapshot.
Quote linkage is optional for previously agreed contracts. Contract draft values may differ from the offer;
all values are gross including VAT, and the VAT rate is retained as a contractual term.

Signing snapshots original value/end/scope, requires configured document categories and locks header/files.
The linked lead becomes won. Extensions store complete before/proposed terms, allow one pending request
per contract, and require commercial approval. Only the selected term changes; value and time must increase.
Stale snapshots block submission/approval; withdrawal unlocks the proposal without removing approval history.
Budgets and project planned end dates are independent. Project-to-contract lookup uses `contracts.project_id`;
there is no redundant `projects.contract_id` column in the implemented register.

## 4. Projects

| Table | Key columns | Notes |
|-------|-------------|-------|
| `projects` | **code** (46), name (OCT FACTORY), client_id, sub_client_id?, contract_id?, project_manager_id, operation_manager_id?, site_address, location_map_url, start_date, planned_end_date ★, actual_end_date?, stage, status | |
| `project_zones` | project_id, code (CL10-B02), name (CLUSTER 10 – B02), parent_id? | Zones/buildings/floors used in WO refs |
| `project_members` | project_id, user_id, role_in_project | Feeds `user_project_access` |
| `project_stages` | project_id, stage_key (estimation, contract, shop_drawings, mto, procurement, production, delivery, installation, handover, closing), owner_user_id, planned_start, **due_at** ★, notes, status (planned/in_progress/pending_late/completed), started_at?, completed_at?, completion_requested_at?, completed_late, late_approval_id? | "Timing after deadline needs approval" |
| `project_budgets` 🔒📎 | project_id, version (1), notes, status (draft/pending/approved/rejected), total, approval_id?, approved_by?, approved_at? | One live budget/project; total is the immutable original after approval |
| `budget_lines` | budget_id, category (aluminium, glass, accessories, steel, labour, transport, installation, overhead…), material_id?, description, qty, unit, weight_kg?, amount, **warn_pct** | |
| `budget_extensions` 🔒📎 | budget_line_id, old_qty, old_amount, extra_qty, extra_amount, reason, approval_id?, status (draft/pending/approved/rejected) | Approved rows add limits; originals remain unchanged |
| `budget_consumption` | budget_line_id, source_type (pr/po/issue/payment), source_id, source_line, committed_qty, committed_amount, actual_qty, actual_amount, deleted_at? | Unique stable source allocation; absolute lifetime totals |
| `budget_blocks` | budget_line_id, proposal_json, proposal_hash, resolved_at? | Deduplicated rejected allocations for A2; original proposal retained |
| `project_items` (final products / output list) | project_id, zone_id?, product_id, item_code (TYPE 103), description, width_mm, height_mm, qty (whole pieces), area_m2, total_area_m2, finish_id, glass_spec, notes ("will assemble in factory"), derived unit status rollup | From the Output List |
| `project_item_units` | project_item_id, **unit_code** (e.g. `46-CL10B02-T103-001`), serial, status (planned → cutting → fabricated → assembled → ready → shipped → received_on_site → installed → handed_over), current_location, label_printed_at | Each physical piece has an ID + project code → label |
| `progress_billings` (مستخلصات / IPC) 🔒📎 | project_id, number, period_from, period_to, **submission_due_at** ★, submitted_at, gross_amount, previous_amount, this_amount, retention, advance_recovery, vat, net_amount, status (draft/pending/ready/submitted/certified/rejected), client_approved_at, decision_at, decision_reason | Compared with budget and contract value |
| `site_work_records` 🔒📎 | Implemented 5.6 shared installation/handover headers; see §7 and invariants below | Replaces proposed separate handovers table |

## 5. Technical office

| Table | Key columns |
|-------|-------------|
| `site_visits` 📎 | project_id, zone_id?, date, visited_by, findings, measurements_ok |
| `site_measurements` | site_visit_id, project_item_id?, location, width_mm, height_mm, qty, notes, expected_width_mm?, expected_height_mm? |
| `submittal_series` | project_id, type (shop_drawing/sample/material_approval/calc), number (permanent unique), created_by |
| `submittals` 🔒📎 | series_id, project_id, revision, is_current, supersedes_id?, title, consultant, **response_due_at** ★, notes, status (draft/pending_review/ready/submitted/pending_late_response/approved/approved_as_noted/rejected/resubmit), approval_id?, internally_approved_at?, submitted_at/by?, consultant_comments?, consultant_response_date?, responded_at/by?, response_requested_at?, late_approval_id?, responded_late |
| `mtos` 🔒📎 | **number** (`46/26/7` = project/yy/seq), project_id, zone_id?, revision, date, boq_ref, prepared_by, checked_by?, approved_by?, status, total_amount, vat_rate, supersedes_mto_id? |
| `mto_items` | mto_id, section (`ALU`/`ACC`/`GLASS`/`STEEL`/`OTHER`), line_no, material_id?, description, art_no, width_m?, length_m?, unit, qty, finish, total_weight_kg?, price_per_kg?, unit_price?, price_with_vat?, total_price, **qty_available_in_stock, ordering_qty, required_date** ★, remarks, budget_line_id? |
| `work_orders` 🔒📎 | **Implemented 5.1:** number, revision, previous_id, is_current, project_id, zone_id, discipline (AL/GL/FL/GI/ST/SP/BR), date, attention_to, location_ref, repeat_count, order_type, routes_json, other_route, deliver_to, other_delivery, expected_start, **expected_delivery**, expected_installation, related_glass_ref, notes, status (draft/pending/approved), approval_id, total_qty, total_area_m2; unique(number,revision) |
| `work_order_mtos` | work_order_id, mto_id, immutable reference text; current approved project/zone revision checked at draft save, submission and final approval |
| `work_order_items` | work_order_id, project_item_id, snapshot item_code, item_type, description, width_mm, height_mm, qty_per_location, qty (= per location × repeat count), area_m2, notes; soft deletion and audit |
| Work-order routes / flags / signoffs | Routes and order type are on the header; contents is derived from actual children. Creator is preparer; reviewer/approver decisions reuse approvals/approval_steps rather than duplicate signoff tables. Project manager is read from the accessible current project. |
| `material_indents` 🔒📎 | **Implemented 5.2:** number, work_order_id, project_id, pr_id, warehouse_id, destination (factory/site), date, required_date, location_ref, notes, status (draft/pending/approved/cancelled), approval_id; actors/timestamps/soft deletion |
| `material_indent_items` | indent_id, pr_item_id, material_id, snapshot section/item_code/description/unit/length_mm/width_mm, qty, notes; unique(indent_id,pr_item_id), audited immutable source identities. Zero omits a line; issued/held/remainder derived from store history |
| `product_cut_rules` | Implemented 5.3: product/material, kind, unique tag, description, width/height/fixed basis, signed allowance_mm, integer pieces_per_unit, bar_length_mm, cut_angle, notes; audited/soft-deleted |
| `fabrication_plans` 🔒📎 | Implemented 5.3: number/revision/previous_id/is_current, WO/project, cutting/glass kind, fixed output or glass SKU, measurement and verified/actual frame sizes, system snapshot, finish, kerf/trim, glass layers/treatments, optional PO and optimization reference, date/notes, draft/pending/approved, approval_id |
| `fabrication_plan_items` | Fixed source/rule/material and code/unit snapshots, kind/profile/accessory/glazing/screen, tag/description, finished units × pieces_per_unit = integer qty, cut/bar lengths, angle/reference, outer/inner pane sizes, exact outer area, notes; audited/soft-deleted |

Migrations 0036–0037 replace the earlier proposed cutting-list tables. Current document uniqueness is locked
per WO output for cutting and per WO/glass SKU for glass, including drafts. Approved revisions retain snapshots.
BOM estimates do not infer cut rules. Integer thousandth-mm first-fit decreasing produces a stable bar proposal
with per-piece kerf and both-end trim, bounded to 10,000 profile pieces. It is not a guaranteed optimum or
an offcut ledger. Approval posts no stock, budget, cash or production progress. Glass has explicit single/double
layers and separate outer/inner sizes; optional PO retains the existing RFQ provenance. WO/MTO revisions are
guarded once live fabrication children exist.

## 6. Supply chain & warehouse

| Table | Key columns |
|-------|-------------|
| `purchase_requests` 🔒 | number, project_id, mto_id?, requested_by, required_by ★, status (draft → stock_check → approved/adjusted → sent_to_purchasing → closed), stock_checked_by, stock_checked_at |
| `purchase_request_items` | pr_id, mto_item_id?, material_id, requested_qty, **available_in_stock, reserved_from_stock, to_purchase_qty**, required_date, budget_line_id |
| `rfqs` | number, pr_id, project_id, date, response_due_at ★, currency, status, sent_at, selected_quote_id/by/at/reason |
| `rfq_items` | rfq_id, pr_item_id, material_id, line_no, description, unit, qty, required_date |
| `rfq_vendors` | rfq_id, vendor_id, sent_at, responded_at, declined_at, decline_reason |
| `vendor_quotations` 📎 | rfq_id, invitation_id, vendor_id, number, revision, is_current, supersedes_id, date, valid_until, delivery_days, payment_terms, discount, vat_rate, subtotal, vat_amount, total, status, received_at/by, response_requested_at, late_approval_id |
| `vendor_quotation_items` | vq_id, rfq_item_id, qty, unit_price, total, notes |
| `purchase_orders` 🔒📎 | number, project_id, pr_id, rfq_id, vendor_quotation_id, vendor_id, warehouse_id, date, expected_delivery_at ★, currency, supplier_reference, payment_terms, notes, subtotal, discount, vat_rate, vat_amount, total, status (draft → pending → approved; receiving/closed states reserved for later phases), approval_id, approved_at/by, cancelled_at, active_pr (generated unique live source) |
| `purchase_order_items` | po_id, pr_item_id, rfq_item_id, quotation_item_id, material_id, budget_line_id, line_no, description, unit, qty, unit_price, total, gross_amount, requested_qty, stock_qty, stock_estimated_amount, pr_estimated_amount, committed_amount, required_date ★, received_qty; immutable snapshots |
| `goods_receipts` (GRN) 🔒📎 | number, po_id, warehouse_id, received_at (delivery date), vendor_delivery_note_no, notes, status (draft/posted), received_by, posted_at, audit/soft-delete fields |
| `goods_receipt_items` | grn_id, po_item_id, material_id, unit, qty_received (accepted), qty_rejected, reject_reason, unit_cost (protected derived cost); copied identities fixed |
| `stock_adjustments` 🔒📎 | number, warehouse_id, material_id, unit, date, counted_qty, baseline_qty, reason, status (draft/pending/posted), approval_id, posted_at, audit/soft-delete fields |
| `stock_movements` | material_id, warehouse_id, project_id?, type (receipt/issue/issue_return/vendor_return/processing_out/processing_in/transfer_in/transfer_out/adjustment/reservation/release), qty (+/−), unit_cost, source_type, source_id, moved_at, moved_by | **The stock ledger.** Balances are computed from it and cached in `stock_balances` |
| `stock_balances` | material_id, warehouse_id, on_hand, reserved, available ★, avg_cost, updated_at | |
| `stock_adjustments` 🔒📎 | warehouse_id, reason, approval_id | Requires approval |
| `material_issues` | number, indent_id?, work_order_id, project_id, warehouse_id, issued_by, received_by, issued_at | Checked against the project budget allocation |
| `material_issue_items` | issue_id, indent_item_id?, material_id, qty |

## 7. Production, delivery, site

| Table | Key columns |
|-------|-------------|
| `production_logs` | Implemented 5.4: production_unit_id, stage (cutting/fabrication/assembly/quality), status active/pending/completed, server start/actors/location/notes, completion request/completed timestamps and late approval |
| `production_label_batches` / `production_label_items` | Implemented 5.4: retained generator/reason/copies and immutable unit/output/project/WO revision/dimension label snapshots |
| `delivery_notes` 🔒📎 | Implemented 5.5: number, project_id, work_order_id, date, expected_at, destination, vehicle, driver_name/phone, notes, draft/pending/dispatched/disputed/received, approval, server dispatched_at/by, creators and soft delete |
| `delivery_note_items` | Implemented 5.5: delivery_note_id, permanent project_item_unit_id, copied unit/output code, description/dimensions, outstanding/disputed/received, creator and soft delete; generated active_unit globally unique |
| `delivery_receipts` / `delivery_receipt_items` 📎 | Implemented 5.5: immutable report number/header, note/project, receiver, accepted/disputed outcome, notes, server reported_at/posted_at, draft/pending/posted, approval/creator/soft-delete; selected note-item IDs and prior site states |
| `site_work_records` / `site_work_items` 🔒📎 | Implemented 5.6: project, installation/handover kind, partial/final coverage, due/team/client/inspector, server start/request/completion/posting times, approval, immutable permanent-unit/source acceptance/installation snapshots and soft delete; full details below |

## 8. Finance

| Table | Key columns | Notes |
|-------|-------------|-------|
| `safes` | name, location, custodian_user_id, currency, opening_balance, **min_balance** ★, is_active | Cash boxes |
| `banks` | name, branch, swift? | |
| `bank_accounts` | bank_id, account_name, account_no, iban, currency, opening_balance, min_balance ★ | |
| `cheque_books` | bank_account_id, **first_serial, leaves_count**, last_serial (computed), received_at, status | Creating a book auto-generates its leaves |
| `cheques` 🔒📎 | cheque_book_id?, direction (`issued`/`received`), **serial_no**, payee/payer (vendor_id?, client_id?, beneficiary_id?, name), amount, issue_date, **due_date** ★, project_id?, purpose, status (blank → issued → delivered → cleared / bounced / cancelled / void), cleared_at | Changing the serial requires `finance.cheques.edit_serial` + reason |
| `beneficiaries` | name, national_id?, bank_name, account_no, iban, phone, type (vendor/employee/other), vendor_id?, user_id? | Transfer auto-fill by name or number |
| `transfers` 🔒📎 | number, from_account (safe/bank), to (beneficiary / internal account), amount, fees, date, reference, project_id?, purpose, status, approval_id? | **PDF export** of the transfer order |
| `payment_vouchers` (اذون صرف) 🔒📎 | number, date, payee, amount, method (cash/cheque/transfer), cheque_id?, transfer_id?, account_id, currency, fees, project_id?, budget_line_id?, po_id?, vendor_bill_id?, purpose, status, approval_id | Scan required |
| `receipts` (collections) 📎 | number, client_invoice_id, account_id, currency, amount, method (cash/bank/cheque), cheque_id?, reference, date, status, approval_id, posted_at, reversed_at | |
| `vendor_bills` 🔒📎 | vendor_id, po_id?, grn_id?, bill_no, date, **due_date** ★, subtotal, vat, total, paid_amount, status | |
| `client_invoices` 🔒📎 | client_id, project_id, progress_billing_id?, number, date, due_date ★, currency, subtotal, vat, deductions, total, collected_amount, status | |
| `custodies` (عهد مالية) 📎 | number, user_id, account_id, currency, amount, given_at, purpose, project_id?, budget_line_id?, **settle_by** ★, settled_amount, returned_amount, status (open/partially_settled/settled) | |
| `custody_settlements` 📎 | number, custody_id, kind (expense/return), date, amount, expense_category?, description, status, approval_id, receipt scan | |
| `account_adjustments` 🔒📎 | account_type (safe/bank), account_id, direction (+/−), amount, reason, approval_id | "Adjustments for safe" |
| `ledger_entries` | date, account_type, account_id, direction, amount, balance_after, source_type, source_id, project_id?, budget_line_id?, description | One ledger for all money movement. Powers balances and finance reports |
| `expense_categories` | name, parent_id, default_budget_category | |

## 9. HR

| Table | Key columns |
|-------|-------------|
| `employees` 📎 | Implemented 6.1: optional stable user_id, unique code/name, national_id/phone, department, position, hire date, manager_user_id, active status and history; details below |
| `employee_contracts` 📎 | Implemented 6.1: number, employee snapshot, fixed/indefinite type, start/end, exact monthly salary/currency, signed scan/date/server actor and immutable signed terms; details below |
| `resignations` (استقالة وتخليص حسابات) | number, employee_id, employee snapshots, submitted_date, last_working_day ★, resignation_reason, status, finance_by/at/note, approval_id, cleared_by/at; signed resignation and Finance papers, live linked checks and manual declarations |

## 10. Later

`mail_messages` (IMAP archive: message_id, mailbox, from, to, subject, date, body, client_id?, project_id?, attachments) ·
`whatsapp_queue`.

---

## Numbering formats (editable in Settings, doc 07)

| Doc | Default format | Example |
|-----|----------------|---------|
| MTO | `{project}/{yy}/{seq}` | `46/26/7` |
| Work order | `{project}-{zone}-{discipline}-{seq:2}` | `46-CL10-B02-AL-01` (revision stored separately) |
| Output list / Indent | `OL{wo}` / `In{wo}` | `OLCL10-B02-AL-01` |
| Purchase request | `PR-{yyyy}-{seq:4}` | `PR-2026-0042` |
| Purchase order | `PO-{yyyy}-{seq:4}` | `PO-2026-0107` |
| GRN | `GRN-{yyyy}-{seq:4}` | |
| Delivery note | `DN-{yyyy}-{seq:4}` | `DN-2026-0012` |
| Site receiving report | `SR-{yyyy}-{seq:4}` | `SR-2026-0012` |
| Progress billing | `IPC-{project}-{seq:2}` | `IPC-46-03` |
| Payment voucher | `PV-{yyyy}-{seq:5}` | |
| Unit code (label) | `{project}-{zone_compact}-{item}-{seq:3}` | `46-CL10B02-T103-001` |

Sequences are scoped (per project, per year…) in `number_sequences` and allocated inside a transaction with
`SELECT … FOR UPDATE`, so two users never get the same number.

Phase 1.5–1.6 implements products/BOM and assets/maintenance. Both masters have generated active-code
unique indexes so soft-deleted codes are reusable; BOM has one active material per product. Quantities use
DECIMAL(14,3), financial values DECIMAL(15,2). Children carry creator/updater, timestamps and soft deletion;
master deletion also audits and soft deletes children. Asset codes use `numbering.asset` (`AST-{seq:4}`).

Phase 2.1 implements `projects`, `project_zones` and `project_members` (migration 0011). The register
includes notes, code/client/sub-client/managers, site/map, start/planned end dates and descriptive stage/status.
Contract link and actual end/completion fields follow their workflows. Active project codes are unique;
zone codes and team user IDs are unique per project among live records. Zones have same-project parents
and cycle/reference guards. Team records are audited and soft deleted. Managers and live members mirror
into `user_project_access`; assignment removal, reassignment and project deletion refresh that derived table.
Project/client writes serialize hierarchy changes so client reparenting cannot invalidate project links.

Phase 2.2 implements leads and quotations/items (migration 0012). Lead `name` is the project name;
`client_snapshot` holds a prospect name and `estimator_user_id` assigns estimation. Lead codes use
`L-{seq:4}`. Quotes have one series per lead, `(number, revision)`/`(lead_id, revision)` uniqueness,
`supersedes_id`, BIGINT `approval_id`, notes and sent timestamp. Client may be null for a prospect offer.
States distinguish internal approved-for-sending from sent/client accepted, with pending, superseded and expired.
Items use width/height in mm and informational area per piece in m². BCMath rounds quantity × price to cents;
sums rounded lines, subtracts amount discount, calculates/rounds VAT and derives total. All workflow fields
and totals are server controlled. Submitted revisions/items/files lock; withdrawal atomically restores draft.

## Budget implementation (Phase 2.4)

An initial budget is created for an existing project, filled with category/material/description/quantity/unit/
estimated weight/cost lines and approved by Finance. Original totals/lines freeze on approval. Contract value
and VAT do not set cost limits automatically; source costs must use the same agreed project costing basis.
Each line must allocate a positive quantity or amount. Quantity-only and cost-only lines are supported; zero
capacity in a dimension blocks positive consumption there. Units are explicit allocation units and may differ
from stock units; later source modules must convert quantities to this unit before posting.

Approved extensions are additive amendment records, never edits to the base line or budget total. Effective
quantity/amount is original plus approved amendments only. One request can be pending per line; complete
before-limits are saved and checked at submission/approval. Rejection has no financial effect; withdrawal
returns the proposal to draft. Effective line and total limits cannot exceed their DECIMAL range.

The consumption table stores absolute committed and actual lifetime totals for one stable allocation identity.
With commitments enabled, each dimension counts max(committed, actual) per allocation, then sums allocations.
Actual fulfillment therefore does not count the same commitment twice. Source modules must carry the original
allocation identity through PR/PO/issue/payment and derive cumulative totals from their own authoritative records.
Services do not validate future source tables that do not yet exist. There are no arbitrary ledger-posting HTTP
routes. The source module must authorize/validate its record, call the guard within the same transaction, and
record the rejected attempt after outer rollback when needed. See the Budgets module README for the API contract.

Source keys cannot move to another budget line silently. Replays are idempotent; changes/release/reactivation
need a reason. Locks serialize budget→line→source/approved-amendments; guards read current locked data so an
older consistent-read snapshot cannot authorize concurrent overspending. Blocked attempts do not write ledger
consumption, and resolve after sufficient approved capacity/release or explicit source cancellation.

Phase 2.5 implements `project_stages` (migration 0015), with audited soft deletion, an active-stage unique
key per project and BIGINT approval FK. Project→stage locks serialize workflow writes. Server timestamps
record starts/completions; late approval retains the original completion request timestamp. Rejection or
withdrawal restores in-progress status without removing approval history. Stage identity is immutable;
started plans lock and overdue due dates cannot move. Current project stage derives from the first
unfinished registered plan; finishing plans does not automatically close the project or set its actual end.

Phase 2.6 implements `project_items` and `project_item_units` (migration 0016), plus product BOM
`quantity_basis` with legacy default fixed. Output code uniqueness covers active project/zone/item; no-zone
uses zone key 0. Dimensions and areas use DECIMAL(14,3); whole-piece quantity is INT (1–10,000). Per-piece
and total area round separately from unrounded millimetre dimensions. Unit serial and code uniqueness covers
retired records too. Codes carry project/zone/item snapshots plus output ID/serial and remain permanent.
Reduction/deletion soft-retires units with audits; resizing reads the highest-ever serial under current locks.
Live output/unit references protect project, zone and product deletion; future business FKs or unit tracking
lock output edits. Item status is calculated from active units (mixed when statuses differ), not user input.
BOM estimates use fixed, width/height/perimeter in metres or area in square metres and stock-unit coefficients;
current catalog changes affect estimates, while future approved MTOs require their own snapshots.

## Technical office implementation (Phase 3.1)

Migration 0017 implements site visits/measurements and submittal series/revisions. Measurements use
DECIMAL(14,3) millimetres and whole-piece INT quantities. Active opening references are unique per visit.
Optional output links save expected dimensions under an output lock; observations never update output specs.
Site measurement references allow explicit output correction but protect deletion, including historical rows.

A submittal series reserves its number permanently and fixes project/type. Unique series/revision includes
soft-deleted rows; a generated active-series key enforces one current live revision. Project→series→revision
locks and highest-ever revision reads prevent branching or number reuse. BIGINT approval references match
core approvals. Pending review freezes the package; consultant evidence has a separate protected attachment
owner and freezes for pending late approval/final decisions. Successor drafts require fresh attachments.
Server submission/response times remain distinct from consultant paper dates. Late approval retains the
original request timestamp/recorder and decision payload; rejection/withdrawal restores submitted state.
Every mutation is audited. Future business FKs prevent edits/deletion of referenced technical records.

## MTO implementation (Phase 3.2)

Migration 0018 adds mto_series (permanent number/project), mtos (one current revision with original signoffs),
and mto_items (material/output/budget references, section/specification/quantity/price snapshots). Revision
uniqueness includes deleted drafts; generated active-series key enforces one current live revision. Approved
records stay immutable. New revisions copy lines and provenance but require fresh files and review. Qty,
weight and dimensions are DECIMAL(14,3); money DECIMAL(15,2). Whole MTO VAT is explicit; choose unit or weight
pricing, not both. Unknown price totals are NULL; total_amount sums priced lines only. BOM copy retains output
size/pieces and basis/coefficient/estimated quantity in source_snapshot, using current locked BOM reads.
Stock availability/ordering quantities await inventory/PR instead of storing assumed balances. Optional budget
links validate compatible approved project lines but do not post consumption. Output-source FKs lock changes.

## Warehouse foundation (Phase 3.3)

Migration 0019 implements stock_openings/items, stock_balances, stock_movements and stock_reservations.
Opening counts are draft/pending/posted with BIGINT approval FK and server posted_at. Items use active
material uniqueness per draft. Each balance is unique per material/warehouse; available is generated as
on_hand-reserved. Opening identity prevents reinitialization, even when later quantities become zero.
Ledger qty and reserved_delta are separate signed DECIMAL(14,3) effects; source_type/id/line/event_no is unique
and immutable. Posting/cache/audits commit in one source transaction. Reservation identities are unique per
MTO line/warehouse and append versioned deltas; repeated absolute quantities/releases do not double-post.
Cost/average cost use DECIMAL(15,2), NULL when unknown. Warehouse→material→balance current locks prevent
oversubscription. Posted ledger is append-only; mutable count drafts soft-delete. Historical FKs protect
warehouse/material/project/MTO deletion. PR, issues, transfers and adjustments will own their actual sources.

Material stock units cannot change after ledger movements exist. Positive MTO reservations validate the retained MTO unit against the current material stock unit.

## Purchase requests — implemented Phase 3.4

Migration 0020 adds purchase_requests (permanent number, project/current approved MTO/series, date/notes,
draft/checked/pending/approved/cancelled, selected warehouse, stock checker/server timestamps and approval ID)
and purchase_request_items (copied MTO line/material/description/unit/quantity/date, requested/stock/ordering
quantities, approved budget line and optional exact estimated unit cost/amount). Quantities are DECIMAL(14,3);
values DECIMAL(15,2). Both tables audit writes and soft-delete unused drafts; reviews cancel instead of deleting.
Generated active_series enforces one non-cancelled live request per MTO series, including across revisions.
Each copied line is unique by request/MTO line. Stock reservations retain their original MTO identities and
are frozen while the request is checked/pending/approved. Ordering quantity is requested minus checked stock
coverage. Budget identity remains pr/request ID/copied PR line ID throughout future PO/issue/payment posting;
submission commits full resource demand and estimated cost, without physical issues or actual consumption.
Rejection/withdrawal/cancellation release those commitments, but cancellation retains independent MTO stock.


## RFQs and supplier quotations — implemented Phase 3.5

Migration 0021 adds rfqs, rfq_items, rfq_vendors, vendor_quotations and vendor_quotation_items.
RFQs retain pr_id/project_id; rfq_items snapshot positive PR ordering_qty with pr_item_id/material/unit/line/date.
A generated unique active_pr permits one draft/open/selected RFQ per request. Closed/cancelled history remains.
RFQ currency is fixed at issuance and inherited by quotations rather than duplicated. Invitations track sent,
first response and explicit decline timestamps/reason; unique live supplier per RFQ. Issuance is manual recording.

Supplier offers store invitation/vendor, paper reference/date/validity, delivery/payment terms, fixed discount,
VAT rate, exact subtotal/VAT/total, draft/pending_late/submitted status and server receipt time/user.
They use revision/is_current/supersedes_id, unique invitation/revision and generated unique current invitation.
Line offers reference rfq_item_id (which preserves PR/material provenance), positive offered qty capped by demand,
unit_price/rounded total and notes; one live offered line per quotation/demand line. Qty uses DECIMAL(14,3),
money DECIMAL(15,2). Partial responses are retained but whole-RFQ selection requires exact complete coverage.
Selection lives once on rfqs (selected_quote_id/by/at/reason), not a redundant is_selected flag per quotation.
Late approval BIGINT IDs and original requested timestamp preserve actual recording time; paper dates cannot
backdate workflow. Revisions retain earlier submitted papers; deleting unused drafts restores the predecessor.
RFQs create no budget consumption or stock movements. Later PO lines must retain the RFQ→PR line identity.
Closed/cancelled RFQs permit PR cancellation; active RFQs and future business references protect their sources.


## Phase 3.6 implemented: purchase orders

Migration 0022 implements purchase_orders with project/PR/RFQ/selected-quotation/supplier/receiving-warehouse
references, permanent number, dates, copied currency/payment terms/totals, approval identity and audit/soft
delete fields. purchase_order_items retain immutable PR/RFQ/quotation line identities, material/unit, ordered
and received quantity, required date, original requested/stock quantities and estimates, gross order shares
and retained commitments. Money DECIMAL(15,2), qty DECIMAL(14,3). A generated active-PR unique key prevents
competing live orders; cancelled/deleted history permits replacements. Received/closed orders keep the hold.

PO submission updates the original PR budget allocations (source_type=pr, request id, PR item id). Quantity
remains full requested demand; amount is max(PR estimate, stock estimate + allocated VAT-inclusive discounted
order cost). Proportional shares floor earlier cents and assign the remainder to the final line. Rejection,
withdrawal or cancellation restores original estimates atomically. No duplicate allocations, physical receipts,
payments or actual postings. Active orders protect source selection/request cancellation; historical cancelled
orders retain provenance without permanently blocking replacement. See app/Modules/Orders/README.md.


## Phase 3.7 implemented: receipts and stock corrections

Migration 0023 implements goods_receipts with permanent GRN number, fixed PO/warehouse, delivery date/note,
creator and server posting identity, draft/posted status and soft deletion. goods_receipt_items copy PO/material/
stock-unit identity and retain accepted/rejected quantities/reason plus protected derived receipt unit cost.
Multiple drafts and partial posted receipts are supported; order received_qty counts accepted units only.
Stock and order status update atomically; rejected quantity remains outstanding.

stock_adjustments stores permanent ADJ number, material/warehouse/unit, observation date, counted qty, reason,
submission baseline, approval id and posting/soft-delete fields. Approval appends signed stock_movements using
source_type=adjustment, source_id=count id, source_line=0. GRN uses source_type=grn, receipt id and receipt line id.
Money DECIMAL(15,2), quantity DECIMAL(14,3). Source event uniqueness prevents replay duplication. Original PR
budget commitments remain unchanged; receiving is not a project issue or finance actual posting. Cache repair
restores ledger quantities only; count differences need approved corrections. See Receiving/README.md.


### Phase 4.1 implemented account schema

Safes and bank accounts share `finance_accounts`: code, kind(safe/bank), name, bank_id?, account_no?, iban?,
location?, custodian_user_id, currency, min_balance, balance, initialized_at?, active/notes/audit/soft-delete.
The common identity replaces the planned separate safes/bank_accounts tables and polymorphic account_type/id.
`banks` stores name/branch/SWIFT/active. `account_adjustments` references account_id and records number, kind
(opening/adjustment), date, credit/debit direction, amount, reason, draft/pending/posted, approval_id/posted_at.
`ledger_entries` references account_id, document date, direction, amount, balance_after, stable source_type/id/line,
description, posted_by/created_at. Unique(account_id,source_type,source_id,source_line) prevents duplicate money.
A zero opening is approved and recorded; initialized_at distinguishes known zero from an unconfirmed balance.
No manual balance updates, mixed-currency totals, overdrafts or Phase 4 payment/budget actuals yet.


### Phase 4.2 implemented cheque schema

`cheque_books.account_id` references shared finance_accounts (bank kind): immutable reference/range/count,
received_at, open/closed state and audit fields. Creating a book generates blank issued `cheques` rows atomically.
`cheques`: account_id, optional cheque_book_id, direction, serial_no/preserved padding, canonical serial_key,
normalized issuer_key, payer_bank?, counterparty name snapshot, amount, issue/due dates, optional scoped project_id,
purpose, lifecycle status, pending_action/approval_id, pending action date/reason/evidence boundary, reviewed evidence
boundary and delivered/deposited/cleared/bounced dates. Pending actions preserve prior lifecycle state.
`cheque_serials` permanently reserves (direction,issuer_key,serial_key) aliases for a cheque, including old corrected
numbers. Thus soft deletion/correction never frees a financial paper identity. Cleared/bounced/resolved records stay.
Ledger sources cheque_clearance/cheque_bounce use cheque ID once. No voucher, invoice or budget actual posting yet.

### Implemented beneficiaries and transfers (Phase 4.3)

Migration 0026 adds `beneficiaries` with independent scoped CRUD and optional vendor/active employee-user
links, plus `transfers` with real source/destination account FKs, optional beneficiary/project FKs,
DECIMAL(15,2) amount/fees, generated number, date/reference/purpose, approval/status and immutable bank
snapshot columns. Internal destinations must differ from the source and have the same currency. All writes
are audited, with soft deletion only for never-reviewed transfer drafts and unreferenced beneficiaries.

Every transfer requires a scan and second-person Finance approval. Final approval atomically debits source
amount + fees (`transfer_out`) and, for internal transfers, credits destination amount (`transfer_in`). Each
source uses the stable transfer ID. Both accounts lock in ascending ID order before the document and current
beneficiary; funds, ledger integrity, activity, opening balances and bank snapshot freshness are rechecked.
Beneficiary edits never rewrite transfer snapshots. Posted terms/evidence are locked. Account identity stays
fixed once referenced, including archived drafts. Phase 4.4 vouchers reuse this posting without a second debit.

### Implemented bills and vouchers (Phase 4.4)

Migration 0027 introduces `vendor_bills`, `payment_vouchers` and `voucher_allocations`. Bills have permanent
numbers, vendor/invoice uniqueness (including deleted history), optional approved PO/posted GRN/project FKs,
exact subtotal/VAT/total/paid amount, due date, status and approval. Approval establishes a liability without
cash or budget actual posting. Pending plus approved invoices cannot exceed PO total or the linked receipt's
accepted gross value. Payment reconciliation derives paid_amount from posted vouchers only.

Vouchers reference `finance_accounts.account_id`, optional bill/PO/project/budget line, transfer or cheque,
exact amount/fees, source currency, payee, workflow/evidence snapshot and reversal timestamps. Generated
active_transfer/active_cheque unique keys prevent simultaneous allocation of one bank payment; approved
reversal releases that key while retaining history. Cash approval appends `cash_voucher`; approved reversal
appends `voucher_reversal`. Linked posted external transfers and cleared issued cheques never repost cash.
Their accounting reversal releases budget/bill amounts only; bank refunds remain separate approved movements.
A posted voucher blocks linked cheque bounce approval until accounting reversal completes.

Account → project → PO → bill → voucher → budget locks serialize current checks; monetary aggregates use
current locked reads even under an older transaction snapshot. Pending vouchers reserve bill/PO capacity.
Allocation shares include fees, with deterministic proportional PO-line shares and final-line cent remainder.
PO shares keep original `pr`/request ID/item ID sources and full resource quantity. Payment and physical issues reconcile absolute totals there; see Phase 3.8 below for the shared recognition rule.
Independent project expenses use stable `payment`/voucher ID/0 sources. Rejection/withdrawal release pending
capacity; reversal releases actual while preserving original procurement commitment. A2 blocked attempts
survive failed submission rollback. Evidence locks during review; originals cannot be removed after posting.
Only never-reviewed drafts may be soft deleted. All workflow writes/allocations/postings are audited.

### Implemented employee advances (Phase 4.5)

Migration 0028 adds custodies and custody_settlements. The advance has a permanent ADV number, user/account/
project/budget-line FKs, currency, exact amount/settled_amount/returned_amount, given_at/settle_by, purpose,
status, approval and posted timestamp. A user is the employee identity until the HR employee module arrives.
Cash advances require a safe. Source identities remain fixed on draft edits and lock account identity even
before opening. Only never-reviewed drafts soft delete; all writes and workflow decisions are audited.

Advance submission reserves a stable budget_consumption `custody`/advance ID/0 source for project cash.
Second-person approval atomically appends custody_advance debit and opens liability. An unchanged pending
reservation is explicitly rechecked against current budget capacity before cash release. Holder and requester
cannot approve. Project currency must match the configured budget currency; no FX or bank advance posting.

Settlement children have permanent CST numbers, parent FK, expense/return kind, date, exact amount, optional
expense category, description, approval/pending action/reviewed evidence and posted/reversed timestamps.
Pending + posted children share the original advance principal cap using current locked reads. Expenses
record cost without another debit; cash returns append custody_return credit to the original safe. Posted
children derive parent settled/returned caches and open/partially_settled/settled status. Project consumption
keeps zero resource qty, committed_amount = advance - approved returns, actual_amount = approved expenses;
GREATEST commitment/actual counting avoids duplicate expense. Project expense category must match the line.

Fresh-evidence approved reversal removes an expense actual or appends custody_return_reversal debit for
cash repaid to the holder. Return reversal restores commitment and may block on current budget/funds.
Reconciliation, ledger and approval commit together or roll back together. Posted originals remain protected.
Lock account → project → advance → children → budget, including evidence mutations. Existing held-project
advances can settle; new cash advances need active project/holder. Advance closure uses receipts/full cash
return; no direct approved-advance edits or deletion. These stable FKs/balances support later HR clearance.

## Client billing and collections implementation (Phase 4.6)

Migration 0029 implements progress_billings, client_invoices and receipts with exact DECIMAL(15,2) amounts,
soft deletion, audit, evidence and independent approval. Migration 0030 adds immutable contract currency snapshots;
existing commercial records are EGP, and new contracts capture configured base currency at creation.
IPCs store signed contract/client links, period dates, cumulative/previous/current work, contractual retention/VAT,
explicit advance recovery, net payable, actual server submission time and external certification/rejection evidence.
States: draft → pending → ready → submitted → certified/rejected. Future periods may be scheduled in drafts.
Only certified cumulative work counts toward the next period. One active review/submission per project prevents
parallel certification; cumulative work plus VAT is bounded by effective contract value. Scoped budget comparison
shows costs separately and creates no consumption. Recovery is capped by the contractual advance allowance,
not inferred from collection records. Full external decisions are recorded; changed amounts require a new IPC.

Invoices copy certified period work/VAT/deductions once (unique live IPC FK), or use standalone subtotal/VAT.
Do not mix those invoice bases per project. Pending/approved gross invoice amounts share the current contract cap;
net collectible excludes retention and recovery. States draft/pending/approved/partially_paid/paid. Collections
reference an invoice, thereby deriving client/project; account_id is a real FK. Methods cash/bank post client_receipt
credits, while cheque reuses a whole cleared received cheque. Pending/posted receipts reserve remaining invoice
capacity. Current locked aggregates and ledger integrity checks commit cash/approval/invoice reconciliation atomically.

Receipt reference is unique per account including history; generated live cheque uniqueness prevents double reuse.
Fresh-evidence reversal appends receipt_reversal debit for real cash/bank refunds, or releases cheque-linked
invoice accounting before cheque bounce reverses the existing bank credit. Original records stay immutable.
Retention release, client advance liability accounting and credit notes remain outside this implementation.

## Planned from the company Drive data (doc 11, 2026-10-08)

Not built yet. Names are indicative; confirm when each step starts.

| Step | Table | Key columns |
|------|-------|-------------|
| 1.7a ✔ | `materials` + `brand` | VARCHAR(80) NULL, indexed (migration 0031) |
| 1.7a ✔ | `vendors` | `commercial_register_no`, `tax_card_no` nullable; approval and editing an approved supplier require both (0031) |
| 3.10 ✔ | `mtos` / `mto_items` | header `location_ref`, `boq_type` (master/variation), `opt_report_ref`, `origin`; lines `qty_with_spare` (≥ qty), `weight_per_m` (defaults from material), `alloy`, `drawing_ref`; sections add GASKET, FASTENER (0031) |
| 3.8 ✔ | `store_documents` 🔒📎 | Shared issue/return/supplier_return header: number, warehouse, project/department/sample centre, PR/original issue/GRN source, date, currency, recipient, paper reference, purpose, draft/pending/posted, approval and posting time (0032) |
| 3.8 ✔ | `store_document_items` | Fixed material/unit and source-line IDs, qty, budget line, review unit_cost (nullable for overhead), original reserved qty consumed/restored; immutable after review |
| 3.8 ✔ | `goods_receipt_items.returned_qty` | Accepted quantity stays immutable; supplier returns add returned quantity and reduce PO received quantity, reopening delivery remainder |
| 3.9 ✔ | `processing_orders` 🔒📎 | number, fixed warehouse/vendor, process, dispatch document date, expected return, currency, instructions, draft/pending/sent/completed, dispatch approval and actual sent/completed timestamps (0033) |
| 3.9 ✔ | `processing_order_lines` | Fixed source/target SKU pair, common stock unit, dispatch qty, agreed processing cost cap, approved dispatch unit-cost snapshot; unique source SKU per order |
| 3.9 ✔ | `processing_receipts` 🔒📎 | Original dispatched line, date, accepted qty, confirmed scrap qty/value, batch charge and incoming unit cost, draft/pending/posted, independent receipt approval and posting timestamp |
| 3.10/5 | `glass_specs` | composition (single/double/laminated), panes mm, spacer mm, treatment, description, supplier price/m² |
| 5 | `product_cut_rules` | product_id, material_id/die, pieces_per_unit, length basis (W/H) + coefficient + offset mm, cut angle, ref (W/H) |

Cost centres for issues: project (budget actual), department (overhead, no project budget), or sample/showroom.
The 2025 names and their canonical mapping are in `database/seeds/company/import/cost_centres_2025.csv`.
Company numbering seen on paper (`MTO-SD-June-V002-B-MD-00`, `WO-MOB-B09-FL-01-Rev.01`) is in doc 10 §4.

### Finance reporting and cache reconciliation (Phase 4.7)

No new business tables. Reports derive from posted `ledger_entries`, current `finance_accounts`, approved unpaid `vendor_bills` / `client_invoices`, and released outstanding `custodies`. Aging uses current date and exact remaining amounts, excluding drafts, pending approvals and deleted records. Running ledger checks use posting ID, including backdated entries. Report mismatch = cached balance minus signed ledger sum; chain/opening errors take precedence. Cache restoration takes current account then ledger locks, verifies exactly one first opening and every running balance, and audits the before/after amount with reason. It changes no ledger, approval, initialization, currency or budget records. External statement matching and historical balance reconstruction are deferred.

### Store posting and shared PR budget recognition (Phase 3.8)

The three proposed document families share headers/items, distinguished by kind. Structured indent and line FKs now connect Phase 5.2; optional paper references remain for direct issues. Signed evidence and independent Supply Chain approval precede
stock posting. Stable ledger sources are issue/issue_return/vendor_return with voucher/item IDs; reservations,
PO remainders, budget consumption and approval commit atomically. Returns restore original issue valuation and
original reserved stock; cost changes during review require resubmission. Project issues reject unknown costs.
Supplier returns keep original acceptance, cap net accepted quantity and receipt-linked bills, and create no cash
or supplier credit entry. Qty-only house-frame vouchers hide prices.

PR issues and payments reconcile the original pr/request/item source: actual qty = net physical issues; actual
amount = original reserved-stock issue value + max(purchased-stock issue value, posted payment shares).
Commitment = max(PR estimate, live PO commitment, original stock value + max(purchased issue value,
posted + pending payment shares)). Direct project issues use issue/voucher/item keys; overhead has no project
budget source. Net original quantities are valued before rounding. PO withdrawal/cancellation removes its own
baseline while preserving genuine physical actuals and remaining payment requirements. See StoreIssues README.

### External processing posting (Phase 3.9)

Known-cost available stock leaves through processing_out/order/line after signed independent dispatch approval.
Returns use processing_in/receipt/line, with original dispatch cost plus batch fee divided by accepted qty,
rounded to two-decimal unit cost. Scrap's original value is retained separately, without incoming stock or
capitalization. Same unit and one-for-one accepted + scrap accounting are required; different units/yields are
not implicitly converted. Current locked posted/pending totals cap custody quantity and line charges. Each return
batch has its own evidence/approval; full accounting of every line completes the order. No cash, project budget,
bill or payment is generated. Terms and original papers freeze; no edit/replay of posted history. See Processing README.


Phase 5.1 quantity rule: every current live draft/pending/approved work-order line claims the source output's
whole-piece capacity within its discipline. Different disciplines may process the same output. Project and
current row locks serialize claims and replacement revisions; a successor takes over its predecessor's claim.
Output specs remain locked once linked, including historical/removed lines. No stock, budget, cash or physical
unit progress is posted. Scalar source dimensions are supported; composite dimensions follow later.

### Indents and linked store vouchers (Phase 5.2, migration 0035)

`store_documents.indent_id` and `store_document_items.indent_item_id` are nullable FKs. Issue drafts copy
only positive indent lines with original PR/budget provenance; original-source returns copy both indent keys.
No indent stock ledger, cumulative issued counter, budget allocation or physical-unit progress exists.
Active draft/pending/approved plans plus unlinked pending/posted net issues cannot exceed original PR demand.
Pending/posted net linked issues cannot exceed their approved indent. Posted original-source returns release
issue capacity without shrinking the approved material plan. Current project locks and locking quantity reads
serialize competing requests. Active indents guard WO/MTO revisions and PR cancellation. No live voucher can
remain when an indent is cancelled; reviewed/posted history is permanent. Destinations are fixed factory/site;
quantities are total stock units without a repeated-location multiplier. One approved PR per indent is an
explicit current limit; separate indents may draw from different linked approved requests.

## Phase 5.4 implementation (migration 0038)

`production_units` links WO/output/project to a permanent physical unit, discipline and progress. Nullable
stored active_unit plus discipline is unique among live assignments; released unstarted/unlabelled claims
soft-delete. `production_logs` stores unique assignment/stage, fixed server start/actors/location/notes,
completion request, completed timestamp/actor and optional late approval. No destructive history edits.
`production_label_batches` stores WO/project, copies, reason and generator/time; `production_label_items`
stores fixed unit/output/project/WO revision/dimension snapshots. They replace the earlier proposed labels table.
Project/current source locks serialize capacity and unit claims; labels and started work prevent release.
All disciplines must be assigned before any log exists. Physical unit status is the minimum live discipline
progress; location is latest reported. WO/MTO revisions lock at assignment; all fabrication mutations/revisions
lock when any WO unit starts. Every current WO fabrication document must be approved before production.
Late completions wait for independent Operations; final approval keeps the completion request time. No stock,
budget or cash posting. Legacy label_printed_at records first PDF generation, not printer acknowledgement.


## Phase 5.5 implemented delivery invariants

Migration 0039 links finished permanent physical units only, never warehouse materials. Project/current-row
locks and a generated global active-unit key serialize delivery holds. Draft removal/deletion soft-releases
holds; dispatched identities remain retained. One WO per note; all live disciplines and global unit must be
ready. Header fixed on creation, unit selection fixed after first submission. Shared signed independent dispatch
updates existing units to shipped; report-specific signed independent partial acceptance updates selected units
to received_on_site. Report rows retain their prior-state snapshot. Pending reports share each unit exclusively;
finalization checks current states and rolls back all rows/approval on failure. Disputes retain shipped status
until a NEW signed acceptance report resolves them. Header status derives from every live delivery row. No
raw-stock, budget, cost or cash posting. No physical returns, acceptance reversal or replacement shipping yet.
See Delivery/README.md, tests/delivery.php and guide §9.18.

## Phase 5.6 site-work invariants (migration 0040)

`site_work_records`: unique number, project FK, installation/handover kind, partial/final coverage, header due
DATE, team/client representative/inspector, notes, draft/in_progress/pending/posted, server start/request/
completion/posting timestamps and actors, real shared approval FK, audit creators and soft delete.
`site_work_items`: record FK, permanent unit FK, accepted delivery-item/report FKs, optional self-FK to posted
installation item, immutable unit/output/specification/location/earliest deadline/prior-status snapshots,
creator and soft delete. One row is one physical piece, without repeat multiplication.

Current project locks and current active-claim reads prevent overlapping same-kind plans. Signed independent
inspection alone posts installed/handed_over. Late review preserves the request timestamp. Final submission
and approval require exactly all active project unit IDs, including prior partial handovers and units hidden
by permissions. Pending/posted final certificates freeze output saves; existing tracked-output deletion guards
retain coverage. No financial closing, stock or budget posting. See SiteWorks/README.md and guide §9.19.

### Phase 6.1 implemented HR records (migration 0041)

employees stores reserved unique code/name, optional user FK, national_id/phone, department FK, position,
hire_date, manager_user_id FK, active status, notes, audit actors/timestamps and soft delete. Generated
active_user gives one live employee per login; users has no redundant employee FK. Populated login identity
cannot be reassigned. Code/hire date lock once any contract history exists. Employee status changes belong to
6.2 clearance, not ordinary CRUD.

employee_contracts stores unique generated number, employee FK and fixed code/name snapshot, fixed_term or
indefinite, start/end dates, optional DECIMAL(15,2) monthly salary/currency, notes, draft/signed, signed paper date,
server signed timestamp/actor and audit/soft-delete fields. Signed terms/files are immutable. Employee-first
locks/current overlap reads protect inclusive signed periods, including concurrent stale snapshots. Separate
renewals must not overlap. Employee deletion refuses any contract history. No payroll, settlement, financial
posting or access disablement. Private fields/files and salary use separate permissions. See Employees/README.md.

### Implemented Phase 6.2 exit records (migration 0042)

resignations stores number, employee_id, immutable employee_code/name, submitted_date, last_working_day,
resignation_reason, draft/pending/cleared status, Finance actor/time/note, shared approval_id and final
cleared_by/at; standard actors/timestamps/soft deletion. Generated active_employee uniqueness permits one
live exit per employee. Only unused unconfirmed drafts delete; all reviewed history remains. Signed source
papers are separate attachment owners resignation and resignation_clearance, each requiring a scan.
Employees.status becomes resigned without rewriting hire date or original signed employment terms.

No duplicate custody/assets/transfer balances or final-settlement ledger. Live custody is derived from
posted children (cached settled values are not authoritative); pending reversals and draft/pending advances
block. All live assigned assets, including retired/lost, block. Unposted beneficiary-linked transfers block.
Beneficiaries.user_id is immutable from creation, preventing clearance bypass by detaching a bank identity.
Cheques have no employee FK; typed names cannot establish complete automatic clearance. Finance explicitly
attests cheque resolution, final settlement and all unlinked/no-login obligations on signed paper.

Users row anchor precedes clearance and linked obligation writes; pending/cleared exits forbid new liabilities.
Current locked checks at Finance confirmation, submission and final approval prevent stale snapshot bypass.
Final HR approval, employee status, is_active=0 and session_version increment commit together; rollback preserves
approval/account on failure. Full-access users require prior role removal through Users. Cleared logins cannot
reactivate via ordinary Users update; rehiring requires fresh employment/login identity. No payroll/cash posting.

### Phase 6.3 derived activity and current operational reports

No new tables or migration. People activity selects only audit_log timestamp, actor, action and entity type/ID;
never JSON, reasons, IP or documents. Actor scopes use user_id/current user department; departed actors retain
history. Fourteen operational counts derive existing scoped source list definitions, current status/date and
DISTINCT source IDs. No snapshot/cache writes, payroll, financial/stock posting, employee scoring or attendance.
Production counts unit+discipline assignments; revisions count separately. Finance counts overdue positive
current outstanding records without adding currencies. See Dashboard/README.md for exact units and scopes.

## Workflow prerequisites — migration 0043
- mto_submittals: immutable-at-review MTO → consultant revision links, unique mto_id/submittal_id, created_by/time; draft changes and revision copying audited.
- production_logs.material_indent_id: nullable FK retaining the factory release evidence on new cutting starts; historic logs stay nullable.
- purchase_order_collections: PO, representative user, paper reference, notes, draft/collected, actual collected_at/by, creator/time and soft deletion. Its own polymorphic attachments and audit history remain retained.

---

## Finance reference implementation — migrations 0048–0054 (9 November 2026)

| Tables / columns | Behaviour |
|---|---|
| `analytic_accounts` | Unique code, name, purpose, operating/management group, optional project/department/client; active flag and locked used identity |
| `finance_parties` | Unique code/name, optional email and unique client/vendor/employee role links; no login needed |
| `finance_journals` | Named unique codes, manual-entry and active flags; generic journal families only |
| `gl_accounts` additions | Arabic name, partner/analytic policies, financial report group; memo main type excluded from financial statements |
| `journal_lines.analytic_account_id` | Allocation preserved on reversals; optional project/department association |
| `contract_boq_lines`, `contract_deduction_rules` | Signed frozen priced work/milestones and A/B accounting rules |
| `progress_billings` additions | Billing basis, JSON cumulative percentages, extra deductions |
| `progress_billing_lines`, `progress_billing_deductions` | Immutable calculation snapshots per approved/certified document |
| `customer_advances`, `customer_advance_applications` | Pre-invoice funds, pending reservations, invoice applications/recovery, approved refunds/reversals |
| `custodies` additions | Nullable login or finance party, derived transfer source, optional cleared issued cheque or held-income account/VAT |
| `custody_settlements` additions | Recipient login/party and vendor bill references; noncash settlement kinds |
| `treasury_statements`, `treasury_statement_lines` | Declared opening/ending balances, workflow and evidence; unique matched ledger movements; closed-period cash guard |

No reference customer transactions, names or balances are seeded. See [workflow scope](12-FINANCE-WORKFLOWS.md).
