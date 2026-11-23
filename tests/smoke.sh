#!/usr/bin/env bash
# Smoke test: signs in and opens every main page + list endpoint, expecting HTTP 200 and no PHP errors.
# Usage: tests/smoke.sh [username] [password] [base_url]
set -uo pipefail
USER=${1:-admin}; PASS=${2:-'AluAdams#2026x'}; BASE=${3:-http://localhost:8090}
JAR=$(mktemp); trap 'rm -f "$JAR"' EXIT
token() { grep -o 'name="_token" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }

T=$(curl -s -c "$JAR" -b "$JAR" "$BASE/login" | token)
curl -s -c "$JAR" -b "$JAR" -o /dev/null --data-urlencode "_token=$T" --data-urlencode "login=$USER" --data-urlencode "password=$PASS" "$BASE/login"

fail=0
check() {
  local path=$1 expect=${2:-200}
  local body code
  body=$(curl -s -b "$JAR" -w '\n%{http_code}' -H "${3:-X-Smoke: 1}" "$BASE$path")
  code=${body##*$'\n'}
  if [[ "$code" != "$expect" ]] || grep -qE 'Fatal error|Warning:|Notice:|Uncaught' <<<"$body"; then
    echo "FAIL $code $path"; fail=1
  else
    echo "ok   $code $path"
  fi
}
for p in /finance/customer-advances /finance/customer-advances/create /finance/statements /finance/statements/create /accounting/setup/analytics /accounting/setup/analytics/create /accounting/setup/parties /accounting/setup/parties/create /accounting/setup/journals /accounting/setup/journals/create /accounting/reports/analytic-ledger /accounting/reports/partner-statement /accounting/reports/journal-summary /finance/guarantees /finance/guarantees/create /accounting /accounting/journals/create /accounting/accounts /accounting/accounts/create /accounting/reports /accounting/reports/trial-balance /accounting/reports/profit-loss /accounting/reports/balance-sheet /accounting/reports/partner-ledger /accounting/lines /accounting/exceptions /import/gl_accounts /import/journal_lines /people-activity /reports/kpis /resignations /employees /employees/create /import/employees / /users /users/create /users/1 /roles /roles/1 /settings "/settings?group=security" "/settings?group=numbering" \
         /ip-whitelist /audit /alarms /system/jobs /notifications /account/notifications /account/password \
         /approvals /import /import/users /vendors /vendors/create /contacts /contacts/create /import/vendors /import/contacts /clients /clients/create /import/clients /materials /materials/create /import/materials /import/material_vendors /products /products/create /import/products /import/product_bom /asset-register /asset-register/create /import/assets /projects /projects/create /import/projects /import/project_zones /import/project_members /finance/ipcs /finance/ipcs/create /finance/invoices /finance/invoices/create /finance/receipts /finance/receipts/create /import/ipcs_drafts /import/invoices_drafts /import/receipts_drafts /finance/custodies /finance/custodies/create /finance/custodies/settlements /import/custody_drafts /import/custody_settlement_drafts /finance/bills /finance/bills/create /finance/vouchers /finance/vouchers/create /import/bills_drafts /import/vouchers_drafts /finance/transfers /finance/transfers/create /finance/beneficiaries /finance/beneficiaries/create /import/transfer_drafts /finance/cheques /finance/cheques/create /finance/cheque-books /finance/cheque-books/create /import/received_cheques /finance/accounts /finance/accounts/create /finance/banks /finance/banks/create /finance/adjustments /finance/adjustments/create /finance/reports /finance/reports/cash /finance/reports/accounts /finance/reports/payables /finance/reports/receivables /finance/reports/advances /finance/ledger /import/finance_accounts /site-work /site-work/create /import/site_work_units /delivery-notes /delivery-notes/create /import/delivery_units /production /production/assign /production/labels /import/production_assignments /fabrication-documents /fabrication-documents/create /import/fabrication_pieces /import/product_cut_rules /material-indents /material-indents/create /import/indent_quantities /work-orders /work-orders/create /import/work_order_outputs /external-processing /external-processing/create /import/processing_material_pairs /store-documents /store-documents/create /import/store_document_quantities /goods-receipts /goods-receipts/create /stock-corrections /stock-corrections/create /warehouse-stock/reconciliation /import/goods_receipt_items /purchase-orders /purchase-orders/create /import/purchase_order_headers /rfqs /rfqs/create /import/supplier_quote_lines /purchase-requests /purchase-requests/create /import/purchase_request_lines /warehouse-stock /warehouse-stock/openings /warehouse-stock/openings/create /warehouse-stock/movements /warehouse-stock/reservations /warehouse-stock/reservations/create /import/stock_opening_items /material-takeoffs /material-takeoffs/create /import/mto_items /technical-visits /technical-visits/create /technical-submittals /technical-submittals/create /import/site_visits /import/submittals /project-outputs /project-outputs/create /output-units /output-estimates /import/project_items /project-stages /project-stages/create /import/project_stages /budgets /budgets/create /import/budget_lines /contracts /contracts/create /leads /leads/create /quotations /import/leads /import/quotation_items "/search?q=admin"; do
  check "$p"
done
for l in customer_advances treasury_statements letters_of_guarantee gl_journal_entries gl_accounts gl_lines gl_exceptions people_activity resignations employees employee_contracts site_work_records site_work_units delivery_notes delivery_units delivery_receipts production_units production_logs production_label_batches fabrication_plans fabrication_plan_items product_cut_rules material_indents material_indent_items work_orders work_order_items users roles audit approvals vendors contacts clients materials material_vendors products product_bom assets asset_maintenance projects project_zones project_members leads quotations quotation_items contracts contract_extensions budgets budget_lines budget_extensions budget_consumption project_stages project_items project_item_units output_estimates site_visits site_measurements submittals mtos mto_items stock_balances stock_movements stock_openings stock_reservations stock_opening_items purchase_requests purchase_request_items rfqs rfq_items supplier_quotations supplier_quotation_items purchase_orders purchase_order_items processing_orders processing_order_lines processing_receipts store_documents store_document_items goods_receipts goods_receipt_items stock_adjustments finance_accounts banks account_adjustments account_ledger cheques cheque_books transfers beneficiaries vendor_bills payment_vouchers custodies custody_settlements progress_billings client_invoices receipts finance_report_cash finance_report_accounts finance_report_payables finance_report_receivables finance_report_advances; do
  check "/lists/$l/data?draw=1&start=0&length=5" 200 "X-Requested-With: XMLHttpRequest"
done
check /settings/lookups
for lookup in departments units finishes systems material_categories asset_categories warehouses; do
  check "/settings/lookups/$lookup"
  check "/settings/lookups/$lookup/create"
  check "/lists/lookups_$lookup/data?draw=1&start=0&length=5" 200 "X-Requested-With: XMLHttpRequest"
  check "/import/lookups_$lookup"
done
check "/search/suggest?q=adm" 200 "X-Requested-With: XMLHttpRequest"
check "/notifications/unread-count" 200 "X-Requested-With: XMLHttpRequest"
check /does-not-exist 404
exit $fail
