# ALU ADAMS — Company workflow translated into the system

Reviewed: 10 October 2026. Reference: `ALU ADAMS_Workflow (2).pdf`, one-page company workflow chart.

For role-by-role testing with the original chart wording and verified development credentials, use [Workflow role test sheet](WORKFLOW-ROLE-TEST-SHEET.md) or [the PDF](ALU-ADAMS-Workflow-Test-Sheet.pdf).

## Review result

The system implements pages and records for every main business stage in the chart. Following this review, the confirmed missing release controls were implemented: signed contract before technical release, explicit approved consultant revision links before MTO release, and posted factory material handover before cutting. Purchasing representative pickup assignments and signed collection records were also added. The remaining business choices and engineering completeness checks are listed below.

This is a source-code and documentation review, including visual inspection of the supplied chart. Relevant repositories, routes, forms and the staff guide were inspected. The initial audit used existing progress records as historical evidence; the implemented controls now have fresh workflow and regression verification. Docker was started for implementation and regression verification. Migration 0043 adds the links, material-release evidence and pickup records; existing approved history is retained. Fictional training examples demonstrate the new controls. See PROGRESS.md for validation results.

## How to follow the company workflow using our pages

Page names and action names below follow the current staff guide and implementation. Navigation depends on permissions: secondary pages normally open from their parent; a standalone menu entry may appear when that parent is unavailable. Internal approval normally happens in **Approvals**, using an authorized person other than the requester. Sending a quotation, submittal, RFQ or IPC generally means delivering it through the company's normal channel and recording that delivery in the system.

### 1. Sales — identify the client and submit the enquiry

Open **Clients → New client** to register the client and add their contacts and supporting documents. If registration is not ready, the enquiry can use a prospective client name.

Open **Leads → New lead**. Enter the project/enquiry name, client or prospective client, sales owner, assigned estimator, estimation due date, scope, location and notes. Save the lead. Assigning the estimator moves a new lead into estimation and provides the estimator handoff.

**Result:** a lead owns the commercial enquiry and its quotation history. Client registration and identifying/approaching the client remain staff activities.

### 2. Estimation — review requirements and prepare the quotation

Open the lead and click **New quotation**. Enter the quotation date, validity, discount, VAT and terms; **Save draft**. Use **Add item** for each product/scope line with description, unit, billable quantity and unit price. Enter dimensions where applicable and attach the relevant enquiry/drawing papers.

Check the quantities and prices, then click **Submit for approval**. The authorized commercial approver reviews it in **Approvals**. Internal approval permits sending; it does not mean the client accepted the price.

**Result:** an approved quotation with calculated totals and locked revision history. This is a quotation preparation workflow; detailed estimating calculations must be prepared and checked by the estimator rather than assumed to be generated automatically from the enquiry.

### 3. Commercial — send the quotation and record acceptance or rejection

Download **Quotation PDF**, send it to the client, then click **Mark as sent**. When the client responds, use **Record client decision → Accepted / Rejected** and record the details.

For a permitted correction to an approved/sent/rejected/expired offer, use **Create revision**, give the reason, review the new draft and repeat approval/sending. If the job is lost, close the lead as lost when its quotation state permits it.

**Result:** the accepted revision is available for the contract. Acceptance is recorded by staff; the client does not approve through a client portal.

### 4. Commercial / Project Manager — create the project and record the signed contract

Register the client if the lead used a prospect. Open **Projects → New project**, enter the project code, client/sub-client, managers, dates and location, then set up its zones and team assignments. A project must exist for the contract.

On the accepted quotation click **Create project contract**, choosing the project, or open **Projects → [project] → New contract**. Enter/check the value including VAT, advance percentage, retention, start/end dates and scope; **Save draft**.

Upload the signed contract and the drawings, BOQ, specifications and other handover papers in the documents panel using the available file categories. Click **Record signing** and enter the signing date. Signing locks the terms and papers and marks a linked lead won.

**Result:** a signed contract and project document package. The current system records signing; it has no separate initial-contract approval chain. Quotation linkage is optional, so staff must preserve the accepted-quotation link for this company workflow.

### 5. Project Manager / Operations — prepare the controls required for execution

From the project, set up **Budget** with approved material/cost lines, **Stage plans** with deadlines, and **Output items** with product types, dimensions, quantities and zones. Outputs provide permanent physical-unit identities for later production and site tracking. Assign the Technical Office, production and site team members who need access.

**Result:** approved budget capacity, defined physical output quantities and team access. These are necessary system setup steps that are implicit in the company chart. Procurement requires an approved budget allocation for each positive requested material line.

### 6. Technical Office — record site visits and measurements

Open **Projects → Technical office → Site visits** and create a visit for the project, zone and assigned visitor. Record opening/location references, measured dimensions and quantities, and link the relevant output items. Upload visit evidence and confirm measurements when complete.

Compare measurement differences against the output specifications. Differences are flagged; they do not automatically change the output dimensions. Resolve approved corrections before downstream documents lock the output.

**Result:** retained site measurements and supporting evidence.

### 7. Technical Office / Operations — shop drawings and submittals

Open **Technical office → Submittals** and prepare the required shop drawing, sample, material approval or calculation package. Enter the consultant/reviewer and response deadline; upload the required documents and request internal review.

An independent authorized reviewer completes the technical check and Operations approval. Deliver the ready package to the consultant and record its submission. Upload response evidence and record **Approved**, **Approved as noted**, **Rejected** or **Resubmit** as appropriate. Prepare a new revision and repeat review/submission where required. Late response recording needs the configured independent late-action approval.

**Result:** a retained consultant decision on a specific revision. Staff select the applicable current approved packages explicitly on the MTO. A linked shop drawing is mandatory, and every selected package must still be current and approved at submission and final approval.

### 8. Technical Office / Operations — issue the Material Take-Off to procurement

Open **Technical office → Material takeoffs → New MTO**. Select the project/zone and enter the document references. Add the aluminium, accessories, glass, gasket, fastener, steel and other required material lines. Use BOM copying where suitable, then review the engineering quantities, spare allowance, stock units, required dates and approved budget references.

On the draft MTO, use **Approved drawings and submittals → Current approved drawings and submittals**, enter a reason and click **Save approved submittal links**. Include shop drawings and all other applicable packages. A signed contract and current approved links are required at submission and final approval. Approved as noted is accepted, with consultant notes to be reviewed by staff.

Use actual material/SKU links for lines that must be purchased: descriptive lines without a material link are excluded when a PR is created. Upload the required evidence and submit for review. Another authorized person completes the technical check and Operations approval.

**Result:** a current approved MTO. It defines material demand; approval does not buy or issue materials. Cutting instructions and glass engineering orders are separate documents under Work orders, described below.

### 9. Procurement / Warehouse — create the PR and check available stock

Open **Material takeoffs → Purchase requests → New purchase request**, or reach Purchase requests from **Warehouse stock**. Select the current approved MTO and save the request. Review each copied material line: requested stock-unit quantity, approved budget line and estimated unit cost. Zero excludes a line.

Warehouse opens **Check warehouse stock**, selects the warehouse and clicks **Show available stock**. Enter the total stock coverage per line and **Confirm stock check** with a reference/reason.

**Quantity to purchase = requested quantity − reserved stock coverage.** For example, 10 required bars with 4 available/reserved leaves 6 to purchase. If stock covers everything, no RFQ is needed for those materials; proceed to the approved material issue process.

Upload **Purchase request evidence** and click **Request purchase approval**. Independent Supply Chain approval locks the request and retains the budget commitment. Rejection/withdrawal returns it to Stock checked and releases that commitment.

**Result:** approved demand split between stock and purchasing. The chart's stock “approved/rejected” branch is implemented as explicit coverage and calculated purchasing remainder, rather than a warehouse rejection automatically changing the original requirement.

### 10. Purchasing — request quotations from approved suppliers

Open the approved PR → **RFQs for this request → New RFQ**. Check the positive purchasing remainders, response deadline and currency. Use **Invite supplier** for each approved supplier, upload **RFQ issue evidence**, deliver the RFQ externally, then **Mark RFQ issued** with the delivery reference.

For each supplier use **Record supplier quotation**, enter its reference, validity, payment terms, delivery lead time, discount and VAT, then add offered quantities and prices. Upload **Supplier response evidence** and **Submit supplier response**. Late responses need independent Supply Chain approval.

**Result:** comparable supplier offers linked to the same purchasing demand.

### 11. Purchasing / Supply Chain — compare offers, create and approve the PO

Click **Compare supplier quotations**. Review coverage, prices, delivery, validity and payment terms. Select a complete current valid offer using **Select supplier quotation**, with a reason.

Click **New purchase order**, choose the receiving warehouse and delivery dates, then **Save purchase order**. Review the copied quantities, prices and terms; upload the required order evidence and click **Request purchase order approval**.

Reviewers act in **Approvals**. Default VAT-inclusive approval tiers are Supply Chain up to 50,000; Supply Chain plus Finance up to 250,000; and Supply Chain, Finance and CEO above 250,000. Settings may change these tiers. Budget capacity is rechecked, and authorized warehouse/finance recipients are notified after approval. Export the priced or permitted unpriced **Purchase order PDF** as needed.

**Result:** an approved PO available for receiving and payment. Current sourcing selects one supplier covering the whole RFQ, with one active PO per PR; splitting a PR across suppliers/orders is not supported.

### 12. Purchasing representative / Warehouse — collect and receive materials

Arrange supplier delivery externally, or open the approved PO → **Purchasing representative pickups**. Select the representative, enter the pickup reference and reason, then **Assign material pickup**. Upload that assignment's signed supplier paper as **Scanned paper**, enter the collection reference/reason and click **Record material collection**. Partial pickups use separate records; quantities are on the signed papers. Collection time and evidence are retained without changing warehouse stock. Unused assignments can be deleted with a reason; collected records remain immutable and prevent PO cancellation. Supplier delivery does not require a pickup record.

Open **Purchase orders → [approved PO] → Goods receipts**, or **Warehouse stock → Goods receipts**. Create the receipt with the supplier delivery note reference and actual delivery date. Enter accepted and rejected quantities for each line; give a reason for rejected quantities and attach the required delivery evidence. Post the receipt using the authorized receiving action.

**Result:** accepted quantities increase warehouse stock and the PO's received quantities. Partial receipts are supported; rejected quantities remain outstanding. Receipt posting does not record supplier payment.

### 13. Finance — release supplier payment

For a supplier invoice, open **Finance accounts → Vendor bills → New vendor bill**. Select the supplier and approved PO, optionally its posted receipt, enter the invoice details, upload the scan and **Request Finance approval**.

From the approved bill click **New payment voucher**, or use **Finance accounts → Payment vouchers**. Select the account, payee, method and amount; link the bill/PO and upload payment evidence. Click **Request Finance approval**. Another authorized approver approves; larger amounts may require CEO approval.

Cash approval debits the safe once. For bank payments, first record/approve the transfer or clear the issued cheque through its own workflow, then link that whole posted payment to the voucher. The voucher reuses the existing debit. Actual banking and supplier communication happen externally.

A PO advance can be recorded without a vendor bill by linking the voucher directly to the approved PO. Therefore payment and receiving can progress according to agreed terms; the system does not require payment before pickup/receiving or receipt before every PO payment.

**Result:** retained payment evidence, account posting/reuse and project budget recognition without duplicate purchasing cost.

### 14. Technical Office / Operations — send the approved WO to production

This branch can be prepared alongside procurement after the MTO is approved. Open **Projects / Technical office → Work orders → New work order**. Select the project and **Load project zones and MTOs**. Choose zone, discipline, location/repeat count, processing routes, delivery instructions and expected dates; select the approved MTOs and **Save draft**.

Use **Add output** to select existing project outputs and quantities per location. Check total physical pieces after the repeat multiplier. Attach work-order papers and click **Submit for review**. Another authorized person completes Reviewed by and Approved by in **Approvals**.

On the approved WO prepare **New cutting list** and **New glass order** where applicable. Add explicit profile/accessory pieces, verified dimensions, glass layers/specifications and drawings; use product cut rules and **Bar optimization proposal** where suitable. Submit each fabrication document for technical review and Operations approval before physical work starts.

**Result:** an approved production package with actual cutting/glass instructions. Existing current fabrication documents must be approved for production, but the system does not require staff to create every applicable document.

### 15. Production / Warehouse — request and collect materials against the WO

On the approved WO click **New material indent**. **Load linked purchase requests**, select the approved PR and **Goods delivered to → Factory / Site**, enter dates/location and **Save indent draft**. Set the total requested stock-unit quantities; do not multiply these again by the WO's identical-location count.

Click **Submit indent for review**; another authorized person completes both review steps. On the approved indent click **Create partial store issue**, enter the actual handover quantities and receiver, attach signed evidence and request independent Supply Chain approval.

**Result:** the posted store issue reduces stock, reconciles reservations and project budget usage, and retains the WO/indent link. Repeat for partial handovers. Use an original-source store return for unused material. An approved indent alone does not prove that goods were handed over.

### 16. Production Manager — production, assembly and quality inspection

Open **Work orders → Production progress / Assign physical units**. Select the approved WO/output and assign the permanent physical-unit codes. Plan every required discipline before starting any work on the unit.

For each assignment, use **Start stage** and **Complete stage** in order: cutting → fabrication → assembly/glazing → final quality check. Record the location and reason. Late completion needs independent Operations approval. Generate **Physical-unit labels** as needed.

**Result:** each assigned discipline becomes Ready after final quality completion; the unit's overall progress follows its least advanced assigned discipline. Before a new cutting stage starts, every active factory indent on the WO must be approved and fully covered by net posted store issues. Pending issues, reservations and returned quantities do not count. Engineering defines the correct material quantities for the work-order batch; the system does not calculate BOM-to-unit sufficiency. Quality is a recorded stage, without a separate pass/fail inspection or rework loop.

### 17. Production / Site team — ship with a delivery note and receive at site

Open **Work orders / Production progress → Delivery notes → New delivery note**. Select the approved WO and enter the site destination, vehicle, driver and expected arrival. **Create draft delivery**, then **Add selected units** from ready pieces. All live assigned disciplines must be ready.

Download **Delivery note PDF**, obtain signatures, upload the signed scan as **Scanned paper**, and **Submit dispatch for approval**. Independent approval changes the units to Shipped and prevents duplicate shipment.

At site open the dispatched note → **Record site receiving**. Select the pieces, choose **Accepted on site** or **Disputed / damaged / missing**, and enter the receiver/details. **Create site report**, upload that report's own signed scan, then **Submit site report for approval**.

**Result:** approved accepted pieces become Received on site. Mixed loads use separate partial accepted/disputed reports. Disputed pieces remain Shipped; resolve them through a new signed acceptance report before installation.

### 18. Project Manager / Erection team — installation and handover

Open **Projects → Installation and handover → New site record**. Choose Installation, enter the team and planned date, **Save draft**, then **Add selected units** from approved accepted site receipts. Click **Start installation** when work starts.

After installation, download the inspection PDF, arrange inspection and upload the signed **Scanned paper**. Enter the inspection reviewer and reason, then **Submit inspection for approval**. Independent approval makes the pieces Installed; late completion also requires Operations review.

Create another **New site record → Handover**, choosing partial or entire-project/final coverage. Add installed pieces, enter the client representative, obtain/upload this handover's signed acceptance and submit inspection for independent approval.

**Result:** pieces become Handed over. Final handover must cover all active project pieces, including earlier partial handovers. It does not automatically close project stages or finances.

### 19. Commercial / Finance — invoice and collect payment

For progress billing, open **Projects → Progress billing register** or **Finance accounts → Progress billings → New draft**. Enter the period, cumulative work value, recovery and evidence; **Request internal approval**. After independent Commercial approval, deliver it to the client, upload submission evidence and **Record client submission**. Upload the client's decision evidence and record certification or rejection.

On a certified IPC click **New client invoice**, enter dates/details, upload the invoice scan and **Request internal approval**. Finance approval records the receivable. Alternatively, a project may use standalone invoices from **Finance accounts → Client invoices → New draft**. Keep a project on one billing basis; mixed standalone/IPC billing is blocked.

When money arrives, open the approved invoice → **New collection**. Choose the receiving account and cash, bank receipt or cleared received cheque; enter the amount/reference, upload evidence and request approval. Another Finance approver posts the collection. Repeat for partial payments until the invoice is fully collected.

**Result:** cash/bank is credited once, or an existing cleared-cheque credit is reused; invoice outstanding amounts reduce. Billing values are entered/certified commercially and are not calculated automatically from installed/handed-over units. The system does not require handover before billing.

## Logic gaps and decisions needed

“Missing gate” means the relevant pages exist but a later action can proceed without proof of the earlier chart step. Recommendations below are proposed work, not existing behavior.

| Priority | Finding | Current behavior | Recommended change / decision |
|---|---|---|---|
| Done | Signed-contract release control | Submittal review, final approval, consultant submission and MTO release require a signed contract. Draft preparation remains possible earlier. | A separate acknowledged handoff package can be added if the company requires it. |
| Done | Approved drawing/submittal links | An MTO requires explicit current approved links including a shop drawing; submission and final approval recheck them. | Staff select all applicable packages and review consultant notes on Approved as noted responses. |
| Done | Posted factory material handover | A new cutting start requires approved factory indents fully covered by net posted issues. Returns reduce coverage. | Define batch materials correctly; later batches use separate WOs. This is not automatic per-unit material allocation. |
| High | Required production disciplines/instructions can be omitted | Only assigned disciplines contribute to readiness; existing fabrication drafts block start, absent documents do not. | Define required disciplines and document types per output/WO; validate completeness before first start and shipment. |
| Decision | Handover → invoice is a procedural sequence | Billing uses signed contract, certification, evidence and monetary caps, without a handover gate or per-unit calculation. | Decide whether final invoices require signed handover while interim IPCs remain permitted; link billing evidence/units if traceability is required. |
| Decision | Initial contract approval is represented by signing | There is no independent initial-contract approval chain, and accepted-quotation linkage is optional. | Confirm that signed-paper recording is sufficient. Otherwise add Commercial approval and require an accepted quotation, with controlled exceptions. |
| Done | Representative material collection | Approved POs now hold pickup assignments, signed evidence and immutable server-timed collection events. | GRNs remain accepted-quantity authority; detailed in-transit inventory/custody is outside this addition. |
| Medium | Quality inspection has no explicit fail/rework route | Sequential final quality completion makes an assignment ready; no separate quality pass/fail/independent signoff or physical rework loop exists. | Define inspection results, evidence and reviewer requirements; hold failed pieces and provide a rework/reinspection path. |
| Decision | Purchasing is restricted to one whole-demand supplier | One complete offer is selected for the RFQ and one active PO exists per PR. | Confirm that this matches operations. Add line/quantity awards and split POs if aluminium, glass and accessories need different suppliers under one request. |
| Decision | Supplier payment and receiving order is flexible | Receiving does not require a payment; PO advances do not require a receipt. | Confirm payment terms govern these branches. Add a payment-before-pickup gate only where specifically required. |

The confirmed contract, drawing, material-handover and representative-pickup omissions have been implemented. Discipline/document completeness, billing policy, contract approval and purchasing variants remain decisions rather than assumptions introduced from the chart. Automatic external email delivery, banking execution, machine scheduling, tax-authority integration and financial project closure are outside the currently implemented workflow.

## Evidence and verification basis

Use these files to review the findings against the implementation:

- Sales/quotation workflow: [Commercial README](../app/Modules/Commercial/README.md), lead/quotation repositories and module routes; [staff guide sections 10–11](USER-GUIDE.md).
- Signing and optional quotation source: [ContractRepository.php](../app/Modules/Contracts/ContractRepository.php), `save`, `sign`, `requireDocuments`.
- Active-project technical gate: [TechnicalRepository.php](../app/Modules/Technical/TechnicalRepository.php), `project` and `canCreate`.
- MTO approval prerequisites: [MtoRepository.php](../app/Modules/Mto/MtoRepository.php), `save`, `submit`, `decide`.
- Stock coverage and purchasing remainder: [Purchasing README](../app/Modules/Purchasing/README.md); [Sourcing README](../app/Modules/Sourcing/README.md).
- One selected offer/active PO, approvals and notices: [PurchaseOrderRepository.php](../app/Modules/Orders/PurchaseOrderRepository.php); [Orders README](../app/Modules/Orders/README.md).
- Receipt quantities and posting: [Receiving README](../app/Modules/Receiving/README.md); payment methods/advances: [Payments README](../app/Modules/Payments/README.md).
- Approved MTO/output dependencies: [WorkOrderRepository.php](../app/Modules/WorkOrders/WorkOrderRepository.php), `ready`; material handover: [Indents README](../app/Modules/Indents/README.md) and [StoreIssues README](../app/Modules/StoreIssues/README.md).
- Production readiness and missing issue/document/discipline gates: [ProductionRepository.php](../app/Modules/Production/ProductionRepository.php), `assign`, `sources`, `start`, `complete`; [Fabrication README](../app/Modules/Fabrication/README.md).
- Ready-unit shipment and signed site receiving: [DeliveryRepository.php](../app/Modules/Delivery/DeliveryRepository.php), `ready`, dispatch/receipt submission and decisions.
- Accepted receipt → installation → partial/final handover: [SiteWorkRepository.php](../app/Modules/SiteWorks/SiteWorkRepository.php), `source`, `verify`, `submit`, `decide`.
- Contract/certification/capacity gates, without physical handover linkage: [ReceivableRepository.php](../app/Modules/Receivables/ReceivableRepository.php), `ipcTerms`, invoice terms, `checks`, `submit`, `decide`.
- Current build completion and historical verification: [PROGRESS.md](PROGRESS.md). The root README and staff guide now include the workflow controls.

Before operational acceptance, run a staged scenario using different authorized department accounts: accepted quote → signed contract → approved outputs/budget → consultant approval → MTO/PR with mixed stock coverage → selected supplier/PO → partial receipt/payment → WO/fabrication/indent/issue → multi-discipline production → partial delivery and dispute resolution → installation/partial and final handover → certified billing/invoice → partial and final collection. Attempt each missing prerequisite deliberately. A passing normal path alone does not demonstrate that the chart's ordering is enforced.
