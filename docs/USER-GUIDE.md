<!--
  NOTE FOR AGENTS (Claude, Codex, …) — read before editing this file. Not shown when the Markdown is rendered.

  What this file is
  - The end-user manual for ALU ADAMS staff. Readers are office, factory and site staff, not developers.
    Use plain English, short sentences, numbered steps and the exact on-screen labels in **bold**.
    No code, SQL, file paths, permission keys or class names in the guide body (they belong in module READMEs).
  - It describes only what is built and working. Planned features go only in "What's coming next".

  When to update it
  - Every time a phase step in docs/PROGRESS.md is marked [x] and changes what users see or do:
    add or update the matching section, its screenshots, the "What you can do today" table,
    and add a line to the "Guide changes" table at the end.
  - When a label, button, menu entry or workflow changes, fix the wording here in the same change.

  Screenshots
  - Stored in docs/user-guide/img/, named NN-topic.png. Keep existing names stable; add new numbers for new shots.
  - Regenerate with the demo data, never with real company data:
        docker compose exec -T --user www-data app php bin/seed-demo.php     # once per fresh database
        python3 docs/user-guide/screenshots.py                               # all shots
        python3 docs/user-guide/screenshots.py budget                        # only shots whose name contains "budget"
    Add new shots to the `shots` list in docs/user-guide/screenshots.py. Extend bin/seed-demo.php when a new
    module needs example records (fictional names only; keep it idempotent and refuse production).
  - After regenerating, open the changed images and check they show what the text says (no error pages,
    no empty lists, no test fixtures).

  Style
  - Each module section: one sentence on what it is for → screenshot → "How to …" numbered steps →
    "Good to know" bullets for rules users will hit (locks, required reasons, who can approve).
  - Say "you may not see this if your role does not allow it" instead of naming permission keys.
  - Keep the table of contents in sync with the headings.
-->

# ALU ADAMS System — User Guide

This guide explains how to use the ALU ADAMS internal system. It covers everything that works today, and it will
grow as new parts of the system are finished.

> **Your menu may look different.** Every person sees only the pages and buttons their role allows. If this
> guide mentions something you can't find, your role probably doesn't include it — ask the system administrator.

## Contents

1. [What you can do today](#1-what-you-can-do-today)
2. [Signing in and your account](#2-signing-in-and-your-account)
3. [Finding your way around](#3-finding-your-way-around) — dashboard and operational indicators
4. [Working with lists: search, filters and export](#4-working-with-lists-search-filters-and-export)
5. [Records, documents, reasons and history](#5-records-documents-reasons-and-history)
6. [Notifications, alarms and deadlines](#6-notifications-alarms-and-deadlines)
7. [Approvals](#7-approvals)
8. [Master data](#8-master-data) — lookups, vendors, contacts, clients, materials, products, assets
9. [Projects](#9-projects) — stages, outputs, material estimates, site visits, submittals, MTOs, warehouse stock, purchase requests, RFQs, purchase orders, receiving and work orders
10. [Leads and quotations](#10-leads-and-quotations)
11. [Contracts and extensions](#11-contracts-and-extensions)
12. [Project budgets](#12-project-budgets)
13. [Finance accounts and balances](#13-finance-accounts-and-balances) — cheques, transfers, bills, vouchers, custody, priced IPCs, customer advances, statement matching, reports and accounting
14. [Importing data from Excel](#14-importing-data-from-excel)
15. [Administration](#15-administration) — users, roles, settings, audit log
16. [Demo data and training accounts](#16-demo-data-and-training-accounts)
17. [Questions and problems](#17-questions-and-problems)
18. [Employees and employment contracts](#18-employees-and-employment-contracts) — clearance and people activity
19. [What's coming next](#19-whats-coming-next)

---

## 1. What you can do today

| Area | What works now |
|------|----------------|
| Everyday tools | Sign in, role-based operational overview and KPI report, dashboard, search across the whole system, lists with filters and export to Excel/CSV/PDF, notifications, email alerts, approvals |
| Master data | Departments, units, finishes, systems, categories, warehouses, vendors, contacts, clients and sub-clients, materials, products with BOM, company assets |
| Commercial | Leads (enquiries), estimation, quotations with revisions and approval |
| Projects | Project register, zones, team, documents, stage plans with late approval, output items, permanent physical piece identities and material estimates |
| Production | Posted factory-handover checks before cutting, physical-unit assignments, ordered stage progress, late completion approval, retained histories, QR labels, signed dispatch, partial site receiving, installation inspection and partial/final handover |
| Technical office | Signed-contract release controls, explicit consultant approval links on MTOs, site visits, measured openings, submittal packages, internal review, consultant responses, revisions, overdue reminders, approved MTOs, work orders, linked output lists, factory/site indents, cutting lists, bar proposals and glass orders |
| Warehouse stock | Opening counts, partial goods receipts, stock balances and reservations, approved project/department/sample issues, returns to store and supplier, external processing with SKU conversion and partial returns, count corrections, reconciliation and minimum-stock reminders |
| Purchasing | Purchase requests, warehouse stock checks, budget commitments, RFQs, supplier comparison, purchase orders and approval, representative pickup assignments and signed collection records |
| Contracts | Priced BOQ and A/B deduction rules before signing, project contracts, signing, time/value/scope extensions with approval |
| Budgets | Project budgets with finance approval and approved increases |
| Finance accounts | Safes, bank accounts, approved opening balances and adjustments, account ledgers, cheque books, issued/received cheques, clearance, bounce reversals, due reminders, beneficiaries, approved transfers, vendor bills, payment vouchers, employee advances, receipt settlements, cash returns, budget actuals, progress billings, client invoices, collections, pre-invoice customer advances, holder transfers, loan/salary/vendor custody settlements, bank statement and cash-count close/reopen, aging reports and ledger reconciliation |
| Accounting | Analytic accounts, finance parties, named journals, detailed partner/analytic statements, classified financial statements, chart of accounts, approved journal entries and reversals, automatic entries from approved documents, trial balance, profit and loss by project or department, balance sheet, partner ledger and account statements |
| HR | Employee records, optional login links, private documents, signed contracts, renewals, expiry reminders, resignation, signed Finance/HR clearance and people activity |
| Administration | Users, roles and permissions, settings, document numbering, office IP restriction, full audit log, Excel import |

**A typical project flow in the system today:**

```
Lead (enquiry) → Quotation → Commercial approval → Sent to client → Client accepts
      → Project → Contract signed → Budget approved / Output items / Team
      → Site visit / Shop drawings and submittals → Consultant approval
      → MTO with approved links → Technical check and Operations approval
      ├─ Purchase request → Stock check → Approval → RFQ → Supplier selection
      │      → PO approval → Supplier pickup/delivery → Goods receipt / Payment
      └─ Work order approval → Cutting/glass instructions → Factory indent
             → Signed store issue posted → Production → Assembly → Quality
             → Signed dispatch → Accepted site receipt → Installation inspection
             → Handover → Certified billing / Client invoice → Collection
```

---

## 2. Signing in and your account

![Sign-in page](user-guide/img/01-login.png)

### How to sign in
1. Open the system address in your browser (Chrome, Edge or Safari).
2. Enter your **username or email** and your **password**.
3. Click **Sign in**.

**The first time you sign in** you will be asked to choose a new password. The system administrator gives you a
temporary password; you can't skip this step.

### How to change your password
1. Click your name at the top right → **Change password**. (The same menu has **Log out**.)
2. Enter your current password, then the new one twice, and save.

### Good to know
- **Automatic sign-out:** if you leave the system idle for a while, you are signed out and need to sign in again.
- **Locked account:** after several wrong passwords your account is locked for a few minutes. Wait, or ask the
  administrator to unlock it.
- **Office network only:** the administrator can limit the system to the office and factory internet connections.
  If you see "not allowed from this network", you are outside those locations.
- **Signed out everywhere:** if the administrator resets your password or ends your sessions, you are signed out
  on every device.

---

## 3. Finding your way around

Page headers show a clear title with a description directly below it. Page actions appear underneath.
Breadcrumb links above the header take you back to a parent page.

![Dashboard](user-guide/img/02-dashboard.png)

- **Sidebar (left):** click a department name or arrow to expand its list of pages. Click again to close it.
  Dividers separate the main sidebar items. Expanded page links sit in a slightly darker panel below the department name, with a divider between each link. Each page has an icon to help you find it. The current page’s department opens automatically. You only see pages your role allows.
- **Collapse sidebar:** click the ☰ button in the top bar to show department icons and give the page more
  room. Click it again to expand, or click a department icon to open its list. Your browser remembers your
  sidebar and department choices.
- **On a phone:** tap the ☰ button to open the menu. Use **Close menu** (×), tap outside it or press Escape to close it.

![Expanded sidebar groups](user-guide/img/230-sidebar-expanded.png)

![Collapsed sidebar](user-guide/img/231-sidebar-collapsed.png)
- **Top bar:** global search, the 🔔 notifications bell and your account menu.
- **Dashboard:** your starting page. **My deadlines** lists upcoming due dates for the records you are
  responsible for (for example estimation due dates, quotation validity and contract end dates).

### Operational overview and KPI report

**My operational overview** shows current workload counts for records your role can access. Different roles
see different indicators. HR may see active employees and incomplete clearance; Finance may see overdue
bills, client invoices and advances. A role with no source access sees no operational indicators.

![HR operational overview](user-guide/img/225-role-dashboard-hr.png)

![Finance operational overview](user-guide/img/228-role-dashboard-finance.png)

1. On **Dashboard**, click **Operational KPI report**.
2. Choose **Area**, then click **Apply area**. Leave **All accessible areas** to compare your available areas.
3. Read **Counting unit** and **Definition** beside each indicator. **Current count** is a count of records,
   rather than a financial total. An absent indicator means it is unavailable to your role; zero means no
   matching records within the scopes used for that indicator.
4. Click an indicator name to open its source register. This opens the full register you can access, so use
   its filters to inspect the relevant status or due date.
5. If your role allows it, use **Export CSV**, **Export Excel** or **Export PDF**. The export keeps the selected
   area and also checks your export rights for each source. It can contain fewer indicators or smaller counts
   than the screen when export access is narrower.

![Operational indicators and definitions](user-guide/img/226-operational-kpis.png)

![HR area report](user-guide/img/227-operational-kpis-hr.png)

**Good to know**

- These are live workload counts at the displayed **As of** time. Historical trends, profit, attendance,
  hours worked and employee performance scores are not calculated.
- Production counts each physical unit and discipline assignment separately. A window planned in two
  disciplines contributes two assignments. Delivery counts outstanding notes, including partial or disputed receiving.
- Approval counts refer to document records or revisions, as stated beside each indicator.
- Overdue finance indicators count current unpaid records due before today. A record due today is not overdue.
  Currency amounts are not added together, and separate financial access is required even to see these counts.
- Employment expiry covers today through the next 30 days. Dashboard deadlines retain their separate 14-day window.
- Indicators and reports are read-only. They do not change approvals, stock, balances or employment status.

### Search everything

Type at least two letters in the search box at the top (or press **Ctrl + K** / **⌘ + K**). Suggestions appear
as you type: projects, clients, vendors, materials, quotations, users and more. Use the ↑ ↓ keys and **Enter** to
open one, or press **Enter** on its own to see all results.

![Search suggestions](user-guide/img/03-search-suggest.png)

You only ever see results you are allowed to open.

### On a phone

The system works on mobile phones. Lists scroll sideways, and the menu opens from the ☰ button.

| List on a phone | Menu on a phone |
|---|---|
| ![Mobile list](user-guide/img/35-mobile-list.png) | ![Mobile menu](user-guide/img/36-mobile-menu.png) |

---

## 4. Working with lists: search, filters and export

Every list in the system (projects, clients, materials, users, …) works the same way.

![A list page](user-guide/img/04-list-projects.png)

| Tool | What it does |
|------|--------------|
| **Search box** | Searches the main text columns of this list |
| **Filters** | Narrow the list, for example by status, date range or client. A number shows how many filters are on. |
| Column headers | Click to sort; click again to reverse |
| **Columns** | Show or hide columns |
| **Views** | Save the current search, filters and columns under a name, and open them again later |
| **Export** | Download what you see as **Excel**, **CSV** or **PDF** |
| Page size and page numbers | At the bottom of the list |

![Filters open](user-guide/img/05-list-filters.png)

### How to export a list
1. Search and filter until the list shows what you need.
2. Click **Export** and choose **Excel**, **CSV** or **PDF**.

![Export menu](user-guide/img/06-list-export.png)

The file contains the rows matching your filters (all pages, not just the one on screen). The PDF also prints the
filters you used. Every export is recorded in the audit log.

> **Tip:** the address bar keeps your search and filters. Copy the link to send a colleague the same filtered list.

---

## 5. Records, documents, reasons and history

### Creating and editing
- Click **New …** on a list page (for example **New project**) to create a record.
- Open a record by clicking its row. Use **Edit** to change it.
- Fields marked with a red star are required. If something is wrong, the field is highlighted with a message
  under it; nothing is saved until it is fixed.
- Codes and numbers (client codes, quotation numbers, contract numbers…) are created automatically if you leave
  them empty.

### Reasons (justification)
Some changes need a reason, for example deleting a record, removing a file, rejecting an approval or editing
something already approved. A box will ask **"Why are you making this change?"**. Write a clear reason (at least
15 characters). Reasons are kept with the record's history.

### Documents and scans
Most records have a documents panel (for example **Client documents** or **Signed contract, drawings, BOQ and
specifications**).

1. Choose the **File category** (contract, scan, drawing, document, other).
2. Drag files onto the box, or click to choose them. You can add a **Note**.
3. Click **Upload**.

Allowed: PDF, images, Word, Excel and CAD drawings. The system rejects unsafe files and warns you if the same file
was already uploaded. Removing a file needs a reason, and some documents lock once a record is signed or approved.

### History
Every record has a **History** panel showing who changed what and when, with the old and new values.

---

## 6. Notifications, alarms and deadlines

### Notifications
The 🔔 bell at the top shows how many unread notifications you have. Click it to open **Notifications**; click a
notification to open the related record. Use **Unread** to see only new ones and **Mark all read** to clear the count.

![Notifications](user-guide/img/23-notifications.png)

You receive notifications when, for example:
- someone sends you something to approve, or your request is approved or rejected;
- a quotation is about to expire;
- a contract end date is near;
- a project budget line reaches its warning level;
- an asset's warranty or maintenance date is near.

Important notifications are also emailed. You can also get a **daily summary email**.

### Choose what you receive
Click **Preferences** on the Notifications page (or your name at the top right → **Notification preferences**).
For each type, choose whether you want it in the system, by email, or both.

![Notification preferences](user-guide/img/33-notification-preferences.png)

### Alarms
Alarms are warnings the system raises by itself when something needs attention (a deadline is close, a limit is
reached, someone was blocked from signing in…). Managers can see open alarms under **Alarms**:

![Alarms](user-guide/img/24-alarms.png)

- An alarm notifies the responsible people **once**, not every few minutes.
- It **closes by itself** when the problem is fixed (for example after the date is extended).
- If nobody acts, it is **escalated** to a manager.
- Click **Acknowledge** to show you are handling it. **Resolved** shows alarms that have closed.

---

## 7. Approvals

Important actions need a second person to approve them: quotations before sending, contract extensions and project
budgets. The person who requests an approval **can never approve their own request**.

### How to approve or reject
1. Open **Approvals** in the sidebar (or click the notification). **Waiting for me** shows only the requests you
   can act on now; the list also shows your own requests and their status.
2. Open a request to see the details, the amount and the steps.
3. Write a **Note** if you like, then click **Approve**, or **Reject** (a note is required when rejecting).
   **Open record** shows the full quotation, contract or budget.

![Approvals inbox](user-guide/img/21-approvals-inbox.png)

![Approval detail](user-guide/img/22-approval-detail.png)

### Good to know
- Large amounts can need more than one step (for example a manager and then the CEO). Each step is notified in turn.
- Every step has a due time. Late approvals raise a reminder.
- The requester can **Withdraw** a pending request, for example to correct something, and submit it again.
- The requester is notified when the request is approved or rejected.

---

## 8. Master data

Master data is the shared information that everything else uses: who we buy from, who we sell to, what we buy
and what we make. Load it first.

### 8.1 Lookups (short lists)

**Settings → Lookups** holds the short lists that appear in drop-downs:

| Lookup | Examples |
|--------|----------|
| Departments | Commercial, Technical Office, Production… |
| Units | Bar, Piece, Set, Pair, Linear metre, m², m³, kg, Sheet, Pack |
| Finishes (RAL) | RAL 9016 Traffic white (powder), F1 anodized silver |
| Systems | RAUSCH W50 curtain wall, RAUSCH S60 window |
| Material categories | Aluminium profile, Glass, Accessory, Gasket, Screw/fixing, Cladding (ACP), Stainless steel, Tools & consumables… |
| Asset categories | Machine, Vehicle, Tool, IT, Furniture |
| Warehouses | Main factory store, site stores. Optionally limit a store to one **Store category** (for example aluminium, iron, accessories, glass, tools or wood; sub-categories are included) and link a **Project store** to its project, which then issues only to that project |

![Lookups](user-guide/img/29-lookups.png)

A lookup that is already used by other records can't be deleted.

When you import systems, warehouses or categories, you can refer to a vendor, manager or parent category by its
code or name (managers by username or email) instead of a record number.

### 8.2 Vendors (suppliers)

Each vendor has a code, category, commercial register number, tax card number, payment terms, contacts and scanned
papers (CR, tax card). You can save a vendor before you have the registration numbers.

![Vendor detail](user-guide/img/10-vendor-detail.png)

- **Approved supplier:** only people allowed to approve suppliers can mark a vendor as approved, and they must
  write a reason. The **Commercial register no.** and **Tax card no.** must be filled in first, and an approved
  supplier must keep both.
- Vendor categories can be changed in **Settings**.

### 8.3 Contacts

**Contacts** is the company phone book. A contact belongs to a vendor, a client, or another organisation (for
example a consultant). Each vendor or client can have one **primary** contact.

![Contacts](user-guide/img/11-contacts-list.png)

### 8.4 Clients and sub-clients

A client can have **sub-clients**, for example a developer with several compounds or phases.

![Clients list](user-guide/img/08-clients-list.png)

On a client page:
- **Separate** shows only this client.
- **Total (with sub-clients)** appears only when the client has accessible sub-clients, including nested descendants, and shows their combined details and contacts. A client without accessible sub-clients opens directly to its details; an old Total link redirects there.
- **Add sub-client** creates a sub-client already linked to this client.

![Client detail](user-guide/img/09-client-detail.png)

A client without sub-clients has no Separate/Total switch:

![Client without sub-clients](user-guide/img/232-client-without-subclients.png)

A client with sub-clients, contacts or projects can't be deleted.

### 8.5 Materials

The material catalogue: aluminium profiles, glass, accessories, gaskets and steel. Each material has its code /
art no., **Brand** (the maker, such as El Sherif or Alumil, which can differ from the vendor you buy from),
category, stock unit, default vendor, finish, dimensions, weight per metre and minimum stock.

![Materials](user-guide/img/12-materials-list.png)

![Material detail](user-guide/img/13-material-detail.png)

- **Prices are hidden** from people who are not allowed to see them (in lists, exports and history too).
- A material can have **additional suppliers**, each with their own item code, last price and lead time.
- Making a material **inactive** hides it from new selections but keeps its history.

### 8.6 Products

The product catalogue: window and door types (for example **TYPE 103**), curtain wall units and so on. Each
product has a system, default finish and glass, drawings, and an optional **BOM** (the materials needed for one
unit).

![Product with BOM](user-guide/img/14-product-detail.png)

**How to set a material quantity**
1. Open a product and click **Add material**.
2. Select the material and enter the **Quantity coefficient (stock unit)**.
3. Choose the **Quantity basis**: **Fixed per piece**, **Width in metres**, **Height in metres**,
   **Perimeter in metres**, or **Area in square metres**.
4. Check that the coefficient gives a quantity in the material's stock unit, then click **Save**.

For example, glass measured in square metres can use coefficient 1 with **Area in square metres**.
An accessory needed twice per window uses coefficient 2 with **Fixed per piece**. The project output item
uses its dimensions to calculate the estimate. Changing a product BOM updates these estimates.


### 8.7 Assets

**Asset register** for machines, vehicles, tools and IT equipment: custodian, location, purchase details,
warranty and maintenance.

![Assets](user-guide/img/15-assets-list.png)

- Add a **maintenance record** after each service. Its "next maintenance date" updates the asset's schedule.
- The system reminds the custodian before the warranty ends and before maintenance is due.
- Retired or lost assets don't send reminders.

---

## 9. Projects

**Projects** is the register of every job: client and sub-client, project manager, operation manager, site
address, map link, dates, stage and status.

![Projects list](user-guide/img/04-list-projects.png)

**Money and progress tab**

Open a project and choose **Money and progress** to see how many physical units are produced, supplied (received on site), installed and handed over, with percentages. Finance users who can see all progress billings and invoices also see the contract value, certified work to date, what is still to certify, retention held, invoiced, collected and outstanding amounts, and active letters of guarantee.

### How to create a project
1. **Projects → New project**.
2. Enter the **code** (for example `46`) and **name**, choose the **client** (and sub-client if any), the **project
   manager** and dates.
3. **Save**.

### The project page

![Project detail](user-guide/img/07-project-detail.png)

- **Zones:** buildings, floors or areas, for example `CL10-B02` → `CL10-B02-F01`. Zones can be nested.
- **Team:** people working on the project and their responsibility (for example "Technical office / MTO").
  Adding someone to the team lets them see this project if their role is limited to "assigned projects".
- **Contract** and **Budget:** open or create the project's contract and budget.
- **Project documents:** drawings, approvals and other papers.

### Good to know
- Project managers usually see only the projects they manage or are team members of.
- A project with a contract, budget or other linked records can't be deleted.

### 9.1 Stage plans and deadlines

Stage plans show when each part of a project should start and finish.

![Stage detail](user-guide/img/42-stage-detail.png)

1. Open the project and find **Stage plan and progress**. Click **Plan stage**.
2. Choose an active project team member as **Stage owner**, and enter **Planned start** and **Due date**.
3. Click **Save**. Start work with **Start stage now** on the stage page.
4. When finished on time, click **Complete stage now**. If the due date has passed, enter
   **Reason for late completion** and click **Request late completion approval**.
5. Late completion waits for Operations approval. A different person must approve it.

**Good to know**
- Start and completion times are recorded automatically. The due date includes the whole day.
- Started plans lock their dates. Overdue deadlines cannot be moved or deleted to avoid approval.
- Rejection or withdrawal returns a late request to **In progress**. Approval retains the original requested
  completion time and marks it late.
- The project's current stage follows the plan. Complete all planned stages before closing the project.
- **Dashboard → My deadlines** shows overdue items and the next 14 days. Expand **Calendar view** to see
  upcoming dates on a calendar. You see only records you can access.

### 9.2 Project output items

The output list records what the project will manufacture: product type, zone, dimensions and whole pieces.

![Project output items](user-guide/img/37-output-items.png)

**How to add an output item**
1. Open **Projects → Project output items**, or click **New output item** on the project detail page.
2. Choose the project and click **Load project zones**.
3. Choose the **Zone** and **Product**. Enter an **Output item code**, **Description**, **Width (mm)**,
   **Height (mm)** and **Quantity (whole pieces)**. Add finish, glass specification and notes if needed.
4. Click **Save**. The system calculates the area and creates a permanent identity for each physical piece.
5. Attach drawings or supporting papers under **Output drawings and documents**.

![Output item and material estimate](user-guide/img/38-output-detail.png)

**Good to know**
- The output item code must be unique in its project zone. The same product type can appear in another zone.
- Width and height use millimetres, with up to three decimal places. Quantity is 1–10,000 whole pieces.
- Total area uses the exact dimensions before rounding, rather than multiplying a rounded area per piece.
- Only active projects allow output changes. Editing and deleting require a reason and the appropriate role.

### 9.3 Physical units

Each physical piece has its own permanent unit code. Click **Open physical units** on the output item,
then open a row to inspect that piece. You can also search for its full code using global search.

![Physical units](user-guide/img/39-output-units.png)

![One permanent unit identity](user-guide/img/40-output-unit-detail.png)

- Project or zone renames do not change existing codes.
- Reducing a planned quantity retires the highest serials. Increasing it creates new serials; old serials
  are never reused.
- Tracked, labelled or committed pieces lock their output item against changes and deletion. Site measurements
  allow a reviewed correction of the output dimensions, but protect the output from deletion and retain the
  dimensions observed when the measurement was recorded.
- Production assignments, stage tracking and QR labels are available in §9.17. Delivery notes and site receiving are available in §9.18. Installation and handover are available in §9.19.

### 9.4 Material estimates

An output item estimates materials using its dimensions and the current product BOM. **Material estimates**
on the output list opens all estimate lines. Filter by project, output item or zone, then export if needed.

![Material estimates](user-guide/img/41-output-estimates.png)

Only product and material lines your role allows are shown. Check the coefficients and stock units with
the technical office. These are planning estimates; they do not approve an MTO, reserve stock or use budget
capacity. Price information is not included.

### 9.5 Technical office

Technical office records site findings and manages packages sent to consultants. Expand **Technical office**
in the sidebar and open **Site visits** or **Submittals** directly. The same group contains **Material takeoffs**,
**Work orders**, **Factory and site indents**, **Cutting lists and glass orders**, **Production progress** and
**Delivery notes** when your role allows them. Project pages also link to their visits and submittals.
The former Technical office landing page now opens your first accessible technical register.

![Technical office sidebar and Site visits](user-guide/img/43-technical-office.png)

#### Site visits and measurements

![Site visits](user-guide/img/44-technical-visits.png)

**How to record a visit**
1. Open **Site visits → New site visit**. Choose the project and click **Load project team and zones**.
2. Choose the **Zone** if needed, enter the **Visit date**, select **Visited by**, and record **Findings**.
3. Click **Save**, then **Record measurement** for each opening. Enter the location reference, measured width
   and height in millimetres, and whole-piece quantity. Link an **Output item (optional)** for comparison.
4. Click **Save measurement**. Review any **Review difference** flags and attach photos or papers under
   **Visit photos and papers**.
5. Once the measurements have been checked, click **Edit visit**, tick **Measurements confirmed**, give a
   reason and save.

![Measured openings and retained expected dimensions](user-guide/img/45-technical-visit-detail.png)

**Good to know**
- The visitor must be an active project team member or manager. Future visit dates are not accepted.
- Opening references must be unique within the visit. Dimensions accept up to three decimal places.
- Expected dimensions are saved when a linked measurement is recorded. A difference needs review; the
  system does not change output dimensions automatically.
- Adding, changing or removing measurements clears confirmation. Check them again before confirming.
- Visits and draft submittals can be imported from Excel. Add measurements after importing a visit.

#### Submittals and consultant responses

![Submittal register](user-guide/img/46-technical-submittals.png)

**How to prepare and submit a package**
1. Open **Submittals → New submittal**. Choose the project and **Submittal type**. Enter a **Title**,
   **Consultant / reviewer**, **Response due date** and notes, then click **Save draft**.
2. Upload the required files under **Submittal package**. Normally shop drawings need a **Drawing**, samples
   need a **Photo**, and material approvals or calculations need a **Document**.
3. Click **Request internal review**. The package locks while the technical check and Operations approval
   are completed through **Approvals**. You cannot approve your own request.
4. After approval, deliver the package to the consultant through your normal delivery channel. Enter
   **Submission reference / details** and click **Record consultant submission**. This records delivery;
   it does not send the package or an email.

![Submitted package and consultant response form](user-guide/img/47-technical-submittal-detail.png)

**How to record a response or revision**
1. Upload the consultant's signed paper under **Consultant response evidence**.
2. Choose **Consultant decision**, enter **Response date on paper**, and add **Consultant comments**.
   Comments are required for approval with notes, rejection or a request to resubmit.
3. Click **Record consultant response**. If the deadline has passed, give a **Reason for recording after
   the deadline** and click **Request late response approval**. Operations must approve before it is final.
4. To revise an answered package, click **Create new revision** and give a reason. Attach the new package,
   check its deadline and request internal review again. Use **Revision history** to open earlier versions.

**Good to know**
- Submittal numbers are generated automatically, starting at revision 0. Revision numbers are never reused.
- Only the current draft can be edited. An approved package that has not been sent can **Return to draft**
  for correction, then needs review again. Earlier packages and consultant decisions stay in history.
- A new revision needs new attachments; earlier evidence is not copied into it.
- The deadline includes the full due date. The system records when you enter the response separately from
  the date on the paper. An earlier paper date does not bypass late approval.
- Submitted packages and final response evidence are locked. Overdue unanswered packages appear in
  dashboard deadlines and notify authorized project managers and technical staff.
- Your administrator can change the required evidence categories. You may not see actions your role does
  not allow. Project changes require an active project.

---

### 9.6 Material takeoffs (MTO)

Before releasing technical packages, record the project's signed contract. Draft preparation can start earlier,
but requesting submittal review, sending it to the consultant and final internal approval all require signing.

On an editable MTO, open **Approved drawings and submittals**. Select **Current approved drawings and submittals**,
enter **Reason for updating approval links**, and click **Save approved submittal links**. Include the shop drawings
and every other applicable package. **Approved as noted** is accepted; review the consultant's notes before release.
The system checks the signed contract and each linked current approval both when you request MTO approval and
when the last approver signs off. A later drawing revision can block a pending MTO: withdraw it and update its links.
New MTO revisions copy the links for review. Only people who can view a submittal can see its details.

![Draft MTO with consultant approval links](user-guide/img/229-workflow-mto-links.png)

An MTO records the quantities needed for a project and keeps an approved copy for purchasing. Open
**Technical office → Material takeoffs** or **MTO list** on the project page.

![MTO register](user-guide/img/48-mto-list.png)

**How to prepare an MTO**
1. Click **New MTO**. Choose a project and **Load project zones** if you need a zone. Enter **MTO date**,
   **Location reference**, **BOQ reference**, **BOQ type** (Master or Variation), **Optimization report
   reference**, **Origin**, **VAT rate (%)** and notes, then **Save draft**. These are the fields of the
   paper "Material Allocation" sheet.
2. Click **Add MTO line**. Choose the section: aluminium, accessories, gaskets & brushes, fasteners / fixings,
   glass, steel or other. Enter a description, **Quantity unit**, **Required quantity** and **Required date**.
   Add **Quantity with spare** (not less than the required quantity), dimensions, **Weight per metre (kg/m)**,
   **Alloy**, finish and **Drawing reference** where needed. A linked material must use its stock unit, and its
   weight per metre is filled in when you leave that field empty.
3. If your role allows prices, enter either **Price per quantity unit** or **Price per kg** with **Total
   weight (kg)**. The system calculates VAT and line totals. Leave prices empty when they are unknown.
4. To start from an output estimate, choose the **Output item** under **Add output BOM estimate**, set a
   **Required date**, give a **Reason for using this estimate** and click **Add BOM lines**. Review every
   copied line's section, waste allowance, unit and optional budget allocation.
5. Attach the supporting sheet under **MTO supporting documents**, then click **Request MTO approval**.
   The technical check and Operations approval happen through **Approvals**. You cannot approve your own
   request. Rejection or withdrawal returns the package to draft.

![Approved MTO with retained quantities and documents](user-guide/img/49-mto-detail.png)

**How to review, export or revise**
1. Click a line number to see its specifications, history and **Original BOM estimate**, when applicable.
2. Use **Download MTO PDF** for the company "Material Allocation" form: lines grouped by item category, the
   authorization box with the preparer, reviewer and approver, and "Not approved" on drafts. If your role allows
   prices, **Download priced MTO PDF** adds the price columns. Use **CSV** / **Excel** for the lines.
3. After approval, click **Create new revision** and give a reason when quantities or specifications change.
   Review the copied lines and required dates, attach fresh documents and request approval again.
4. Use **Revision history** to open the earlier approved package. It retains its original signoffs and files.

**Good to know**
- Approval locks the header, quantities, prices and documents. Revision numbers are never reused.
- BOM quantities are copied as snapshots. Later catalog changes do not rewrite the MTO. Original estimates
  remain visible when you adjust a line manually. All BOM materials must be accessible before copying.
- **Priced total incl. VAT** excludes unknown prices. Unpriced lines still need costing before treating
  the total as a complete project cost. Your role may hide prices entirely.
- Stock availability and ordering quantities will be added with inventory and purchase requests. This MTO
  does not reserve stock or consume budget. Its required dates record when materials are needed.
- **Import lines** adds new lines to the current draft using its MTO number and material codes. Fix all
  preview errors before importing. A new revision requires fresh evidence; earlier files are not copied.
- Projects must be active for changes. An unused draft revision can be deleted with a reason, restoring its
  approved predecessor. Earlier approved packages remain in history.

---

### 9.7 Warehouse stock and reservations

**Warehouse stock** shows what is physically in each store, what is reserved and what remains available.
Quantities use each material's stock unit. Once movements exist, that stock unit cannot be changed.
Open this main page from the sidebar; its child pages stay inside it.

![Warehouse balances](user-guide/img/50-stock-balances.png)

**How to record opening stock**
1. Open **Opening stock counts → New opening count**. Choose the **Warehouse**, enter the **Opening stock
   date** and **Opening count reference**, then **Save count**.
2. Click **Add counted material**. Choose the **Material**, enter **Counted quantity (stock unit)** and notes,
   then **Save counted material**. Each material can appear once in the count.
3. If your role allows costs, enter **Cost per stock unit (optional)**. Leave it empty only when the cost is truly
   unknown: stock without a known cost cannot be issued to a project, and later purchases do not replace the
   unknown cost while that stock remains in the warehouse.
4. Upload the count sheet under **Opening count evidence**, then click **Request opening approval**.
5. Supply Chain approves through **Approvals**. You cannot approve your own count. Approval posts all counted
   quantities together; drafts and imported lines do not affect stock.

![Posted opening count](user-guide/img/51-stock-opening.png)

**Good to know**
- An opening can initialize a material in a warehouse once. A second count cannot reset existing stock.
  Posted counts and movements stay locked. Stock corrections will use a later adjustment workflow.
- Rejection or withdrawal returns the count to draft. Future count dates are not accepted.
- **Import counted materials** adds lines to an existing draft count. Use its record number and material
  codes, fix preview errors, then import. The count still needs evidence and approval.
- Ordinary warehouse staff do not see costs. An unknown cost remains unknown rather than showing zero.

**How to reserve or release stock**
1. Open **Stock reservations → Reserve stock**. Choose the **Approved MTO line** and **Warehouse**.
2. Enter **Quantity to reserve (stock unit)** and a **Reason / allocation reference**, then **Reserve stock**.
3. Open the reservation to review its material, MTO revision and reserved quantity.
4. When the allocation is no longer needed, give a **Reason for releasing stock** and click **Release
   reservation**. This restores available stock and keeps the original allocation in history.

![Stock reservations](user-guide/img/52-stock-reservations.png)

![Reservation and purchasing hold](user-guide/img/53-stock-reservation-detail.png)

**Good to know**
- **On hand** is physical stock. **Reserved** is allocated stock. **Available** is on hand minus reserved.
  Reserving or releasing does not move physical stock or consume budget.
- Reservations cannot exceed available stock or the approved line quantity across warehouses. A new
  reservation requires the current approved MTO and an active project.
- Repeating the same MTO line and warehouse sets its total reservation quantity; it does not add another
  copy. Repeated release does not release the quantity twice.
- A stock-checked purchase request holds its MTO reservations. Recheck or cancel that request before changing
  its allocations. Other unused reservations may be released on paused projects or older approved revisions;
  allocations are not silently moved to new revisions.
- Your role and current warehouse assignment determine which stores you can use. Storekeepers receive and issue
  only in warehouses where they are the **Manager** (an administrator sets this in **Settings → Lookups →
  Warehouses**). You also need access to the MTO. Purchase orders record approved supplier demand; goods receipts now record accepted deliveries.

**Stock movements** shows every posted quantity change and reservation/release. Use filters and
**Export** to inspect the ledger. The balances and ledger update together.

![Immutable stock movements](user-guide/img/54-stock-movements.png)

---

### 9.8 Purchase requests and stock checks

A purchase request turns approved MTO demand into stock coverage and quantities to buy, with a budget check.
Open **Warehouse stock → Purchase requests**, or **Material takeoffs → Purchase requests**.
If neither parent page is available to your role, **Purchase requests** appears once in the sidebar.

![Purchase requests](user-guide/img/55-purchase-request-list.png)

**Create and review requested materials**

1. Click **New purchase request**. Select the **Current approved MTO**, enter the **Request date** and notes,
   then click **Save request**. Linked material lines are copied; descriptive lines without a material are excluded.
2. Click **Edit** on a material line. Set **Requested quantity (stock unit)** within the approved MTO quantity.
   Use zero to exclude a copied line from this request.
3. Choose the **Approved budget line** for the same project, material and stock unit.
4. If your role allows costs, enter **Estimated cost per stock unit (budget basis)**. Use the same basis as
   the approved budget, including applicable tax. Leaving it blank means the estimate is still unknown.
5. Enter a **Reason for change**, then click **Save requested material**.

![Create a purchase request](user-guide/img/57-purchase-request-create.png)

![Review requested quantity and budget estimate](user-guide/img/60-purchase-request-line-estimate.png)

**Check warehouse stock**

1. Open the request and click **Check warehouse stock**.
2. Select the **Warehouse**, then click **Show available stock**. Check **Unreserved stock** and
   **Already reserved for this MTO** for each material.
3. Enter **Stock coverage for line** for every copied line. This is the total reservation needed for that
   line, including any existing MTO reservation in this warehouse. Use zero for excluded lines.
4. Enter **Reason / stock check reference**, then click **Confirm stock check**.
5. Review **Stock coverage** and **Quantity to purchase**. For example, a request for 10 bars covered by
   4 reserved bars leaves 6 bars to purchase. Stock coverage reserves stock; physical on-hand remains unchanged.

![Warehouse stock check](user-guide/img/59-purchase-request-stock-check.png)

The stock check uses one warehouse. Reconcile existing allocations in other warehouses before confirming it.
Warehouse staff can check quantities without seeing costs.

![Warehouse view of a purchase request](user-guide/img/58-purchase-request-warehouse.png)

**Request approval**

1. Complete the stock check, budget allocations and cost estimates for every positive requested line.
2. Upload the required evidence under **Purchase request evidence**.
3. Click **Request purchase approval**. Submission reserves budget capacity for the full requested material
   quantity and its cost estimate, including materials covered by stock.
4. A different Supply Chain approver reviews the request. Approval retains the budget commitment and locks
   the request. Rejection or withdrawal releases budget capacity and returns it to **Stock checked**.

![Approved purchase request](user-guide/img/56-purchase-request-detail.png)

**Good to know**

- Only one active request is allowed for an MTO series. Cancel the previous request before creating a replacement,
  including after an MTO revision. A request cannot be approved against an outdated revision.
- Editing a draft or checked request clears its stock check. Existing MTO reservations stay in place for
  warehouse staff to reconcile. Pending and approved requests cannot be edited.
- A checked, pending or approved request holds its stock allocations. Recheck or cancel it before changing
  those reservations elsewhere.
- A budget overrun saves no partial commitments. Request an approved budget increase, or revise the demand
  and estimate, before submitting again.
- **Cancel request** releases budget commitments and keeps history. Separate MTO reservations stay available
  for warehouse staff to reuse or release. Unused drafts may be deleted with a reason.
- A paused project can cancel unused requests but cannot advance purchasing.
- **Import line estimates** updates copied lines in editable requests. It cannot stock-check or approve them.
- Open **RFQs for this request** to review sourcing. An active RFQ must be closed or cancelled before cancelling its request. Open **Purchase orders for this request** to follow orders. Receiving is described below.

---

### 9.9 RFQs and supplier quotation comparison

An RFQ invites approved suppliers to quote the quantities still needed after a purchase request’s stock check.
Open **Purchase requests → RFQs**, or **RFQs for this request** on a request. If Purchase requests is unavailable
to your role, **RFQs** appears once in the sidebar.

![RFQ register](user-guide/img/61-rfq-list.png)

**Prepare and issue an RFQ**

1. Click **New RFQ**, select the **Approved purchase request**, and enter the **RFQ date**,
   **Supplier response due date**, **Comparison currency** and notes. Click **Save**.
2. Review **Purchasing demand**. Only positive quantities left to purchase are copied. For example,
   10 requested bars minus 4 bars covered by stock creates an RFQ for 6 bars.
3. Select an **Approved supplier** and click **Invite supplier**. Repeat for each supplier.
4. Upload the issued paper under **RFQ issue evidence**. Deliver it to the suppliers through your normal channel.
5. Enter the **Delivery reference / reason** and click **Mark RFQ issued**. This records delivery and locks
   the demand, deadline, currency, invited suppliers and issue evidence.

![Create an RFQ](user-guide/img/63-rfq-create.png)

![Issued RFQ and invited suppliers](user-guide/img/62-rfq-detail.png)

**Record supplier offers**

1. Beside an invited supplier, click **Record supplier quotation**.
2. Enter the **Supplier quotation reference**, **Quotation date on paper**, **Offer valid until**,
   **Delivery lead time (days)**, **Supplier payment terms**, **Fixed discount** and **VAT rate (%)**.
   The offer uses the RFQ’s saved currency. Click **Save**.
3. Under **Add or update offer line**, choose the **RFQ demand line**, enter **Offered quantity**,
   **Price per stock unit**, line notes and **Reason for recording offer line**. Click **Save offer line**.
   Choosing an existing demand line updates that offer. Quantities cannot exceed the RFQ demand.
4. Upload the supplier paper under **Supplier response evidence**, then click **Submit supplier response**.
5. If recording after the response deadline, enter **Reason for recording late response**. A different
   Supply Chain approver must accept the late response. The system keeps the actual request time separately
   from the date printed on the supplier paper. Rejection or withdrawal returns the response to draft.

![Draft supplier offer with editable lines](user-guide/img/66-rfq-draft-response.png)

![Submitted supplier response](user-guide/img/65-rfq-supplier-response.png)

**Compare and select a supplier**

1. Click **Compare supplier quotations**. Review quantity coverage, validity, delivery days and payment terms,
   together with subtotal, discount, VAT and total if your role allows prices.
2. A **Partial** offer can be recorded and compared, but cannot be selected for the whole RFQ. Only a current,
   submitted, unexpired offer covering every demand quantity can be selected.
3. The Supply Chain Manager chooses **Supplier quotation to select**, enters **Reason for supplier selection**, and clicks
   **Select supplier quotation**. Purchasing staff see the comparison without this form. All pending late responses must be decided or withdrawn first.
4. Selection locks supplier revisions. Click **New purchase order** to create the order from that selected offer.

![Supplier quotation comparison](user-guide/img/64-rfq-comparison.png)

**Good to know**

- One active RFQ is allowed per purchase request. Closed and cancelled RFQs keep their history and allow a replacement.
- **Record supplier decline** records a supplier’s refusal with a reason when no quotation has been recorded.
  Missing responses past the deadline appear in reminders and dashboard deadlines. A submitted response or recorded decline clears the reminder.
- Submitted offers and their papers are immutable. **Create supplier offer revision** copies a current submitted
  offer into a new draft while retaining the original. Upload fresh supplier evidence for the revision.
- Deleting an unused revision restores its previous submitted offer. Revision numbers are never reused.
- **Import draft offer lines** updates existing current drafts. It cannot issue an RFQ, submit a response or select a supplier.
- **Clear supplier selection** requires a reason and is blocked while an active order uses it. Cancel an unused order first.
  Clear the selection before using **Close RFQ**. Withdraw pending late-response approvals before closing.
- RFQs do not add budget commitments or move warehouse stock. Their source must remain a current approved MTO
  and approved request to advance sourcing. Held projects can close unused sourcing work.
- Prices, supplier papers and price history require price access. You may not see these if your role does not allow them.

![Comparison with restricted prices](user-guide/img/67-rfq-comparison-restricted.png)

---

### 9.10 Purchase orders

A purchase order copies the selected supplier offer and sends it through approval before delivery.

![Purchase order register](user-guide/img/68-purchase-order-list.png)

**How to create an order**

1. Open **Purchase orders** from the purchase-request or RFQ register. On a selected RFQ, click
   **New purchase order**. Users who cannot access either register may have a **Purchase orders** menu entry.
2. Choose **Selected RFQ**, **Receiving warehouse**, **Order date** and **Expected delivery date**, and enter
   any notes. Click **Save purchase order**.
3. Check the supplier, quantities, prices, discount, VAT and payment terms copied from the selected offer.
   You may not see prices if your role does not allow them.
4. Use **Edit delivery details** to change the receiving warehouse, dates or notes while the order is draft.
   Enter **Reason for change** and save. Material quantities and supplier prices stay as quoted.

![New purchase order form](user-guide/img/70-purchase-order-create.png)

![Draft purchase order](user-guide/img/71-purchase-order-draft.png)

![Editing delivery details](user-guide/img/73-purchase-order-edit.png)

**Request approval**

1. Upload the order paper under **Purchase order evidence**. The administrator can change required documents.
2. Check that the offer is still valid, the delivery date is today or later and the budget has enough capacity.
   Click **Request purchase order approval**.
3. The default chain is Supply Chain up to 50,000; Supply Chain and Finance up to 250,000; and Supply Chain,
   Finance and CEO above 250,000. These totals include VAT. The administrator can change the thresholds.
4. Each reviewer opens the request in **Approvals** and approves or rejects it. You cannot approve your own
   request. Once approved, warehouse and finance staff receive a notification.

![Approved purchase order](user-guide/img/69-purchase-order-detail.png)

**Budget and cancellation rules**

- Submission keeps the request's material quantity reserved once. For each line it retains the greater of
  the original request estimate or the stock-covered estimate plus that line's share of the order cost.
  Discounts and VAT are included. A cheaper order therefore keeps the original estimate available.
- An over-limit order is blocked without saving part of its budget changes. Request an approved budget increase
  when needed, then submit again.
- Pending orders and their papers are locked. Withdrawal or rejection returns the order to draft and restores
  the approved request estimate. Approved orders stay locked.
- To cancel an unused order, enter **Reason for order cancellation** and click **Cancel purchase order**.
  Pending orders must be withdrawn first. Cancellation restores the request estimate and keeps history.
  Received or later-used orders cannot be cancelled. Only unused, unreviewed drafts can be deleted.
- One active order is allowed per purchase request. Its RFQ selection and request cannot be cleared or cancelled
  while the order is active. Cancelled orders retain history and allow a replacement.

**Purchasing representative pickup**

On an approved order, use **Purchasing representative pickups**. Select the **Purchasing representative**,
enter the **Pickup reference**, notes and a reason, then click **Assign material pickup**. Upload that assignment's
signed supplier collection paper using **Scanned paper**, enter **Collection reference / reason**, and click
**Record material collection** when the pickup happens. The system records the actual time and retains the papers.
Use separate records for partial pickups; quantities remain on their signed papers. Delete an unused assignment
with a reason if it needs replacing. Collected pickups cannot be changed or deleted and prevent order cancellation.
Supplier delivery can go directly to Goods receipts. Pickup records do not increase warehouse stock or record payment.

![PO pickup assignment and signed collection](user-guide/img/230-workflow-pickup.png)

**Warehouse copies and reminders**

![Warehouse view without prices](user-guide/img/72-purchase-order-warehouse.png)

- **Purchase order PDF** exports the order. Warehouse staff can use a copy without prices. Supplier papers
  and price history require price access; you may not see these if your role does not allow them.
- **Lines · CSV**, **Lines · Excel** and **Lines · PDF** export the ordered materials you can access.
- Delivery dates appear in dashboard deadlines. Unreceived approved orders trigger overdue-delivery reminders,
  and ordered material triggers reminders around its required date.
- **Import draft delivery details** on the order register updates delivery details of existing draft orders, with a reason.
  It cannot change supplier quantities, prices or approval.
- The source must remain a current approved MTO and purchase request, with a valid selected offer from an
  approved supplier. The order currency must match the company's budget currency.
- Order approval reserves budget capacity. Use goods receipts below for deliveries and stock updates; payment comes later.

---

### 9.11 Goods receiving, stock corrections and reconciliation

Goods receipts record what actually arrives from an approved purchase order.

![Goods receipt register](user-guide/img/74-receiving-list.png)

**How to receive a delivery**

1. Open **Goods receipts** from **Warehouse stock** or **Purchase orders**. On an outstanding approved order,
   click **New goods receipt**.
2. Choose **Approved purchase order**, enter **Delivery date**, **Supplier delivery note number** and
   **Receiving notes**, then click **Save receipt draft**. The receiving warehouse comes from the order.
3. Click **Record quantities** for each delivered line. Enter **Accepted quantity (stock unit)**,
   **Rejected quantity (stock unit)** and **Reason for rejection** when rejecting material. Enter
   **Reason for change** and click **Save delivered quantities**. Leave undelivered lines at zero.
4. Upload the supplier delivery note under **Supplier delivery note evidence**.
5. Review every line and click **Post goods receipt**. Accepted material adds stock and reduces the order's
   remaining quantity. Rejected material stays outstanding and never enters stock.

![New goods receipt](user-guide/img/76-receiving-create.png)

![Recording accepted and rejected quantities](user-guide/img/77-receiving-quantities.png)

![Posted receipt as seen by warehouse staff](user-guide/img/75-receiving-detail.png)

**Good to know**

- Several deliveries may fulfill one order. Accepted plus rejected quantities in each receipt cannot exceed
  the current remainder. If another delivery uses that remainder first, posting stops until you correct the draft.
- Posted receipts and their delivery papers are locked. You can delete unused drafts with a reason.
- **Goods receipt PDF** and the line exports show the quantities you can access. Draft PDFs clearly say that
  stock has not been posted. Warehouse staff can receive and export without seeing prices.
- Receiving keeps existing stock reservations and budget commitments. It records physical delivery, not a
  production issue or payment. Delivery reminders clear when all ordered quantities have been accepted.
- **Import draft received quantities** updates copied draft lines with a reason. It never posts stock.

**How to correct a physical stock count**

![Stock correction register](user-guide/img/78-receiving-corrections.png)

1. Open **Warehouse stock → Stock corrections → New stock correction**.
2. Choose **Warehouse** and **Material**, enter **Stock count date**, **Counted on-hand quantity (stock unit)**
   and **Reason for stock correction**. Click **Save count draft**. Use the material's displayed stock unit.
3. Upload the count sheet under **Stock count evidence**, then click **Request stock correction approval**.
4. Another Supply Chain reviewer approves or rejects the count in **Approvals**. Approval adds the difference
   to the movement ledger and keeps the original movements and reservations.
5. If stock changed while approval was pending, withdraw the request, recount, edit the draft and submit again.
   A count cannot reduce on-hand below reserved stock; reconcile allocations first.

![Editing a draft stock count](user-guide/img/80-receiving-count-draft.png)

![Approved stock correction](user-guide/img/79-receiving-count.png)

**Check balances and minimum stock**

![Stock reconciliation](user-guide/img/81-receiving-reconciliation.png)

- Open **Warehouse stock → Stock reconciliation** to compare stored quantities with the movement ledger.
  If all accessible balances agree, the page confirms it.
- Authorized staff can enter **Reason for restoring cached balance** and click **Restore balance from ledger**
  to repair a stored quantity discrepancy. This does not change physical stock. Use an approved stock correction
  when a physical count differs from the ledger.
- A **Minimum stock** reminder warns warehouse and Supply Chain staff when initialized available stock falls
  below the material's configured minimum. Reserved material reduces what is available. Recovery to the minimum
  clears the reminder. Missing stock data does not produce an assumed shortage or an automatic purchase order.
- Your pages and actions depend on your role and assigned warehouse. You may not see these if your role does not allow them.

---

### 9.12 Store issues and returns

Open **Warehouse stock → Store issues and returns** to record material leaving or returning to a store.
This page stays inside Warehouse stock so the sidebar remains clean. You may not see it if your role does not allow it.

![Store issues and returns](user-guide/img/142-store-vouchers-list.png)

**Issue materials**

1. Click **New store issue or return** and choose **Store issue**.
2. To fulfill an approved request, select **Approved purchase request (copies project, store and material lines)**.
   Leave the direct warehouse and cost-centre fields empty. The request's materials are copied with zero quantities.
3. For a direct issue, leave the original-source choices empty. Select **Warehouse (direct issues only)** and
   exactly one project, department or sample/showroom cost centre.
4. Enter **Document date**, **Received by / handed over to**, **Purpose / reason**, and any
   **Paper / work-order / indent reference**. For a linked material request, select **Approved factory / site indent (copies request and materials)** instead of entering a purchase request.
5. Click **Save voucher draft**. For copied materials, click **Edit quantity**. For direct issues, click
   **Add issue material**. A project material needs a matching approved budget line. Leave unused copied lines at zero.
6. Attach the signed handover under **Signed issue / return evidence**, then click **Request Supply Chain approval**.
   Another authorized person must approve. Stock changes only when final approval succeeds.

![Choose the issue or original return source](user-guide/img/143-store-vouchers-create.png)

![Edit a copied material quantity](user-guide/img/148-store-vouchers-quantity.png)

![Posted project issue](user-guide/img/144-store-vouchers-issue.png)

**Return unused materials to store**

1. Open the posted issue and click **Return goods to store**.
2. Complete the recipient, date and reason. Save the draft and enter only the quantities physically returned.
3. Attach signed return evidence and request approval. Cumulative returns cannot exceed the original issue.
   The return restores stock and any original request reservation that the returned units consumed.

![Return against the original issue](user-guide/img/145-store-vouchers-return.png)

**Return accepted goods to a supplier**

1. Open the original posted goods receipt and click **Return goods to supplier**, or create a new voucher with
   **Return to supplier** and select **Original goods receipt (supplier returns only)**.
2. Enter the quantities leaving the store, recipient, date and reason. Attach signed evidence and request approval.
3. Approval reduces stock and the order's net received quantities, reopening its delivery remainder.
   The original receipt's accepted quantities remain in history; **Returned to supplier** shows the later return.

![Supplier return](user-guide/img/146-store-vouchers-supplier-return.png)

**Good to know**

- Drafts and pending vouchers change no physical stock. Posted vouchers and reviewed evidence are fixed.
  Withdraw a pending approval to correct it. Correct a posted issue through a return against that issue.
- A request issue can consume its own reserved stock and available stock. Other requests' reservations stay protected.
  Direct issues use available stock only. Returning reserved units puts them back into their original reservation.
- Project issues require known stock valuation and available budget capacity. Department and sample issues record
  overhead without consuming a project budget; unknown costs remain shown as **Unknown** to users who can see costs.
- Request issues and payments use the original request's budget allocation. The budget retains original stock cost
  and uses the greater of purchased-stock issue value or paid supplier amounts for the purchased portion.
  Returns reduce physical actual quantities and issue value; they do not refund payments or release purchase commitments.
- If stock valuation or reservation coverage changes during review, withdraw and resubmit for a fresh review.
  Insufficient stock or budget blocks approval without a partial posting.
- Supplier returns do not create credit notes, refund cash or cancel supplier bills. A return is blocked if bills linked
  to that receipt would exceed the goods value left behind. Resolve the supplier accounting before proceeding.
- **Voucher PDF** prints quantities and authorization without prices. Material exports show costs only to permitted users.
- **Import draft quantities** updates existing draft line records only. Use the voucher number and **Line record** from
  its materials table. Check the preview first; importing does not approve a voucher or post stock.

![Departmental overhead issue](user-guide/img/147-store-vouchers-department.png)

![Import draft voucher quantities](user-guide/img/149-store-vouchers-import.png)

### 9.13 External processing: painting, stripping and other work

Open **Warehouse stock → External processing** to send materials to a processor and track what comes back.
It stays inside Warehouse stock, with no extra sidebar entry when that parent is available.
You may not see this if your role does not allow it. Preparing or approving processing charges also needs stock cost access.

![External processing orders](user-guide/img/150-processing-list.png)

**Prepare and dispatch an order**

1. Click **New processing order**. Choose the **Warehouse**, **Approved processor** and **Processing service**.
   Services include painting, paint stripping, external machining and Abu Zaabal processing.
2. Enter the **Dispatch document date**, **Expected return date**, paper reference and **Processing instructions**.
   Click **Save draft**.
3. Click **Add material pair**. Select **Material sent to processor** and **Material returned after processing**.
   Choose the same material when the SKU will not change, or the prepared return SKU for a different finish.
4. Enter **Quantity to send (stock units)** and **Agreed total processing cost limit for this line**.
   Both materials must use the same stock unit, with one returned or scrapped unit for each dispatched unit.
   Add another pair for each source material. Each source appears once per order.
5. Attach signed dispatch papers and the processor quotation under **Signed dispatch / processor quotation**.
   Click **Request dispatch approval**. Another authorized person approves the physical handover.

![Prepare a processing order](user-guide/img/151-processing-create.png)

![Choose source and return materials](user-guide/img/152-processing-pair.png)

Only available stock with known valuation can leave. Other projects' reservations stay protected.
Drafts and pending dispatch approvals move no stock. Approval removes the dispatched units from the warehouse;
they remain outstanding at the processor. If valuation changes during review, withdraw and resubmit.

**Receive a partial or complete return**

1. Open the dispatched order. Its material table shows **Accepted returns**, **Confirmed scrap** and **Outstanding**.
2. Click **Receive return batch** on the material pair.
3. Enter the **Return document date**, **Accepted returned quantity (stock units)**, any
   **Scrapped quantity confirmed by processor**, and **Processing charge for this return batch**.
   Explain the inspection and any scrap under **Return inspection / scrap explanation**.
4. Save the draft. Attach its own signed return inspection and scrap evidence, then click **Request return approval**.
5. Another authorized person approves. Accepted units enter stock under the agreed return SKU; confirmed scrap
   reduces the processor's outstanding quantity without adding stock. Repeat for later batches.

![An outstanding painting order with partial returns](user-guide/img/153-processing-outstanding.png)

![Approved converted return and scrap](user-guide/img/154-processing-return.png)

![Prepare a later return batch](user-guide/img/155-processing-return-draft.png)

**Good to know**

- Processing orders can contain several material pairs. Each return batch refers to one original pair.
  Quantities cannot exceed what remains at the processor, including quantities in pending return approvals.
- Total charges across posted and pending batches cannot exceed that pair's agreed limit. Choose the full agreed
  capitalization charge before dispatch. It cannot be raised afterward.
- Returned stock cost includes the original dispatch value of accepted units and that batch's processing charge.
  Unit costs round to two decimals. Original scrap value is shown separately to staff who can see costs.
  A batch containing only scrap must have zero charge because there are no accepted units to receive that cost.
- Processing posts no cash payment or project budget consumption. Record actual supplier bills and payments in
  Finance. Later project issues recognize the processed stock's cost.
- Reviewed terms and papers are locked. Withdraw a pending review to edit it. A posted dispatch or return cannot
  be edited or replayed; account for goods physically returning through an approved batch.
- An order becomes **Completed** only when every dispatched unit is returned or confirmed scrapped.
  Outstanding orders appear in deadlines; overdue ones generate reminders for staff allowed to see the order.
- **Dispatch PDF** and **Return batch PDF** are quantity handover papers with authorization and no prices.
- **Import draft material pairs** adds rows to existing draft orders. Checking a file changes no stock;
  importing still requires signed evidence and independent approvals before dispatch.

![Completed same-SKU stripping order](user-guide/img/156-processing-completed.png)

![Import draft processing material pairs](user-guide/img/157-processing-import.png)

### 9.14 Work orders and output lists

Open **Projects → Work orders** or **Technical office → Work orders** to prepare a factory or site work package.
The link stays inside these parent pages so the sidebar stays clean.

![Work order register](user-guide/img/158-work-orders.png)

**How to prepare a work order**

1. Choose **New work order**, select the **Project**, then **Load project zones and MTOs**.
2. Choose the **Zone** and **Discipline**: aluminium, glass, flashing, galvanized iron, steel, special works or brackets.
3. Enter the **Location reference / villa numbers** and **Number of identical locations**. For one building or
   a non-repeated package, enter 1. The project output must already contain the total number of physical pieces.
4. Set the **Order type**, **Processing routes**, **Deliver to** and expected dates. Describe any **Other** route
   or destination. Select the **Approved material allocations (MTOs)** for this package.
5. Choose **Save draft**. The system assigns a work order number and revision.

![New work order fields](user-guide/img/159-work-order-create.png)

**How to add the output list**

1. On the draft, choose **Add output** and select a **Project output item**.
2. Enter **Quantity per location (whole pieces)** and any **Output notes**, then choose **Add output**.
3. Repeat for the remaining types. For example, 2 windows at each of 3 identical locations means 6 total pieces.
   The output list PDF shows 2 per location; the work order cover shows 6 total pieces.
4. To correct a line, **Remove** it with a reason and add the corrected quantity. **Import output lines** on
   the register can add several existing output items together from a spreadsheet.

![Add an output item](user-guide/img/162-work-order-output.png)

![Draft cover and output list](user-guide/img/161-work-order-draft.png)

**How to review and print**

1. Check the output list and attach supporting papers under **Work order documents**.
2. Choose **Submit for review**. At least one output and one current approved MTO are required.
3. Another authorized person completes **Reviewed by**, then **Approved by**, through Approvals.
4. Use **Work order PDF** for the cover and **Output list PDF** for the quantities and dimensions per location.
5. If approved instructions change and there are no active indents, choose **Create revision** and give a reason. Edit and submit the replacement
   draft. The previous approved version remains available as history.

![Approved work order](user-guide/img/160-work-order-approved.png)

![Import work order output lines](user-guide/img/163-work-order-import.png)

**Good to know**

- Your own request cannot be approved by you. The same independent person may complete both review steps if
  their role allows it. An approval can be withdrawn by its requester while pending; rejection returns it to draft.
- Draft, pending and approved current orders share the available output quantity within each discipline.
  The same physical window can appear in aluminium and glass orders. Duplicate orders within one discipline
  cannot exceed the project's total pieces.
- Remove output lines before changing the zone, discipline or number of identical locations.
- Linked output specifications stay fixed. Pending and approved work order instructions and files also lock.
- A revised MTO must be selected again in the draft before the work order can be approved.
- A replacement revision takes over the quantities from the previous version. Keep it; remove unused lines
  if you need to release quantities. Only an original draft can be deleted.
- **Contents** shows actual output lists, factory/site indents and cutting/glass documents once they exist. Store vouchers fulfil indents; use **Production progress and labels** below the work order to track its physical units.
- You may not see these pages or actions if your role does not allow them.

### 9.15 Factory and site indents

An indent requests material for an approved work order. Open **Work orders → Factory and site indents** or
**Warehouse stock → Store issues and returns → Factory and site indents**. These links keep the sidebar clean.

![Factory and site indents](user-guide/img/164-indents.png)

**How to request material**

1. Open a current approved work order and choose **New material indent**, or use that button on the indent register.
2. Select **Current approved work order**, then **Load linked purchase requests**.
3. Select **Approved purchase request for a linked MTO** and **Goods delivered to**: Factory or Site.
4. Enter **Indent date**, **Required delivery date**, **Location reference** and any **Indent notes**.
   Choose **Save indent draft**. Material identities and the warehouse come from the approved request.

![New material indent](user-guide/img/165-indent-create.png)

5. Under **Requested materials**, choose **Edit quantity**. Scroll the table horizontally if needed.
6. Enter **Requested quantity in stock units (zero omits line)**, any **Material notes / colour** and a
   **Reason for change**. Choose **Save requested quantity**. Enter the total material required for this indent;
   the number of identical locations does not multiply it again.
7. Repeat for each required material. Leave unused lines at zero.

![Draft site indent](user-guide/img/166-indent-draft.png)

![Requested material quantity](user-guide/img/167-indent-quantity.png)

**How to approve and issue a partial quantity**

1. Check quantities and attach any optional **Indent supporting papers**. Choose **Submit indent for review**.
2. Another authorized person completes **Reviewed by**, then **Approved by** in Approvals.
3. Choose **Indent PDF** to print the factory or site request. Approval of an indent does not move stock.
4. On the approved indent, choose **Create partial store issue**. The source is already selected; leave the
   direct warehouse, project and other source fields empty. Enter the receiver, date and purpose, then save.
5. Enter the actual quantity being handed over on the copied voucher lines. Attach signed handover evidence
   and submit for independent Supply Chain approval, as described in section 9.12.
6. After posting, **Net issued** shows actual issues less posted returns. **Pending issue** holds quantities
   awaiting approval. **Available to issue** shows the remaining indent quantity, rather than warehouse stock.

![Approved indent with partial issue and return](user-guide/img/168-indent-approved.png)

![Linked store issue](user-guide/img/169-indent-store-issue.png)

**How to return unused material**

1. Open the original posted issue and choose **Return goods to store**.
2. Enter the actual returned quantity, attach signed evidence and submit for independent approval.
3. Once posted, the return restores stock using the original source and reopens the same indent remainder.
   Both papers remain linked under **Store issues and returns** on the indent.

![Return against the original indent issue](user-guide/img/170-indent-store-return.png)

**How to import draft quantities**

Use **Import draft quantities** on the indent register. Download the template and enter the indent number,
material **Line record**, requested quantity, notes and reason. Check the file and confirm it after correcting
all errors. Imports update existing draft lines; they cannot add another material or change its stock unit.

![Import indent quantities](user-guide/img/171-indent-import.png)

**Good to know**

- Draft, pending and approved indents share the original request's quantity. Existing issues also count.
  Cancel unused indents to release their planned quantities. Direct request issues cannot use quantities already planned.
- Source, destination and copied material identities stay fixed. Pending or approved terms and supporting papers lock.
  The requester cannot review their own indent. Rejection or withdrawal returns it to draft.
- **Cancel unused indent** requires a reason and no linked live store voucher. Delete never-reviewed voucher drafts
  first. An indent with reviewed or posted vouchers remains part of the permanent history, including after returns.
- Active indents prevent revision of their work order or linked material allocation, and protect the purchase request
  from cancellation. There is no replacement-indent revision workflow yet.
- Printing a request does not post stock, spend cash or add another budget allocation. The approved store voucher
  handles stock, reservations and the original project's material cost.
- You need access to the work order, purchase request and all its materials to see an indent. Store vouchers also
  require warehouse access. You may not see these links if your role does not allow them.

![Work order with its factory and site requests](user-guide/img/172-indent-work-order.png)

---

### 9.16 Cutting lists, bar proposals and glass orders

Open **Work orders → Cutting lists / glass orders**, or open an approved current work order and use its
fabrication actions. These pages stay inside Work orders; product cut rules stay inside Products.

![Fabrication register](user-guide/img/173-fabrication-register.png)

**Prepare explicit product cut rules.** Open a product and choose **Add cut rule**. Select a profile or
accessory, material, unique tag and whole pieces per finished unit. Profile length uses actual frame width or
height plus the signed allowance (for example −20 mm), or a fixed length. Enter the stock bar length and cut
angle. BOM coefficients estimate stock demand; cut rules describe individual fabrication pieces. Changing a
rule does not alter documents already generated.

![Product cut rule](user-guide/img/174-product-cut-rule.png)

**Create a cutting list.** Choose the current approved work order, load its outputs and select one output.
Check the verified dimensions and enter actual frame dimensions. An optional confirmed site measurement must
belong to this output; otherwise verified sizes start from the work-order snapshot. Enter finish, kerf and end
trim, then save the draft. There is one current cutting document per work-order output, including drafts.

![New cutting list](user-guide/img/175-cutting-create.png)

Choose **Generate from product cut rules** on an empty draft, or **Add piece** for explicit profiles,
accessories, glazing and fly screens. A later invalid rule rolls back the entire generation. Quantities multiply
pieces per finished unit by the complete work-order output quantity: identical locations are already included.
For example, two pieces for each of six finished units means twelve pieces. Correct a row by removing it with
a reason and adding its replacement. Remove rows before changing actual frame sizes.

![Cutting draft and drawing](user-guide/img/176-cutting-draft.png)

Upload drawings under **Drawing**, then submit for review. The requester cannot approve their own request.
The authorization panel records **Reviewed by** and **Approved by**; both steps must finish. Pending and
approved instructions, pieces and files are frozen. Source work-order/MTO revisions are blocked while live
fabrication documents depend on them. Approval records instructions; warehouse stock, budget and physical
production progress do not move. Use indents and store issues for material handovers.

![Approved cutting document](user-guide/img/177-cutting-approved.png)

**Check the bar proposal.** The proposal groups equal material/bar lengths and places longer cuts first.
It charges kerf for each piece and trim at both ends, showing cuts and remaining offcuts for every bar.
The defaults are 3 mm kerf and 10 mm trim per end; check them against the factory's process. Oversized cuts
are rejected. Expansion is limited to 10,000 profile pieces. This deterministic proposal does not guarantee
the fewest bars and does not reuse stored offcuts or produce machine instructions. An engineer must review
cut angles, tooling and the layout before manufacture.

![Bar optimization proposal](user-guide/img/178-cutting-optimization.png)

**Create a glass order.** Select its current approved work order and one glass material/specification SKU.
Enter the description, finish, single/double type, layer thicknesses and treatments explicitly; the system does
not infer engineering specifications from a material name. Double glass also needs spacer and inner thickness.
An optional purchase order must be approved, belong to the same project and contain this SKU. Its existing
record retains the RFQ link. Enter an optimization report reference when available.

![New glass order](user-guide/img/179-glass-order-create.png)

Each glass piece selects a work-order output, a tag and pieces per finished unit. Enter outer pane width and
height; double glass also needs independent inner dimensions. The document prints both areas and the layer
illustration. One current glass order per work order/SKU is allowed. Review and approval follow the cutting
workflow; they do not procure glass or post costs.

![Approved glass order](user-guide/img/180-glass-order-approved.png)

![Glass pane dimensions](user-guide/img/181-glass-order-piece.png)

**Print and revise.** Use **Document PDF** or the bar proposal PDF. The first Drawing PNG/JPEG up to 8 MB
is embedded after verification; PDF drawings remain protected downloadable attachments. Create a revision
from the current approved document to correct instructions. Previous approved papers and decisions remain
available; upload the new revision's own drawing. This workflow supports explicit panel tags and dimensions,
not an automatic solver for composite window geometry.

**Import and export.** Registers, pieces and product rules support CSV/XLSX/PDF exports subject to your access.
Use the appropriate import button and download its template. Piece imports identify document number/revision;
cutting materials use their code/art number, while glass rows select the existing work-order output record.
Cut-rule imports identify product and material by code. Check all errors before confirming: any failed row
rolls back the whole import. Imports add draft rows and never overwrite approved instructions.

![Fabrication piece import](user-guide/img/182-fabrication-import.png)

![Product cut-rule import](user-guide/img/183-product-cut-rule-import.png)

---

### 9.17 Production progress and physical-unit labels

Open **Work orders → Production progress**. You can also use **Assign physical units** and
**Physical-unit labels** on an approved current work order. These actions stay inside Work orders.

![Production register and stage history](user-guide/img/184-production-register.png)

**Assign the physical units first.** Choose **Assign physical units**, select the approved work order and
load its outputs. Select the output and choose **Load physical units** again. Check the permanent unit codes,
enter an assignment reason and choose **Assign selected units**. Select up to 200 units at a time. The work-order
quantity already includes all identical locations; do not multiply it again.

![Assign physical units](user-guide/img/185-production-assign.png)

A physical unit can have separate aluminium, glass or other discipline assignments, with one work order per
discipline. Plan every required discipline before starting any work on that unit. The system does not infer
missing disciplines. Before any work starts on the physical unit, an assignment without generated labels can be released with a reason and assigned
again. Once work starts or labels exist, retain the assignment. Assignments protect the source work-order/MTO
revision. Finish all current cutting/glass instructions before starting any unit on the work order; once work
starts, fabrication instructions cannot be added, changed or revised.

![Planned production assignment](user-guide/img/186-production-planned.png)

**Complete material handover before cutting.** Prepare factory indents for the work-order batch, approve them,
and post signed store issues for every positive requested line. All active factory indents must be fully handed over
before a new cutting stage can start. Pending issues, reservations and quantities returned to store do not count.
If an indent belongs to a later batch, keep that batch on its own work order. Engineering staff still determine the
correct batch quantities and materials; this check does not calculate material sufficiency from physical-unit counts.
Already-started progress stays in history if material is returned later.

**Record each stage in order.** Open an assignment. Select the next **Production stage**, enter **Factory
location**, optional **Stage notes** and a reason, then choose **Start stage**. Record **Complete stage**
with a completion reason when the physical work finishes. Follow cutting, fabrication, assembly/glazing and
final quality check in order. You cannot skip a stage or start another while the current one is active.
Server timestamps record when you performed the action; they cannot be backdated.

![Active cutting stage](user-guide/img/187-production-active.png)

Cutting appears when it starts. Later progress advances when the stage finishes. Completing the final quality
check makes this discipline **Ready**. Each discipline keeps its own history. The physical unit shows the
least advanced state across its assigned disciplines, so completed aluminium work cannot hide unfinished glass
work. Its location is the most recently reported production location. Production recording changes no warehouse
stock or costs; continue to use indents/store issues for material handovers.

![Completed production stages](user-guide/img/188-production-ready.png)

**Late completion.** After the work-order expected delivery date, completing a stage sends it for independent
Operations approval. The requester cannot approve it. While pending, the next stage is blocked. Approval retains
the original completion request time; rejection or withdrawal returns the stage to active. Correct the issue
and request completion again. The approval timeline and audit retain earlier decisions. Production deadlines
also appear on the dashboard. Completed history is retained; there is no rework or reversal action yet.

**Generate labels.** Open **Physical-unit labels**, select a work order and choose **Load assigned units**.
Check the units, enter **Copies per unit** and a **Generation or reprint reason**, then choose **Generate label
batch**. You can request 1–10 copies per unit, up to 200 labels in one batch.

![Select labels and copies](user-guide/img/189-production-labels.png)

Open **Label PDF** on the retained batch. Each 100 × 60 mm page shows the project, output, dimensions, work-order
revision, permanent unit code and a QR code containing that unit code. Print at actual size using suitable
label stock. The code identifies the physical unit across disciplines; it is not a public link to project data.
Generating a PDF records the first label generation time and protects its assignment. It does not confirm that
a printer printed the label, and it does not start production. A reprint creates another reasoned batch with
the same permanent identity. Downloading an existing batch again retains that original batch.

![Retained label batch](user-guide/img/190-production-label-batch.png)

**Import and export.** Use **Import assignments** and download the template. Identify the current approved
work order by number and the existing physical unit by its permanent code. Supply a reason. Check the file
before confirming; if any row fails, no assignment from that import is saved. Production progress, stage history
and generated-label records support filtered CSV, XLSX and PDF exports within your access.

![Assignment import](user-guide/img/191-production-import.png)

The work-order page shows its assigned units. Open a physical unit to see progress for every visible discipline.
There are no separate duplicate sidebar pages for stages, labels or imports.

![Work order with production assignments](user-guide/img/192-production-work-order.png)

![Physical unit and discipline assignments](user-guide/img/193-production-physical-unit.png)

---

### 9.18 Delivery notes, dispatch and site receiving

Open **Work orders → Delivery notes**, or use **Delivery notes** inside **Production progress**. This tracks
finished pieces by their permanent codes, from the factory to site.

![Delivery notes, physical units and site reports](user-guide/img/194-delivery-register.png)

**Prepare and dispatch a delivery**

1. Click **New delivery note**. Choose the **Current approved work order** and enter **Document date**,
   **Expected site arrival**, **Site destination**, **Vehicle / registration** and **Driver name**.
2. Add the phone, notes and a reason, then click **Create draft delivery**.
3. Under **Add ready physical units**, select the pieces and give a reason. Click **Add selected units**.
   Every assigned discipline must be ready. One code means one piece; quantities already include all locations.
4. Download **Delivery note PDF** for signing. Upload the signed paper under **Signed dispatch scan and
   supporting files**, choosing **Scanned paper** in **File category**.
5. Enter **Dispatch submission reason** and click **Submit dispatch for approval**. A different authorized
   person checks the signed paper and approves. The units then show **Shipped**, with an in-transit location.

![New delivery header](user-guide/img/195-delivery-create.png)

![Draft delivery with a selected permanent unit](user-guide/img/196-delivery-draft.png)

A draft holds its selected pieces exclusively. Remove a unit with a reason to release it, or use
**Delete draft and release units**. Header details are fixed when created; replace a mistaken draft. Once
submitted, the unit selection stays fixed even if rejected or withdrawn. Prepare a replacement draft to
change it. Dispatched deliveries cannot be deleted or shipped again.

**Receive part or all of a load**

1. Open the dispatched delivery and click **Record site receiving**.
2. Select pieces with the same outcome. Choose **Accepted on site** or **Disputed / damaged / missing**.
3. Enter **Site receiver name**, report details and a reason. Click **Create site report**.
4. Upload that report's signed paper under **Signed site receipt scan and supporting files**, using
   **Scanned paper**. Each report needs its own signed evidence.
5. Enter **Site report submission reason** and click **Submit site report for approval**. A different
   authorized person reviews it. Only approval updates the pieces.

![Dispatched delivery with accepted, disputed and outstanding pieces](user-guide/img/197-delivery-dispatched.png)

![Select units and a receiving outcome](user-guide/img/198-delivery-receiving.png)

Accepted pieces show **Received on site** at the delivery destination. Pieces left out of the report remain
outstanding. Mixed accepted and damaged loads need separate reports. A pending report holds its pieces against
another pending report. If another report has already changed a piece, delete the stale draft and record it again.

![Approved partial site acceptance](user-guide/img/199-delivery-accepted.png)

**Resolve a dispute**

A disputed piece stays **Shipped** and the delivery shows **Disputed**. After inspection or recovery, use
**Record site receiving** again, select that piece and choose **Accepted on site**. Explain the resolution,
upload a new signed acceptance and submit for independent review. The earlier dispute and its signed paper
stay in history. The delivery becomes **Received on site** only after every piece is accepted.

![Approved dispute report](user-guide/img/200-delivery-dispute.png)

![New acceptance draft resolving a dispute](user-guide/img/201-delivery-resolution.png)

**Good to know**

- Download **Site receiving PDF** from a report. Draft and pending papers are marked **NOT POSTED**.
- Pending and approved evidence is locked. Rejection or withdrawal returns a report to draft; correct a report
  by deleting that draft and creating a fresh one.
- Open a permanent unit code to see its location, shipping history and linked delivery.
- **Import physical units** adds ready permanent codes to an existing draft. It does not dispatch a shipment.
- Overdue deliveries remain on the dashboard. A reminder flags a delivery that has not been fully accepted
  after the configured number of hours from dispatch; the default is 24 hours.
- Finished-piece shipping changes no warehouse stock, budget or cash. Raw materials use **Store issues and returns**.
- Physical returns, replacement shipments, loss write-offs and acceptance reversals are not available yet.

![Permanent unit received at site with its delivery link](user-guide/img/202-delivery-unit.png)

---

### 9.19 Installation inspection and handover

Open **Projects → Installation and handover**, or use **Installation and handover** inside **Delivery notes**.
This records installation of accepted site pieces and signed client handover using the same permanent codes.

![Installation and handover register](user-guide/img/203-site-work-register.png)

**Plan and start installation**

1. Click **New site record**. Select **Project** and choose **Installation** in **Record type**.
2. Enter **Planned completion date**, **Installation team**, notes and a reason. Click **Save draft**.
3. Under **Add eligible physical units**, select accepted site pieces and give a reason. Click **Add selected units**.
   Add up to 200 pieces per batch. A delivery dispatch alone is insufficient; site acceptance must be approved.
4. Check the selected codes, locations and **Effective unit deadline**. An earlier work-order installation date
   takes precedence over the header date.
5. Enter **Installation start reason** and click **Start installation** when work begins. The server records
   the start time. The pieces remain **Received on site** until inspection is approved.

![Site record fields and visible labels](user-guide/img/204-site-work-create.png)

![Draft installation with accepted permanent units](user-guide/img/205-site-work-draft.png)

A draft holds its pieces against another installation plan. Before starting, use **Remove** to release a piece,
or **Delete draft and release units** to replace the plan. To change header details, first remove its pieces.
Project, record type and coverage are fixed. Once started, the plan, selected units and header remain fixed.

**Inspect completed installation**

1. Download **Inspection / handover PDF** and arrange inspection and signing.
2. Under **Signed inspection, acceptance and site photos**, upload the signed inspection using
   **Scanned paper** in **File category**. Supporting site photos can be uploaded separately.
3. Enter **Inspection reviewer name** and **Inspection submission reason**. Click **Submit inspection for approval**.
4. Another authorized person reviews the signed evidence. Approval changes the selected pieces to **Installed**.
   If completion was requested after the earliest applicable deadline, an additional Operations review is required.

![Started installation awaiting signed inspection](user-guide/img/206-site-work-active.png)

![Approved installation and retained inspection history](user-guide/img/207-site-work-installation.png)

The system retains the original completion-request time separately from approval time. Rejection or withdrawal
returns installation to **Installation in progress**. Correct the evidence and request inspection again; the
same unit selection remains fixed. The requester cannot approve their own submission.

**Prepare partial or final handover**

1. Click **New site record**, select the project and choose **Handover** in **Record type**.
2. In **Handover coverage**, choose **Selected units / partial** or **Entire project / final**.
3. Enter the planned date, **Client representative**, notes and a reason, then click **Save draft**.
4. Add pieces with approved installation. Partial handover includes only the pieces selected.
5. Download the PDF, obtain client acceptance and upload this record's own signed paper as **Scanned paper**.
6. Enter the inspection reviewer and reason, then click **Submit inspection for approval**. Independent approval
   changes selected pieces to **Handed over**. Late submission also requires Operations review.

![Approved partial client handover](user-guide/img/208-site-work-handover.png)

Final handover must include **every active physical piece in the project**, including pieces already handed over
on partial certificates. Add them in multiple batches if needed. An incomplete draft can be prepared, but it
cannot be submitted. There can be only one final project certificate; delete an unused draft before replacing it.
Pending or approved final handover freezes project output changes. Final physical handover does not close the
project's finances or automatically complete its stage plan.

![Final project certificate being prepared](user-guide/img/209-site-work-final-draft.png)

**Good to know**

- Open a permanent unit code to see its location and linked installation and handover records. **Site acceptance**
  opens the approved receiving report used by that record.
- Draft and pending PDFs show **NOT POSTED**. Pending and approved evidence is locked.
- A handover's unit selection and header remain fixed after its first submission, including rejection or withdrawal.
  Delete a returned draft and prepare a replacement if those details need correction.
- **Import physical units** adds permanent codes to an unstarted, unreviewed draft. Preview the file before confirming;
  if one row fails, no rows are saved. Imports never start installation or approve inspection.
- The dashboard shows unfinished plans using their earliest effective deadline. Accepted pieces with a work-order
  installation deadline also appear when no installation plan holds them. Planning a piece replaces that reminder
  with its plan's deadline.
- Record and unit-history lists support CSV, Excel and PDF exports when your role allows them.
- Installation and handover change physical progress without posting stock, budget or cash.
- Structured snag lists, rework, reversal of approved installation/handover and abandonment of started plans are
  not available yet. Record inspection findings in the notes and supporting evidence.

![Permanent piece with installation and handover links](user-guide/img/210-site-work-physical-unit.png)

![Import permanent codes into a site draft](user-guide/img/211-site-work-import.png)

---

## 10. Leads and quotations

### 10.1 Leads (enquiries)

A **lead** is a new enquiry or tender. It moves through: **New → Estimating → Quoted → Won / Lost**.

![Leads](user-guide/img/16-leads-list.png)

1. **Leads → New lead.** Enter the project name and choose the client. If the client is not registered yet, type
   the name under **Prospective client name**.
2. Choose the **Sales owner** and the **Assigned estimator**, and set the **Estimation due date**. Sales keeps its own sales-owner assignment and can select an active estimator who can prepare quotations, when granted **Assign an estimator to accessible leads** (enabled for Sales by default). The estimator is
   notified and the date appears in their deadlines.
3. If the job is lost, click **Close as lost** and give the reason.

![Sales assigning an estimator](user-guide/img/231-workflow-sales-handoff.png)

![Lead detail](user-guide/img/17-lead-detail.png)

### 10.2 Quotations

![Quotation](user-guide/img/18-quotation-detail.png)

**How to make and send a quotation**
1. On the lead page click **New quotation**.
2. Set the date, **Valid until**, discount and VAT (14% by default), then **Save draft**.
3. **Add item** for each line: product (optional), description, **Pricing basis**, **Number of pieces**, the sizes
   in mm and the **Unit price**. The form shows the **Calculated billable quantity** as you type. Totals, discount
   and VAT are calculated for you.

**How the billable quantity is calculated**

| Pricing basis | Billable quantity | Default unit |
|---|---|---|
| Per square metre (width × height) | width × height ÷ 1,000,000 × pieces | m² |
| Per linear metre (length) | **Length per piece (mm)** ÷ 1,000 × pieces | m |
| Per linear metre (perimeter) | 2 × (width + height) ÷ 1,000 × pieces | m |
| Per piece | pieces (sizes are for information) | pcs |
| Manual quantity | you type the **Billable quantity** yourself | you choose |

Example: 4 windows of 1500 × 1200 mm priced per m² = 1.8 m² × 4 = **7.200 m²**.

- **Minimum billable area per piece (m²)** (per m² only): smaller pieces are charged at this area. For example,
  with a minimum of 1 m², a 500 × 600 mm window (0.3 m²) is charged as 1 m².
- **Adjusted billable quantity (optional)**: type a different quantity, for example to round up or add waste, and give
  the **Reason for the adjusted quantity**. The adjusted quantity is billed. The calculated quantity and the reason are
  shown under it on the quotation.
- Leave **Unit** empty to use the default unit for the basis.
- The calculation uses the exact sizes and rounds only the final quantity to 3 decimals.
4. Click **Submit for approval**. The quotation is locked and the commercial approver is notified.
5. After approval, send the PDF (**Quotation PDF**) to the client yourself, then click **Mark as sent**.
6. When the client answers, click **Record client decision** → **Accepted** or **Rejected**, with details.

**Revisions:** to change an offer that was approved, sent, rejected or expired, click **Create revision** and
give the reason. The number stays the same and the revision goes up (R1 → R2). Old revisions are kept unchanged.

### Good to know
- Quotations past their **Valid until** date expire automatically. Reminders are sent a few days before.
- Only the latest revision can be sent. An accepted quotation can't be revised.
- **Mark as sent** only records the date. The system does not email the client.

---

## 11. Contracts and extensions

Each project has one contract. Open it from the project page, or from **Contracts**.

![Contract](user-guide/img/19-contract-detail.png)

**How to record a contract**
1. On the project page click **New contract**, or click **Create project contract** on an accepted quotation to
   copy its value and VAT.
2. Enter the value including VAT, advance payment %, retention %, start and end dates and the scope. **Save draft**.
3. Upload the **signed contract** scan (and drawings, BOQ, specifications) in the documents panel.
4. Click **Record signing** and enter the signing date. The contract and its papers are now locked, and the lead is
   marked **Won**.

**How to extend a contract** (more time, more value or a new scope)
1. On the signed contract click **Request extension**.
2. Choose the type (**Time**, **Value** or **Scope**), enter the new value and the reason, and **Save proposal**.
3. Attach supporting papers if you have them, then **Submit for approval**.
4. Once approved, the contract shows the new terms. The original signed terms are always kept and shown.

Only one extension can be waiting for approval at a time. Reminders are sent before the contract end date.

---

The **Contract currency** shown on the form is captured from the company default when the contract is created.
It stays fixed for later billing, even if that default changes.

## 12. Project budgets

A budget sets how much material and money a project may use, line by line (aluminium, glass, accessories,
labour, transport, installation…).

![Budget](user-guide/img/20-budget-detail.png)

**How to prepare a budget**
1. On the project page click **New budget**.
2. **Add line** for each cost: category, material (optional), description, quantity and unit, estimated weight,
   amount, and the **warning threshold** (for example 80%).
3. Attach costing papers if needed, then **Submit for finance approval**.
4. Finance approves or rejects. After approval the original budget is locked.

**When a line needs more:** open the approved line, click **Request extension**, enter the extra quantity and/or
amount and the reason, and submit it for finance approval. Approved extensions add to the limit; the original
figures never change.

### Good to know
- When a line's usage reaches its warning threshold, the project team is warned.
- Purchase-request submission now checks the approved budget and reserves quantity and estimated cost.
  An over-limit request is blocked until its demand is revised or an approved increase provides enough capacity.
- Purchase-order submission now adjusts the same budget reservation for supplier cost and stock-covered material,
  retaining at least the approved request estimate. Demand is counted once. Stock issues and payments come later.

---

## 13. Finance accounts and balances

Use **Finance accounts** to manage safes, bank accounts and their approved balances.

![Finance accounts](user-guide/img/82-finance-accounts.png)

### Set up a bank, safe or bank account
1. Open **Finance accounts**. For a bank account, open **Banks** → **New bank** first.
2. Click **New finance account**. Enter **Account code**, **Account type** and **Account name**.
3. For a safe, enter **Safe location**. For a bank account, choose **Bank (bank accounts only)** and
   enter **Bank account number** and **IBAN** if available. Leave bank details empty for safes.
4. Choose **Account custodian**, enter **Currency (three-letter code)** and **Minimum balance**, then **Save account**.

![Bank register](user-guide/img/85-finance-banks.png)
![Labeled account form](user-guide/img/84-finance-create.png)

**Import account identities** creates account records from a spreadsheet. Use an existing bank record number
and the custodian's username. Imports do not create opening balances or post money.

### Record an opening balance or adjustment
1. Open an account and click **Record opening balance**, or **New balance adjustment** after its opening is approved.
2. Choose **Adjustment type**, enter **Document date**, **Direction**, **Amount in account currency** and
   **Reason for opening or adjustment**. An opening uses **Increase balance**; it can be zero.
3. Click **Save adjustment draft**. Attach the signed paper under **Opening or adjustment evidence**.
4. Click **Request balance approval**. A different authorized Finance approver reviews **Balance approval**.
5. Approval updates the balance and adds a permanent ledger entry. Rejection or withdrawal returns the request to draft.

![Editable adjustment draft](user-guide/img/88-finance-draft.png)
![Approved balance adjustment and evidence](user-guide/img/87-finance-adjustment.png)
![Adjustment register](user-guide/img/86-finance-adjustments.png)

### Read the balance and ledger
Open an account to see **Balance**, **Minimum balance** and **Account ledger**. **Ledger list and exports**
opens the account's entries; **All account ledger entries** opens the full list of entries you can access.
Use the list's CSV, Excel or PDF export, or **Account PDF** on the account page.

![Safe balance and posting history](user-guide/img/83-finance-account.png)
![Ledger list](user-guide/img/89-finance-ledger.png)

### Good to know
- New accounts have no confirmed opening. A zero opening still needs evidence and approval.
- Each balance belongs to the account's currency. The system does not combine different currencies or convert them.
- Pending and posted requests and their evidence are locked. The requester can withdraw a pending request from its approval page.
- A decrease cannot take the account below zero. Approval checks the current balance, including other approved postings.
- Account code, currency and bank details lock after an opening or adjustment is recorded. You can still change
  the name, custodian, notes, minimum balance and active status, with a reason.
- Entries stay in posting order even when a paper has an earlier document date. Posted entries cannot be edited or deleted.
- **Minimum account balance** is a critical reminder for Finance and the authorized custodian. It clears when the
  balance reaches the minimum or the account becomes inactive. Accounts without an approved opening do not trigger it.
- Balances, adjustment papers and exports depend on your role and assigned accounts. Global history hides money
  for users whose balance access is limited to particular accounts.
- Accounts and banks with financial history cannot be deleted. Deactivate an account when it is no longer used;
  withdraw its pending approvals first.

---

### 13.1 Cheque books and leaves

Open **Finance accounts** → **Cheques** to track company cheques and cheques received from customers.

![Cheque register](user-guide/img/90-cheques-list.png)

1. Open **Cheque books** → **New cheque book**.
2. Choose **Bank account**. Enter **Cheque book reference**, **First cheque serial**, **Number of leaves**
   and **Book received date**.
3. Click **Generate cheque leaves**. Open the book to see its range and **Unused leaves**.
4. Use **Use leaf** next to an unused serial to prepare an issued cheque.

![Cheque books](user-guide/img/91-cheques-books.png)
![New cheque book form](user-guide/img/97-cheques-new-book.png)
![Generated leaves and available actions](user-guide/img/92-cheques-book.png)

Books keep leading zeros. Overlapping serials are blocked, including cancelled, voided and corrected history.
A permitted user can change **Book status** between **Open** and **Closed**, with a reason. Closed books cannot
issue more leaves. **Void unused leaf** keeps a damaged or unusable leaf in history; it cannot be reused.

### 13.2 Prepare, issue or receive a cheque

1. For an issued cheque, open its book and click **Use leaf**. For a received cheque, click **New cheque draft**
   and choose **Received cheque** under **Cheque direction**.
2. Issued cheques use **Unused leaf (issued cheques)**. Received cheques need **Bank account (received cheques)**,
   **External cheque serial (received cheques)** and **Payer bank (received cheques)**. Keep payer-bank spelling consistent.
3. Enter **Payee / payer name**, **Amount in account currency**, **Issue date**, **Due date**, optional **Project (optional)**
   and **Purpose**. Click **Save cheque draft**.
4. Attach the scanned cheque under **Cheque and bank evidence**.
5. Choose **Request issue approval** or **Request receipt approval** under **Cheque action**. Enter **Action document date**
   and **Reason for cheque action**, then click **Request Finance approval**.
6. A different authorized Finance approver reviews **Cheque action approval**. Rejection or withdrawal restores the draft.

![New cheque form](user-guide/img/98-cheques-new.png)
![Received cheque draft](user-guide/img/96-cheques-draft.png)

**Import received drafts** creates received drafts only. It does not issue, deposit, clear or post money.

### 13.3 Delivery, deposit and clearance

1. After approval, open the cheque. For issued cheques, enter **Handover document date** and **Handover details and reason**,
   then **Record delivery to payee**. For received cheques, use **Record deposit at bank**.
2. When the bank confirms clearance, add new bank evidence under **Cheque and bank evidence**.
3. Choose **Request clearance approval**, enter the document date and reason, then **Request Finance approval**.
4. After a different Finance approver approves, the cheque becomes **Cleared** and its account ledger updates once.

![Delivered issued cheque](user-guide/img/93-cheques-issued.png)
![Deposited received cheque](user-guide/img/94-cheques-received.png)
![Cleared cheque and bank evidence](user-guide/img/95-cheques-cleared.png)

Issuing, receiving, delivery and deposit leave the bank balance unchanged. Clearance decreases the balance for
issued cheques and increases it for received cheques. The account needs an approved opening balance before clearance.
A future-dated cheque cannot clear early, and issued clearance cannot overdraw the bank account.

### 13.4 Bounces, cancellations and reminders

- Add fresh bank return evidence, then choose **Request bounce approval**. A bounce before clearance changes only the
  cheque state. A bounce after clearance appends a reversing ledger entry; the original entry stays visible.
- A received cheque reversal needs enough bank balance. If the credited money was spent, approval is blocked and remains
  pending. Finance must investigate; the requester can withdraw the request from its approval page.
- A bounced cheque cannot be cleared again. After resolving the problem, add fresh resolution evidence and use
  **Request bounce resolution approval**. Record any replacement separately with its own serial or unused leaf.
- Use **Request cancellation approval** for an uncleared cheque. A cleared cheque must follow the bounce/reversal route.
- Pending actions lock the cheque and its evidence. After issue or receipt, terms and serials are fixed. Later bank evidence
  can be added, but the original papers cannot be removed.
- Before issue or receipt, permitted users may use **Corrected cheque serial**, **Reason for serial correction** and
  **Correct serial**. Old and new numbers remain reserved. Ordinary draft editing cannot change the serial.
- Due reminders warn before the due date and become critical on the day or when overdue. Bounced cheques remain critical
  until approved resolution. Low unused leaves produce a **Cheque book running out** reminder.
- Due dates appear on the dashboard for accounts you can access. Cleared, cancelled and resolved cheques leave that list.
- List exports and **Cheque record PDF** follow your allowed accounts. The PDF is an administrative record.
  Keep the bank's original cheque paper as the payment instrument.

---

### 13.5 Save beneficiaries

Open **Finance accounts** → **Beneficiaries** to save the bank instructions used for external transfers.

![Beneficiary register](user-guide/img/99-transfers-beneficiaries.png)

1. Click **New beneficiary**. Enter **Beneficiary name** and **Beneficiary bank**.
2. Enter **Bank account number**, **IBAN**, or both. Choose **Beneficiary type** and complete any optional details.
3. Click **Save beneficiary**. Check the bank instructions against the beneficiary's original papers.
4. To correct details, use **Edit beneficiary** and give a **Reason for change**.

![New beneficiary](user-guide/img/101-transfers-new-beneficiary.png)
![Saved beneficiary](user-guide/img/100-transfers-beneficiary.png)

Transfers retain their own saved bank instructions. Changes here do not rewrite existing transfers. If the
beneficiary has transfer history, turn off **Active** instead of deleting it. Inactive beneficiaries cannot
receive new approved transfers. You may not see optional vendor or employee records if your role does not allow them.

### 13.6 Prepare and approve a transfer

Open **Finance accounts** → **Transfers** to record money sent to a beneficiary or another company account.

![Transfer register](user-guide/img/102-transfers-list.png)

1. Click **New transfer** and choose **Source finance account**.
2. Choose **Saved beneficiary** or **Company account (same currency)** under **Transfer destination**.
3. For an external transfer, search **Beneficiary (external transfers)** by name or account number and select it.
   Check **Selected beneficiary name**, **Selected beneficiary bank**, **Selected account number** and **Selected IBAN**.
   For an internal transfer, choose **Destination company account (internal transfers)** instead.
4. Enter **Amount in source account currency**, **Fees in source account currency**, **Transfer date**,
   **Bank / payment reference**, optional **Project (optional)** and **Purpose**. Click **Save transfer draft**.
5. Add the signed transfer paper or bank advice under **Transfer evidence**. Check **Total source debit**.
6. Click **Request transfer approval**. A different authorized Finance approver reviews **Transfer approval**.
7. Approval changes the status to **Posted**. **Transfer order PDF** downloads the transfer order and its current status.

![New transfer with filled beneficiary details](user-guide/img/106-transfers-new.png)
![Editable transfer draft](user-guide/img/105-transfers-draft.png)
![Posted beneficiary transfer](user-guide/img/103-transfers-order.png)
![Posted internal transfer](user-guide/img/104-transfers-internal.png)

Good to know:

- Saving or submitting a draft does not change balances. Approval debits the source by the amount plus fees.
  An internal transfer credits the destination by the amount only. Both postings succeed together.
- Source and destination need approved opening balances. Internal transfers require different accounts with the
  same currency. The source must have enough money for the amount and fees when approval is completed.
- Pending transfers lock their terms and evidence. Rejection or withdrawal restores an editable draft.
  Posted transfers and their evidence stay locked, and reviewed records remain in history.
- If beneficiary details change before approval, posting is blocked. Withdraw the request, open **Edit transfer draft**,
  save again to refresh the bank instructions, check the paper and request approval again.
- Source and destination identities cannot change on an existing draft. Create another draft if either is wrong.
- **Import transfer drafts** creates drafts only; it does not attach evidence or post money.
- Transfers, papers and exports follow the accounts you can access. Internal transfers require access to both accounts.
- Keep bank execution evidence attached. The PDF records the system order and approval; sending money through your bank
  remains a separate step. Link a posted external transfer to a payment voucher to allocate its payment without debiting the bank again.

---

### 13.7 Record vendor bills

Open **Finance accounts** → **Vendor bills** to record supplier invoices and track unpaid amounts.

![Vendor bill list](user-guide/img/107-bills-list.png)

1. Click **New vendor bill**. Choose **Vendor** and enter **Supplier invoice number**.
2. Choose **Purchase order (optional)** if the invoice relates to an approved order. The system copies its project.
   If invoicing a particular delivery, also choose **Posted goods receipt (optional)** from that order.
3. Enter **Document date**, **Payment due date**, **Currency**, **Subtotal before VAT**, **VAT rate (%)** and **Purpose**.
   The system calculates VAT and total. The vendor and currency must match the linked order.
4. Click **Save draft**. Upload the supplier invoice under **Supporting papers**.
5. Click **Request Finance approval**. A different authorized Finance approver reviews **Document approval**.
6. After approval, use **New payment voucher** to start a payment with the bill, supplier, project and remainder filled in.
   Check the amount against any other payments awaiting approval.

![Approved bill with partial payment](user-guide/img/108-bills-detail.png)

**Good to know**

- A supplier invoice number cannot be reused for the same vendor, including archived drafts.
- Bill approval records the liability; it does not move money or charge the project budget.
- Pending and approved invoices together cannot exceed the approved order total. Receipt-linked invoices also cannot
  exceed the accepted goods value for that receipt; rejected quantities add no invoice capacity.
- A bill becomes **Partially paid** or **Paid** when linked vouchers post. An approved voucher reversal reopens the amount.
- **Vendor bill due** appears in notifications and dashboard deadlines for authorized staff. Due today or overdue is critical.
- **Document PDF**, list exports and **Import drafts** on Vendor bills are available if your role allows them. Imports create drafts
  only; upload the scan and request approval separately.

![New vendor bill form](user-guide/img/109-bills-create.png)

![Editable supplier invoice draft](user-guide/img/110-bills-draft.png)

### 13.8 Prepare and approve payment vouchers

Open **Finance accounts** → **Payment vouchers** to record cash payments or allocate an existing bank payment.

![Payment voucher list](user-guide/img/111-payments-list.png)

1. Click **New payment voucher**, or open an unpaid approved bill and click **New payment voucher**.
2. Choose **Payment source account**, enter **Payee name** exactly as recorded for the supplier or bank payment,
   then choose **Payment method**.
3. For **Cash from safe**, choose a safe and leave the transfer and cheque choices empty.
   For **Existing posted beneficiary transfer**, select its **Posted beneficiary transfer (transfer only)**.
   For **Existing cleared issued cheque**, select its **Cleared issued cheque (cheque only)**.
4. Enter **Payment amount in account currency**, **Document date** and **Purpose**. A linked transfer or cheque must match
   the whole original payment, payee and source account. Transfer fees are copied automatically.
5. If paying an invoice, choose **Approved vendor bill (optional)**. Its order and project are copied.
   Otherwise, choose **Purchase order (optional; copied from bill)** for an order advance, or a **Project (optional; copied from linked bill or order)** and
   **Budget line (project payments without an order)** for another project expense. Order payments use their original budget lines.
6. Click **Save draft**, upload the signed receipt or payment evidence under **Supporting papers**, then
   **Request Finance approval**. A different approver reviews **Document approval**. Larger payments may also need CEO approval.

![Editable payment draft](user-guide/img/113-payments-draft.png)

**Expense account and cost centre (receipt / ايصال)**

For a payment without a vendor bill or purchase order, choose the **Expense account** it should be booked to and either a **Project** or a **Department cost centre**. Optionally name the **Responsible employee** who received or handled the money. Advance expense receipts have the same **Expense account** and **Department cost centre** fields.

**What approval does**

- Cash approval debits the safe once. An approved opening balance and enough current funds are required.
- Transfer and cheque vouchers reuse the existing bank debit. They do not send money or debit the account again.
  One active voucher may use a bank payment at a time.
- Pending vouchers reserve the remaining bill and order amounts. Project vouchers also reserve budget capacity.
  Final approval repeats those checks and records actual project cost, including transfer fees.
- Order payments retain the original purchase budget commitment and quantity. Actual payment cost uses that same allocation,
  so the purchase is not counted twice. Other project payments need an approved matching budget line.
- An overrun blocks the workflow. Request an approved budget extension rather than creating another allocation.
- Pending terms and papers are locked. Rejection or withdrawal restores the draft. Source identities stay fixed;
  create another draft if the account, bill, order or payment method is wrong. Use **Reason for change** for other edits.

![Posted cash payment and budget allocation](user-guide/img/112-payments-detail.png)

**Correct an approved payment**

1. Open the posted voucher and upload fresh return or accounting correction evidence under **Supporting papers**.
2. Enter **Reason for voucher reversal**, then click **Request voucher reversal**.
3. A different authorized approver reviews the reversal. Original documents and ledger entries remain in history.

Cash reversal credits the safe and therefore requires evidence that the cash was returned. For a linked transfer or cheque,
reversal releases the invoice and project allocation only; it does not imply a bank refund. Record the real bank movement
through its own approved workflow. Reverse the voucher before approving a linked cheque bounce. Once reversed, the original
bank payment may be linked to a corrected voucher.

![Voucher linked to an existing transfer](user-guide/img/114-payments-linked-transfer.png)

**Document PDF**, Excel/CSV/PDF list exports and **Import drafts** on Payment vouchers follow your access rights. Imports never
post money. You may not see these actions if your role does not allow them.

---

### 13.9 Employee advances and settlement

Open **Finance accounts** → **Employee advances** to track cash entrusted to an employee until they provide receipts or return it.

![Employee advance list](user-guide/img/115-custody-list.png)

**Prepare and approve an advance**

1. Click **New employee advance**. Choose **Employee holding the advance** and **Cash source safe**.
2. Enter **Advance amount in safe currency**, **Advance document date**, **Settlement due date** and **Purpose of advance**.
   The due date defaults to thirty days from today; your administrator can change that default.
3. For a project advance, choose **Project (optional)** and **Budget line (required for project advances)**.
   The approved budget line reserves the whole advance. Use separate advances for different budget categories.
4. Click **Save draft**. Upload signed handover evidence under **Signed advance papers**.
5. Click **Request advance approval**. A different authorized Finance approver reviews **Advance approval**.
   The employee holding the advance cannot approve it, even if someone else prepared it.
6. Approval debits the safe once and opens the employee's outstanding balance. A pending advance has not moved money.

![New advance form](user-guide/img/117-custody-create.png)

Before submission you can open **Edit advance draft**. Changes need **Reason for change**. The employee, safe, project and
budget line stay fixed; create another draft if an identity is wrong. Pending terms and papers are locked. Rejection or
withdrawal restores the draft and releases its budget reservation. Approved advances and their original papers stay in history.

![Editable advance draft](user-guide/img/118-custody-draft.png)

**Record expense receipts or a cash return**

1. Open an **Open** or **Partially settled** advance and click **New settlement**.
2. Choose **Settlement type**: **Expense receipts** or **Cash returned to the original safe**.
3. Enter **Settlement document date**, **Settlement amount in advance currency** and **Expense or cash return details**.
   For expense receipts, choose **Expense category (expense receipts only)**. On a project advance it must match the budget line.
   For a cash return, leave the expense category empty.
4. Click **Save draft**. Upload the receipts or signed cash return evidence under **Settlement receipts and evidence**.
5. Click **Request settlement approval**. A different Finance approver checks **Settlement approval**. The holder cannot approve it.
6. Approved expenses reduce the outstanding advance without another safe debit. Approved cash returns credit the original safe.
   When approved expenses plus cash returned equal the advance, its status becomes **Settled**.

![Partial advance with receipts and cash returns](user-guide/img/116-custody-detail.png)

Pending settlements reserve the same remainder as approved settlements. If another pending document already claims it,
withdraw or reject that document before submitting a replacement. Rejection or withdrawal restores an editable draft.

![Editable settlement draft](user-guide/img/122-custody-settlement-draft.png)

**Good to know**

- Project advances reserve unused cash as well as approved expense cost. Receipts convert part of that reservation into actual
  cost; cash returns release unused capacity. The expense is not counted twice.
- A project budget overrun blocks the workflow. Request an approved budget extension. Final approval repeats the budget and
  cash checks; a failed check leaves the approval pending and posts no partial cash movement.
- Existing advances can still be settled when a project is on hold. A new advance needs an active project and employee.
- **Outstanding amount** counts only approved advances. A draft or pending advance shows zero outstanding cash.
- **Employee advance not settled** warns authorized Finance staff and the holder after the due date. It becomes critical after
  seven overdue days by default. Fully settled advances stop reminding. Outstanding advances also appear in dashboard deadlines.
  The holder receives record links only if their role allows access.
- Use **Advance PDF**, **Settlement PDF**, list exports or **Import drafts** if your role allows them. Imports create drafts only;
  they do not attach papers, move cash or approve expenses. **All advance settlements** opens the combined receipt/return list.

![Approved expense receipts](user-guide/img/120-custody-expense.png)

![Approved cash return](user-guide/img/121-custody-return.png)

**Correct an approved settlement**

1. Open the posted settlement and upload fresh correction evidence. Original receipts cannot be removed.
2. Enter **Reason for settlement reversal** and click **Request settlement reversal**.
3. A different authorized Finance approver reviews the request. Reversal reopens the employee's advance and keeps the original history.

Expense reversal removes the verified expense cost without moving cash. Cash return reversal debits the original safe again;
attach evidence that the returned cash was repaid to the employee. It must pass current safe-funds and budget checks.
To close an unused advance, record a full approved cash return.

![Fully settled employee advance](user-guide/img/123-custody-closed.png)

![All advance settlements](user-guide/img/119-custody-settlements.png)

---

### 13.10 Prepare and submit progress billings (IPCs)

An IPC records cumulative work on a signed project contract and the amount certified by the client for each period.
Open **Finance accounts** → **Progress billings**, or use **Progress billing register** on a project.

![Progress billing register](user-guide/img/124-ipc-list.png)

**Prepare an IPC**

1. Click **New draft**. Choose **Project** and enter the signed **Contract currency**.
2. Enter **Period from**, **Period to** and **Submission due date**. You can plan a future period in draft;
   wait until the period ends before requesting approval.
3. Enter **Cumulative work value before VAT**: all work through this period, including previously certified work.
   The system deducts the last certified total to calculate **This period work**.
4. Enter **Advance recovery for this period**, or zero. This is a deliberate deduction supported by your papers;
   the system limits total recovery to the signed contract's advance allowance.
5. Enter **Description** and click **Save draft**. The signed contract supplies retention and VAT rates.
   Review **Retention held this period**, **VAT this period** and **Period net amount**.
6. Upload the progress statement under **Supporting papers**, then click **Request internal approval**.
   Another authorized reviewer approves it in **Approvals**. Approval changes it to **Ready to submit**.

![New IPC with labelled fields](user-guide/img/125-ipc-create.png)

**Submit to the client and record their decision**

1. Send the approved IPC through your normal client process. Upload new evidence that it was submitted.
2. Click **Record client submission**. The system records the actual current time; it does not send email.
3. When the client responds, upload new certification or rejection evidence.
4. Choose **Client decision**, enter **Client decision date** and **Client decision details**, then click
   **Record client decision**. Choose **Certified in full** only when the client accepted the recorded amounts.
   If the client changed the amount, record **Rejected** and prepare a new draft with the corrected work.

![Submitted IPC and client decision form](user-guide/img/127-ipc-client-decision.png)

**Good to know**

- Only one IPC per project can await internal approval, submission or client certification at a time.
  Complete or reject that IPC before submitting the next one.
- Certified periods cannot overlap. Rejected work does not add to the previously certified total.
- Cumulative work plus VAT must fit the effective signed contract value. An approved contract value extension
  adds capacity. Approved terms and certified papers stay in history.
- **Project budget comparison** shows authorized cost budget information separately. Billing does not spend the budget.
- Submission reminders appear before the due date and become critical when due or overdue. Actual submission
  stops that reminder. The dashboard also lists approaching and overdue submission dates.
- Use **Document PDF**, or the register's **Export** menu. **Import drafts** creates drafts only.
- Retention and recovery are deductions from this period's payable amount. Automatic retention release and
  client advance accounting are not available yet.

![Certified IPC and cost budget comparison](user-guide/img/126-ipc-certified.png)

![Editable next-period IPC](user-guide/img/128-ipc-draft.png)

### 13.11 Prepare client invoices

Open **Finance accounts** → **Client invoices** to record what the client owes, then track its collections.

![Client invoice register](user-guide/img/129-client-invoice-list.png)

1. On an unbilled certified IPC, click **New client invoice**. Its project, currency, period subtotal and VAT
   are filled in. Its retention and advance recovery are copied automatically when saved.
   An already invoiced IPC links its existing invoice instead.
2. Enter **Invoice date**, **Collection due date** and **Description**, then click **Save draft**.
3. Upload the invoice scan under **Supporting papers** and click **Request internal approval**.
4. Another Finance approver reviews it in **Approvals**. Approval records the amount due without moving money.
5. Open the invoice to see **Collected amount**, **Outstanding amount** and **Collections for this invoice**.
   Click **New collection** when payment arrives.

For a project billed without IPCs, click **New draft** in **Client invoices**, choose **Project**, leave
**Certified IPC (optional)** empty, and enter **Currency**, **Subtotal before VAT (copied for an IPC)** and
**VAT rate (%) (copied for an IPC)**. Then follow the scan and approval steps above.

![Client invoice draft form](user-guide/img/131-client-invoice-create.png)

**Good to know**

- Keep each project on one invoice basis: certified IPCs or standalone invoices. Mixing them is blocked.
- Each certified IPC has one live invoice. Pending and approved invoices together must fit the effective
  signed contract value, before retention and recovery deductions.
- Invoice currency must match the contract. Changing the company's default currency does not change existing contracts.
- Pending terms and approved papers are locked. Withdraw a pending approval to correct its draft.
  Reviewed records remain in history; only never-reviewed drafts can be deleted.
- Due reminders continue while an approved invoice has an unpaid amount. Full collection clears the reminder.
  Use **Document PDF**, **Export** or **Import drafts** as needed.

![Invoice with a partial collection](user-guide/img/130-client-invoice.png)

### 13.12 Record and reverse client collections

Open an approved unpaid invoice and click **New collection**, or open **Finance accounts** → **Collections**.

![Collection register](user-guide/img/132-collection-list.png)

1. Choose **Client invoice** and **Receiving account**. Their currencies must match.
2. Choose **Collection method**: **Cash to safe**, **Bank receipt** or **Cleared received cheque**.
   Cash uses a safe; bank receipts and cheques use a bank account.
3. For cheque payments, choose **Cleared received cheque (cheque method only)**. It must be the whole cleared
   received cheque for this client and project, in the same account and currency. Other methods leave it empty.
4. Enter **Receipt date**, a unique **Receipt / bank reference**, **Collected amount** and **Description**.
5. Click **Save draft**, upload signed receipt or bank evidence under **Supporting papers**, then click
   **Request internal approval**. Another Finance approver approves it in **Approvals**.

![Collection form prefilled from an invoice](user-guide/img/134-collection-create.png)

**What approval does**

- A cash or bank receipt credits its receiving account once and increases the invoice's collected amount.
- A cleared cheque reuses the bank credit already posted by cheque clearance; linking it adds no second credit.
- Pending collections reserve the invoice remainder. Another collection cannot claim the same unpaid amount.
- Full collection changes the invoice to **Collected**. Original papers and cash movements stay in history.

![Posted partial cash collection](user-guide/img/133-collection.png)

**Reverse a posted collection**

1. Upload new refund or correction evidence on the collection. Original papers cannot be removed.
2. Enter **Reason for collection reversal** and click **Request collection reversal**.
3. Another Finance approver reviews the reversal. Cash and bank receipt reversals debit an actual refund from
   the original account, which needs enough money. The invoice's outstanding amount increases again.
4. For a cheque-linked collection, reversal releases invoice accounting only. If the cheque bounced, reverse
   its collection first, then complete the cheque bounce workflow to reverse the bank credit.

**Good to know**

- Receipt references stay unique per account, including archived records. One cleared cheque can have one live collection.
- Pending collection terms and evidence are locked. Reviewed drafts remain in history after withdrawal or rejection.
- **Import drafts** does not move money or approve receipts. Use **Document PDF** or the register's **Export** menu.
- In the fictional example, the invoice is 9,900 EGP, with 3,000 collected and 6,900 outstanding.

![Editable collection draft](user-guide/img/135-collection-draft.png)

---

### 13.13 Finance reports and reconciliation

Open **Finance accounts** → **Finance reports** to review posted cash, unpaid bills and invoices, and outstanding employee advances.

![Finance reports](user-guide/img/136-finance-reports.png)

**How to review and export a report**

1. Choose **Cash movements**, **Vendor balances and aging**, **Client balances and aging**, or **Outstanding employee advances**.
2. Open **Filters** to choose a currency, age, account or document date where available. Click **Apply**.
3. Click a bill, invoice or advance row to investigate its supporting papers. Cash movements remain in posting order; earlier document dates do not reorder the running balance.
4. Use **Columns** to show the individual aging buckets. Use **Export** for Excel, CSV or PDF with the same filters.

![Posted cash movements](user-guide/img/138-finance-cash-movements.png)

![Unpaid vendor bills by age](user-guide/img/139-finance-payables-aging.png)

![Unpaid client invoices by age](user-guide/img/140-finance-receivables-aging.png)

![Outstanding employee advances](user-guide/img/141-finance-advances-aging.png)

**Good to know**

- Keep currencies separate when totaling amounts. The reports do not convert currencies.
- Aging uses today's date and current approved balances. An amount due today is **Not overdue**. Older balances fall into **1–30 days**, **31–60 days**, **61–90 days**, or **Over 90 days**.
- Drafts and pending approvals do not reduce balances. Pending payments and collections remain visible in their own registers.
- Cash movements include openings, adjustments, fees, reversals and both legs of internal transfers. They do not show operating profit or operating cash flow. A linked cheque or transfer appears through its original cash posting.
- Your role must allow the underlying records and their values. Export access is checked separately. Commercial invoice access does not grant bank balances.

**How to investigate an account difference**

1. Open **Finance reports** → **Account reconciliation**.
2. Check **Account balance**, **Ledger balance**, **Difference** (account minus ledger) and **Reconciliation**.
3. **Balanced** means the account balance matches every running ledger balance. **Opening not approved** means no approved opening exists. **Cache mismatch** means the displayed account balance differs from its intact ledger. **Ledger error** requires investigation of the posting history.
4. Open the account row and compare the ledger with the supporting papers, bank statement or physical cash count.
5. If only the stored account balance is wrong and your role allows repair, enter a detailed reason under **Restore balance from ledger**, then click **Check and restore balance cache**. The system checks the current locked ledger again and records the change in history.
6. For a real cash difference, record a balance adjustment with evidence and obtain independent approval.

![Account reconciliation](user-guide/img/137-finance-reconciliation.png)

Cache repair never changes ledger entries or posts money. It is blocked for damaged running balances or missing opening history. **Balanced** does not confirm an external bank statement or cash count; automatic bank-statement matching is not available.

### 13.14 Accounting: journal entries and financial statements

Open **Accounting** in the Finance menu to keep the company's books: the chart of accounts, journal entries, the trial balance, profit and loss and the balance sheet. It replaces the accounting part of Odoo.

Most entries are made for you. When a bill, payment voucher, client invoice, collection, employee advance, cash movement or valued stock movement is approved, the system writes a matching journal entry within a few minutes. You only type entries for things no other screen records: opening balances, depreciation, accruals, salaries paid outside the system and corrections.

![Fictional analytic accounts](user-guide/img/233-finance-analytics.png)

**Set up finance classifications**

Open **Analytic accounts**, **Finance parties** or **Journals** from Accounting and click **New record**.
Analytic accounts identify projects, cost centres or income allocations and group operating or management costs.
Finance parties may link to a customer, supplier or employee without creating a login. Used identity links lock.
In the chart of accounts, set the Arabic name if needed, report group and whether partner/cost allocation is optional,
required or forbidden. Memo accounts stay in separate balanced entries and do not affect financial statements.

![Classified profit and loss using fictional training entries](user-guide/img/239-finance-profit-loss.png)

The profit and loss separates material, manufacturing overhead, administration, depreciation, finance expenses/credit interest and tax.
Check account report groups before relying on EBITDA, EBIT or EBT. The balance sheet includes working capital and
invested funds. Analytic statements use credits minus debits; account and partner statements use debits minus credits.

**How to record a manual journal entry**

1. Open **Accounting** and click **New journal entry**.
2. Choose the **Journal** (an active journal that allows manual entries), the **Accounting date** and a **Description**.
3. Fill one row per line: **Account**, and if useful the **Partner** (vendor, client, employee or finance party), **Analytic account**, **Project**, **Department** and a **Line description**. Enter the amount under **Debit** or **Credit**, never both.
4. Click **Save draft**. Total debits must equal total credits. Need more rows? Save, click **Edit draft**, and four new empty rows appear.
5. Attach supporting papers if you have them, then click **Request approval**. A different Finance user approves it; only then does it count in the reports.

**How to correct a posted entry**

Posted entries are never edited. Open the entry, enter the **Reversal date** and **Reason for the reversal**, then click **Draft a reversal**. The draft has the same lines with debit and credit swapped. Request approval for it, then record the correct entry. Automatic entries are corrected by fixing or reversing the source document (for example, reversing a payment voucher).

**How to read the financial statements**

1. Open **Accounting** → **Financial statements**.
2. Choose **Trial balance**, **Profit and loss**, **Balance sheet** or **Partner ledger**.
3. Set the dates. The balance sheet uses only the **As of date**. Choose a **Project**, **Department**, **Analytic account** or **Cost group** to focus the figures.
4. For a detailed **Analytic statement** or **Partner statement**, choose the identity first. **Journal summary** separates draft, pending and posted turnover. Click **Show report**. Click an account code to open its **Account statement** with a running balance.
5. Use **Export Excel**, **Export CSV** or **Export PDF**. The export shows the same figures as the screen.

**Good to know**

- Only posted entries count. Drafts and entries waiting for approval do not appear in the statements.
- **Outstanding payments** and **Outstanding receipts** link bank or cash movements to the documents they pay. A balance left there means money moved without a matching voucher or collection, or the other way round.
- **Posting exceptions** lists approved documents the system could not journal, for example stock received without a known cost. Fix the cause and click **Post approved documents now**, or record the amount with a manual entry. Do not do both.
- The **Lock date** (set by an administrator under Settings → Accounting) stops anyone from dating manual entries in a closed period.
- The posting accounts used for automatic entries are set under Settings → Accounting.
- Moving from Odoo: Finance imports the Odoo chart (**Import chart of accounts**) and the closing trial balance into an **Opening balances** draft (**Import journal lines**). Safe, bank and stock balances are left out of that import because their approved openings and the physical stock count already post them.
- You may not see Accounting if your role does not allow it. These screens show company-wide figures, so they are for Finance only.

### 13.15 Letters of guarantee

Open **Finance accounts** → **Letters of guarantee** to record guarantees requested from a bank, for example before asking a client for an advance payment or as a performance guarantee.

**How to record a new guarantee**

1. Click **New letter of guarantee**.
2. Choose the **Guarantee type**, the **Issuing bank** and the **Bank account charged for margin and commission**.
3. Enter the **Beneficiary**, and if known the **Client**, **Project** and **Contract**.
4. Enter the **Guarantee amount**, the **Bank cash margin (%)**, any **Bank commission and fees**, the **Request date** and the **Expiry date**. Click **Save draft**.
5. Attach the bank letter or your request under **Bank letters and amendments**, then click **Request approval**.
6. When a different Finance user approves, the margin and commission leave the bank account and the guarantee becomes **Active**.

**How to amend, extend or release a guarantee**

1. Open the active guarantee and attach the bank's amendment or release letter.
2. Under **Amend, extend or release**, choose the **Change type**. For an amendment, fill only what changes: **New guarantee amount**, **New expiry date** or **New bank margin %**. Add any commission and the **Reason for the change**.
3. Click **Request change approval**. After approval, a higher margin is taken from the bank account; a lower margin or a release returns the difference.

**Good to know**

- Every change keeps a line in **Change history** with who asked, why and its approval.
- You receive reminders before the expiry date (by default 30, 14, 7 and 1 days before, and on the day), and again if it expires without being released.
- The guarantee amount itself is not money paid. Only the margin and commission change the bank balance.

---

### 13.16 Priced contract work and milestone billing

Prepare priced work before signing the contract. Each item earns its value through supply and installation milestones.

![Fictional priced contract and deductions](user-guide/img/234-finance-priced-contract.png)

**How to prepare priced terms**

1. Open a draft contract. Under **Priced BOQ and billing deductions**, click **Add BOQ item**.
2. Enter the item code, description, unit, **Contract quantity** and **Unit rate before VAT**. Link a project output if you want site progress proposals.
3. Set the four milestone weights. They must total 100%. The starting weights are 45% aluminium supplied, 25% glass supplied, 20% aluminium installed and 10% glass installed.
4. Click **Add deduction rule** for contract-specific charges. Choose group A or B, calculation basis, percentage or fixed amount, whether it applies once, and its posting account. An optional analytic allocation sends that deduction to its own cost allocation.
5. Check the quantities, prices and rules before recording signing. Signing locks them.

![Fictional priced IPC with current work and deductions](user-guide/img/235-finance-priced-ipc.png)

**How to prepare a priced IPC**

1. Open **Progress billings** and start a new draft. Choose **Load project billing lines**, then **Load project**.
2. Choose **Priced BOQ milestones** as the billing basis. Enter cumulative completion percentages for each milestone.
3. If available, click **Suggest from accepted site units**. Review every percentage. Aluminium and glass proposals use the same physical piece counts; they do not measure separate material deliveries.
4. Save the draft. Check previous certified work, current work, retention, advance recovery, grouped deductions, VAT and net due.
5. Follow the usual internal approval and consultant certification steps. Create the invoice from the certified IPC. The project money summary compares work before VAT and shows certified supply/installation value within each priced BOQ share.

**Good to know**

- Work cannot fall below an earlier certified milestone. The system deducts earlier certified amounts automatically.
- Once-only deductions stop after their first certified use. A release increases net due and uses its configured account; it does not check a separate retained-balance register.
- Priced BOQ terms lock at signing. Later header value/time/scope extensions do not add or change BOQ items.
- A project cannot switch between aggregate and priced billing after certification. Detailed invoice advance recovery requires actual approved customer advance funds.

### 13.17 Receive and use customer advances

Use **Customer advances** for money received before an invoice exists.

![Fictional customer advance draft](user-guide/img/236-finance-customer-advance.png)

**How to receive and apply an advance**

1. Open **Customer advances** → **New customer advance**. Choose the project, receiving account, receipt method, date, reference and amount.
2. Save, attach the receipt or bank evidence, and click **Request receipt approval**. A different Finance user approves it.
3. When the invoice is approved, open the posted advance and use **Apply to an invoice**. Enter the invoice, **Amount to apply** and **Application details**.
4. Click **Request application approval**. Approval settles that amount without receiving cash a second time.

**Good to know**

- Cash receipts use a safe; bank receipts and cleared received cheques use a bank account. A linked cheque reuses its existing bank movement.
- Pending applications reserve both the advance and invoice remainder. They cannot spend funds twice.
- An approved application can be reversed with a reason and independent approval. The invoice remainder and available advance are restored.
- Refunds return an entire unused advance. Attach fresh evidence and use **Request refund approval**. Partial refunds and transfers to another project are not available.
- Advance recovery on a priced invoice uses the oldest available project advances. It is separate from an application that pays the invoice's net amount.

### 13.18 Settle custody between people and accounts

An advance can be held by an employee login or a **Finance party holder (no login required)**.

![Fictional advance held by a representative without a login](user-guide/img/237-finance-party-custody.png)

**How to use the additional settlement options**

1. Prepare an employee advance. Choose exactly one holder and the source safe or bank. A cleared issued cheque can fund the whole advance using its existing bank debit.
2. After approval, click **New settlement** and choose the settlement type. The relevant fields appear for that type.
3. A holder transfer names the receiving person. A loan conversion names an asset account. A salary deduction names an accrued-salary liability account. A vendor payment names the approved unpaid bill.
4. Attach the supporting papers and request approval. Noncash settlements move the holder's balance without drawing cash again.
5. For more funds, click **Replenish with a new advance**. This creates a separate funding approval and preserves earlier settlements.

**Good to know**

- Vendor settlement clears an existing bill without repeating its expense. Only bills without a purchase order are supported here.
- A transfer creates a receiving advance. It can be reversed only while that advance has no pending or posted settlement.
- Cancel unused cheque funding through its settlement option before correcting or bouncing the cheque.
- **Income proceeds held by employee** is only for cash sales that have not already been invoiced. It records income and included VAT without drawing money from the safe. Use collections for existing invoices.
- Loan and salary settlements record accounting allocations. They do not calculate payroll or loan instalments.

### 13.19 Reconcile bank statements and cash counts

Use **Bank statements and cash counts** to compare signed evidence with the account ledger and close an agreed period.

![Fictional matched cash-count draft awaiting independent review](user-guide/img/238-finance-statement.png)

**How to reconcile a period**

1. Create a new statement or cash count. Choose the account and dates, then enter the statement opening balance and ending balance or counted cash.
2. For a bank statement, enter each movement and choose its **Matching recorded movement**. For a cash count, **Fill cash movements from ledger** can prepare the breakdown.
3. Check every match and the differences. Each statement line matches one ledger movement of the same amount and direction. Record missing transactions through their normal workflow first.
4. Attach the bank statement or signed count. Click **Request reconciliation approval**. Every movement and both balances must agree before another Finance user can close it.
5. If a closed period needs correction, enter **Reason for reopening** and click **Request reopening**. Wait for independent approval before making corrections.

**Good to know**

- Reconciliation never creates a payment or receipt. Closed periods block new cash postings dated within them.
- Overlapping pending or closed statements are blocked. A movement cannot be matched twice.
- Use **Edit draft** to correct declared balances or the reference. Remove its movement lines before changing the account or period.
- Matching is one-to-one. Split or combined bank transactions require Finance to prepare suitable source entries; there is no automatic bank feed.


---

## 14. Importing data from Excel

Use import to load many records at once, for example the company's existing vendors, clients, materials or
projects. Look for the **Import** button on the list page.

![Import page](user-guide/img/31-import-start.png)

1. Click **Download template**. The Excel template has the right column headings, an example row and an
   **Instructions** sheet explaining each column.
2. Fill in your data. Delete the grey example row. Columns can be in any order.
3. Choose your file and click **Check file**. Nothing is saved yet.
4. The preview shows every row. Rows with problems are marked, with the reason next to the cell:

![Import preview with errors](user-guide/img/32-import-preview.png)

5. Fix the problems in Excel, click **Upload another file** and check it again.
6. When every row is correct, click **Import file**. **All rows are saved together, or none are.**

**Recommended order:** lookups → users → vendors → contacts → clients → materials → products and BOM → assets →
projects. Importing users also gives you a one-time file with each person's temporary password. Download it
straight away, because it can't be downloaded again.

---

## 15. Administration

This section is for the system administrator and management.

### 15.1 Users

![Users](user-guide/img/25-users-list.png)

- **New user:** name, username, email, role, department and manager. If you leave the password empty, the system
  creates a temporary one and shows it once. The user must change it at first sign-in.
- On a user's page, the **More** menu has **Reset password**, **End all sessions** (signs the person out on every
  device) and **Delete user**. To stop someone signing in but keep them, **Edit** and untick **Active (can sign in)**.
- **Individual permissions:** on a user's page you can **Grant** or **Deny** a single permission for that person
  only, with a scope, an expiry date and a reason. For example, let one engineer approve purchases while a colleague
  is on leave. These exceptions sit on top of the person's role.

![User detail](user-guide/img/26-user-detail.png)

### 15.2 Roles and permissions

A role is a job (Sales, Estimation, Project Manager, Finance Manager, Storekeeper…). Each role has a list of
permissions. Many permissions also have a **scope**:

| Scope | Meaning |
|-------|---------|
| Own | Only records this person created (or owns) |
| Assigned | Only projects this person manages or is on the team of |
| Department | Records of this person's department |
| All | Everything |

![Role permissions](user-guide/img/27-role-matrix.png)

Sensitive permissions (approving, deleting, seeing prices…) are marked. Use **Duplicate** to start a new role from
an existing one.

### 15.3 Settings

**Settings** holds everything the company may want to change without a programmer: company details, VAT,
password rules, idle time, email, alarm reminder days, approval amounts, upload limits and more.

![Settings](user-guide/img/28-settings.png)

- Each change asks for an optional reason, and old values are kept in the history.
- **Document numbering** sets the format of each number, for example MTO `46/26/7`, work orders
  `CL10-B02-AL-01`, quotations `Q-2026-0001`, contracts `CON-2026-0001`.
- **IP whitelist:** lists the office and factory internet addresses. When it is switched on, people can sign in only
  from those places, except for users marked as exempt (for example the CEO).

### 15.4 Audit log

Every change, export, sign-in, approval and deletion is recorded: who, when, what changed (old → new) and the
reason. Filter by user, action, record type or date, and export it.

![Audit log](user-guide/img/30-audit-log.png)

### 15.5 Scheduled jobs

Alarms, reminders, emails, quotation expiry and the nightly clean-up run automatically every few minutes. The
administrator can see the last run of each job from **Alarms → Scheduled jobs** and click **Run now** if needed.

---

## 16. Demo data and training accounts

The local training copy can be filled with **fictional** demo data: 5 vendors, 6 clients, 10 materials, 4
products, 4 assets, 3 projects, 6 leads, quotations, contracts, budgets, outputs, site measurements, technical
submittals, approved MTOs, opening stock, a warehouse reservation, approved and editable purchase requests,
and pending approvals. All screenshots in
this guide use that data.

| Username | Name | Role |
|----------|------|------|
| `s.nabil` | Sara Nabil | Commercial Director (approves quotations) |
| `k.fawzy` | Karim Fawzy | Sales |
| `o.hassan` | Omar Hassan | Estimation |
| `y.mostafa` | Yasmin Mostafa | Project Manager |
| `m.adel` | Mina Adel | Operation Manager |
| `r.samir` | Rania Samir | Finance Manager (approves budgets) |
| `h.ibrahim` | Hesham Ibrahim | Supply Chain Manager |
| `n.kamal` | Nour Kamal | Storekeeper |

All demo accounts use the password `Demo#2026pass`. **They exist only on the training copy, never on the live
system.** Sign in as different people to see how menus and permissions change. For example, the storekeeper
sees far less than the administrator:

![Limited user](user-guide/img/34-limited-user-dashboard.png)

---

## 17. Questions and problems

| Problem | What to do |
|---------|-----------|
| I can't find a page or button | Your role doesn't include it. Ask the administrator. |
| "Your account is locked" | Wait a few minutes, or ask the administrator to unlock it. |
| "Not allowed from this network" | You are outside the office/factory network. |
| I was signed out suddenly | You were idle too long, or your password or sessions were reset. Sign in again. |
| I can't edit a quotation, contract or budget | It is waiting for approval, approved or signed, so it is locked. Withdraw it, or create a revision or extension. |
| I can't approve a request | You made the request yourself, or it isn't your step. |
| I can't delete a record | Other records use it (for example a client with projects). The message tells you what. |
| Import says "nothing was saved" | At least one row has a problem. Fix every marked row and check the file again. |
| I don't get emails | Check **Notification preferences** and your email address on your account. Otherwise contact the administrator. |
| My export doesn't include everything | Exports include only rows matching your filters and records you're allowed to see. |

---

## 18. Employees and employment contracts

Open **HR → Employees** to manage employment records and their contracts. A staff member can have an employee
record without a login account. **Users** continues to manage people who sign in.

![Employee register and employment contract list](user-guide/img/212-employee-register.png)

**Create an employee**

1. Click **New employee**. Enter **Employee code**, **Employee name** and **Hire date**.
2. Add **Department**, **Position**, **Phone** and **Reporting manager** where known.
3. If the person already signs in, choose their **Linked login account**. Leave it blank for staff without logins.
4. Enter **National ID / passport** if your role allows private HR information. Keep private identity and salary
   information in protected fields and papers, rather than general employment notes.
5. Give a **Reason for change**, then click **Save employee**.

![Employee fields and optional login link](user-guide/img/213-employee-create.png)

A login can link to only one live employee. Once populated, that link cannot be cleared or reassigned. Creating
or editing an employee never changes login access, roles or passwords. Employee codes stay reserved after
deletion. Once contract history exists, the code and hire date remain fixed. Keep the employee for the later
clearance process instead of deleting their history.

![Employee details and contracts](user-guide/img/214-employee-detail.png)

**Prepare and record an employment contract**

1. Open the employee and click **New employment contract**.
2. Select **Contract type**. **Fixed term** needs an **End date**; **Indefinite** leaves it blank.
3. Enter **Start date**, optional **Monthly salary**, **Salary currency**, notes and a reason. Click **Save draft**.
   Start cannot precede hire date. Salary accepts up to two decimal places.
4. Under **Private signed employment papers**, upload the actual signed contract using **Scanned paper** in
   **File category**. Each contract needs its own signed paper.
5. Enter **Signed paper date**, give a **Reason for recording signature**, then click **Record signed contract**.
   The paper date cannot be in the future. The system separately records when the signature was entered and by whom.

![Employment dates and salary fields](user-guide/img/215-employment-create.png)

![Draft awaiting its own signed paper](user-guide/img/216-employment-draft.png)

Signed terms and files are locked. Prepare renewal as a separate contract starting after the previous end date;
signed periods cannot overlap, including their boundary dates. An indefinite signed period cannot be replaced
through contract signing. Resignation clearance is described below; it preserves the original signed terms.

![Signed employment record with protected source paper](user-guide/img/217-employment-signed.png)

**Good to know**

- You may not see national identity, private files, salary, contract notes or contract actions if your role does
  not allow them. Metadata lists and exports omit salary and identity numbers.
- **Contract record PDF** summarizes the recorded terms. The uploaded signed paper is the source document.
  Draft summaries show **NOT SIGNED**. PDF downloads require access to contract values as well as export.
- The dashboard shows signed fixed-term contracts ending in the next 14 days. Expiry alerts use the configured
  reminder window, normally 30 days. Drafts, indefinite periods and expired contracts are excluded.
- **Import employees** creates employee records using existing login usernames and department names. Preview the
  file before confirming; a failed row prevents the whole batch. Imports do not create logins or contracts.
- Employee and contract lists support CSV, Excel and PDF exports when your role allows them.
- Contract signing records employment information. It posts no payroll or attendance. Resignation clearance can disable a linked login after the separate Finance and HR checks below.

![Employee import template and required fields](user-guide/img/218-employee-import.png)

### 18.1 Resignation and clearance

Open **Resignations and clearance** inside **Employees**. If you can review clearance but cannot access the
employee register, it appears as your HR entry instead. The sidebar keeps a single entry for each accessible path.

![Resignation register](user-guide/img/219-clearance-register.png)

**Prepare a resignation**

1. Open the employee, then click **New resignation**.
2. Enter **Resignation submitted date**, **Last working day**, **Resignation reason** and **Reason for change**.
   The submitted date cannot precede hire or be in the future. Last working day cannot precede submission.
3. Click **Save draft**. Employment edits and new contract terms now freeze until an unused draft is deleted.
4. Upload the signed resignation under **Signed resignation paper**, choosing **Scanned paper**.

![Resignation dates and reason](user-guide/img/220-clearance-create.png)

**Confirm Finance clearance**

1. A Finance reviewer other than the creator and the departing employee opens the draft.
2. Review **Live clearance checks**. Settle or remove unused advance drafts, finish pending settlements or
   reversals, return or reassign every asset, and complete or remove unposted linked transfers in their original pages.
   Retired and lost assets still count while assigned.
3. Review cheques manually, including papers entered under a typed name. Confirm the final settlement on signed
   paper. For employees without a linked login, review all obligations manually; zero counts do not prove clearance.
4. Upload the separate signed paper under **Signed Finance clearance and settlement paper**, using **Scanned paper**.
5. Confirm all five checklist items, enter **Finance clearance note** and a reason, then click **Confirm Finance clearance**.
   The system records the reviewer and time. Signed evidence freezes after this confirmation.

![Signed papers and Finance checklist](user-guide/img/221-clearance-draft.png)

**Request and approve final clearance**

1. A person other than the Finance confirmer and departing employee enters a reason and clicks **Request final HR clearance**.
2. A separate HR reviewer opens **View clearance approval** and approves on or after the last working day.
   The requester, Finance confirmer and departing employee cannot provide this final approval.
3. Final approval repeats the live checks. If any obligation is open, approval stays pending and the login remains unchanged.
4. On success, the employee becomes **Resigned**, the resignation becomes **Cleared**, and the linked login is disabled.
   Existing sessions end. Employees without logins still require the signed manual Finance review.

![Clearance awaiting final HR approval](user-guide/img/222-clearance-pending.png)

![Completed clearance and disabled login](user-guide/img/223-clearance-complete.png)

**Good to know**

- Pending or completed clearance blocks new linked advances, asset assignments, transfers and custody reversal liabilities.
  Finish clearance work in the existing Finance and Assets pages before requesting final HR approval.
- A requester can **Withdraw clearance request** with a reason. Rejection or withdrawal returns the draft for fresh Finance
  confirmation. Reviewed records stay in history. Only an unused, unconfirmed draft can be deleted.
- Clearance cannot disable a full-access account. An administrator must first remove that role in **Users**, subject to
  the existing last-account protection. A cleared login cannot simply be reactivated; rehiring needs a new employment identity.
- Private reasons, settlement notes and signed papers require separate document access. You may not see them if your role
  does not allow it. CSV, Excel and PDF register exports contain metadata only.
- **Clearance PDF** summarizes the signed records and shows **NOT CLEARED** until completion. It requires document access.
- Incomplete clearance within seven days of the last working day creates a reminder; overdue records remain visible.
  The dashboard shows incomplete clearance due within 14 days. Cleared records leave both lists.
- This workflow records Finance's signed settlement confirmation. It does not calculate payroll, create expenses or move money.

### 18.2 People activity

Open **Dashboard → People activity**, or use **People activity** inside **Employees**, to trace recorded
system actions. You may not see this page if your role does not allow it.

![People activity filtered to a fictional Finance reviewer](user-guide/img/224-people-activity.png)

1. Click **Filters**. Choose **Person**, **Action**, **Record type** or **Activity date** to narrow the timeline.
2. Review **When**, **Person**, **Action**, **Record type** and **Record ID**. A system action can appear without
   a named person. Older actions remain available when employment ends.
3. Use the normal list search, sorting, columns and saved views to review the timeline.
4. Use **Export** if your role allows it. CSV, Excel and PDF contain the same metadata; export rights may narrow
   which people's actions are included. For a large PDF, narrow the filters or choose Excel.

This timeline shows who acted and where. It omits document contents, changed values, reasons, IP addresses,
identity numbers and salary. Open source records through their normal pages when your role permits it. Activity
access does not grant editing, approval or access to other protected records. An action count does not establish
attendance, hours worked or productivity.

---

## 19. What's coming next

These parts are planned and will be added to this guide when they are ready:

- **Supply chain**: stock transfers
- **Finance**: automated statement feeds/imports and split matching, historical aging snapshots, approved changes to signed priced BOQ terms, and a separate subcontractor certification workflow after its business rules are agreed
- Later: Amazon S3 file storage, email archive

---

## Guide changes

| Date | Change |
|------|--------|
| 2026-12-22 | Section 10.2: quotation items have a pricing basis (m², linear metre by length or perimeter, piece, manual), pieces, minimum area and an adjusted quantity with a reason. Screenshot 18 follows after verification. |
| 2026-12-22 | Sections 9.7 and 9.9: unknown opening-stock cost blocks project issues; storekeepers work in warehouses they manage; the Supply Chain Manager selects the supplier. |
| 2026-11-09 | Sections 13.14 and 13.16–13.19: analytic/party setup, priced IPCs, customer advances, custody operations and statement matching/closure; project priced progress. Seven fictional screenshots (233–239). |
| 2026-11-02 | Section 9: project **Money and progress** tab. |
| 2026-11-02 | Section 8: warehouses can have a store category and can be project stores. |
| 2026-11-02 | Section 13.15: letters of guarantee. Section 13.8: payment vouchers can name an expense account, a department cost centre and a responsible employee. Screenshots follow after verification. |
| 2026-11-02 | Section 13.14: Accounting (chart of accounts, manual journal entries with approval and reversal, automatic entries, financial statements, posting exceptions, Odoo opening balances). Screenshots follow after verification. |
| 2026-10-10 | Standardized page headers with descriptions directly below titles and a consistent row of actions; removed repeated titles and separate introduction panels. |
| 2026-10-10 | Sections 3 and 9.5: expandable department lists with direct register access and page icons, including Site visits and Submittals; removed the Technical office landing page and kept old bookmarks working. Remembered desktop collapse and phone menu controls; refreshed navigation screenshots. |
| 2026-10-10 | Added signed-contract release controls, explicit approved drawing/submittal links on MTOs, posted factory handover before cutting, and representative pickup evidence on purchase orders. |
| 2026-10-07 | First version: foundation, master data, projects, leads/quotations, contracts and budgets (Phases 0 – 2.4). |
| 2026-10-07 | Added stage plans, late completion, dashboard deadlines, output items, dimension-based BOM estimates and permanent physical units (Phases 2.5–2.6), with fictional examples and screenshots. |
| 2026-10-07 | Added site visits, measured openings, internal submittal review, consultant responses, late approval and revisions (Phase 3.1), with fictional examples and five screenshots. |
| 2026-10-07 | Added MTO headers/lines, output BOM snapshots, pricing, internal approval, revisions, line imports and sectioned PDF (Phase 3.2), with fictional examples and screenshots. |
| 2026-10-08 | Added opening count approval, immutable stock movements, warehouse balances, MTO reservations and releases (Phase 3.3), with fictional examples and five screenshots. |
| 2026-10-08 | Added purchase requests, quantity/cost estimates, warehouse checks, protected MTO allocations and budget commitments with approval (Phase 3.4), with fictional examples and six screenshots. |
| 2026-10-08 | Added RFQs, approved supplier invitations, protected offers/revisions, quantity-aware comparison, late-response approval, selection and overdue reminders (Phase 3.5), with fictional examples and seven screenshots. |
| 2026-10-08 | Added purchase orders from selected offers, delivery drafts, amount-tier approval, retained budget commitments, protected PDFs, warehouse copies and reminders (Phase 3.6), with fictional examples and six screenshots. |
| 2026-10-08 | Added partial goods receipts, accepted/rejected material, protected delivery evidence, approved stock count corrections, scoped reconciliation and minimum-stock reminders (Phase 3.7), with fictional examples and eight screenshots. |
| 2026-10-08 | Added safes, banks, account identities, approved openings and adjustments, immutable ledgers, scoped balances and critical minimum-balance reminders (Phase 4.1), with fictional examples and eight screenshots. |
| 2026-10-08 | Added cheque books, protected leaf serials, issued/received drafts, second-person lifecycle approvals, bank clearance and bounce reversals, due/low-leaf reminders and received-draft imports (Phase 4.2), with fictional examples and nine screenshots. |

| 2026-10-08 | Added saved beneficiaries, bank auto-fill, protected transfer drafts, second-person approval, exact fees, atomic internal transfers and transfer-order PDFs (Phase 4.3), with fictional examples and eight screenshots. |

| 2026-10-08 | Added vendor bills, partial payment tracking, cash and linked bank payment vouchers, budget allocation, approved reversal and bill due reminders (Phase 4.4), with fictional examples and eight screenshots. |

| 2026-10-08 | Added employee cash advances, approved expense receipts and cash returns, budget reservations/actuals, settlement reversals and overdue reminders (Phase 4.5), with fictional examples and nine screenshots. |

| 2026-10-08 | Added progress billing schedules, cumulative work and deductions, client certification, client invoices, partial cash/bank/cheque collections, approved refunds and due reminders (Phase 4.6), with fictional examples and twelve screenshots. |
| 2026-10-08 | Aligned with the company's paper forms: optional vendor registration until approval, material brand, new units and categories, lookup imports by code or name, MTO allocation fields, gasket/fastener sections and the "Material Allocation" PDF. |

| 2026-10-08 | Added current finance balances and aging, posted cash movements, exact exports, ledger reconciliation and scoped balance-cache restoration (Phase 4.7), with six report screenshots. |

| 2026-10-08 | Section 9.12: approved store issues, original-source returns, supplier returns, budget/reservation rules, quantity imports and unpriced voucher PDFs; eight store screenshots and affected stock/receipt screenshots. |

| 2026-10-08 | Section 9.13: external processing dispatches, partial converted/same-SKU returns, scrap, charge limits, approvals, reminders, imports and quantity PDFs; eight new screenshots and affected stock images. |
| 2026-10-09 | Section 9.14: work order covers, discipline/route/location quantities, output snapshots, MTO links, independent review, revisions, imports and two PDFs; six new screenshots and refreshed Projects register/detail and Technical office entries. |
| 2026-10-09 | Section 9.15: factory/site indents, total material quantities, independent review, partial store issues and original-source returns; nine new screenshots and refreshed work-order/store entry pages. |
| 2026-10-09 | Section 9.16: explicit product cut rules, cutting snapshots, deterministic bar proposals, glass layers/panes, independent review, retained revisions and imports; eleven new screenshots and refreshed product/work-order entry pages. |
| 2026-10-09 | Section 9.17: physical-unit assignments, separate discipline progress, ordered stages, late Operations approval and retained QR label batches; ten new fictional screenshots and refreshed work-order/output entries. |

| 2026-10-09 | Section 9.18: signed delivery dispatch, partial site receiving, disputes and fresh signed resolution; nine new fictional screenshots and four refreshed work-order/production/unit entries. |

| 2026-10-09 | Section 9.19: installation plans, signed inspection, late review and partial/final client handover; nine new fictional screenshots and four refreshed project/delivery/unit entries. |

| 2026-10-09 | Section 18: employee register, optional login links, private HR documents, signed employment contracts/renewals and expiry reminders; seven new fictional screenshots, three refreshed dashboard/mobile images and reviewed contract summary PDF. |

| 2026-10-09 | Section 18.1: resignation drafts, signed Finance checklist, independent HR clearance, live obligations, linked login disablement, reminders and exports; five new fictional screenshots and refreshed Employee entry/detail. |

| 2026-10-09 | Section 3: role-based operational overview and fourteen defined current KPI counts with scoped exports. Section 18.2: people activity metadata and filters. Five new fictional screenshots; Dashboard, limited-role and Employees entry refreshed. |


## Company workflow role test sheet

The [workflow testing PDF](ALU-ADAMS-Workflow-Test-Sheet.pdf) keeps the supplied chart wording, adds the exact page/action and account handoffs, and includes email/password details for 17 dedicated development users. The [editable sheet](WORKFLOW-ROLE-TEST-SHEET.md) explains clean-project setup and independent reviews. The original chart is appended to the PDF.

Create or verify these local accounts with `docker compose exec -T --user www-data app php bin/seed-workflow-users.php`; verify assigned actions with `docker compose exec -T --user www-data app php bin/check-workflow-users.php`. Account setup refuses production and preserves existing personal credentials.
