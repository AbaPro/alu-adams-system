# Vendors (Phase 1.2)

Vendors has CRUD, searchable lists, category/approval/city/date filters, saved views, CSV/XLSX/PDF exports,
global search, history, contacts and document uploads. Commercial register and tax-card numbers are required.
Category choices are editable in Settings → Vendors. Codes can be entered or generated from `numbering.vendor`
(default `V-{seq:4}`); deleted codes can be reused. Generated codes skip existing manually entered codes.

`vendors.view/create/edit/delete/export/import` guard the corresponding operations. Supplier eligibility is
managed separately through `vendors.approve`, with a required reason and an audit entry. Supply Chain Manager
receives this permission by default; full-access roles retain access. Ordinary edits never change the approval
flag. Imports containing Approved supplier = Yes require the same permission and record the approval change.

System Admin, Supply Chain Manager, Purchasing and Data Entry can create/edit vendors. Data Entry cannot
approve, delete or export. HR can view/export. The manifest contains all default role assignments.

Upload CR/tax-card scans after saving, using Commercial register or Tax card categories. Missing scans are
shown on the detail page; the client's docs request scans when available, so scans are not a save/approval
requirement. Vendor view permits downloads; vendor edit permits uploads/removal. Missing/deleted vendors
reject attachment operations. Soft deletion requires a reason and is blocked by live contacts and foreign-key
references such as profile systems. Future vendor-linked modules must declare their foreign keys.

Imports add new records. Existing codes and repeated file codes are rejected. Blank codes are generated,
blank payment terms default to zero, and invalid categories/amounts/URLs are rejected. Registration numbers
should be text cells to preserve leading zeros. Import contacts separately after their vendors; save a workbook's
contacts sheet as a separate file with contacts on the first sheet for the Contacts importer.

## Verification

```bash
docker compose exec -T app php bin/install.php
tests/smoke.sh
docker compose exec -T --user www-data app php tests/vendors_contacts.php
```

The local integration test exercises real HTTP CRUD, permissions, approval/revocation, forged approval flags,
scans, lists/exports, contact reassignment and primary replacement. It also checks import validation/atomicity,
system references, audit/search updates and code reuse. Temporary business fixtures/users/roles/files are
removed; audit entries and consumed test sequence values remain.

Manual checks:

1. Create a vendor with CR/tax numbers and an empty code. Confirm a generated code, then edit its details.
2. Add two contacts, marking each primary. Confirm only the latest is primary and both changes appear in History.
3. Upload CR and tax-card scans with their respective categories. Confirm both indicators show Uploaded.
4. Approve and revoke the supplier with a reason. An editor without approval permission must get 403.
5. Import a vendor template, then a contacts template matched by vendor code. Bad rows must block the whole import.
6. Try to delete a vendor with a contact or linked system. It must be blocked until references are removed/reassigned.
7. Verify HR/view-only access and Data Entry restrictions, including direct data/export/import/file endpoints.

## Registration numbers (migration 0031)

Commercial register and tax card numbers are optional when a vendor is created or imported. Approving a supplier
(page action or import "Approved supplier? = Yes") requires both, and an approved supplier cannot be saved without
them. Revoke approval first if a number must be cleared.
