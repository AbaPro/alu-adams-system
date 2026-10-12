# 03 · Design System — "Precision Façade"

The logo is a faceted, angular mark: crimson planes with a charcoal blade, and a rounded geometric wordmark.
The UI borrows its **colours** (crimson + charcoal on calm neutrals) and its **angle** (a single 45° cut used as a
signature detail). Everything else stays quiet, because this is a dense data tool used all day.

Live preview: open [`docs/design/styleguide.html`](design/styleguide.html) in a browser.
Tokens in code: [`public/assets/css/tokens.css`](../public/assets/css/tokens.css).

## 1. Colour (sampled from the logo)

| Logo part | Sampled | Token |
|-----------|---------|-------|
| "ALU" wordmark, main crimson facet | `#972832` | `--brand-500` (primary) |
| Bright highlight facet | `#C2182F` | `--brand-accent` (logo / marketing only, see note) |
| Shadow facet (bottom) | `#5E1A1C` | `--brand-700` |
| "ADAMS" wordmark, charcoal blade | `#464644` | `--ink-600` |
| Darkest blade face | `#2B2B2B` | `--ink-800` (sidebar) |

### Brand scale
| Token | Hex | Use |
|-------|-----|-----|
| `--brand-50` | `#FBF3F4` | Selected row, active nav background (light) |
| `--brand-100` | `#F4E1E3` | Subtle highlight, focus ring fill |
| `--brand-300` | `#D58F97` | Borders on brand elements |
| `--brand-500` | `#972832` | **Primary buttons, links, active states**. White text on it = 7.9:1 (AAA) |
| `--brand-600` | `#7E2029` | Primary hover |
| `--brand-700` | `#5E1A1C` | Primary pressed, headings on tinted backgrounds |

### Neutrals ("ink"), slightly warm like the logo grey
`--ink-900 #1E1E1D` · `--ink-800 #2B2B2B` · `--ink-700 #3A3A39` · `--ink-600 #464644` · `--ink-500 #6B6B68` ·
`--ink-400 #9A9A96` · `--ink-300 #CACAC5` · `--ink-200 #E3E3DF` · `--ink-100 #EFEFEB` · `--ink-50 #F7F7F4` (page background)

### Status colours, deliberately **not** brand red
Brand crimson is used for "go" actions, so **danger must look different**: a brighter red that is always paired
with an icon and a label, never colour alone.

| Status | Token | Hex | Used for |
|--------|-------|-----|----------|
| Success | `--success` | `#1F7A4D` | Approved, received, paid, installed |
| Warning | `--warning` | `#B26B00` | Due soon, budget ≥ 80%, low stock |
| Danger | `--danger` | `#D92D20` | Overdue, budget exceeded, rejected, blocked IP |
| Info | `--info` | `#2E6A98` | Pending, in progress, informational |
| Neutral | `--ink-500` | `#6B6B68` | Draft, cancelled, archived |

> Note: `#C2182F` (bright facet) is too close to `--danger` to use in the UI. It stays in the logo and
> printed headers only.

## 2. Typography

| Role | Font | Notes |
|------|------|-------|
| UI Latin | **IBM Plex Sans** 400/500/600 | Engineered, narrow-ish, great at small sizes in tables |
| Codes & numbers | **IBM Plex Mono** 500 | Art No. `20844130`, WO `CL10-B02-AL-01`, serials, so codes are easy to compare |
| Numbers in tables | Plex Sans with `font-variant-numeric: tabular-nums` | Columns of amounts line up |

Scale (rem, 14px base for density): `12 · 13 · 14 (body) · 16 · 20 · 24 · 30`. Headings 600, body 400. All fonts
are self-hosted in `public/assets/fonts`.

## 3. Shape, space, elevation

- Spacing 4px grid: `4 8 12 16 24 32 48`.
- Radius: **4px** on inputs/buttons/cards. Small and engineered, not bubbly.
- **Signature cut corner**: page headers, KPI cards and document headers get a 45° clipped top-right corner
  (`clip-path`), echoing the logo's facets. Used only there, so it stays special.
- Elevation: borders do most of the work (`1px --ink-200`). Shadow only on popovers/modals.
- Table rows 36px (compact) / 44px (comfortable, user toggle).

Page headers use the shared header component: title first, muted description directly underneath,
then a wrapping row of actions aligned to the end. Every register page provides a description of its
purpose; introductory help belongs here rather than in a separate panel. Breadcrumbs appear only
when there is a parent destination, so top-level pages do not repeat their title above the header.

## 4. Layout

```
┌────────────┬──────────────────────────────────────────────────────────────┐
│ ▲ ALU ADAMS│  [⌕ Search everything…  Ctrl K]   [Project ▾]   🔔 3   👤 Name ▾ │  ← top bar (white)
│────────────│──────────────────────────────────────────────────────────────│
│ Dashboard  │  Projects › OCT FACTORY (46) › MTO 46/26/7                   │  ← breadcrumb
│ ▸ Commercial│ ┌───────────────────────────────────────────────────────◣  │
│ ▸ Projects │ │ MTO 46/26/7   Rev 0   ● Pending approval   Due 21 Sep   │  │  ← header w/ cut corner
│ ▸ Technical│ │                           [Export ▾] [Print] [Approve]   │  │
│ ▸ Supply   │ └──────────────────────────────────────────────────────────┘  │
│ ▸ Production│ [Filters: Section ▾  Vendor ▾  Finish ▾  Date ▭–▭  ✕ Clear]   │
│ ▸ Finance  │ ┌──────────────────────────────────────────────────────────┐  │
│ ▸ HR       │ │ table … server-side paging · column toggle · sticky head │  │
│ Settings   │ └──────────────────────────────────────────────────────────┘  │
└────────────┴──────────────────────────────────────────────────────────────┘
  charcoal sidebar (--ink-800), groups follow the company workflow departments
```

- Sidebar collapses to icons. Mobile uses an off-canvas drawer. Site/warehouse users will use phones, so
  receiving, delivery-note signing and uploads must work well at 375px.
- **Sidebar policy (user decision, 2026-10-10):** expose module-declared register pages in expandable
  department groups, including registers also reachable through parent pages. Keep create/edit/import/export
  actions on their owning pages. Check permissions and route access, deduplicate destinations and hide empty
  groups. Existing `parent_routes` metadata describes alternative access but no longer suppresses registers.
- Technical office is a department heading only: Site visits and Submittals are direct register entries.
  The legacy `/technical-office` URL redirects to the first permitted register; no navigation links target it.
- Expanded sublinks sit on an `--ink-900` background with an `--ink-700` border and `--ink-600` dividers between individual links to distinguish them
  from department headings on the `--ink-800` sidebar. Active links retain the crimson highlight.
- Main sidebar links and department groups also have `--ink-600` dividers between them.
- Department headings expand/collapse with mouse or keyboard. Open the active department automatically;
  remember other group choices in this browser. The top-bar menu button collapses desktop navigation to
  department icons and remembers the choice. Selecting a department icon expands its list. Mobile keeps the
  off-canvas drawer, dismissible by the menu button, backdrop or Escape.
- A record-level link is not a substitute for a main collection page: Vendors' contacts panel contains one
  vendor's contacts, while the main Contacts page also contains other organizations and all vendors. Keep
  that collection entry until another accessible page offers the complete shared contact book.
- **Language**: English only for now. Our CSS still uses logical properties (`margin-inline-start`) and all
  strings go through `t()`, so Arabic/RTL can be added later (Bootstrap RTL build + IBM Plex Sans Arabic).

## 5. Key components

| Component | Spec |
|-----------|------|
| **Status chip** | Dot + label, tinted background of the status colour. Each module defines its status → colour mapping in its manifest |
| **Deadline chip** | `Due in 5d` (info) → `Due in 2d` (warning) → `Overdue 3d` (danger, bold). Thresholds come from settings |
| **Budget meter** | Thin bar: used / budget, colour by %, plus a marker at the warning threshold. Tooltip shows amounts and approved extensions |
| **Approval timeline** | Vertical steps (Prepared → Checked → Approved) with name, date and signature image, mirroring the paper "Authorization" block |
| **Filter bar** | Chips for active filters, "Save view", "Clear". Advanced filters in an off-canvas panel |
| **Data table** | Sticky header, tabular numbers right-aligned, codes in mono, row click → details, actions menu at row end, bulk select for export |
| **Attachment zone** | Drag & drop, photo capture from the phone, thumbnails, "required" badge when the document type needs a scan |
| **Justification modal** | Opens on locked-record edits, serial edits, late actions and budget extensions: a reason (required, min length) and an optional file |
| **Notification bell** | Unread count, grouped by severity, "mark all read", link to the record |
| **Document view** | Read-only layout mirroring the paper forms (MTO, WO, Cutting List): header grid, line table, totals, signatures. Printable as an A4 PDF with the logo |
| **KPI card** | Number + delta + sparkline, cut corner |

## 6. Printed documents (PDF)

Keep the look the factory already uses (navy header band on the WO/Indent/Output sheets, logo top-right) but
re-coloured to the brand:
- Header band `--ink-800`, title in white, logo on a white tile.
- Section headings in `--brand-500`.
- Grid lines `--ink-300`, 9pt Plex Sans, codes in Plex Mono.
- Footer: document ref, revision, "Page x of y", printed by/at, and a QR linking back to the record.

The full per-document layout (title band, info tab, header grid, category rows, authorization block, form
numbers) and the company's original forms are in [doc 10](10-DOCUMENT-TEMPLATES.md).

## 7. Accessibility & usability

- Business form fields need persistent, non-empty visible labels associated with their controls; placeholders
  are hints, not labels. Compact search/range/matrix controls need explicit accessible names.
- `t()` must preserve literal English text, punctuation and full sentences. Only identifier-style missing
  keys such as `vendors.tax_card_no` may be humanized. Check forms with `tests/form_labels.php`.

- Text contrast ≥ 4.5:1 (all tokens above pass on white/`--ink-50`).
- Status always shown as icon + text, never colour alone.
- Focus ring: 2px `--brand-500` + 2px white offset.
- Keyboard: `Ctrl/⌘ K` global search, `/` focuses the table search, `N` opens "new" where allowed.
- Number inputs accept Arabic-Indic digits (٠١٢…) if typed from an Arabic keyboard and normalize them to Latin before saving.

Phase 6.3: role summaries use existing KPI cards, with persistent counting-unit labels. Operational report
uses a labelled Area selector and defined-unit table, safe source-register links and explicit export scope
help. People activity uses the shared list and labelled filters. Both pages open from Dashboard (activity
also from Employees), with no sidebar duplication. Indicators are workload counts, not employee scores.
