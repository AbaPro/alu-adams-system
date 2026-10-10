# 11 · Company Data (Supply Chain Drive) — Findings and Plan Changes

> **The company's Drive folder is the source of truth for how the company works** (doc 09 #20); its 2025 data
> is **test data only** — production starts from zero (doc 09 #26). Where it conflicts
> with an assumption in docs 01–10, the Drive wins and the plan changes here. Extracted data, importer-ready
> files and the rebuild/dry-run tools are in [`database/seeds/company/`](../database/seeds/company/README.md).
> Printed-document layouts from the same folder are in [doc 10](10-DOCUMENT-TEMPLATES.md).

## 1. What the company actually runs today

| Area | Evidence in the Drive | Scale (2025) |
|------|-----------------------|--------------|
| Two store ledgers | Aluminium store and Accessories & tools store workbooks. Item list (CODE), movement log (MODLE), pivot report, value by vendor, cost by cost centre | 1,131 + 1,613 items · 4,574 + 9,909 movement lines · 1,068 IN and 2,357 OUT vouchers |
| Store value 31-Dec-2025 | Recomputed from the ledgers (positive balances × last price) | ≈ EGP 19.4 M aluminium · 9.8 M accessories |
| Suppliers | Supplier column of every receipt, vendor pivots, glass price list, catalogues | 73 distinct real suppliers after merging spellings |
| Projects / cost centres | "TO" column of every issue | 29 projects, 22 private clients, 8 internal departments, 4 sample/showroom, 6 vendor returns |
| Largest 2025 issues (EGP) | SODIC VYE 20.9 M · SODIC June 11.3 M · MOBCO 10.6 M · SODIC Karmell 8.8 M · El Soadaa 6.8 M · SODIC VYE-NEO 5.6 M · Monorail 1.7 M · Factory 1.1 M · Hart Work 1.0 M | |
| Production paperwork | 8 work-order packs (AL, GL, FL, GI, ST, SP, BR, top-hung) and one MTO | Output lists, indents, 11 cutting lists with 217 cut pieces and 390 accessory lines |
| Supplier catalogues | El Sherif/MAC (17 systems, scanned), Alumil (10), VAYRO (5) | 1,028 profile weights extracted (kg/m) |
| Price lists | Alumil accessories V11 (2,348 items, discount groups), glass (39 types/m²) | |

## 2. Plan vs. reality

| Topic | Plan assumed | The Drive shows | Plan change |
|-------|--------------|-----------------|-------------|
| Material identity | One material per art no. with bar length/colour attributes | Stock code is a **SKU**: `Alu-{brand group}-{die} - {colour} - {bar length}` (e.g. `Alu-201-M 9518 - 1000A - 6500`). One die exists in up to 32 colour/length variants. ≈350 legacy codes (8-digit, descriptive glass/ACP names, 532 accessory items with an Arabic name only) | Keep the company's SKU pattern for new materials (test seed uses the 2025 codes). `die_no`, colour, finish and length are attributes of the SKU; `brand` added |
| Brand vs. supplier | Default vendor only | Store records **brand** (El Sherif, Alumil, Reynaers, SAPA, Rausch, PS, Local) separately from who sold it (Alumil profiles also come from DPG, Hydro Metal, Delmar…) | Add `materials.brand` (lookup or free text) |
| Systems | RAUSCH W50/S70 examples | El Sherif: Rock 60, Jumbo 100, Sonata 45, Tempo 84, Panorama 52/62, Tango 60, Kito 20 … Alumil: M9400, M14600, M7, CW-M6, Smartia P100 … VAYRO; Rausch, Reynaers and SAPA only as leftover stock | Load the 34 real systems (`import/04_systems.csv`). The El Sherif die prefix identifies the system |
| Material categories | Aluminium profile, Glass, Accessory, Gasket, Screw/fixing, Iron/steel, Sheet metal | Also ACP cladding, stainless steel, and a large **Tools** group (671 items) mixing consumables (drill bits, paper, pens) with serialised equipment (Sokkia levels, drills) | Add Cladding (ACP), Stainless steel, Tools & consumables. Serialised tools move to **Assets** during 1.7 |
| Units | BAR, PCS, SET, L/M, M2, KG, SHEET | Also PAIR, M3, packs. Arabic `عود` (bar), `عدد` (pcs), `م/ط` (linear metre). **Accessory items have no unit at all** in the store list | Add PAIR, M3, PACK. Units for 1,566 accessories are inferred and flagged; the storekeeper confirms them |
| Finishes | RAL codes | RAL + suffix (`7024SD`, `7024SDF`, `1013A`), MF (mill), Anodized, supplier colours (Akzo-9006, 1000A, No.7) | 42 finishes loaded. Suffix meaning to confirm |
| Weight per metre | From a material list | No weight column in the stores. Catalogues give kg/m | 457 materials get catalogue weights. Price per kg becomes possible |
| Vendors | CR and tax card numbers required | Supplier names only. No CR/tax/payment terms anywhere | CR/tax card become **optional at creation**, required before *approved supplier*. Payment terms optional |
| Warehouses | Factory store + one site store per project | Two factory stores. Material leaving to a site is an **issue** ("To Site"), and site stock is not tracked | Two warehouses. Site stores stay optional (not created at go-live). "To Site" is an issue to the project |
| Opening stock | Import current stock | The 2025 ledger is not reliable for balances: **399 items go negative** (154 aluminium items have the stock under a sibling colour/length code; 188 items were issued with no receipt) | Production starts from zero: opening stock = **physical count at go-live** through the existing opening approval flow. The ledger closing is used only as test opening stock |
| Store issues | Only through Phase 5 indents | ~2,400 OUT vouchers/year straight from the store to projects, factory, departments, samples. Indent sheets exist in WO packs | **New step 3.8**: store issue and return vouchers (project or department cost centre), before Phase 5 |
| Returns | Not modelled | "Return" from site/factory, "Return To Vendor" (1,810 bars, 5,410 accessories) | 3.8 includes returns to store and returns to supplier |
| External processing | Not modelled | Bars go out for **painting / paint stripping** and come back (`خروج للدهان`, `دخول من الدهان`, `ازاله`). Accessories go to external processing (Abu Zaabal) and return. A colour change means a **different SKU** | **New step 3.9**: processing orders that send stock out, receive it back (possibly as another SKU) and add the processing cost |
| Cost centres | Projects only | Issues also go to departments (production, smithy workshop, HR, security, accounts…), showroom samples and mock-ups. Small private villas are their own cost centres | Issues carry a cost centre: project, or department (overhead, no project budget), or sample |
| Accessory sales | Not in scope | "Accessory sales (October)" appears as a cost centre | Open question (doc 09). No module until confirmed |
| Clients/projects | One client per project | SODIC is one developer with June, VYE, VYE-NEO, VYE-NOVA and Karmell. MOBCO has buildings 07/09. Project names are spelled 2–4 ways | SODIC → sub-clients / projects. Canonical names in `import/cost_centres_2025.csv`. Project codes for current projects are not in the Drive (old ones were `37/2019`) |
| Output list | Items per zone | "Output list **per villa**" with `QTY=12 VILLA, NO.(1,4,6…)`: one typical villa model repeated | Phase 5: zone multiplier (typical zone × count) or zone per villa. See §4 |
| BOM | Material qty per unit with basis coefficients | Cutting lists give, per type: profile die, cut length relative to W/H, pieces per unit, cut angle. Accessories per unit. Glass panes per unit | Phase 5 adds **cut rules** per product (die, pieces/unit, length = a·W + b or a·H + b, angle). Bars come from cut lengths + optimisation. The existing quantity BOM stays for estimates |
| Glass | No GTO (decision #5) | Glass WO + Glass Order per glass spec (single/double, panes, treatment). Price list per m² by supplier | Keep no GTO. Add a **glass spec** lookup (composition, thickness, treatment, supplier price/m²) used by glass orders and MTO glass lines |
| Supplier price lists | Last price per material/vendor | Alumil publishes a dated accessory list with discount groups | Import offers for stocked items only. A full price-list module is deferred |
| Numbering | `46/26/7`, `CL10-B02-AL-01` | `MTO-SD-June-V002-B-MD-00`, `WO-June-V002-B-MD-AL-01-00`, `WO-MOB-B09-FL-01-Rev.01` | Numbering settings get `{client}`, `{project}`, `{zone}`, `{discipline}`, `{rev}` tokens (doc 10 §4) |

## 3. New and changed roadmap steps

**Decision 2026-10-08 (doc 09 #26):** the company starts production **from zero**. The 2025 Drive data is not
migrated; it seeds the system for testing only. New fields go in now and can be changed or removed later.

| Step | Scope | Status |
|------|-------|--------|
| **1.7a** Importer & field fixes | Vendor CR/tax optional until approval. Lookup imports resolve references by code/name/username/email. `materials.brand`. New units (Pair, m³, Pack) and categories (Cladding (ACP), Stainless steel, Tools & consumables). Budget category `cladding` | **Done** (migration 0031) |
| **1.7b** Company test seed | `bin/seed-company.php` loads the Drive data through the real importers into `aluadams_company` (browse on :8092): 73 vendors, 35 systems, 2 stores, 6,069 materials (store items, Alumil price list, glass types, catalogue profiles with kg/m), 18 products with cutting-list BOMs and shop drawings, 42 projects with zones/outputs, the 2021 MTOs, 1,486 files (catalogue pages, supplier catalogues, workbooks), posted opening stock. Idempotent; refuses production. Use a separate test database: screenshots use the fictional demo data | **Done** |
| **1.7c** Go-live master data | The company enters (or imports fresh lists of) users, vendors, clients, materials, projects at go-live | Waits for go-live |
| **1.7d** Go-live stock count | Physical count per store through opening counts. Nothing is carried over from Excel | Waits for go-live |
| **3.8** Store issues & returns | Issue voucher (إذن صرف) from a store to a project or department cost centre, with optional WO/indent link. Return to store. Return to supplier (retains original acceptance, reduces net received quantity). Budget actual on project issues. Issue PDF | **Done** (0032); structured indent links added in 5.2 (0035) |
| **3.9** External processing | Processing order to a processor (painting, stripping, external machining): send stock out, receive it back as the same or another SKU (colour change), with processing cost, evidence and overdue reminders | **Done** (0033) |
| **3.10** PDF frame | Shared frame (`Pdf::document`, title band partial) and MTO "Material Allocation" restyle with priced variant, form number/version settings | **Done for MTO**; other PDFs move to the frame when touched |
| **5.x** additions | WO disciplines (AL/GL/FL/GI/ST/SP/BR), glass orders, cut rules + cutting lists, typical-zone multiplier, indents feed 3.8 issues | Phase 5 |

**Order:** 4.7 → 3.8 → 3.9 are complete; next is Phase 5. 1.7c/1.7d happen at go-live.

## 4. Data model changes (detail in doc 04)

- **Done (0031):** `materials.brand`; `vendors.commercial_register_no`/`tax_card_no` nullable, approval requires them.
- **Done (0032):** `store_documents` / `store_document_items` consolidate issues, store returns and supplier
  returns by kind. Cost centre is an existing project, department or sample/showroom reference. Immutable PR,
  original issue and GRN line identities; review cost/reserved snapshots and signed second-person approval.
  Ledger types issue/issue_return/vendor_return. `goods_receipt_items.returned_qty` retains gross acceptance
  while reducing net PO received quantities. Project PR issues reuse original budget sources; direct project
  issues use issue/id/line. Structured work-order/indent identities are linked through Phase 5.2; direct vouchers may retain paper references.
- **Done (0033):** `processing_orders` with fixed processor/store, service, due date; source/target
  `processing_order_lines` with qty, known dispatch cost and agreed fee cap; partial `processing_receipts`
  with accepted units, confirmed scrap and charges. Independent signed dispatch/return approvals post
  processing_out/processing_in. Same-unit one-for-one conversion, immutable custody and capitalized fees.
- MTO fields from doc 10 D1 (**done**, migration 0031). A glass spec lookup. Product cut rules (Phase 5).

## 5. Test-seed import results (2026-10-08)

`bin/seed-company.php` on a clone of the local database: every file imports with no row errors and no placeholder
values; both stores' openings post through the normal second-person approval; a second run imports nothing and
reports every row as already present. The earlier blockers (vendor registration required, systems vendor by ID
only) were fixed in 1.7a.

## 6. Data-quality notes (test data only)

These no longer block anything because production starts from zero. They explain oddities testers will see.

1. **Negative ledger balances**: 399 items (`import/09_opening_exceptions_negative_balances.csv`) are not in the test opening stock.
2. **Units inferred** for 1,566 accessory items (`import/_flags.csv`).
3. **Duplicate spellings** of projects and suppliers merged by the build script (e.g. Karmell ×5).
4. **Legacy codes** without the SKU pattern (≈350 aluminium, 532 Arabic-only accessory names) are kept as codes.
5. One movement dated 1952, 11 voided rows (`لاغي`), 6 descriptive codes longer than 80 characters (`ALU-L00n`).
6. No minimum stock levels exist, so A5 stays silent on test data.

### Phase 3.8 implementation decision

Store issues, returns to store and supplier returns share store_documents/items with fixed source references.
All Drive cost-centre families are represented: project, department, sample/showroom and supplier return.
Phase 5.2 now provides structured indent/work-order references alongside optional paper text. Signed independent approval,
immutable stock postings, original reservation restoration and original PR budget recognition are implemented;
supplier returns reopen order delivery remainder without inventing cash/credit notes. Project costs require known
valuation; overhead can retain unknown valuation. Staff documentation and fictional training examples are in
USER-GUIDE §9.12. Phase 3.9 external processing is now complete; next is Phase 5. Production still starts from zero.

### Phase 3.9 implementation decision

External processing supports multi-line dispatches, changed-finish or same-SKU returns, partial batches and
confirmed scrap. Only known-cost available stock dispatches; original project reservations remain protected.
Accepted + scrap units account for original custody one-for-one in the same stock unit. Charges stay within
fixed agreed per-line limits and join accepted incoming unit cost, rounded to ledger unit-cost precision.
Scrap value is retained separately; all-scrap batches require zero charge. No implicit unit conversion, cash
payment, vendor credit, VAT entry or project consumption is generated here. Finance records real bills/payments
separately; later project issues recognize processed stock cost. A31 tracks overdue custody with independently
scoped recipients. Warehouse stock owns navigation; return batches have no sidebar entry. Next: Phase 5 work
orders/production/site using the Drive WO disciplines and paper packs.


### Phase 5.1 implementation decision

Work orders implement the Drive's AL/GL/FL/GI/ST/SP/BR disciplines, multiple processing routes, order type,
location reference and repeated typical-villa output list. The existing project output quantity means total
physical pieces: whole pieces per location × identical locations must fit that total within each discipline.
Current drafts reserve that capacity too. Independent disciplines can work on the same output without inventing
extra physical units. Revision drafts replace the previous claim but retain immutable approved paper history.
One or more current approved MTOs link the package. Header and output PDFs are implemented; Phase 5.2 indents now feed
the existing approved store issue engine rather than a new stock ledger. Scalar output dimensions are the
current source model; composite widths/glass groupings follow with cutting/glass work. No production progress,
material issue or financial posting is implied by work-order approval. Production still starts from zero.


### Phase 5.2 implementation decision

Factory/site indents are fixed-source approved material requests against a current approved work order and
one approved PR for a linked current approved MTO. Existing 3.8 vouchers fulfil them through partial handovers
and original-source returns, retaining original reservations and budget keys. No duplicate stock/cost posting.
Draft plans count against request capacity; pending vouchers hold indent capacity; posted returns reopen it.
A signed store handover is required for physical approval; optional indent supporting papers are frozen during
review. Source/destination/material identities are fixed. Active indents prevent WO/MTO revisions and PR
cancellation; unused indents can be cancelled, while reviewed voucher history remains permanent. Replacement
of an indent after physical handover is deferred. Quantities are total stock units, without applying the work
order's typical-location multiplier again. PDF D5 uses the shared frame, category groups and In.02 version.
Next: 5.3 cutting lists, optimization and glass orders. Production starts from zero; examples stay fictional.

## Phase 5.3 implementation decision (2026-10-09)

D6/D7 now use explicit product cut rules, retained fabrication snapshots and separate pane dimensions/layers.
BOM stock-unit estimates cannot supply discrete saw pieces. No company optimization output sample exists;
the implemented deterministic first-fit-decreasing proposal charges kerf per piece and trim at both ends,
without claiming minimum bars or machine suitability. It does not reuse offcuts or post stock/progress/costs.
PDF/PNG/JPEG drawings remain protected; only the first PNG/JPEG Drawing up to 8 MB embeds automatically.
Production still starts from zero; company Drive records remain separate test data. Next: 5.4 physical progress
and labels, followed by delivery/site workflows.

Phase 5.4 is implemented: permanent unit assignment, separate discipline progress, ordered server-timed stages,
late independent Operations approval and retained 100 × 60 mm QR labels. Plan every discipline before any
physical work starts; no missing discipline is inferred. All current fabrication instructions must be approved;
source changes lock after physical start. Current location is last reported, and label generation does not
confirm printing. No rework, printer integration or scan workflow yet. Next: 5.5 dispatch/delivery/site receiving.


Phase 5.5 is implemented for finished physical units only: WO-linked ready-unit delivery notes, signed
independent dispatch, partial signed site receiving, disputes and new signed acceptance to resolve them.
No company DN specimen was supplied, so initial house-frame papers are explicit templates. Raw materials
continue through existing store vouchers. No duplicate stock, cost, budget or cash engine. Permanent unit
identities are preserved. Physical returns/replacements/loss write-offs and acceptance reversals remain later
scope. Fictional screenshots are on the main demo database only; company test data is untouched. Next: 5.6.

### Phase 5.6 implementation decision (2026-10-09)

Installation and partial/final handover retain the same permanent units and accepted delivery evidence.
Signed inspection requires independent review, with an extra Operations step for late requests. Final covers
all active project pieces including prior partial handovers; it freezes output changes but leaves financial
closure separate. Company installation/acceptance certificate samples have not been validated: use the house
frame and SITE.01 until actual papers arrive, without claiming template fidelity. Snag/rework/reversal and
abandoned-start workflows remain later scope. Fictional SITE-DEMO pieces live only in the demo database;
company 2025 test data remains separate and production still starts from zero. Phase status: PROGRESS.md.

Phase 6.1 employee/contract demos use fictional DEMO-EMP-001 with no login. Employee imports link existing
usernames when provided; neither Users nor finance identities are recreated. Salary/contract files are private.
Company HR paper samples remain unvalidated; generated HR.01 is only a record summary. Company 2025 test data
is untouched and production still starts from zero. Resignation clearance follows in 6.2.

### Phase 6.2 clearance implementation

Clearance reuses existing user-based custody/asset and beneficiary identities; no parallel balance register.
Cheques have typed counterparty names and no employee FK, so Finance must manually review all cheque papers
and confirm signed final settlement. No historical company employee data was inferred or loaded. New guide
examples use DEMO-EXIT-* employees only in the main fictional database; company test database untouched.
