# Bank statements and cash counts

Migration 0052. Reconcile one account and inclusive date period against declared opening/ending balances.
Bank statement lines are entered manually with date/reference/label/partner/direction/amount and linked
one-to-one to an account ledger movement. Amount, direction, account and period must match. Ledger IDs
are unique across statement lines. Cash counts can fill lines from the ledger; the signed cash count is
still required as evidence. No bank API, bulk import or split/many-to-one matching is included.

Draft → pending → closed. Every movement must be matched, all balances agree, evidence exists and no
pending/closed period overlaps. Final approval repeats validation under the account lock. Reconciliation
posts no cash. `AccountRepository::append` blocks new document-dated entries inside closed periods;
idempotent replay is retained. A reasoned independently approved reopening returns the statement to
draft and permits corrections. Submitted/closed lines and evidence lock. Draft headers can be corrected with a reason. Account/period changes require removing existing lines
first. There is no draft-delete UI.

Permissions: `finance.statements.{view,create,edit,submit,approve,reopen,export}` intersect account scope and
`finance.view_balances`. Default operational roles: CEO, Finance manager, Accountant; approval/reopen:
CEO/Finance manager. Audited list CSV/XLSX/PDF and printable document use scoped records. Numbering:
`numbering.treasury_statement`. Tests: `tests/finance_workflows.php`; guide §13.19.
