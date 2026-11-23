# 10 · Printed Documents (PDF) — Paper Forms and Templates

> Source: the company's Supply Chain Google Drive folder (`google-drive/Supply Chain/`, received 2026-10-08).
> This doc records what the company prints today and defines how the system's PDFs must look.
> Reference screenshots of the original forms are in [`design/paper-forms/`](design/paper-forms/).
> Visual tokens come from doc 03 §6. Data fields come from doc 04. Update this file when a template changes.

---

## 1. What the Drive folder contains

| Group | Files | What it is | How we use it |
|-------|-------|------------|---------------|
| **Templates** (`Templets/`) | `MTO 13-3-2021#121 REV1.xlsx` | Material Take-Off, printed as **"Material Allocation"**, plus a *Material Balance* sheet and lookup lists | Layout source for the **MTO PDF** (Phase 3.2, exists, needs restyling) |
| | `WO-June-V002-B-MD-AL-01-00.xlsx` (main) + 8 in `More../` | **Work Order packs**: WO cover, Output List, Indent to Factory/Site, one Cutting List per window type, Glass Order | Layout source for all **Phase 5** production PDFs |
| **Warehouse workbooks** | `مخزن الألمونيوم بعد التحسين 31-12.xlsm` (aluminium store), `مخزن الاكسسوار بعد التحسين31-12.xlsm` (accessories & tools store) | Item code list, 2025 stock movement log (≈4,600 aluminium / ≈6,600 accessory movements), pivot **stores report**, value by vendor and by cost centre | Defines the **stock report PDF** and the real material code format. Holds opening balances and prices for Phase 1.7 / 3.3 imports |
| **Price lists** | `PRICE FOR GLASS.xlsx` (39 glass types, supplier, unit price/m²), `20-Alumil MISR_ACC_Pricelist_07072026_V11.xlsx` (2,348 Alumil accessories: code, unit, category, list price, discount group, net price) | Supplier price data | Material master and supplier offers import (Phase 1.7). No PDF needed |
| **System catalogues** | Sherif Ali Hassan / El Sherif "MAC" (17 PDFs, image only), ALUMIL (10 PDFs), VAYRO (5 PDFs) | Supplier profile drawings with **die code and weight kg/m** per system (SAMBA 40, PANORAMA 52/62, JUMBO 100, M9400, M14600, Horizon SD60S…) | Reference for Systems lookup and material `weight_per_m`. VAYRO and most ALUMIL PDFs have extractable text tables (`No · Name · Code · Weight`). MAC and ALUMIL M9400/M940/M15000 are scanned images and need manual entry or OCR. Attach them as documents to the System/vendor records. They are not system outputs |

`WO-MOB-B09-FL-01-Rev.01.xlsx` and `… (1).xlsx` have identical content.

## 2. The company's paper house style (what all forms share)

Every template uses the same Excel frame, which the factory knows well. Our PDFs keep this **structure**
and use the brand colours from doc 03 §6 (decision kept: same layout, recoloured to the brand).

![MTO paper form](design/paper-forms/01-mto-material-allocation.png)

| Part | Paper form today | System PDF |
|------|------------------|------------|
| **Title band** | Full-width band (navy `#3E4C6B`; grey `#808080` on Cutting List), white form icon on the left, large white title, small `Version: WO.02 / In.02` top-right, logo on a white tile at the right end | Band `--ink-800`, white title, form version text, logo on white tile. Icon optional (Tabler glyph rendered as SVG) |
| **Info tab** | Dark-blue tab (`#1F497D`) with serif label (`Allocation Info.`, `Order Info.`, `Output Details`, `Cutting List`) on a rule that spans the page. `Ref No.` on the right of the rule | Same tab-on-rule pattern in `--brand-500`. `Ref No.` right-aligned in Plex Mono |
| **Header grid** | Label: value pairs with underlined values, 3–4 columns | 4-column label/value grid with bottom borders `--ink-300` |
| **Checkbox panels** | Processing Route / Order Type / Contents / Goods delivered to, each a light-blue header bar and `X` boxes | Same panels. Ticked = ☒ glyph plus bold label (not colour alone) |
| **Line table** | Navy header row (`#17375E`) with white bold text, grey **category rows** (`Item Category: AL-PROFILE`), heavy outer border, blank padding rows | Header `--ink-800`/white, category rows `--ink-100`, no blank padding rows (print only real lines) |
| **Authorization block** | `Prepared By / Reviewed By / Approved By` (MTO, box at top-right) or `Issued/Prepared by · Signature · Date` ×3 rows (WO, bottom) | Filled from the approval timeline: name, role, decision date. Signature column shows the stored signature image if present; otherwise "Approved in system <timestamp>" |
| **Notes box** | Pale-yellow box (`Notes:` / `For glass ref. to:`) | Notes box with `--warning-50` tint |
| **Footer** | Cutting List only: `Retention Period: Job Completion · Retained By: Job File / PDG Office` left, `Form # QR 012-8 rev.a` right. Page `x of y` on some sheets | Every PDF: document ref + revision, `Page x of y`, printed by/at, QR to the record (doc 03 §6). The form number and retention text come from settings per document type (see §5) |

**Fix these paper problems in the system version:**
- Dates on the sheets are `=TODAY()` formulas, so the printed date changes each time the file opens. The PDF prints the stored document date.
- Hand-typed totals and empty filler rows: the system calculates totals and prints only real rows. Long tables repeat their header row on each page.
- Mixed units in headers (Output List says `L/W (m)` but values are millimetres; MTO length in mm while our `mto_items` stores metres). The PDF shows **mm** for all piece dimensions, as the factory does.
- Arabic item descriptions appear in data (`ضلفة سلك`, units `عود`, `عدد`, `م/ط`). mPDF with DejaVu Sans renders them. The UI stays English (decision #1), but data text keeps its language. Set `autoScriptToLang`/`autoLangToFont` in `Pdf::make()`.

## 3. Document catalogue

Status column: **exists** = a PDF is implemented now; **restyle** = implemented, must follow this doc;
**new** = built in the listed phase.

| # | Document | Paper source | Module / phase | Status |
|---|----------|--------------|----------------|--------|
| D1 | MTO — "Material Allocation" | MTO template, sheet 1 | Mto · 3.2 / 3.10 | **done** (frame + priced variant) |
| D2 | MTO Material Balance (allocation history per material) | MTO template, sheet 2 | Mto · report | new |
| D3 | Work Order cover | WO packs, `W.O Template` | Work orders · 5.1 | implemented |
| D4 | Output List | WO packs, `Output List` | Work orders · 5.1 | implemented |
| D5 | Indent to Factory / Indent to Site | WO packs, `IDF`, `IDS` | Work orders + issues · 5.2 | implemented (0035) |
| D6 | Cutting List (one per output type) | WO packs, `W01`…`W12` | Work orders · 5 | implemented 5.3 (0036–0037) |
| D7 | Glass Work Order + Glass Order (per glass spec) | `WO-…-GL-01-00` | Work orders · 5 | implemented 5.3 (0036–0037) |
| D8 | Stores report (opening → movements → closing, value) | warehouse `Report` sheets | Inventory · 3.3 / 4.7 | new |
| D10 | Store issue voucher (إذن صرف مخزن) | no sample yet — request it | Store issues · 3.8 | new |
| D9 | Purchase request, RFQ, purchase order, goods receipt, payment voucher, transfer, cheque, custody, contract, quotation, budget | no paper sample in the Drive | their modules | restyle (frame only) |

### D1 · MTO — "Material Allocation" (A4 landscape)

![MTO](design/paper-forms/01-mto-material-allocation.png)

**Header grid** (paper → system field):

| Paper label | System source | Notes |
|-------------|---------------|-------|
| Ref No. MTO `37/2019/121` | `mtos.number` | Paper format was `{project code}/{MTO#}`. Ours is `46/26/7`, see §4 |
| Date | `mtos.date` | |
| Project Name / Project Code / Project Manager | `projects.name / code / manager` | |
| MTO# · Revision No. | series serial · `mtos.revision` | |
| Total No. of Pages | `{nbpg}` | Calculated |
| Origin | — | **Missing**: unclear meaning (blank on sample). Ask the company |
| Location Reference | `zones` path (e.g. `Build 7&3&13&6`) | Free-text fallback needed |
| Opt. Report Reference | — | **Missing**: optimization report ref. Add `opt_report_ref` |
| BOQ Reference · BOQ Type ☐ Master ☐ Variation | `mtos.boq_ref` · — | **Missing**: `boq_type` (master/variation) |
| Authorization: Prepared / Reviewed / Approved By | `prepared_by`, `checked_by`, `approved_by` | Our "Checked" = paper "Reviewed" — print **Reviewed By** |

**Line table** columns in order:
`S.N · Inventory Reference · Description · QTY · QTY with Spare · Unit · Length (mm) · Width (mm) · Weight (Kg/m) · Total weight (Kg) · Alloy · Finish · Drawing Reference · Remarks / Location`

- Grouped by **Item Category** rows, numbering restarts at 1 in each group. Paper categories: `AL-PROFILE`,
  `Accessories`, `GASKET & BRUSH`, `FASTENERS / FIXINGS` (lookup also lists `Glass`). Our sections are
  `ALU / ACC / GLASS / STEEL / OTHER`. Print labels: ALU → AL-PROFILE, ACC → Accessories, GLASS → Glass,
  STEEL → Steel, OTHER → Other. **Gap:** gaskets and fasteners have no section of their own (see §6).
- A full-width **footer remark row** under the table (sample: "for 126 fly-screen sashes, building 6&7&3&13") → `mtos.notes`.
- **Missing fields on `mto_items`:** `qty_with_spare`, `weight_per_m` (snapshot from material), `alloy` (e.g. `SH 45`, `6063-T6`), `drawing_ref`. Length/width are stored in metres; print them ×1000 as mm.
- Prices are **not** on the paper MTO. The system keeps price columns only on the priced variant (`technical.mto.view_prices`), the same way the PO has priced and unpriced PDFs. The default MTO PDF is unpriced.
- No `Required date` column on paper. Keep it (our PR/deadline logic needs it), placed before Remarks.

### D2 · MTO Material Balance (A4 landscape)

![Balance](design/paper-forms/02-mto-material-balance.png)

One row per material across all revisions of an MTO series:
`S.N · Inventory Reference · Section/Category · Description · Length · Width · Weight (Kg/m) · Total weight · Alloy · Finish · Drawing Reference · Unit · All. 0 … All. 9`.
`All. n` = quantity in MTO revision *n*. Built from approved MTO revisions (read-only report). Show only revisions that exist, not a fixed 10 columns.

### D3 · Work Order cover (A4 portrait)

![WO cover](design/paper-forms/03-work-order-cover.png)

- **Order Info:** Date, Project Name, Project Manager, W.O#, Revision No., Total No. of Pages `(A4)`, Location Reference (e.g. `(V002-B-MD), QTY=12 VILLA, NO. (1,4,6,…)`), Attention To.
- **Order Details:** Allocation Ref. (one or more MTO numbers, e.g. ALU MTO + `ACC` MTO), Total Quantity + unit, Total Area m², Expected Start / Delivery / Installation Date.
- **Processing Route** (multi-tick): FAB. ALUMINIUM, FAB. STEEL/SHEET METALS, STORE, ASSEMBLY, GALVANIZING, COATING, SITE, GLASS FABRICATION, FINISH, OTHER: ___.
- **Order Type** (single tick): Sample, New, Change, Rejections, Variation Order.
- **Contents** (ticks = which child documents are attached): Output List, Indent to Factory, Indent To Site, Fabrication/Cutting List, Optimization.
- **Work Summary** table: `S.N · Item Description (type code W01…) · Quantity` (glass WO adds `Area`).
- **Goods to be delivered to:** Factory / Site / Others (specify).
- **Notes** box (e.g. "Refer to Glass Work Order WO-MOB-B09-GL-03-Rev.00").
- **Authorization:** three rows, Issued/Prepared by, Reviewed/Approved by ×2, each with Signature and Date.

These are the `work_orders` fields in doc 04. **Add:** `processing_route` (set), `order_type`, `contents` (derived from which child documents exist), `attention_to`, `location_text`.

### D4 · Output List (A4 portrait, version `WO.02`)

![Output list](design/paper-forms/04-output-list.png)

Header: Date, Project name, Work Order, Revision, Ref No. Subtitle such as "Output List per villa".
Columns: `S.N · Item Code (W01) · Item Type · Item Description · QTY · L/W (mm) · H (mm) · Notes`.
Composite items list several widths in one cell (`W = 3980 / W=1510`). Notes such as "Will assemble in factory".
Data comes from project output items (Phase 2.6). The sheet-metal variant (`FL`, `GI`) adds `d.qty for paint`, `d.NO for paint` and an isometric sketch (D6 drawing slot). Hidden helper columns on paper compute area, perimeter and screw count (`عدد المسامير`). The system calculates these and does not print them.

### D5 · Indent to Factory / Indent to Site (A4 landscape, version `In.02`)

![Indent](design/paper-forms/05-indent-to-factory.png)

Header: Date, Project name, Work Order, Revision, Ref No. `In…`, Allocation Reference (MTO), Location Reference,
**Goods delivered to** (Factory / Site), Prepared / Reviewed / Approved By.
Columns: `S.N · Item Code · Item Type · Item Description · Unit · QTY · L/W (mm) · H (mm) · Notes (colour e.g. RALSD 8040)`,
grouped by `Item Category: AL-PROFILE / Accessories` rows. Repeat the header row on each page (paper sets print titles).
This is the **material issue request** to the warehouse. Implemented in Phase 5.2 as an independently approved plan. Its linked signed store issue voucher posts stock (§7); partial issues and original-source returns remain separate immutable papers. Indents use total stock units without a villa multiplier.

### D6 · Cutting List (A4 portrait, one per output type, `Form # QR 012-8 rev.a`)

![Cutting list](design/paper-forms/06-cutting-list.png)

1. **Header:** Date, Project name, Revision, Location Reference, Allocation Reference, Goods delivered to, Aluminium Color (`SD 8040`).
2. **Unit block:** CODE (`W02`), QUANTITY OF UNITS, SYSTEM (`JUMBO 100`), type title (`SLIDING 2 PANEL + FIX UPPER`), a size table with **Sizes as per site verification** (red) and **Actual frame sizes**, plus sub-panel sizes (Sliding W×H2, Fixed W×H1, Side fixed…). Site-verified sizes come from Phase 3.1 measurements.
3. **Aluminum Profiles:** `SN · Alum. Profile/Desc · Code/Die · Dimension (mm) · Qty · Cut Angle (45-45 / 90-90) · Ref W/H · Use Bar Length · Remarks`, then **Cutted pieces** total.
4. **Accessories:** `SN · Description · Code/Die · Qty · Unit · Remarks` (e.g. "FOR FRAME SLIDING AND SASH").
5. **Drawing:** elevation "VIEW INSIDE" with W/H dimension lines and a note box. This is an uploaded image or PDF page of the type drawing (product drawing from Phase 1.5), not generated.
6. **Glazing:** `SN · Code (W02 (OP-01)) · Width (mm) · Height (mm) · Qty · Area · Ref · Glass Properties`. **Fly Screen:** same columns.
7. **Footer:** retention text + form number.

Cut quantity = per-unit pieces × units. Bar optimization ("Optimization" content tick) has no sample. Ask for one (§6).

### D7 · Glass Work Order + Glass Order (A4 portrait)

![Glass order](design/paper-forms/09-glass-order.png)

The Glass WO cover is D3 with *GLASS FABRICATION* ticked and a Work Summary with `Area`. One **Glass Order** page set per
glass specification: header adds Project Code, **Glass Description** (`PLANILUX single glass 6mm (FROSTED)`), Opt. Report
Reference, Glass Type (Single/Double), Total Thickness, inner pane / spacer (subframe) / outer pane mm, and an
**Illustration** box of layers 1–4.
Columns: `S.N · Glass Tag (W04 (OP-01)) · Quantity · Outer Pane W/H/Area · Inner Pane W/H/Area · Outer/Inner Treatment (Fully Tempered, annealed frosted…) · Remarks (Type B/C)`.
Glass orders go to the glass supplier. They link to an RFQ/PO for glass. Decision #5 (no separate GTO) stays in place: the glass order is a child document of a WO, not a take-off.

### D8 · Stores report (A4 landscape)

From the warehouse `Report` sheets: title block "Alu Adams Company · Warehouse Control · Aluminium Stores Report"
(or "Accessories & Tools Stores Report"), filters FROM / TO / Category.
Columns: `Technical code · Description · UNIT · Length · Color · Opening Balance · Purchased · Switch · Return · Out To Factory · Out To Site · Return To Vendor · Closing balance · Inventory value` with a Grand Total row.
Companion summaries: **value by vendor** and **cost by cost centre (project) × category** (Aluminium, Cladding, Glass, Steel, Stainless steel). Value columns require `inventory.view_costs`.

### D9 · Documents without a paper sample

PR, RFQ, PO, GRN, payment voucher, transfer order, cheque, custody, contract, quotation and budget PDFs exist now as
plain tables. They switch to the shared frame (§2): title band, info tab, header grid, line table, authorization
block from the approval timeline, footer. Their content does not change. Ask the company for any paper versions they already
use for PO, GRN and payment voucher (§6).

## 4. Reference numbers seen on the paper

| Document | Examples | Pattern |
|----------|----------|---------|
| MTO (2021) | `37/2019/121` | `{project code}/{MTO#}` |
| MTO (2024–26) | `MTO-SD-June-V002-B-MD-00`, `MTO-SD-June-V002-B-MD-ACC-00`, `MTO-MOB-B09-16`, `MTO-MOB-B07-Rev.01` | `MTO-{client}-{project}-{zone/model}-{discipline?}-{rev}` |
| Work order | `WO-June-V002-B-MD-AL-01-00`, `WO-SD-June-V01-B-RF-MD-GL-01-00`, `WO-MOB-B09-FL-01-Rev.01`, `WO-SD-KAR-B28 CW29-SP00` | `WO-{client?}-{project}-{zone}-{discipline}-{nn}-{rev}` |
| Indent | `In` + WO number | |

Discipline codes: `AL` aluminium, `GL` glass, `FL` flashing (sheet metal), `GI` galvanised iron sheet, `ST` steel,
`SP` spacers, `BR` brackets, `T.H` top-hung window type, `ACC` accessories. The patterns are inconsistent between
projects. The system keeps generated numbers (doc 04 §numbering, format editable in Settings). The `WO` format setting
should support `{client}`, `{project}`, `{zone}`, `{discipline}`, `{seq:2}`, `{rev:2}` tokens so the printed number can
match the company's style. Revision prints as `-00`, `-01`.

## 5. Implementation plan (shared frame)

1. `App\Core\Pdf::document(string $type, array $header, string $bodyHtml)` builds the title band, info tab,
   `Ref No.`, header grid and footer from a per-type definition. A shared `app/Views/pdf/frame.php` + partials
   `pdf/header_grid`, `pdf/lines` (category rows, repeated `<thead>`), `pdf/checkboxes`, `pdf/authorization`, `pdf/notes`.
   One stylesheet `pdf.css` built from `tokens.css` values (mPDF does not support CSS variables, so generate constants).
2. Settings per document type (doc 07): `pdf.<type>.form_no` (e.g. `QR 012-8 rev.a`), `pdf.<type>.version`
   (`WO.02`, `In.02`), `pdf.<type>.retention` (`Job Completion · Job File / PDG Office`), orientation.
3. ✔ D1 MTO restyled on the frame (`Pdf::document` + `app/Views/pdf/title.php`). Move D9 PDFs to the frame when each module is next touched.
4. ✔ D1 fields added provisionally (migration 0031): `mtos.location_ref`, `boq_type`, `opt_report_ref`, `origin`; `mto_items.qty_with_spare`, `weight_per_m`, `alloy`, `drawing_ref`. Change or remove them when the company answers §6.
5. Phase 5 builds D3–D7 directly on the frame. D8 belongs to Phase 4.7 reports / inventory reports.
6. Tests: render each PDF in `tests/*` (non-empty, page count, header text, unpriced variant contains no price), plus
   a visual check against `design/paper-forms/` screenshots when a template changes.

## 6. Questions for the company (from these files)

1. **MTO "Origin"** and **Opt. Report Reference**: what do they contain?
2. **MTO categories:** should Gaskets & Brush and Fasteners/Fixings be their own sections (paper) instead of inside Accessories? Recommendation: yes, add `GASKET` and `FASTENER` sections.
3. **Qty with spare:** a percentage per category, or typed per line?
4. **Optimization report** (bar nesting, listed in WO Contents): is it from external software? Send a sample.
5. **Paper PO, GRN, payment voucher, delivery note, label**: do printed versions exist? None are in the folder.
6. **Signatures:** printed name only, or scanned signature images on approved PDFs?
7. **Numbering:** keep system numbers (`46/26/7`) or adopt the `MTO-/WO-{project}-{zone}-{discipline}-{nn}-{rev}` style? Who owns the project short codes (`June`, `MOB`, `KAR`, `VYE4`)?
8. **Warehouse "Switch"** movement: the 2025 ledger shows it only for goods returning from external processing (Abu Zaabal). Confirm there is no other use (doc 09 §C).
9. Arabic text in item names: keep it as data (recommended), or translate during import?

## 7. Findings for master data and inventory (not PDFs, but needed by them)

> Superseded in detail by [doc 11](11-COMPANY-DATA.md) and the extracted data in `database/seeds/company/`.

- **Material code format (aluminium):** `Alu-{group}-{die} - {colour} - {length}` e.g. `Alu-201-M 9518 - 1000A - 6500`.
  Group `101` = El Sherif/MAC dies, `201` = Alumil. Colour codes: `1000A`, `MF` (mill finish), `7016SD`, `8040SD`, `9001`…
  Bar lengths: 5500 / 6000 / 6200 / 6500 / 7000 mm. Each colour × length is a separate stock code (≈2,700 codes).
  Accessories: numeric supplier codes (`2010001`) or `Acc-…`. Tools are mixed into the accessory store.
- **Units in use:** BAR, PCS, SET, PAIR, L/M, Sheet, m² (glass), plus Arabic `عود` (bar), `عدد` (pcs), `م/ط` (linear metre). Map them to the Units lookup during import.
- **Stock movement types** (ledger columns) → system:
  `Opening Balance` → approved opening count (3.3) · `Purchased` → GRN (3.7) · `Out To Factory` / `Out To Site` → store issue voucher (3.8; Indent links in Phase 5) · `Return` → return to store (3.8) · `Return To Vendor` → supplier return (3.8) · `Switch` → receipt back from external processing (3.9).
  Each movement has Date, Document Type (IN/OUT), Document NO., Supplier (IN) or **TO** cost centre (= project) plus a note (zone such as `B 09`), and a price, so value = qty × price. Voided rows are marked `لاغي` (void).
- **Vendors seen:** Sherif Ali Hassan (El Sherif / MAC), Alumil, DELMAR, DPG, Hydro Metal Industries, ALU KING, ALU MISR, Egypt UAE, Futal, Arab Mechanical Engineering, Khan (Alcobond), Saint Gobain, Sphinx, AGC, Silicon SGS. Import them in Phase 1.7.
- **Projects seen (cost centres):** SODIC June (Parcel 1), SODIC VYE / VYE-NEO, SODIC Karmell, MOBCO (Mobco Bldg 07/09), ELSOADAA, Monorail, Ahmed Ali – Bulaq, DAWLIA 21, Toshka; older: Il Monte Galala, Fouka Bay, The Gates, Defense House (37/2019), etc.
- **Systems** (Systems lookup): MAC/El Sherif: Acacia 42/50, Alto 70, Jumbo/Super Jumbo 100, Kito 20, Nano 55, Panorama 52/62, Ramak, Rock 60, Samba 40, Sonata 45, Tango/Tango Plus 60, Tempo 84, Tendu 120, Volta 40, Common. Alumil: M7, M35, M940, M8200, M9000, M9400, M14300, M14600, M15000, M45000. VAYRO: Lumière SW50A (façade), Glide SD90S, Horizon SD60S, Passage HW50S/HD60S.

### Store voucher implementation (Phase 3.8)

Issues, store returns and supplier returns now use the shared `Pdf::document` house frame/title band, independent
store_document form/version settings, voucher/date/warehouse/cost-centre/recipient/reference, positive material
quantities and preparation/approval authorization. Papers are unpriced even for cost-authorized staff; drafts and
pending approvals show NOT POSTED. Signed handover scans remain attached to the immutable posted source.
Original GRN acceptance stays on its original paper; the separate supplier-return voucher records later returns.

### Processing papers (Phase 3.9)

Dispatch and return batch PDFs use the shared house frame, independent form/version settings, processor,
warehouse, document/due dates, source and return SKU pair, common unit, dispatch or accepted/scrap quantities,
instructions and preparer/approver authorization. Papers are unpriced regardless of cost grants. Draft/pending
papers show NOT POSTED. Signed physical handover and return inspection scans remain attached to each source.


### Phase 5.1 implementation

D3 cover and D4 output list now use `Pdf::document` and the shared company title band. Output lists show
scalar source dimensions and per-location quantity with an explicit repeat multiplier; covers show total physical
pieces and area. Creator/review/approval trail supplies authorization. Pending/draft documents say NOT APPROVED.
Contents advertises an output list and active factory/site indents only when actual children exist; cutting/optimization will join it when
implemented. Composite widths, FL/GI helper calculations and glass-spec grouping remain future work.

### D6/D7 implementation — Phase 5.3

Shared A4 company frame, source WO/MTO and revision, real review decisions, explicit frame sizes/system,
profile/accessory/glazing/screen groups and optional drawing are implemented. The separate bar proposal uses
bounded deterministic first-fit decreasing with kerf per cut and trim at both ends; it is not a guaranteed
minimum-bar solution or the company's missing optimizer sample. D7 prints one SKU/specification with explicit
single/double layer treatments, outer/inner sizes and areas, optional approved matching PO and optimization
reference. PO retains its RFQ link. First Drawing PNG/JPEG ≤8 MB embeds after hash verification; PDF drawing
attachments remain protected downloads. Old approved revisions retain their papers/evidence. No production,
stock or financial posting occurs. Contents now derives actual cutting/glass children.

## Physical-unit labels — Phase 5.4

Fixed 100 × 60 mm pages, one label per page: company, project code/name, output/description/dimensions,
source WO/revision/discipline, permanent physical-unit code, QR of that code and retained batch/copy metadata.
QR uses the installed Endroid renderer. Snapshot batches support justified reprints; repeated PDF downloads
do not create new batches. First generation is recorded separately from actual physical printing. There was
no company label sample in the Drive; this is an explicit initial template, not a reproduced paper specimen.


### Delivery and site receiving papers — Phase 5.5

No company DN specimen exists in the supplied Drive. Initial A4 house-frame templates use the shared title
band, editable version/form footer, reference/page count and printed actor/time. Delivery paper: project, WO,
fixed destination, document/expected arrival/actual dispatch dates, driver/vehicle/phone, permanent unit codes,
output description/dimensions, one piece per identity, total count, notes and actual review names/timestamps.
Site report: parent delivery, named receiver, accepted/disputed outcome, server reported/approved times, selected
permanent units and their immutable prior site states. Both have signature lines; draft/pending papers say
NOT POSTED. Current delivery status/receiving state may change on later reprints; original signed scans and
posted receiving reports remain protected evidence. No material prices or raw-stock quantities. PDFs require
independent delivery export plus note/WO/every-output view; receipt export adds report scope. Guide §9.18.

### Installation inspection and handover — Phase 5.6

Shared house-frame PDFs identify reference, project, partial/final coverage, team/client representative,
inspector, due/start/reported-completion/approval times and each permanent unit's output, dimensions, site
location and effective deadline. Prepared-by and actual approval-step authorization come from the record;
manual team/inspector/client signature fields support physical signing. Each record owns its signed scan.
Draft/pending papers show NOT POSTED. Final includes already partially handed-over units without reposting.
No prices or financial closing assertion. Source/view/export scopes protect both paper types. Initial SITE.01
is a working form, not a verified match to a company installation/handover sample. See guide §9.19.

Employment contract record — Phase 6.1: HR.01 house-frame summary of reference, immutable employee code/name,
contract type, start/end, monthly salary/currency, paper date, recorded signature time and notes. Drafts show
NOT SIGNED. This is a record summary, not generated employment/legal terms; the protected uploaded signed
paper is authoritative. Entire summary/file download requires salary permission and record/export scopes.
Company employment form matching awaits actual samples. No payroll or settlement assertion.

### HR.02 resignation and clearance summary (Phase 6.2)

Protected Clearance PDF records immutable employee reference, submitted date, last working day, status,
Finance/final actor timestamps, private reasons and signed settlement note, with house frame/footer.
NOT CLEARED until final approval. Requires scoped export plus ALL document access. The two attached signed
papers remain the source documents. No generated legal settlement terms or payroll/cash posting.

### Phase 6.3 report exports

Operational KPI and People activity use the shared list export PDF frame. KPI rows include area, indicator,
current count, unit and definition; selected area recorded. Source/export scopes may reduce exported counts
or omit indicators. Activity includes metadata only, never JSON/reasons/IP/values. Large activity PDFs require
filters under the existing 3,000-row limit. No new legal/business paper form or financial postings.

---

## Finance-reference documents — 9 November 2026

The Financial Accounts package supplements the earlier paper reference as a workflow/layout source only.
No real records are embedded in templates. Priced IPC PDF is A4 landscape and prints quantity/rate,
four milestone percentages/weights, previous/cumulative/current work, group A/B deductions, retention,
advance recovery, VAT and net due. Journal PDF includes analytic allocation as well as account, partner,
project, description and balanced totals. Customer advance PDF shows receipt details and availability;
statement/cash-count PDF shows declared/ledger balances, difference and matched lines. All exports use
existing permission checks and audited download routes. Examples in the guide use fictional training data.
