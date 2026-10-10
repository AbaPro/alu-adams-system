# Clients and sub-clients (Phase 1.3)

Clients is one main sidebar entry. Open a client for Separate details or Total; create, imports, sub-clients and
exports are reached from the owning page. No extra sidebar entries are added for these secondary views.

Client name/type are required. Types: developer, contractor, individual and government. Codes are optional
on input, generated from Settings → Document numbering → Client codes (`CL-{seq:4}`), and unique among
active records. Registration numbers retain leading zeros. Address, phone, email and notes are optional.

A client with no parent is a main client. Any client can have nested sub-clients; Add sub-client prefills its
parent. Edit can reparent it or turn it into a main client. Self/ancestor cycles are rejected under a serialized
hierarchy transaction. Deletion needs a reason and is blocked by live children, contacts or FK-linked records.
After soft deletion its code is reusable. Writes update audit history and global search.

Separate shows the client's fields, direct sub-clients, direct contacts and documents. Total lists the root
and descendants plus their contacts, with family-filtered CSV/XLSX/PDF exports. Only accessible client rows
are shown; visible descendants below a restricted intermediate still appear. Documents remain per client. The Separate/Total switch appears only when the scoped family includes a descendant; direct Total URLs otherwise redirect to details. This also avoids revealing restricted sub-client relationships.
Projects/contracts/financial roll-ups follow when those modules exist.

Sales defaults to own records (`created_by`) for view/create/edit. View/edit/delete/export are scoped
independently; exports intersect view/export scope. Documents require scoped view/edit access. Without
project/department ownership columns, assigned/department fall back to own. The shared contact book has
independent permissions, including organization names. Assignments require accessible clients; client pages
only show contacts with `contacts.view`. Editing retains an existing restricted parent without exposing
its name; new parent assignments require scoped access. Client renames refresh associated contact search entries.

Import from the Clients page with the XLSX template or CSV. Parent client accepts an existing or same-file
code/unambiguous name; empty means main client. Rows may arrive in any order; parents are saved first.
Duplicate codes, ambiguous/missing parents, cycles and invalid fields block preview/commit. Commit is atomic.
Import contacts separately with Contact for = client and Owner = client code/name. Only the first worksheet
is read, so move a contacts second sheet to its own file. No real client data is seeded.

## Local checks

```bash
docker compose exec app php bin/install.php
docker compose exec -T --user www-data app php tests/clients.php
bash tests/smoke.sh
```

The integration suite uses temporary fixtures, covers HTTP CRUD and import upload/preview/commit,
scopes across list/search/detail/total/export/documents, hierarchy validation, deletion guards, numbering,
contact association/search, atomic import rollback and clean sidebar navigation. It removes its business
fixtures; audit entries and document sequence advances remain.

Manual checks:

1. Create a main client, child and grandchild. Compare Separate/Total, reparent the grandchild and try a cycle.
2. Add contacts to parent/child, change primary, and compare direct contacts against Total.
3. Upload registration scans; a viewer can download them while only a scoped editor can add/remove them.
4. Use a Sales account: confirm choices, list/search/total/export and direct URLs honor its scopes.
5. Import children before parents, then test missing/ambiguous parents, duplicate codes and a cycle.
6. Verify Clients appears once in the sidebar; all secondary views remain reachable from it.
