# Contracts — Phase 2.3

Projects → Contracts contains project terms and extension history. Contract-only roles get a sidebar fallback;
no extension or create/edit pages appear in the sidebar. Accepted quotation details can seed a new contract.
One live contract per project/quotation; quote linkage is optional. Client and sub-client come from the project
and cannot drift while a contract exists. Existing-client quotations must match either party. Accepted prospect
offers can attach to a chosen registered project without rewriting their original client snapshot.

Drafts support contract number, gross value including VAT, VAT rate, advance/retention percentages, date range,
scope and notes. Amounts accept two decimal places. Defaults use numbering/VAT settings. Upload the signed
paper under Contract and drawings/BOQ/specifications under their document categories. Settings defines required
categories (Contract by default). Record signing with a date no later than today. Signing locks the header and
papers, preserves original value/end/scope, marks a linked lead won, and audits all writes.

Request extension → select time/value/scope → enter only that field and a reason → save proposal → optionally
upload supporting scans → submit. Current terms stay effective until approval. Time/value must increase;
scope supplies the complete replacement description. Only one request may be pending. Requesters cannot
self-approve. Commercial workflow authority can approve/reject through Approvals; withdrawal returns the proposal
to draft and retains all old requests. Rejected proposals remain as history. Stale before-terms block both
submission and approval, with the whole decision rolling back; edit/save a stale draft to refresh it.

Approved extensions update effective terms and preserve originals and immutable proposals. Contract changes
never increase project budgets or overwrite planned project dates. Those follow their independent workflows.
Signing/document removal and extension submission/document removal serialize on the owning record locks.

Search, detail/history, papers, lists and CSV/XLSX/PDF exports follow contract scope. Assigned includes the live
project creator, managers and active members; own/department use contract creator. Exports intersect view/export
scope. Contract view grants contractual financial terms; client/project/quotation names need their own scope.
PDF is a record summary, not a generated legal contract. A13 reminders use effective end dates and authorized
commercial directors, manager/creator; approved time changes resolve stale reminders through the alarm scanner.

## Verification

```bash
docker compose exec -T app php bin/install.php
docker compose exec -T --user www-data app php tests/contracts.php
docker compose exec -T --user www-data app php tests/form_labels.php
bash tests/smoke.sh
```

Integration checks cover CSRF, duplicate links, dates/decimal precision, signed scans/locks, scoped CRUD/search/
PDF/list/files, project client drift and manager reassignment, all three extension types, withdrawal/resubmission,
self-approval denial, global approver access, rejection, stale requests, atomic decision rollback, original terms,
exports, visible labels and private fixture alarm deduplication/resolution. Fixtures are removed; audit history
remains. Tests never scan all live alarms or send mail. No company contracts are supplied; use normal forms to
record those documents and sign them with the verified scans.

Phase 4.6 migration 0030 adds contracts.currency. Existing commercial history is EGP; new contracts snapshot
the configured base currency on creation. Draft edits, signing, extensions and later default-currency changes
preserve the snapshot. The form/detail/PDF displays it read-only. IPCs and invoices must use that currency.

---

## Priced billing terms — 9 November 2026

Draft contract detail includes **Priced BOQ and billing deductions**. Existing contract view/edit scopes
apply. Add priced quantity/rate/output lines and A/B deduction rules before signing; weights total100%
and combined priced value stays within the VAT-exclusive contract cap. Signing repeats the cap check
and freezes terms. These terms feed cumulative IPC snapshots; see Receivables README. Time/value/scope
extensions remain available, but do not modify the frozen BOQ. Guide §13.16.
