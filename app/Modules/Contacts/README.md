# Shared contacts (Phases 1.2–1.3)

Contacts is a company-wide contact book, independently guarded by `contacts.view/create/edit/delete/export/import`.
Its view permission includes names, organization associations and contact details. Vendor/client registration details and
documents require their own view permissions and scopes. Owner detail pages show contacts only when
`contacts.view` is granted.

Contacts belong to a vendor, client or an "other" organization. A name and mobile are required. Phone,
WhatsApp, email, position, notes and a primary-contact flag are optional. Vendor/client assignments require owner
view permission and an active, accessible owner. Client choices/resolution respect client view scope. Other contacts have a free-text organization and no owner ID.

Each vendor/client can have one live primary contact. Selecting a new primary demotes the existing one in the same
transaction, with its own audit entry. Replacing an existing primary requires `contacts.edit`, including during
imports. Other contacts can be marked primary independently. Moving a contact updates its owner/search data.
Vendor/client renames refresh the search index of associated contacts.

Lists support owner type/ID and primary filters, search, sort, saved views and CSV/XLSX/PDF export. Deletion
is soft, requires a reason, preserves history and removes the live search entry.

Import Contacts from its own file (first worksheet). Owner accepts an existing vendor/client code or an
unambiguous name; blank Contact for defaults to vendor. Use other plus Organization for independent
contacts. Set Contact for to client for client contacts. Import owners first. Missing/ambiguous owners, invalid phone/email values and multiple primary
rows for one owner block import. Both preview and commit validate current data; a failure rolls back all rows.

## Owner registration

Vendor and Client manifests register `contact_owners` metadata (`label`, `table`, `code`, `view`, `route`).
Optional `options`, `resolve` and `can_assign` callbacks enforce record scope. Forms, list SQL and import
resolution discover installed owners automatically. Polymorphic owner IDs have no SQL FK; repositories
validate/lock active owners, deletion guards live contacts and renames refresh contact search.

Run `docker compose exec -T --user www-data app php tests/vendors_contacts.php` and
`docker compose exec -T --user www-data app php tests/clients.php` locally. Manual checks are in
`../Vendors/README.md` and `../Clients/README.md`. Also move an Other contact to a vendor/client and back,
and verify contact-only roles can read/search contacts while owner registration/documents remain protected.
