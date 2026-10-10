# Data needed from ALU ADAMS · البيانات المطلوبة

To load your data into the new system, please send each list as an **Excel file (.xlsx)**, one sheet per
list, using the columns below. Columns marked **★** are required. Others are welcome if you have them.
Arabic or English text is fine. If a list already exists in another format, send it as-is and we will
convert it.

Please keep codes exactly as they are used today (e.g. Art No. `20844130`, `TYPE 103`, project `46`), because
documents will reference them.

### Status after the Supply Chain Drive folder (2026-10-08)

The Drive shows how the company works (doc 11). Its 2025 data is **test data only**: production starts from zero
(doc 09 #26), so the lists below are still needed fresh for go-live. Test seed: `bin/seed-company.php`.

| List | Status | Still needed |
|------|--------|--------------|
| 1. Documents | MTO, WO, Output List, Indent, Cutting List, Glass Order ✔ (doc 10) | Optimization sheet, PR, RFQ, PO, GRN, store issue voucher, delivery note, handover, all finance/sales forms, approval chains |
| 2. Vendors | 73 suppliers ✔ (names, category, purchase history) | CR, tax card, payment terms, contacts |
| 3. Products | Window types per project (W01…, system, typology) ✔ from WO packs | Company-wide product catalogue / TYPE list, drawings |
| 4. Clients | Names only (SODIC with several projects, MOBCO, private villa owners) | Client register, codes, sub-client structure, contacts |
| 5. Materials | 2,756 store items ✔ (code, description, brand, colour, length, unit for aluminium, price), 1,028 catalogue weights ✔ | Units for accessories, min stock levels, confirmation of flagged defaults |
| 6. Assets | — (serialised tools are inside the accessories store) | Asset register |
| 7. Users | — | Users and roles, office/factory IPs |
| 8. Projects | 2025 cost centres with issued values ✔ | Project codes, PMs, zones, contract values, active/closed |
| Opening stock | 2025 ledgers ✔ (count sheets prepared) | Physical count at the go-live date |

---

## 1. Finance, Sales & Operations documents · مستندات المالية والمبيعات والتشغيل

Send **2–3 real, filled examples** of each paper/Excel form you use today. We will rebuild them so the
system prints the same layout.

- Finance: cheque (issued + received), bank transfer order, payment voucher (إذن صرف), custody form (عهدة) and its
  settlement, safe count/adjustment, vendor invoice, client invoice, progress billing (مستخلص), any finance
  report you use monthly
- Sales/Commercial: client information form, quotation, contract template, contract extension
- Operations: MTO ✔ (received), Work Order ✔, Output List ✔, Indent ✔, Cutting List ✔ (received),
  optimization sheet, purchase request, RFQ, purchase order, goods receipt, delivery note,
  handover certificate
- Your **current numbering rules** for each document (e.g. how `46/26/7` and `CL10-B02-AL-01` are built)
- Your **approval chain** per document (who prepares, checks, approves, and any amount limits)

## 2. Vendors + Contacts · الموردين وجهات الاتصال

| Column | Example |
|--------|---------|
| Vendor code (if any) | V-001 |
| ★ Vendor name | Rashidi Accessories |
| ★ Category | Aluminium / Glass / Accessories / Steel / Services |
| ★ Commercial register no. (سجل تجاري) | |
| ★ Tax card no. (بطاقة ضريبية) | |
| VAT registration no. | |
| Address, City | |
| Phone, Email | |
| Payment terms (days) | 30 |
| Approved supplier? (Y/N) | Y |
| Contact person name ★, position, mobile ★, WhatsApp, email | *(one row per contact on a second sheet, with the vendor name)* |

Please also send scans of each vendor's commercial register and tax card if you have them (file name = vendor name).

## 3. Products list · قائمة المنتجات

The **types of final products** you make (window/door/façade types):

| Column | Example |
|--------|---------|
| ★ Product code | TYPE 103 |
| ★ Name / description | Sliding window |
| ★ Category | Window / Door / Curtain wall / Cladding / Skylight / Railing / Other |
| ★ System | RAUSCH W50 / S70 / … |
| Default finish | RAL 9010 |
| Default glass | 6mm clear |
| Drawing file name | type-103.pdf |
| Typical materials per unit (optional) | profiles + accessories per piece, if you have a standard list |

## 4. Clients list · قائمة العملاء

| Column | Example |
|--------|---------|
| Client code (if any) | |
| ★ Client name | |
| ★ Parent client (if this is a sub-client) | *empty for main clients* |
| ★ Type | Developer / Contractor / Individual / Government |
| Commercial register no., Tax card no. | |
| Address, Phone, Email | |
| Contact person(s): name ★, position, mobile ★, email | *(second sheet)* |

## 5. Material list · قائمة الخامات

The most important list: aluminium bars (أعواد ألومنيوم), glass, accessories, gaskets, screws, steel.

| Column | Example |
|--------|---------|
| ★ Code / Art No. | 20844130 |
| Die no. (if different) | |
| ★ Description | SASH |
| ★ Category | Aluminium profile / Glass / Accessory / Gasket / Screw / Steel |
| System | RAUSCH W50 |
| ★ Unit | BAR / PCS / SET / L/M / M2 / KG |
| ★ Vendor | (name, as in the vendors list) |
| Vendor's code for this item | |
| Bar length (m) | 6 / 6.5 |
| Width / Thickness (mm) | glass: 6, 8, 10… |
| Weight per metre (kg/m) | aluminium only |
| Colour / Finish | RAL 9007 |
| Glass type | Clear / Reflective / Laminated / Double |
| Last price + price basis | 310.85 per KG / 19.5 per PCS |
| Minimum stock level | 20 |
| Current stock quantity + warehouse | 35, Factory store |

## 6. Assets list · قائمة الأصول

| Column | Example |
|--------|---------|
| Asset code | AST-014 |
| ★ Name | Double-head cutting saw |
| ★ Category | Machine / Vehicle / Tool / IT / Furniture |
| Brand / Model / Serial no. | |
| ★ Location | Factory |
| Custodian (employee name) | |
| Purchase date, Purchase value, Vendor | |
| Warranty end date | |
| Next maintenance date | |
| Status | Active / Under maintenance / Retired |

## 7. Users list with roles · المستخدمين والصلاحيات

| Column | Example |
|--------|---------|
| ★ Full name | Eng. Mahmoud El-Said |
| ★ Email (company) | |
| ★ Mobile | |
| ★ Department | Technical Office |
| ★ Job title | Technical office engineer |
| ★ Role in the system | see list below (or describe what they should see and do) |
| Direct manager | |
| Projects they work on | 46, 52 |
| Can approve? What, and up to what amount? | POs up to 50,000 |
| Works from the office/factory only, or also remotely? | for the IP whitelist |

Suggested roles: CEO, System Admin, Commercial Director, Sales, Estimation, Operation Manager, Technical Office
Engineer, Supply Chain Manager, Purchasing, Storekeeper, Production Manager, Production Supervisor, Project Manager,
Site Engineer, Finance Manager, Accountant, HR, Data Entry.

Please also send the **public IP address(es)** of the office and factory internet lines (for the IP whitelist).

## 8. Projects list + Final products · المشروعات والمنتجات النهائية

**Sheet A: Projects**

| Column | Example |
|--------|---------|
| ★ Project code | 46 |
| ★ Project name | OCT FACTORY |
| ★ Client (and sub-client) | |
| Contract no., contract value, start date, end date | |
| ★ Project manager | Eng. Tamer Gad |
| Site address / Google Maps link | |
| Zones / buildings | CLUSTER 10 – B02 |
| ★ Current stage | Shop drawings / Procurement / Production / Installation / Handover / Closed |
| Budget per category (if available) | Aluminium, Glass, Accessories, Labour… |
| Progress billings so far: no., date, amount, collected? | |

**Sheet B: Final products per project** (the "Output List")

| Column | Example |
|--------|---------|
| ★ Project code | 46 |
| Zone | CL10-B02 |
| ★ Item code | TYPE 103 |
| Description | Sliding window |
| ★ Width (mm) | 1500 |
| ★ Height (mm) | 1500 |
| ★ Quantity | 1 |
| Finish | RAL 9010 |
| Status | Not started / In production / Delivered / Installed |

---

### Also helpful
- Opening balances: each safe (خزينة) and bank account, as of a cut-off date
- Cheque books in use: bank, first serial, number of leaves, last used serial
- Open cheques (issued and received) with due dates
- Open purchase orders and unpaid vendor invoices
- Open custodies (عهد) per employee

### Project register import available (Phase 2.1)

Projects, project zones and project team templates are available from the Projects page. Import clients and
users first; use client code, manager username/email and stage keys/labels. Dates accept ISO or Excel dates.
Import projects next, root zones next, then child zones referencing already imported parent codes. Team
files reference existing project codes and active usernames/emails. Contract values/numbers, budgets,
billings and final-product dimensions are collected separately and will be loaded through their workflows.

Phase 2.6 adds an Output items import template: project code, optional zone code, product code, output item
code, description, width/height in mm, whole-piece quantity, optional finish code/glass specification/notes.
Import zones/products first. Same output code may occur in different zones. Areas and permanent unit codes
are generated, never imported; production state and label dates are not imported. Product BOM templates
accept optional quantity basis (fixed, width_m, height_m, perimeter_m, area_m2), defaulting legacy files to fixed.
Confirm coefficients against material stock units before treating estimates as an MTO.

### Technical office imports available (Phase 3.1)

Site visits accept project code, optional same-project zone code, visit date, active team visitor (username,
email or unambiguous name), findings and measurements-confirmed flag. CSV/XLSX and Excel dates are supported.
Imported visits must remain unconfirmed until their measurements are entered and checked. Record opening
measurements inside the visit after import; dimensions use mm and quantity uses whole pieces.

Submittals accept project code, type (shop_drawing/sample/material_approval/calc), title, consultant/reviewer,
response due date and notes. Only new draft series can be imported. Numbers/revisions are generated; review,
submission and consultant decisions require their actual workflow and protected evidence. Imports are atomic
and respect project/create scopes. Real company surveys, technical registers and document templates have not
yet been supplied. Fictional training examples do not complete company-list loading (Phase 1.7).

### MTO line imports available (Phase 3.2)

Create an MTO header first. Import lines by its current draft number, section (ALU/ACC/GLASS/STEEL/OTHER),
description, unit, positive quantity and required date. Material codes are optional; linked materials use
stock units. Optional output and approved compatible budget links use record numbers. Dimensions/weight,
art number, finish, remarks and permitted prices are supported. Excel dates are accepted. Imports are atomic;
workflow, snapshots, numbers and calculated totals cannot be imported. The dedicated PDF follows the documented
MTO sections/columns; exact matching to company paper requires the source sample in this workspace.

### Opening stock import available (Phase 3.3)

Create a draft warehouse opening count first. Import its record number, material code, positive counted
quantity in stock units, optional permitted unit cost and notes. Each material is counted once in the draft.
Import does not post balances; attach the count evidence and obtain Supply Chain approval. Never use a second
opening to adjust an initialized material/warehouse. Real opening stock files are still required; fictional
training quantities do not complete company-list loading.

Phase 3.4 purchase-request estimate import is available for existing editable copied lines: Request number,
MTO line number, Requested quantity, Approved budget line record number, optional Estimated cost per stock
unit, and Reason for change. It updates quantities/estimates with atomic validation, never source identities,
stock checks or approval. The company's exact purchase-request paper template remains pending; current
CSV/XLSX/PDF exports use the scoped header/line lists. Real company master-list loading (1.7) remains pending.
