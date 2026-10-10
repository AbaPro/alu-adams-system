# Factory and site indents (Phase 5.2)

Migration 0035 implements `material_indents` and immutable copied `material_indent_items`, plus nullable
store header/line FKs. Access from Work orders and Store issues; fallback sidebar only if both are absent.

A current approved work order and one approved PR from a linked current approved MTO supply project, warehouse,
material, stock unit, category and dimensions. Qty starts zero; zero omits. Quantities are total stock units,
never multiplied by locations. Two independent review steps approve the plan without posting stock/cost.
Optional supporting papers freeze at review. Rejection/withdrawal returns draft. Source/destination fixed.

Every live noncancelled plan, including drafts, shares original PR requested capacity with unlinked pending/
posted issues less posted returns. Every linked pending/posted issue shares approved indent capacity. Current
project then source and quantity locks prevent stale-snapshot over-allocation. A posted original-source return
reopens the original line. Draft vouchers do not hold capacity. No duplicated ledger or issued counter.
StoreIssues performs ordinary signed independent physical approval and original PR budget reconciliation.

Active plans guard WO/MTO revision and PR cancellation. Only never-reviewed indent drafts delete. Cancellation
needs a reason and no live voucher, including draft; delete unused never-reviewed store drafts first. Reviewed/
posted store history is permanent and prevents indent cancellation, even after full return. Replacement after
handover is deferred. No cutting, optimization, glass ordering, unit progress, delivery or installation here.

Ten manifest grants intersect WO view, PR view and all material visibility; action/export/import scopes remain
independent. Assigned uses project membership, own/department creator. Linked store scopes additionally need
indent visibility, warehouse and material permissions. Indent own-plan progress is quantities only; full voucher
access remains independent. Attachments/approvals/search use the same scoped identity. D5 unpriced landscape
PDF uses shared company frame and In.02; store PDFs retain structured indent/WO/destination references.

## Verify

Run `docker compose exec -T --user www-data app php tests/indents.php`, then sequentially store_issues,
work_orders, mto, purchase_requests, inventory and payments suites. Tests cover source/destination validation,
zero and total quantities, active plan caps, unlinked issue bypass, two-step review/self-review/freeze, partial
handover and return, unchanged approval stock/budget counts, original budget provenance, stale-source rollback,
import preview/duplicate/atomic rollback, parent deny, CSRF, labelled pages, all exports and actual competing
stale-snapshot plans (one winner). Business fixtures roll back; committed concurrent fixtures are cleaned.
Run syntax, smoke, labels and install/demo idempotence. Training seed and screenshots 164–172 use fictional data.

Manual: Work orders → approved order → New material indent → load requests → select source/destination →
save → Edit quantity with reason → optional papers → Submit indent for review → another person completes
both steps → Indent PDF → Create partial store issue → qty + signed evidence → independent Supply review →
Return goods to store with signed evidence → confirm net issued and remaining plan quantity.
