"""Regenerate the screenshots used by docs/USER-GUIDE.md.

Needs: the local Docker stack running, demo data loaded (bin/seed-demo.php), Python Playwright with Chromium.

    python3 docs/user-guide/screenshots.py            # all shots
    python3 docs/user-guide/screenshots.py projects   # only shots whose name contains "projects"

Images are written to docs/user-guide/img/<name>.png. Keep names stable: the guide links to them.
"""
import subprocess
import os
import sys
from pathlib import Path

from playwright.sync_api import sync_playwright

BASE = "http://localhost:8090"
ROOT = Path(__file__).resolve().parents[2]
OUT = Path(__file__).resolve().parent / "img"
ADMIN = ("admin", "AluAdams#2026x")
DEMO_PASSWORD = "Demo#2026pass"


def sql(query: str) -> str:
    """First value of a query against the local database (record IDs differ per install)."""
    out = subprocess.run(
        ["docker", "compose", "exec", "-T", "db", "mariadb", "-ualuadams", "-paluadams", "aluadams", "-N", "-e", query],
        cwd=ROOT, capture_output=True, text=True, check=True,
    ).stdout.strip().splitlines()
    return out[0].split("\t")[0] if out else ""


def login(page, username, password):
    page.context.clear_cookies()
    page.goto(f"{BASE}/login")
    page.fill("input[name=login]", username)
    page.fill("input[name=password]", password)
    page.click("button[type=submit]")
    page.wait_for_load_state("networkidle")


def settle(page):
    page.wait_for_load_state("networkidle")
    page.wait_for_timeout(400)


def main(only: str = ""):
    OUT.mkdir(parents=True, exist_ok=True)
    ids = {
        "client_leaf": sql("SELECT id FROM clients WHERE name='Eng. Tarek Fouad' AND deleted_at IS NULL"),
        "workflow_estimator": sql("SELECT id FROM users WHERE username='wf.estimation' AND deleted_at IS NULL"),
        "workflow_mto": sql("SELECT id FROM mtos WHERE boq_ref='Fictional linked workflow draft — training' AND deleted_at IS NULL"),
        "pickup_order": sql("SELECT po_id FROM purchase_order_collections WHERE reference='Fictional supplier pickup — training' AND deleted_at IS NULL"),
        "activity_finance": sql("SELECT id FROM users WHERE username='demo.exit.finance'"),
        "exit_draft": sql("SELECT id FROM resignations WHERE employee_code='DEMO-EXIT-DRAFT' AND deleted_at IS NULL"),
        "exit_pending": sql("SELECT id FROM resignations WHERE employee_code='DEMO-EXIT-PENDING' AND deleted_at IS NULL"),
        "exit_cleared": sql("SELECT id FROM resignations WHERE employee_code='DEMO-EXIT-CLEARED' AND deleted_at IS NULL"),
        "employee": sql("SELECT id FROM employees WHERE code='DEMO-EMP-001' AND deleted_at IS NULL"),
        "employment_signed": sql("SELECT c.id FROM employee_contracts c JOIN employees e ON e.id=c.employee_id WHERE e.code='DEMO-EMP-001' AND c.status='signed' AND c.deleted_at IS NULL"),
        "employment_draft": sql("SELECT c.id FROM employee_contracts c JOIN employees e ON e.id=c.employee_id WHERE e.code='DEMO-EMP-001' AND c.status='draft' AND c.deleted_at IS NULL"),
        "site_installation": sql("SELECT id FROM site_work_records WHERE notes='Fictional approved installation — training' AND deleted_at IS NULL"),
        "site_draft": sql("SELECT id FROM site_work_records WHERE notes='Fictional installation draft — training' AND deleted_at IS NULL"),
        "site_active": sql("SELECT id FROM site_work_records WHERE notes='Fictional installation in progress — training' AND deleted_at IS NULL"),
        "site_handover": sql("SELECT id FROM site_work_records WHERE notes='Fictional partial handover — training' AND deleted_at IS NULL"),
        "site_final": sql("SELECT id FROM site_work_records WHERE notes='Fictional final handover draft — training' AND deleted_at IS NULL"),
        "site_unit": sql("SELECT i.project_item_unit_id FROM site_work_items i JOIN site_work_records s ON s.id=i.record_id WHERE s.notes='Fictional partial handover — training' AND s.deleted_at IS NULL LIMIT 1"),
        "delivery": sql("SELECT id FROM delivery_notes WHERE notes='Fictional delivery dispatch — training' AND deleted_at IS NULL"),
        "delivery_draft": sql("SELECT id FROM delivery_notes WHERE notes='Fictional delivery draft — training' AND deleted_at IS NULL"),
        "delivery_accepted": sql("SELECT c.id FROM delivery_receipts c JOIN delivery_notes d ON d.id=c.delivery_note_id WHERE d.notes='Fictional delivery dispatch — training' AND c.outcome='accepted' AND c.status='posted' LIMIT 1"),
        "delivery_disputed": sql("SELECT c.id FROM delivery_receipts c JOIN delivery_notes d ON d.id=c.delivery_note_id WHERE d.notes='Fictional delivery dispatch — training' AND c.outcome='disputed' AND c.status='posted' LIMIT 1"),
        "delivery_resolution": sql("SELECT c.id FROM delivery_receipts c JOIN delivery_notes d ON d.id=c.delivery_note_id WHERE d.notes='Fictional delivery dispatch — training' AND c.outcome='accepted' AND c.status='draft' LIMIT 1"),
        "delivery_unit": sql("SELECT l.project_item_unit_id FROM delivery_note_items l JOIN delivery_notes d ON d.id=l.delivery_note_id WHERE d.notes='Fictional delivery dispatch — training' AND l.status='received' LIMIT 1"),
        "production_assignment_line": sql("SELECT wi.id FROM work_order_items wi JOIN work_orders w ON w.id=wi.work_order_id WHERE w.notes='Fictional approved work order — training' AND wi.deleted_at IS NULL LIMIT 1"),
        "production_wo": sql("SELECT id FROM work_orders WHERE notes='Fictional production work order — training' AND deleted_at IS NULL"),
        "production_line": sql("SELECT wi.id FROM work_order_items wi JOIN work_orders w ON w.id=wi.work_order_id WHERE w.notes='Fictional production work order — training' AND wi.deleted_at IS NULL LIMIT 1"),
        "production_ready": sql("SELECT pu.id FROM production_units pu JOIN work_orders w ON w.id=pu.work_order_id WHERE w.notes='Fictional production work order — training' AND pu.status='ready' AND pu.deleted_at IS NULL LIMIT 1"),
        "production_active": sql("SELECT pu.id FROM production_units pu JOIN work_orders w ON w.id=pu.work_order_id WHERE w.notes='Fictional production work order — training' AND pu.status='cutting' AND pu.deleted_at IS NULL LIMIT 1"),
        "production_planned": sql("SELECT pu.id FROM production_units pu JOIN work_orders w ON w.id=pu.work_order_id WHERE w.notes='Fictional production work order — training' AND pu.status='planned' AND pu.deleted_at IS NULL LIMIT 1"),
        "production_batch": sql("SELECT b.id FROM production_label_batches b JOIN work_orders w ON w.id=b.work_order_id WHERE w.notes='Fictional production work order — training' ORDER BY b.id LIMIT 1"),
        "production_physical_unit": sql("SELECT pu.project_item_unit_id FROM production_units pu JOIN work_orders w ON w.id=pu.work_order_id WHERE w.notes='Fictional production work order — training' AND pu.status='ready' AND pu.deleted_at IS NULL LIMIT 1"),
        "cutting": sql("SELECT id FROM fabrication_plans WHERE notes='Fictional approved cutting list — training' AND deleted_at IS NULL"),
        "cutting_draft": sql("SELECT id FROM fabrication_plans WHERE notes='Fictional cutting revision draft — training' AND deleted_at IS NULL"),
        "glass": sql("SELECT id FROM fabrication_plans WHERE notes='Fictional approved glass order — training' AND deleted_at IS NULL"),
        "glass_draft": sql("SELECT id FROM fabrication_plans WHERE notes='Fictional glass revision draft — training' AND deleted_at IS NULL"),
        "glass_work_order": sql("SELECT id FROM work_orders WHERE notes='Fictional glass fabrication work order — training' AND deleted_at IS NULL"),
        "indent_work_order": sql("SELECT id FROM work_orders WHERE notes='Fictional indent work order — training' AND deleted_at IS NULL"),
        "indent": sql("SELECT id FROM material_indents WHERE notes='Fictional factory material indent — training' AND deleted_at IS NULL"),
        "indent_draft": sql("SELECT id FROM material_indents WHERE notes='Fictional site indent draft — training' AND deleted_at IS NULL"),
        "indent_line": sql("SELECT l.id FROM material_indent_items l JOIN material_indents i ON i.id=l.indent_id WHERE i.notes='Fictional site indent draft — training' LIMIT 1"),
        "indent_issue": sql("SELECT id FROM store_documents WHERE notes='Fictional partial indent issue — training' AND deleted_at IS NULL"),
        "indent_return": sql("SELECT id FROM store_documents WHERE notes='Fictional indent material return — training' AND deleted_at IS NULL"),
        "work_order": sql("SELECT id FROM work_orders WHERE notes='Fictional approved work order — training' AND deleted_at IS NULL"),
        "work_order_draft": sql("SELECT id FROM work_orders WHERE notes='Fictional work order draft — training' AND deleted_at IS NULL"),
        "processing": sql("SELECT id FROM processing_orders WHERE notes='Fictional painting order — training' AND deleted_at IS NULL"),
        "processing_draft": sql("SELECT id FROM processing_orders WHERE notes='Fictional processing order draft — training' AND deleted_at IS NULL"),
        "processing_line": sql("SELECT l.id FROM processing_order_lines l JOIN processing_orders o ON o.id=l.order_id WHERE o.notes='Fictional processing order draft — training' AND l.deleted_at IS NULL LIMIT 1"),
        "processing_complete": sql("SELECT id FROM processing_orders WHERE notes='Fictional completed stripping order — training' AND deleted_at IS NULL"),
        "processing_return": sql("SELECT id FROM processing_receipts WHERE notes='Fictional partial painted return and confirmed scrap — training' AND deleted_at IS NULL"),
        "processing_return_draft": sql("SELECT id FROM processing_receipts WHERE notes='Fictional processing return draft — training' AND deleted_at IS NULL"),
        "store_issue": sql("SELECT id FROM store_documents WHERE notes='Fictional project store issue — training' AND deleted_at IS NULL"),
        "store_return": sql("SELECT id FROM store_documents WHERE notes='Fictional unused material returned — training' AND deleted_at IS NULL"),
        "supplier_return": sql("SELECT id FROM store_documents WHERE notes='Fictional material returned to supplier — training' AND deleted_at IS NULL"),
        "store_department": sql("SELECT id FROM store_documents WHERE notes='Fictional departmental store issue — training' AND deleted_at IS NULL"),
        "store_draft": sql("SELECT id FROM store_documents WHERE notes='Fictional store issue draft — training' AND deleted_at IS NULL"),
        "store_line": sql("SELECT l.id FROM store_document_items l JOIN store_documents d ON d.id=l.document_id WHERE d.notes='Fictional store issue draft — training' AND l.deleted_at IS NULL LIMIT 1"),
        "ipc": sql("SELECT id FROM progress_billings WHERE description='Fictional certified progress billing — training' AND deleted_at IS NULL"),
        "ipc_draft": sql("SELECT id FROM progress_billings WHERE description='Fictional progress billing draft — training' AND deleted_at IS NULL"),
        "ipc_submitted": sql("SELECT id FROM progress_billings WHERE description='Fictional submitted progress billing — training' AND deleted_at IS NULL"),
        "client_invoice": sql("SELECT id FROM client_invoices WHERE description='Fictional IPC client invoice — training' AND deleted_at IS NULL"),
        "collection": sql("SELECT id FROM receipts WHERE description='Fictional partial client collection — training' AND deleted_at IS NULL"),
        "collection_draft": sql("SELECT id FROM receipts WHERE description='Fictional collection draft — training' AND deleted_at IS NULL"),
        "custody": sql("SELECT id FROM custodies WHERE purpose='Fictional site transport advance — training' AND deleted_at IS NULL"),
        "custody_draft": sql("SELECT id FROM custodies WHERE purpose='Fictional employee advance draft — training' AND deleted_at IS NULL"),
        "custody_closed": sql("SELECT id FROM custodies WHERE purpose='Fictional fully settled advance — training' AND deleted_at IS NULL"),
        "custody_expense": sql("SELECT id FROM custody_settlements WHERE description='Fictional site transport expense receipts — training' AND deleted_at IS NULL"),
        "custody_return": sql("SELECT id FROM custody_settlements WHERE description='Fictional cash returned to the safe — training' AND deleted_at IS NULL"),
        "custody_settlement_draft": sql("SELECT id FROM custody_settlements WHERE description='Fictional settlement draft — training' AND deleted_at IS NULL"),
        "beneficiary": sql("SELECT id FROM beneficiaries WHERE notes='Fictional beneficiary — training' AND deleted_at IS NULL"),
        "transfer": sql("SELECT id FROM transfers WHERE purpose='Fictional supplier transfer — training' AND deleted_at IS NULL"),
        "internal_transfer": sql("SELECT id FROM transfers WHERE purpose='Fictional internal transfer — training' AND deleted_at IS NULL"),
        "transfer_draft": sql("SELECT id FROM transfers WHERE purpose='Fictional transfer draft — training' AND deleted_at IS NULL"),
        "cheque_book": sql("SELECT id FROM cheque_books WHERE reference='BOOK-DEMO-01' AND deleted_at IS NULL"),
        "issued_cheque": sql("SELECT id FROM cheques WHERE purpose='Fictional issued cheque — training' AND deleted_at IS NULL"),
        "cleared_cheque": sql("SELECT id FROM cheques WHERE purpose='Fictional cleared cheque — training' AND deleted_at IS NULL"),
        "received_cheque": sql("SELECT id FROM cheques WHERE purpose='Fictional received cheque — training' AND deleted_at IS NULL"),
        "draft_cheque": sql("SELECT id FROM cheques WHERE purpose='Fictional draft received cheque — training' AND deleted_at IS NULL"),
        "vendor_bill": sql("SELECT id FROM vendor_bills WHERE bill_no='FICTIONAL-INVOICE-01' AND deleted_at IS NULL"),
        "vendor_bill_draft": sql("SELECT id FROM vendor_bills WHERE bill_no='FICTIONAL-INVOICE-DRAFT' AND deleted_at IS NULL"),
        "payment_voucher": sql("SELECT id FROM payment_vouchers WHERE purpose='Fictional partial supplier payment — training' AND deleted_at IS NULL"),
        "payment_draft": sql("SELECT id FROM payment_vouchers WHERE purpose='Fictional payment draft — training' AND deleted_at IS NULL"),
        "payment_transfer": sql("SELECT id FROM payment_vouchers WHERE purpose='Fictional linked transfer voucher — training' AND deleted_at IS NULL"),
        "finance_safe": sql("SELECT id FROM finance_accounts WHERE code='SAFE-DEMO-01' AND deleted_at IS NULL"),
        "finance_adjustment": sql("SELECT id FROM account_adjustments WHERE reason='Fictional approved balance adjustment — training' AND deleted_at IS NULL"),
        "finance_draft": sql("SELECT id FROM account_adjustments WHERE reason='Fictional draft balance adjustment — training' AND deleted_at IS NULL"),
        "project": sql("SELECT id FROM projects WHERE code='46' AND deleted_at IS NULL"),
        "client": sql("SELECT id FROM clients WHERE name='Horizon Developments' AND deleted_at IS NULL"),
        "vendor": sql("SELECT id FROM vendors WHERE code='V-DEMO-01' AND deleted_at IS NULL"),
        "material": sql("SELECT id FROM materials WHERE code='W50-1001' AND deleted_at IS NULL"),
        "product": sql("SELECT id FROM products WHERE code='TYPE 103' AND deleted_at IS NULL"),
        "lead": sql("SELECT id FROM leads WHERE name LIKE 'Capital Towers%' AND deleted_at IS NULL"),
        "quotation": sql("SELECT q.id FROM quotations q JOIN leads l ON l.id=q.lead_id WHERE l.name LIKE 'Capital Towers%' AND q.deleted_at IS NULL"),
        "contract": sql("SELECT c.id FROM contracts c JOIN projects p ON p.id=c.project_id WHERE p.code='46' AND c.deleted_at IS NULL"),
        "budget": sql("SELECT b.id FROM project_budgets b JOIN projects p ON p.id=b.project_id WHERE p.code='46' AND b.deleted_at IS NULL"),
        "output": sql("SELECT r.id FROM project_items r JOIN projects p ON p.id=r.project_id WHERE p.code='46' AND r.item_code='TYPE 103' AND r.deleted_at IS NULL"),
        "output_unit": sql("SELECT u.id FROM project_item_units u JOIN project_items r ON r.id=u.project_item_id JOIN projects p ON p.id=r.project_id WHERE p.code='46' AND r.item_code='TYPE 103' AND u.deleted_at IS NULL ORDER BY u.serial LIMIT 1"),
        "stage": sql("SELECT s.id FROM project_stages s JOIN projects p ON p.id=s.project_id WHERE p.code='46' AND s.stage_key='production' AND s.deleted_at IS NULL"),
        "visit": sql("SELECT id FROM site_visits WHERE findings='Fictional training survey: verify first-floor openings before fabrication.' AND deleted_at IS NULL LIMIT 1"),
        "submittal": sql("SELECT id FROM submittals WHERE title='Capital Towers — facade shop drawings (training)' AND deleted_at IS NULL LIMIT 1"),
        "opening": sql("SELECT id FROM stock_openings WHERE reference='Fictional warehouse opening — training' AND deleted_at IS NULL LIMIT 1"),
        "purchase_request": sql("SELECT id FROM purchase_requests WHERE notes LIKE 'Fictional purchase request — training.%' AND deleted_at IS NULL LIMIT 1"),
        "request_draft": sql("SELECT id FROM purchase_requests WHERE notes='Fictional stock-check practice request — training' AND deleted_at IS NULL LIMIT 1"),
        "request_draft_line": sql("SELECT l.id FROM purchase_request_items l JOIN purchase_requests r ON r.id=l.request_id WHERE r.notes='Fictional stock-check practice request — training' AND l.deleted_at IS NULL LIMIT 1"),
        "request_line": sql("SELECT l.id FROM purchase_request_items l JOIN purchase_requests r ON r.id=l.request_id WHERE r.notes LIKE 'Fictional purchase request — training.%' AND l.deleted_at IS NULL ORDER BY l.line_no LIMIT 1"),
        "purchase_order": sql("SELECT id FROM purchase_orders WHERE notes='Fictional purchase order approved — training' AND deleted_at IS NULL LIMIT 1"),
        "receipt": sql("SELECT id FROM goods_receipts WHERE notes='Fictional partial goods receipt — training' AND deleted_at IS NULL LIMIT 1"),
        "receipt_draft": sql("SELECT id FROM goods_receipts WHERE notes='Fictional receipt draft — training' AND deleted_at IS NULL LIMIT 1"),
        "receipt_line": sql("SELECT l.id FROM goods_receipt_items l JOIN goods_receipts r ON r.id=l.grn_id WHERE r.notes='Fictional receipt draft — training' AND r.deleted_at IS NULL LIMIT 1"),
        "adjustment": sql("SELECT id FROM stock_adjustments WHERE reason='Fictional approved stock correction — training' AND deleted_at IS NULL LIMIT 1"),
        "adjustment_draft": sql("SELECT id FROM stock_adjustments WHERE reason='Fictional draft stock correction — training' AND deleted_at IS NULL LIMIT 1"),
        "purchase_order_draft": sql("SELECT id FROM purchase_orders WHERE notes='Fictional purchase order draft — training' AND deleted_at IS NULL LIMIT 1"),
        "rfq": sql("SELECT id FROM rfqs WHERE notes LIKE 'Fictional glass RFQ — training.%' AND deleted_at IS NULL LIMIT 1"),
        "supplier_quote": sql("SELECT q.id FROM vendor_quotations q JOIN rfqs r ON r.id=q.rfq_id WHERE r.notes LIKE 'Fictional glass RFQ — training.%' AND q.number='FICTIONAL-GLASS-1' AND q.deleted_at IS NULL LIMIT 1"),
        "supplier_draft": sql("SELECT q.id FROM vendor_quotations q JOIN rfqs r ON r.id=q.rfq_id WHERE r.notes LIKE 'Fictional glass RFQ — training.%' AND q.number='FICTIONAL-GLASS-3' AND q.deleted_at IS NULL LIMIT 1"),
        "warehouse": sql("SELECT id FROM warehouses WHERE name='Main factory store' AND deleted_at IS NULL LIMIT 1"),
        "reservation": sql("SELECT id FROM stock_reservations WHERE reason='Fictional allocation for Capital Towers training MTO' LIMIT 1"),
        "mto": sql("SELECT id FROM mtos WHERE boq_ref='Fictional facade takeoff — training' AND deleted_at IS NULL LIMIT 1"),
        "approval": sql("SELECT id FROM approvals WHERE type='quotation' AND status='pending' ORDER BY id DESC LIMIT 1"),
        "user": sql("SELECT id FROM users WHERE username='y.mostafa'"),
        "role": sql("SELECT id FROM roles WHERE slug='project_manager'"),
    }

    # (name, path, user, action, full_page)
    def open_filters(page):
        page.click("button[data-bs-toggle=collapse]:has-text('Filters')")
        page.wait_for_timeout(400)

    def open_export(page):
        page.click("button:has-text('Export')")
        page.wait_for_timeout(300)

    def search_suggest(page):
        page.fill(".app-search input", "Capital")
        page.wait_for_timeout(900)

    def import_preview(page):
        page.set_input_files("input[type=file]", str(OUT.parent / "samples" / "clients-with-errors.xlsx"))
        page.click("button:has-text('Check file')")
        settle(page)

    def transfer_autofill(page):
        page.evaluate("document.querySelector('[name=destination]').tomselect.setValue('beneficiary')")
        page.evaluate("document.querySelector('[name=beneficiary_id]').tomselect.setValue(" + repr(ids["beneficiary"]) + ")")
        assert page.input_value('[name=preview_account]') == 'DEMO-SUPPLIER-001'
        assert not page.locator('[name=to_account_id]').is_visible()

    ids.update({
        "finance_contract": sql("SELECT id FROM contracts WHERE number='DEMO-FINANCE-CONTRACT'"),
        "finance_ipc": sql("SELECT id FROM progress_billings WHERE description='Fictional first milestone certificate — training only' AND deleted_at IS NULL"),
        "finance_advance": sql("SELECT id FROM customer_advances WHERE reference='DEMO-FINANCE-ADVANCE'"),
        "finance_custody": sql("SELECT id FROM custodies WHERE purpose='Fictional no-login representative advance — training only' AND deleted_at IS NULL"),
        "finance_statement": sql("SELECT id FROM treasury_statements WHERE description LIKE 'Fictional statement draft — training only.%'"),
    })
    shots = [
        ("233-finance-analytics", "/accounting/setup/analytics", ADMIN, None, False),
        ("234-finance-priced-contract", f"/contracts/{ids['finance_contract']}", ADMIN, None, True),
        ("235-finance-priced-ipc", f"/finance/ipcs/{ids['finance_ipc']}", ADMIN, None, True),
        ("236-finance-customer-advance", f"/finance/customer-advances/{ids['finance_advance']}", ADMIN, None, False),
        ("237-finance-party-custody", f"/finance/custodies/{ids['finance_custody']}", ADMIN, None, True),
        ("238-finance-statement", f"/finance/statements/{ids['finance_statement']}", ADMIN, None, True),
        ("239-finance-profit-loss", "/accounting/reports/profit-loss", ADMIN, None, True),
        ("232-client-without-subclients", f"/clients/{ids['client_leaf']}", ADMIN, None, True),
        ("231-workflow-sales-handoff", "/leads/create", ("wf.sales@aluadams.local", "Workflow#2026test"), lambda page: (page.fill("input[name=name]", "Fictional Sales to Estimation handoff"), page.fill("input[name=client_snapshot]", "Fictional workflow client"), page.eval_on_selector("select[name=estimator_user_id]", "(el, value) => el.tomselect.setValue(value)", ids["workflow_estimator"])), True),
        ("229-workflow-mto-links", f"/material-takeoffs/{ids['workflow_mto']}", ADMIN, None, True),
        ("230-workflow-pickup", f"/purchase-orders/{ids['pickup_order']}", ADMIN, None, True),
        ("212-employee-register", "/employees", ADMIN, None, True),
        ("213-employee-create", "/employees/create", ADMIN, None, True),
        ("214-employee-detail", f"/employees/{ids['employee']}", ADMIN, None, True),
        ("215-employment-create", f"/employees/{ids['employee']}/contracts/create", ADMIN, None, True),
        ("216-employment-draft", f"/employment-contracts/{ids['employment_draft']}", ADMIN, None, True),
        ("217-employment-signed", f"/employment-contracts/{ids['employment_signed']}", ADMIN, None, True),
        ("218-employee-import", "/import/employees", ADMIN, None, True),
        ("219-clearance-register", "/resignations", ADMIN, None, True),
        ("220-clearance-create", f"/employees/{ids['employee']}/resignation/create", ADMIN, None, True),
        ("221-clearance-draft", f"/resignations/{ids['exit_draft']}", ("demo.exit.finance", DEMO_PASSWORD), None, True),
        ("222-clearance-pending", f"/resignations/{ids['exit_pending']}", ADMIN, None, True),
        ("223-clearance-complete", f"/resignations/{ids['exit_cleared']}", ADMIN, None, True),
        ("224-people-activity", f"/people-activity?f[actor]={ids['activity_finance']}&f[entity]=resignation", ("demo.exit.hr", DEMO_PASSWORD), None, True),
        ("225-role-dashboard-hr", "/", ("demo.exit.hr", DEMO_PASSWORD), None, True),
        ("226-operational-kpis", "/reports/kpis", ADMIN, None, True),
        ("227-operational-kpis-hr", "/reports/kpis?area=hr", ("demo.exit.hr", DEMO_PASSWORD), None, True),
        ("228-role-dashboard-finance", "/", ("demo.exit.finance", DEMO_PASSWORD), None, True),
        ("203-site-work-register", "/site-work", ADMIN, None, True),
        ("204-site-work-create", "/site-work/create", ADMIN, None, True),
        ("205-site-work-draft", f"/site-work/{ids['site_draft']}", ADMIN, None, True),
        ("206-site-work-active", f"/site-work/{ids['site_active']}", ADMIN, None, True),
        ("207-site-work-installation", f"/site-work/{ids['site_installation']}", ADMIN, None, True),
        ("208-site-work-handover", f"/site-work/{ids['site_handover']}", ADMIN, None, True),
        ("209-site-work-final-draft", f"/site-work/{ids['site_final']}", ADMIN, None, True),
        ("210-site-work-physical-unit", f"/output-units/{ids['site_unit']}", ADMIN, None, True),
        ("211-site-work-import", "/import/site_work_units", ADMIN, None, True),
        ("194-delivery-register", "/delivery-notes", ADMIN, None, True),
        ("195-delivery-create", "/delivery-notes/create", ADMIN, None, True),
        ("196-delivery-draft", f"/delivery-notes/{ids['delivery_draft']}", ADMIN, None, True),
        ("197-delivery-dispatched", f"/delivery-notes/{ids['delivery']}", ADMIN, None, True),
        ("198-delivery-receiving", f"/delivery-notes/{ids['delivery']}/receive", ADMIN, None, True),
        ("199-delivery-accepted", f"/site-receipts/{ids['delivery_accepted']}", ADMIN, None, True),
        ("200-delivery-dispute", f"/site-receipts/{ids['delivery_disputed']}", ADMIN, None, True),
        ("201-delivery-resolution", f"/site-receipts/{ids['delivery_resolution']}", ADMIN, None, True),
        ("202-delivery-unit", f"/output-units/{ids['delivery_unit']}", ADMIN, None, True),
        ("184-production-register", "/production", ADMIN, None, True),
        ("185-production-assign", f"/production/assign?work_order_id={ids['work_order']}&line_id={ids['production_assignment_line']}", ADMIN, None, True),
        ("186-production-planned", f"/production/{ids['production_planned']}", ADMIN, None, True),
        ("187-production-active", f"/production/{ids['production_active']}", ADMIN, None, True),
        ("188-production-ready", f"/production/{ids['production_ready']}", ADMIN, None, True),
        ("189-production-labels", f"/production/labels?work_order_id={ids['production_wo']}", ADMIN, None, True),
        ("190-production-label-batch", f"/production/label-batches/{ids['production_batch']}", ADMIN, None, True),
        ("191-production-import", "/import/production_assignments", ADMIN, None, True),
        ("192-production-work-order", f"/work-orders/{ids['production_wo']}", ADMIN, None, True),
        ("193-production-physical-unit", f"/output-units/{ids['production_physical_unit']}", ADMIN, None, True),
        ("173-fabrication-register", "/fabrication-documents", ADMIN, None, False),
        ("174-product-cut-rule", f"/products/{ids['product']}/cut-rules/create", ADMIN, None, True),
        ("175-cutting-create", f"/fabrication-documents/create?work_order_id={ids['work_order']}", ADMIN, None, True),
        ("176-cutting-draft", f"/fabrication-documents/{ids['cutting_draft']}", ADMIN, None, True),
        ("177-cutting-approved", f"/fabrication-documents/{ids['cutting']}", ADMIN, None, True),
        ("178-cutting-optimization", f"/fabrication-documents/{ids['cutting']}/optimization", ADMIN, None, True),
        ("179-glass-order-create", f"/fabrication-documents/create?kind=glass&work_order_id={ids['glass_work_order']}", ADMIN, None, True),
        ("180-glass-order-approved", f"/fabrication-documents/{ids['glass']}", ADMIN, None, True),
        ("181-glass-order-piece", f"/fabrication-documents/{ids['glass_draft']}/pieces/create", ADMIN, None, True),
        ("182-fabrication-import", "/import/fabrication_pieces", ADMIN, None, True),
        ("183-product-cut-rule-import", "/import/product_cut_rules", ADMIN, None, True),
        ("164-indents", "/material-indents", ADMIN, None, False),
        ("165-indent-create", f"/material-indents/create?work_order_id={ids['indent_work_order']}", ADMIN, None, True),
        ("166-indent-draft", f"/material-indents/{ids['indent_draft']}", ADMIN, None, True),
        ("167-indent-quantity", f"/material-indents/{ids['indent_draft']}/materials/{ids['indent_line']}/edit", ADMIN, None, True),
        ("168-indent-approved", f"/material-indents/{ids['indent']}", ADMIN, None, True),
        ("169-indent-store-issue", f"/store-documents/{ids['indent_issue']}", ADMIN, None, True),
        ("170-indent-store-return", f"/store-documents/{ids['indent_return']}", ADMIN, None, True),
        ("171-indent-import", "/import/indent_quantities", ADMIN, None, True),
        ("172-indent-work-order", f"/work-orders/{ids['indent_work_order']}", ADMIN, None, True),
        ("158-work-orders", "/work-orders", ADMIN, None, False),
        ("159-work-order-create", f"/work-orders/create?project_id={ids['project']}", ADMIN, None, True),
        ("160-work-order-approved", f"/work-orders/{ids['work_order']}", ADMIN, None, True),
        ("161-work-order-draft", f"/work-orders/{ids['work_order_draft']}", ADMIN, None, True),
        ("162-work-order-output", f"/work-orders/{ids['work_order_draft']}/outputs/create", ADMIN, None, False),
        ("163-work-order-import", "/import/work_order_outputs", ADMIN, None, False),
        ("150-processing-list", "/external-processing", ("h.ibrahim", DEMO_PASSWORD), None, True),
        ("151-processing-create", "/external-processing/create", ("h.ibrahim", DEMO_PASSWORD), None, True),
        ("152-processing-pair", f"/external-processing/{ids['processing_draft']}/lines/{ids['processing_line']}/edit", ("h.ibrahim", DEMO_PASSWORD), None, False),
        ("153-processing-outstanding", f"/external-processing/{ids['processing']}", ("h.ibrahim", DEMO_PASSWORD), None, True),
        ("154-processing-return", f"/processing-returns/{ids['processing_return']}", ("h.ibrahim", DEMO_PASSWORD), None, True),
        ("155-processing-return-draft", f"/processing-returns/{ids['processing_return_draft']}/edit", ("h.ibrahim", DEMO_PASSWORD), None, False),
        ("156-processing-completed", f"/external-processing/{ids['processing_complete']}", ("h.ibrahim", DEMO_PASSWORD), None, True),
        ("157-processing-import", "/import/processing_material_pairs", ("h.ibrahim", DEMO_PASSWORD), None, False),
        ("142-store-vouchers-list", "/store-documents", ("n.kamal", DEMO_PASSWORD), None, True),
        ("143-store-vouchers-create", "/store-documents/create", ("n.kamal", DEMO_PASSWORD), None, True),
        ("144-store-vouchers-issue", f"/store-documents/{ids['store_issue']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("145-store-vouchers-return", f"/store-documents/{ids['store_return']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("146-store-vouchers-supplier-return", f"/store-documents/{ids['supplier_return']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("147-store-vouchers-department", f"/store-documents/{ids['store_department']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("148-store-vouchers-quantity", f"/store-documents/{ids['store_draft']}/lines/{ids['store_line']}/edit", ("n.kamal", DEMO_PASSWORD), None, False),
        ("149-store-vouchers-import", "/import/store_document_quantities", ("n.kamal", DEMO_PASSWORD), None, False),
        ("136-finance-reports", "/finance/reports", ("r.samir", DEMO_PASSWORD), None, True),
        ("137-finance-reconciliation", "/finance/reports/accounts", ("r.samir", DEMO_PASSWORD), None, True),
        ("138-finance-cash-movements", "/finance/reports/cash", ("r.samir", DEMO_PASSWORD), None, True),
        ("139-finance-payables-aging", "/finance/reports/payables", ("r.samir", DEMO_PASSWORD), None, True),
        ("140-finance-receivables-aging", "/finance/reports/receivables", ("r.samir", DEMO_PASSWORD), None, True),
        ("141-finance-advances-aging", "/finance/reports/advances", ("r.samir", DEMO_PASSWORD), None, True),
        ("99-transfers-beneficiaries", "/finance/beneficiaries", ("r.samir", DEMO_PASSWORD), None, True),
        ("100-transfers-beneficiary", f"/finance/beneficiaries/{ids['beneficiary']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("101-transfers-new-beneficiary", "/finance/beneficiaries/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("102-transfers-list", "/finance/transfers", ("r.samir", DEMO_PASSWORD), None, True),
        ("103-transfers-order", f"/finance/transfers/{ids['transfer']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("104-transfers-internal", f"/finance/transfers/{ids['internal_transfer']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("105-transfers-draft", f"/finance/transfers/{ids['transfer_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("106-transfers-new", "/finance/transfers/create", ("r.samir", DEMO_PASSWORD), transfer_autofill, True),
        ("01-login", "/login", None, None, False),
        ("02-dashboard", "/", ADMIN, None, False),
        ("230-sidebar-expanded", "/", ADMIN, lambda page: page.locator('[data-nav-group="projects"]').evaluate('(el) => el.open = true'), False),
        ("231-sidebar-collapsed", "/", ADMIN, lambda page: page.locator('[data-sidebar-toggle]').click(), False),
        ("03-search-suggest", "/", ADMIN, search_suggest, False),
        ("04-list-projects", "/projects", ADMIN, None, False),
        ("05-list-filters", "/projects", ADMIN, open_filters, False),
        ("06-list-export", "/projects", ADMIN, open_export, False),
        ("07-project-detail", f"/projects/{ids['project']}", ADMIN, None, True),
        ("08-clients-list", "/clients", ADMIN, None, False),
        ("09-client-detail", f"/clients/{ids['client']}", ADMIN, None, True),
        ("10-vendor-detail", f"/vendors/{ids['vendor']}", ADMIN, None, True),
        ("11-contacts-list", "/contacts", ADMIN, None, False),
        ("12-materials-list", "/materials", ADMIN, None, False),
        ("13-material-detail", f"/materials/{ids['material']}", ADMIN, None, True),
        ("14-product-detail", f"/products/{ids['product']}", ADMIN, None, True),
        ("15-assets-list", "/asset-register", ADMIN, None, False),
        ("16-leads-list", "/leads", ADMIN, None, False),
        ("17-lead-detail", f"/leads/{ids['lead']}", ADMIN, None, True),
        ("18-quotation-detail", f"/quotations/{ids['quotation']}", ADMIN, None, True),
        ("19-contract-detail", f"/contracts/{ids['contract']}", ADMIN, None, True),
        ("20-budget-detail", f"/budgets/{ids['budget']}", ADMIN, None, True),
        ("21-approvals-inbox", "/approvals", ("s.nabil", DEMO_PASSWORD), None, False),
        ("22-approval-detail", f"/approvals/{ids['approval']}", ("s.nabil", DEMO_PASSWORD), None, True),
        ("23-notifications", "/notifications", ("k.fawzy", DEMO_PASSWORD), None, False),
        ("24-alarms", "/alarms", ADMIN, None, False),
        ("25-users-list", "/users", ADMIN, None, False),
        ("26-user-detail", f"/users/{ids['user']}", ADMIN, None, True),
        ("27-role-matrix", f"/roles/{ids['role']}", ADMIN, None, False),
        ("28-settings", "/settings", ADMIN, None, False),
        ("29-lookups", "/settings/lookups", ADMIN, None, False),
        ("30-audit-log", "/audit", ADMIN, None, False),
        ("31-import-start", "/import/clients", ADMIN, None, False),
        ("32-import-preview", "/import/clients", ADMIN, import_preview, True),
        ("33-notification-preferences", "/account/notifications", ADMIN, None, False),
        ("37-output-items", "/project-outputs", ADMIN, None, False),
        ("38-output-detail", f"/project-outputs/{ids['output']}", ADMIN, None, True),
        ("39-output-units", f"/output-units?f[item_id]={ids['output']}", ADMIN, None, False),
        ("40-output-unit-detail", f"/output-units/{ids['output_unit']}", ADMIN, None, True),
        ("41-output-estimates", f"/output-estimates?f[project_id]={ids['project']}", ADMIN, None, False),
        ("74-receiving-list", "/goods-receipts", ADMIN, None, False),
        ("75-receiving-detail", f"/goods-receipts/{ids['receipt']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("76-receiving-create", "/goods-receipts/create", ("n.kamal", DEMO_PASSWORD), None, False),
        ("77-receiving-quantities", f"/goods-receipts/{ids['receipt_draft']}/lines/{ids['receipt_line']}/edit", ("n.kamal", DEMO_PASSWORD), None, False),
        ("78-receiving-corrections", "/stock-corrections", ADMIN, None, False),
        ("79-receiving-count", f"/stock-corrections/{ids['adjustment']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("80-receiving-count-draft", f"/stock-corrections/{ids['adjustment_draft']}/edit", ("n.kamal", DEMO_PASSWORD), None, False),
        ("81-receiving-reconciliation", "/warehouse-stock/reconciliation", ADMIN, None, False),
        ("124-ipc-list", "/finance/ipcs", ("r.samir", DEMO_PASSWORD), None, True),
        ("125-ipc-create", "/finance/ipcs/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("126-ipc-certified", f"/finance/ipcs/{ids['ipc']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("127-ipc-client-decision", f"/finance/ipcs/{ids['ipc_submitted']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("128-ipc-draft", f"/finance/ipcs/{ids['ipc_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("129-client-invoice-list", "/finance/invoices", ("r.samir", DEMO_PASSWORD), None, True),
        ("130-client-invoice", f"/finance/invoices/{ids['client_invoice']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("131-client-invoice-create", "/finance/invoices/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("132-collection-list", "/finance/receipts", ("r.samir", DEMO_PASSWORD), None, True),
        ("133-collection", f"/finance/receipts/{ids['collection']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("134-collection-create", f"/finance/receipts/create?invoice={ids['client_invoice']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("135-collection-draft", f"/finance/receipts/{ids['collection_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("115-custody-list", "/finance/custodies", ("r.samir", DEMO_PASSWORD), None, True),
        ("116-custody-detail", f"/finance/custodies/{ids['custody']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("117-custody-create", "/finance/custodies/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("118-custody-draft", f"/finance/custodies/{ids['custody_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("119-custody-settlements", "/finance/custodies/settlements", ("r.samir", DEMO_PASSWORD), None, True),
        ("120-custody-expense", f"/finance/custodies/{ids['custody']}/settlements/{ids['custody_expense']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("121-custody-return", f"/finance/custodies/{ids['custody']}/settlements/{ids['custody_return']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("122-custody-settlement-draft", f"/finance/custodies/{ids['custody']}/settlements/{ids['custody_settlement_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("123-custody-closed", f"/finance/custodies/{ids['custody_closed']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("107-bills-list", "/finance/bills", ("r.samir", DEMO_PASSWORD), None, True),
        ("108-bills-detail", f"/finance/bills/{ids['vendor_bill']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("109-bills-create", "/finance/bills/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("110-bills-draft", f"/finance/bills/{ids['vendor_bill_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("111-payments-list", "/finance/vouchers", ("r.samir", DEMO_PASSWORD), None, True),
        ("112-payments-detail", f"/finance/vouchers/{ids['payment_voucher']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("113-payments-draft", f"/finance/vouchers/{ids['payment_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("114-payments-linked-transfer", f"/finance/vouchers/{ids['payment_transfer']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("82-finance-accounts", "/finance/accounts", ("r.samir", DEMO_PASSWORD), None, True),
        ("83-finance-account", f"/finance/accounts/{ids['finance_safe']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("84-finance-create", "/finance/accounts/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("85-finance-banks", "/finance/banks", ("r.samir", DEMO_PASSWORD), None, True),
        ("86-finance-adjustments", "/finance/adjustments", ("r.samir", DEMO_PASSWORD), None, True),
        ("87-finance-adjustment", f"/finance/adjustments/{ids['finance_adjustment']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("88-finance-draft", f"/finance/adjustments/{ids['finance_draft']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("89-finance-ledger", "/finance/ledger", ("r.samir", DEMO_PASSWORD), None, True),
        ("90-cheques-list", "/finance/cheques", ("r.samir", DEMO_PASSWORD), None, True),
        ("91-cheques-books", "/finance/cheque-books", ("r.samir", DEMO_PASSWORD), None, True),
        ("92-cheques-book", f"/finance/cheque-books/{ids['cheque_book']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("93-cheques-issued", f"/finance/cheques/{ids['issued_cheque']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("94-cheques-received", f"/finance/cheques/{ids['received_cheque']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("95-cheques-cleared", f"/finance/cheques/{ids['cleared_cheque']}", ("r.samir", DEMO_PASSWORD), None, True),
        ("96-cheques-draft", f"/finance/cheques/{ids['draft_cheque']}/edit", ("r.samir", DEMO_PASSWORD), None, True),
        ("97-cheques-new-book", "/finance/cheque-books/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("98-cheques-new", "/finance/cheques/create", ("r.samir", DEMO_PASSWORD), None, True),
        ("68-purchase-order-list", "/purchase-orders", ADMIN, None, False),
        ("69-purchase-order-detail", f"/purchase-orders/{ids['purchase_order']}", ADMIN, None, True),
        ("70-purchase-order-create", "/purchase-orders/create", ADMIN, None, False),
        ("71-purchase-order-draft", f"/purchase-orders/{ids['purchase_order_draft']}", ADMIN, None, True),
        ("72-purchase-order-warehouse", f"/purchase-orders/{ids['purchase_order']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("73-purchase-order-edit", f"/purchase-orders/{ids['purchase_order_draft']}/edit", ADMIN, None, False),
        ("61-rfq-list", "/rfqs", ADMIN, None, False),
        ("62-rfq-detail", f"/rfqs/{ids['rfq']}", ADMIN, None, True),
        ("63-rfq-create", "/rfqs/create", ADMIN, None, False),
        ("64-rfq-comparison", f"/rfqs/{ids['rfq']}/comparison", ADMIN, None, True),
        ("65-rfq-supplier-response", f"/rfqs/{ids['rfq']}/quotations/{ids['supplier_quote']}", ADMIN, None, True),
        ("66-rfq-draft-response", f"/rfqs/{ids['rfq']}/quotations/{ids['supplier_draft']}", ADMIN, None, True),
        ("67-rfq-comparison-restricted", f"/rfqs/{ids['rfq']}/comparison", ("m.adel", DEMO_PASSWORD), None, True),
        ("55-purchase-request-list", "/purchase-requests", ADMIN, None, False),
        ("56-purchase-request-detail", f"/purchase-requests/{ids['purchase_request']}", ADMIN, None, True),
        ("57-purchase-request-create", "/purchase-requests/create", ADMIN, None, False),
        ("58-purchase-request-warehouse", f"/purchase-requests/{ids['purchase_request']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("59-purchase-request-stock-check", f"/purchase-requests/{ids['request_draft']}/stock-check?warehouse_id={ids['warehouse']}", ("n.kamal", DEMO_PASSWORD), None, True),
        ("60-purchase-request-line-estimate", f"/purchase-requests/{ids['request_draft']}/lines/{ids['request_draft_line']}/edit", ADMIN, None, True),
        ("50-stock-balances", "/warehouse-stock", ADMIN, None, False),
        ("51-stock-opening", f"/warehouse-stock/openings/{ids['opening']}", ADMIN, None, True),
        ("52-stock-reservations", "/warehouse-stock/reservations", ADMIN, None, False),
        ("53-stock-reservation-detail", f"/warehouse-stock/reservations/{ids['reservation']}", ADMIN, None, True),
        ("54-stock-movements", "/warehouse-stock/movements", ADMIN, None, False),
        ("48-mto-list", "/material-takeoffs", ADMIN, None, False),
        ("49-mto-detail", f"/material-takeoffs/{ids['mto']}", ADMIN, None, True),
        ("43-technical-office", f"/technical-visits?f[project_id]={ids['project']}", ADMIN, None, False),
        ("44-technical-visits", f"/technical-visits?f[project_id]={ids['project']}", ADMIN, None, False),
        ("45-technical-visit-detail", f"/technical-visits/{ids['visit']}", ADMIN, None, True),
        ("46-technical-submittals", f"/technical-submittals?f[project_id]={ids['project']}", ADMIN, None, False),
        ("47-technical-submittal-detail", f"/technical-submittals/{ids['submittal']}", ADMIN, None, True),
        ("42-stage-detail", f"/project-stages/{ids['stage']}", ADMIN, None, True),
        ("34-limited-user-dashboard", "/", ("n.kamal", DEMO_PASSWORD), None, False),
    ]

    with sync_playwright() as p:
        browser = p.chromium.launch(channel=os.environ.get("SCREENSHOT_BROWSER_CHANNEL") or None)
        desktop = browser.new_context(viewport={"width": 1440, "height": 900}, color_scheme="light")
        page = desktop.new_page()
        page.add_init_script("Object.keys(localStorage).filter(key => key.startsWith('aluadams.sidebar.')).forEach(key => localStorage.removeItem(key))")
        current = "none"
        for name, path, user, action, full in shots:
            if only and not any(part in name for part in only.split(",")):
                continue
            who = user[0] if user else None
            if who != current:
                page.context.clear_cookies()
                if user:
                    login(page, *user)
                current = who
            response = page.goto(BASE + path)
            if response is None or response.status >= 400:
                raise RuntimeError(f"Screenshot page failed: {path}")
            settle(page)
            if action:
                action(page)
                settle(page)
            page.screenshot(path=str(OUT / f"{name}.png"), full_page=full)
            print("saved", name)

        if not only or "mobile" in only:
            phone = browser.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2, color_scheme="light")
            mp = phone.new_page()
            login(mp, *ADMIN)
            mp.goto(f"{BASE}/projects")
            settle(mp)
            mp.screenshot(path=str(OUT / "35-mobile-list.png"))
            mp.click("[data-sidebar-toggle]")
            mp.wait_for_timeout(400)
            mp.screenshot(path=str(OUT / "36-mobile-menu.png"))
            print("saved mobile")
        browser.close()


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "")
