# Work Flow Chart

ALU ADAMS — system testing sheet | 10 October 2026

The numbered step headings below retain the wording of the supplied workflow, including “Qoutation” and “Project Mamager”. Role lines identify the chart owner and the system operator. The original one-page chart is included at the end of the PDF. System instructions and test preparation are additions.

## Test users

Open http://localhost:8090/login. These dedicated accounts have been created in the development database. Use the email as the login; each password is shown below. Switch accounts at each handoff.

| Workflow role | System role | Email | Password |
|---|---|---|---|
| Sales Team | Sales | wf.sales@aluadams.local | Workflow#2026test |
| Estimation Team | Estimation | wf.estimation@aluadams.local | Workflow#2026test |
| Commercial Director | Commercial Director | wf.commercial@aluadams.local | Workflow#2026test |
| Technical Office Team | Technical Office Engineer | wf.technical@aluadams.local | Workflow#2026test |
| Technical reviewer | Technical Office Engineer | wf.technical-review@aluadams.local | Workflow#2026test |
| Operation Manager | Operation Manager | wf.operations@aluadams.local | Workflow#2026test |
| Procurement Team / Supply Chain Manager | Supply Chain Manager | wf.procurement@aluadams.local | Workflow#2026test |
| Purchasing Team / Purchasing Representative | Purchasing | wf.purchasing@aluadams.local | Workflow#2026test |
| Inventory / Warehouse | Storekeeper | wf.warehouse@aluadams.local | Workflow#2026test |
| Production Manager / Production Team | Production Manager | wf.production@aluadams.local | Workflow#2026test |
| Production / Assembly / Quality operator | Production Supervisor | wf.supervisor@aluadams.local | Workflow#2026test |
| Project Mamager / Project Team | Project Manager | wf.project@aluadams.local | Workflow#2026test |
| Erection Team / Site Receiving | Site Engineer | wf.site@aluadams.local | Workflow#2026test |
| Finance preparer | Accountant | wf.accountant@aluadams.local | Workflow#2026test |
| Finance approver | Finance Manager | wf.finance@aluadams.local | Workflow#2026test |
| Additional independent Finance reviewer | Finance Manager | wf.finance-review@aluadams.local | Workflow#2026test |
| CEO / development setup | CEO | wf.ceo@aluadams.local | Workflow#2026test |

## Before starting the test

Use the fictional project “Capital Towers — Façade Package” (code 46), whose existing training records may already be advanced. All listed users are assigned to it. For a clean run, wf.ceo creates a new project/client and adds these test users through Project → Team members; set wf.project as Project Manager and wf.operations as Operation Manager. Do not assume their membership in project 46 grants access to a new project.

wf.project / wf.operations prepare zones, output items with quantities and disciplines, stage plans and material budget lines. Submit the budget and let wf.finance approve. Materials, warehouses, approved suppliers and a funded finance account must be available. For missing stock/account openings, let wf.warehouse / wf.accountant prepare the opening and wf.procurement / wf.finance approve respectively. Enter a cost on opening stock counts: stock with an unknown cost cannot be issued to a project. A storekeeper receives and issues only in warehouses they manage, so an administrator sets the receiving warehouse's **Manager** to Workflow Test — Warehouse (Administration → Settings → Lookups → Warehouses). Use future planned dates for a normal test; late actions follow extra approval steps.

Create a fresh lead/quotation and link its accepted revision to the test project contract. Keep the lead, project, MTO, PR, PO, WO and unit numbers together. Existing training records illustrate individual screens; a new clean run demonstrates all handoffs.

Approvers open Approvals and select the request matching the retained number. The requester cannot approve their own request. Technical work uses wf.technical to prepare, wf.technical-review to check, and wf.operations for final approval. Finance preparers use wf.accountant; wf.finance approves. wf.finance-review is available when a Finance Manager prepared a transaction.

Supplier/client/consultant communications, physical work and signatures happen externally; the system retains the documents, decisions and progress. Use fictional signed papers when testing.

## Workflow — same wording as the supplied chart

### 1. Identify & Approach the Client

**Chart role:** Sales Team. **Log in:** wf.sales@aluadams.local.

Identify/contact the client externally. Open Clients → New client; enter client and contacts. Keep the enquiry documents.

### 2. Submit Client Information

**Chart role:** Sales Team. **Log in:** wf.sales@aluadams.local.

Open Leads → New lead. Select the client, enter project/enquiry, scope, location and estimation due date. Keep Sales owner as wf.sales and select wf.estimation as Assigned estimator. Sales has the separate estimator-handoff permission on its own leads. Save and retain the lead number.

### 3. Review Client Requirements

**Chart role:** Estimation Team. **Log in:** wf.estimation@aluadams.local.

Open Leads → the lead assigned above. Review requirements and attached drawings. Ask Sales for missing information before preparing the offer.

### 4. Estimation Process

**Chart role:** Estimation Team. **Log in:** wf.estimation@aluadams.local.

Open the lead → New quotation → Save draft. Add item for each priced scope line; enter billable quantities, unit prices, dimensions where relevant, VAT, terms and supporting papers. Prepare detailed costing externally where needed. Submit for approval.

### 5. Send Qoutation to the Client

**Chart role:** Commercial Director / Estimation Team. **Log in:** wf.commercial@aluadams.local.

Open Approvals → the pending quotation → approve. Switch to wf.estimation → open the quotation → download Quotation PDF, send it externally, then Mark as sent.

### 6. Approved/Reject

**Chart role:** Commercial Director. **Log in:** wf.commercial@aluadams.local.

On the sent quotation choose Record client decision → Accepted / Rejected and record the actual response. For rejection: Create revision where permitted, revise as wf.estimation, then repeat approval and sending; close the lead as lost if the job is not proceeding.

### 7. Approved

**Chart role:** Commercial Director. **Log in:** wf.commercial@aluadams.local.

Record the accepted quotation revision and use that revision for the contract. This records the client response; the client does not log into this system.

### 8. Proceed with Contract Preparation

**Chart role:** Commercial Director. **Log in:** wf.commercial@aluadams.local.

On the accepted quotation → Create project contract, selecting the test project. Enter/check contract value, advance, retention, dates and scope → Save draft. A project must already exist; use the preparation instructions above.

### 9. Approved Contract

**Chart role:** Commercial Director. **Log in:** wf.commercial@aluadams.local.

Attach the actual signed contract as Scanned paper → Record signing, with signing date. The system records a signed contract; it has no separate initial-contract approval chain. Technical release now requires this signed record.

### 10. Send all data to Technical Office Team

**Chart role:** Commercial Director. **Log in:** wf.commercial@aluadams.local.

On the project contract, upload the technical handover documents and tell the Technical Office the project/contract number. wf.technical must be assigned to that project. Technical users open Projects → the same project → Technical office.

### 11. Contract /Drawing/BOQ/specification/others

**Chart role:** Commercial Director. **Log in:** wf.commercial@aluadams.local.

Use the contract/project document panels to retain the signed contract, drawings, BOQ, specifications and other handover papers. Check file categories and access before asking Technical Office to begin.

### 12. Technical Office Process Begins

**Chart role:** Technical Office Team. **Log in:** wf.technical@aluadams.local.

Open Projects → the test project → Technical office. Review the handover papers supplied by Commercial; release actions verify the signed contract internally. Keep work on this same project throughout the test.

### 13. Site Visit, Shop Drawings & Submittals Process

**Chart role:** Technical Office Team. **Log in:** wf.technical@aluadams.local.

Create Site visits with location, opening references, measured dimensions and linked output items; attach evidence and confirm measurements. Create Submittals for shop drawings and applicable samples/materials/calculations; attach files and request internal review. Switch to wf.technical-review → Approvals for technical check, then wf.operations for Operations approval. Switch back to wf.technical; send the package externally and record submission.

### 14. Approved Shop Drawings & Submittals

**Chart role:** Technical Office Team / Operation Manager. **Log in:** wf.technical@aluadams.local.

Upload consultant response evidence and record Approved / Approved as noted. Rejected/Resubmit packages need a new revision and repeated review/submission. Late response recording may require independent Operations approval. Keep the current approved revision for the MTO.

### 15. Send MTO (Material Take-Off)

**Chart role:** Operation Manager / Technical Office Team. **Log in:** wf.technical@aluadams.local.

Open Technical office → Material takeoffs → New MTO. Enter project/zone/reference; add material lines, required dates, quantities, prices where permitted and source evidence. In Approved drawings and submittals, select the current approved packages (including a shop drawing) → Save approved submittal links. Submit for review. wf.technical-review completes Technical check; wf.operations completes Operations approval.

### 16. (Aluminum Cutting List, Accessories, Glass Order & Others)

**Chart role:** Operation Manager / Technical Office Team. **Log in:** wf.technical@aluadams.local.

Include all applicable aluminum/accessory/glass/other material demand in the MTO. Detailed cutting lists and glass engineering orders are separate fabrication documents prepared under the approved WO; attach relevant papers here too.

### 17. To Procurement Team

**Chart role:** Operation Manager. **Log in:** wf.procurement@aluadams.local.

Open Material takeoffs → the approved current MTO. Review the demand and open Purchase requests. Procurement uses this MTO revision as its source; MTO approval itself does not buy or issue stock.

### 18. Send Work Order (WO)

**Chart role:** Operation Manager / Technical Office Team. **Log in:** wf.technical@aluadams.local.

PARALLEL BRANCH: after MTO approval, open Work orders → New work order → Load project zones and MTOs. Select approved MTOs, discipline, location/repeat count and expected delivery. Add output, attach papers → Submit for review. wf.technical-review completes Reviewed by; wf.operations completes Approved by. This branch can progress alongside purchasing.

### 19. (Aluminum Cutting List, Accessories, Glass Order & Others)

**Chart role:** Operation Manager / Technical Office Team. **Log in:** wf.technical@aluadams.local.

On the approved WO → New cutting list / New glass order. Enter verified profiles, accessories, piece dimensions, glass specifications and drawings; use product cut rules and Bar optimization proposal where applicable. Submit fabrication documents; wf.technical-review checks and wf.operations approves.

### 20. To Production Team

**Chart role:** Operation Manager. **Log in:** wf.production@aluadams.local.

Open Work orders → the approved WO and its approved fabrication documents. Review instructions and prepare physical-unit assignments. Cutting stays blocked until the factory material handover below is complete.

### 21. Procurement Team Process

**Chart role:** Procurement Team. **Log in:** wf.purchasing@aluadams.local.

Open the approved MTO → Purchase requests → New purchase request. Use the Purchasing test account as preparer so Supply Chain can approve independently.

### 22. Send Purchase Request (PR)

**Chart role:** Procurement Team. **Log in:** wf.purchasing@aluadams.local.

Create the request from the current approved MTO. Review each material quantity, approved budget allocation and estimated unit cost; save. Retain the PR number for Warehouse.

### 23. To Inventory to Check Available Stock

**Chart role:** Inventory / Warehouse. **Log in:** wf.warehouse@aluadams.local.

Open Purchase requests → the same PR → Check warehouse stock. Select warehouse → Show available stock. Enter the stock coverage per line and Confirm stock check with reference/reason.

### 24. If Approved: Proceed with Purchasing.

**Chart role:** Procurement Team / Inventory. **Log in:** wf.purchasing@aluadams.local.

Open the Stock checked PR. Confirm positive purchasing remainders, attach Purchase request evidence → Request purchase approval. Switch to wf.procurement → Approvals → approve. The approved PR is ready for RFQ. If all demand is covered by reserved stock, skip RFQ/PO for those lines and proceed to material issue.

### 25. If Rejected: Adjust the Quantity Based on Available Warehouse Stock.

**Chart role:** Procurement Team / Inventory. **Log in:** wf.warehouse@aluadams.local.

The system expresses this chart branch as stock coverage: purchasing quantity = requested quantity minus reserved available stock. For 10 required and 4 covered, purchase 6. Correct the stock check/request before approval as allowed. A rejected purchase approval returns the PR to Stock checked; correct it and resubmit. Do not reduce the underlying engineering requirement simply because stock exists.

### 26. Send Purchase Request (PR) to Purchasing Team

**Chart role:** Procurement Team. **Log in:** wf.purchasing@aluadams.local.

Open Purchase requests → the approved PR → RFQs for this request. Review the purchasing remainder and required delivery dates.

### 27. Purchasing Process

**Chart role:** Supply Chain Manager / Purchasing Team. **Log in:** wf.purchasing@aluadams.local.

Use the approved PR as the source throughout RFQ, supplier comparison and PO preparation. The current sourcing workflow selects one supplier covering the RFQ and one active PO per PR.

### 28. (Request Quotations (RFQs) from Approved Suppliers)

**Chart role:** Supply Chain Manager / Purchasing Team. **Log in:** wf.purchasing@aluadams.local.

Approved PR → RFQs for this request → New RFQ. Enter response deadline/currency → Invite supplier for each approved supplier. Attach RFQ issue evidence, send externally → Mark RFQ issued. Record supplier quotation, offered quantities/prices, validity, terms and delivery; attach Supplier response evidence → Submit supplier response. wf.procurement approves late responses where needed.

### 29. Collect and Compare Supplier Quotations

**Chart role:** Supply Chain Manager / Purchasing Team. **Log in:** wf.procurement@aluadams.local.

Open Compare supplier quotations. Compare complete coverage, price, delivery, validity and terms → Select supplier quotation with a reason. Only the Supply Chain Manager can select; wf.purchasing sees the comparison without the selection form. Partial offers are not offered for selection.

### 30. Create the PO ( Purchase order)

**Chart role:** Supply Chain Manager / Purchasing Team. **Log in:** wf.purchasing@aluadams.local.

Click New purchase order; select receiving warehouse and expected delivery dates → Save purchase order. Check copied lines, quantities, prices and terms; upload order evidence.

### 31. Obtain Approval to Proceed

**Chart role:** Supply Chain Manager. **Log in:** wf.purchasing@aluadams.local.

Click Request purchase order approval. Switch to wf.procurement → Approvals for Supply Chain approval. Default VAT-inclusive tiers: up to 50,000 Supply Chain; up to 250,000 Supply Chain then wf.finance; above 250,000 Supply Chain, wf.finance then wf.ceo. Use the configured chain shown by the system.

### 32. Payment Process

**Chart role:** Purchasing Team / Finance. **Log in:** wf.accountant@aluadams.local.

After PO approval, collection/receiving and Finance can follow agreed supplier terms. Payment is not automatically posted by PO approval, pickup or receipt. See the Finance branch below.

### 33. Material Collection by Purchasing Representative

**Chart role:** Purchasing Representative. **Log in:** wf.purchasing@aluadams.local.

Open approved PO → Purchasing representative pickups. Select wf.purchasing as representative, enter reference/reason → Assign material pickup. Upload that pickup’s signed supplier paper as Scanned paper → Record material collection. Partial pickups use separate records. Collection records time/evidence; warehouse stock changes only on receiving.

### 34. Send Approved PO to Warehouse for Receiving

**Chart role:** Purchasing Team / Warehouse. **Log in:** wf.warehouse@aluadams.local.

RECEIVING BRANCH: open Purchase orders → the approved PO → Goods receipts → New goods receipt. Use the permitted unpriced PO view/PDF for warehouse instructions.

### 35. Send Approved PO to Finance for Payment Processing

**Chart role:** Purchasing Team / Finance. **Log in:** wf.accountant@aluadams.local.

FINANCE BRANCH: open Finance accounts → Vendor bills → New vendor bill. Select supplier and approved PO, optionally its posted receipt; enter invoice details, attach scan → Request Finance approval. wf.finance approves. For an agreed PO advance, use a payment voucher linked directly to the approved PO.

### 36. Warehouse Receiving Process

**Chart role:** Inventory / Warehouse. **Log in:** wf.warehouse@aluadams.local.

On the draft goods receipt enter supplier delivery reference/date, accepted and rejected quantities and rejection reasons; attach delivery evidence → Post receipt. Accepted quantities increase stock; partial receipt is allowed. Rejected quantities stay outstanding. Receipt does not pay the supplier.

### 37. Release Payment

**Chart role:** Finance. **Log in:** wf.accountant@aluadams.local.

Approved bill → New payment voucher (or Finance accounts → Payment vouchers). Select account, method, amount and bill/PO; attach evidence → Request Finance approval. wf.finance approves; use wf.ceo when the configured tier requires it. Bank transfer/cheque must follow its own independent approval/clearance and be linked to avoid a second debit. If wf.finance prepared a banking document, wf.finance-review is the independent reviewer.

### 38. Send Work Order (WO) to Warehouse for Material Collection

**Chart role:** Production Team / Warehouse. **Log in:** wf.technical@aluadams.local.

On approved WO → New material indent. Load linked purchase requests, select approved PR and Factory destination, enter total batch quantities → Submit indent for review. wf.technical-review checks and wf.operations approves. Production staff review this WO/indent; preparation currently belongs to Technical Office. wf.warehouse opens approved indent → Create partial store issue, enters actual quantities/receiver, attaches signed evidence and submits. wf.procurement approves the issue. Repeat until every active factory indent is fully covered by posted issues; returned quantities reduce coverage.

### 39. Production Process

**Chart role:** Production Manager / Production Team. **Log in:** wf.production@aluadams.local.

Approved WO → Production progress / Assign physical units. Assign the permanent unit codes to all required disciplines before work starts. wf.supervisor opens the assignment → Start stage for cutting, then Complete stage; repeat for fabrication. Enter actual location and reason. wf.operations handles late-completion approvals.

### 40. Assembly Process

**Chart role:** Production Manager / Production Team. **Log in:** wf.supervisor@aluadams.local.

On the same physical-unit assignment → Start stage → assembly/glazing; after completion → Complete stage. Follow the sequential stage controls for every assigned discipline.

### 41. Quality Inspection Process

**Chart role:** Production Manager / Production Team. **Log in:** wf.supervisor@aluadams.local.

Start and complete final quality check after assembly. All live disciplines must be Ready before shipping. Quality is currently a recorded stage; a separate pass/fail and rework loop is not defined.

### 42. Shipping Process with Delivery Note to Site

**Chart role:** Production Manager / Production Team. **Log in:** wf.production@aluadams.local.

Work orders / Production progress → Delivery notes → New delivery note. Enter site, vehicle, driver and arrival; Add selected units from ready pieces. Download Delivery note PDF, obtain/upload signed Scanned paper → Submit dispatch for approval. wf.project independently approves in Approvals. Approved dispatch marks pieces Shipped.

### 43. Site Receiving with Delivery Note from Factory

**Chart role:** Project Team / Site Receiving. **Log in:** wf.site@aluadams.local.

Open dispatched Delivery note → Record site receiving. Select pieces; choose Accepted on site or Disputed / damaged / missing, enter receiver/details → Create site report. Upload that report’s signed Scanned paper → Submit site report for approval. wf.project approves independently. Mixed accepted/disputed loads need separate reports; disputed pieces need signed resolution acceptance before installation.

### 44. Project Team

**Chart role:** Project Mamager. **Log in:** wf.project@aluadams.local.

Open the same project → Installation and handover. Review accepted site receipts and the installation plan; keep wf.site assigned to the project.

### 45. Erection Team

**Chart role:** Project Mamager. **Log in:** wf.site@aluadams.local.

Open Projects → Installation and handover → New site record → Installation. Enter the team and planned date → Save draft → Add selected units from approved accepted site receipts.

### 46. Installation

**Chart role:** Project Mamager / Erection Team. **Log in:** wf.site@aluadams.local.

Click Start installation. After physical completion obtain the signed inspection, upload Scanned paper, enter reviewer/reason → Submit inspection for approval. wf.project independently approves; late completion also needs wf.operations. Approved pieces become Installed.

### 47. Handover

**Chart role:** Project Mamager / Project Team. **Log in:** wf.site@aluadams.local.

Create New site record → Handover. Choose partial or entire-project/final coverage, add installed pieces and client representative. Obtain/upload this record’s signed client acceptance → Submit inspection for approval. wf.project independently approves. Final handover must cover all active project pieces, including earlier partial handovers.

### 48. Invoice

**Chart role:** Project Mamager / Finance. **Log in:** wf.accountant@aluadams.local.

For a simple standalone-invoice test: Finance accounts → Client invoices → New draft. Select project, enter values/dates/details, attach invoice scan → Request internal approval. wf.finance approves. For progress billing instead: wf.project prepares IPC → wf.commercial approves → wf.project records submission and client certification → create invoice from certified IPC. Choose one billing basis per project. Billing is not automatically calculated from handover or blocked until handover.

### 49. Payment Collection

**Chart role:** Project Mamager / Finance. **Log in:** wf.accountant@aluadams.local.

Open approved client invoice → New collection. Select receiving account and cash, bank receipt or cleared received cheque; enter amount/reference, upload evidence → request approval. wf.finance approves. Repeat partial collections until outstanding is zero. A linked cleared cheque reuses its existing credit.

## Branch order and remaining decisions

Prepare MTO/procurement and WO/production in parallel after approved drawings. After PO approval, receiving and Finance follow agreed supplier terms. Physical production starts after the posted factory material handover. Delivery, site receiving, installation, handover, invoice and collection follow the chart order for this test.

Confirmed release controls are implemented: signed contract before technical release; current approved submittal links on MTO release; complete net posted factory-indent handover before cutting; signed purchasing-representative collection records on the PO. The original review remains in WORKFLOW-SYSTEM-REVIEW.md.

The chart does not define required discipline completeness, split-supplier purchasing, a quality rework loop or interim/final billing policy. These remain explicit decisions. Engineering defines each WO batch’s required materials; current production checks declared indent handover rather than automatic material sufficiency per physical unit.

## Recreate the development accounts

Run docker compose exec -T --user www-data app php bin/seed-workflow-users.php after install and demo seed. It creates missing dedicated users, verifies existing account identities/passwords, and assigns them only to the fictional code-46 project. It refuses production. Existing personal user credentials are preserved.
