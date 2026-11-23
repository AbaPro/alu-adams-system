# Customer advances

Migration 0050. Open Finance → Customer advances. Record money before an invoice against a signed-contract
project/client and an accessible EGP safe/bank. Cash approval credits the account once; a cleared received
cheque reuses its existing credit. References, evidence, scope and independent Finance approval are
validated again at approval. Cheques cannot simultaneously fund an ordinary collection.

Draft → pending → posted. Applications reserve available advance and invoice remainder immediately;
approval updates collected amount with no cash movement. Approved application reversal restores the
wallet and invoice remainder, with compensating GL lines. Detailed IPC advance recovery consumes actual
funded balances FIFO. Pending and posted applications share capacity with receipts. An entire unused
advance can be refunded/reversed after fresh evidence and approval; partial refunds and cross-project
allocation are not supported. A linked cheque refund releases the cheque for its own bounce workflow.

Permissions: `finance.client_advances.{view,create,edit,submit,approve,reverse,apply,export}` plus
`finance.view_balances`, `finance.receivables.view_values`, live account/project grants. Default operational
roles: CEO, Finance manager, Accountant; approval/reversal default to CEO/Finance manager. Scope
intersections apply to forms, lists, attachment downloads, approvals and exports. Numbering:
`numbering.customer_advance`. Automatic entries post receipt/refund through clearing against customer
advances, applications against client receivables; recovery is posted in the source invoice only.

Tests: `tests/finance_workflows.php`; guide §13.17. No client source data is imported.
