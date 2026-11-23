# Employees and employment contracts — Phase 6.1

One Employees main entry under HR. Contract list/details/forms/signing and imports live inside Employees;
no separate contract/import sidebar. Users continues to manage login accounts, roles and sessions.

Migration 0041 adds employees and employee_contracts. employees.user_id is the authoritative optional link
(no redundant users.employee_id). Generated active_user uniquely links a login to one live employee; sorted
user locks and employee locks protect writes. Once populated, the login link cannot be changed/cleared.
Employee codes remain reserved through soft deletion. Code/hire date freeze once any contract history exists.
Names may be corrected; contract employee code/name snapshots remain original. Manager is an optional login
user; a linked employee cannot report to their own login. No automatic user creation, access changes or
employment status mutation. Staff without logins are supported.

Scoped grants hr.employees.view/create/edit/delete/export/import intersect record view and action. Own means
linked employee login; assigned means own employee or reporting manager; department uses employee department;
all sees all live employees. New/changed rows must remain inside write and view scope, with transaction rollback
on failure. HR/Admin default to writes; HR/Admin/CEO default to metadata view/export. No contract history,
including soft-deleted drafts, may be silently deleted with an employee; future exit uses clearance.

hr.employees.view_private requires ALL scope for national ID and employee files. hr.contracts.view_salary also
requires ALL scope for salary, contract notes, signed papers, contract summary PDF and contract mutations.
Narrow private/value scopes deliberately expose none of those fields. Other contract grants are
hr.contracts.view/create/edit/delete/sign/export and intersect employee view plus contract view/action scope.
Contract lists/export contain metadata only, never salary or national ID. Repository projections, file callbacks
and conservative audit redactors protect values; search indexes only employee code/name/position, not ID,
salary or contract notes. Source files may contain salary/identity, so their entire downloads are protected.

Contracts are draft/signed, fixed_term/indefinite. Fixed term requires end >= start; indefinite requires no end;
start cannot precede hire. Optional monthly salary is exact DECIMAL(15,2), non-negative, at most two decimals.
Three-letter salary currency is retained; there is no payroll posting. Signing records actual server timestamp,
actor and valid nonfuture paper date, requires this contract's own scan attachment, and freezes all terms/files.
It records an existing signed paper, without a separate approval flow or generated legal contract. Shared
employee lock plus current overlap query serialize signing; inclusive signed date periods cannot overlap,
including stale transaction snapshots. Renewals use separate non-overlapping contracts. No early termination,
revision/reversal, settlement, payroll or attendance in 6.1.

A26 employee_contract_ending scans active employees' signed fixed terms from today through configurable
hr.contract_reminder_days (default 30, 0–365). Recipient employee+contract scopes intersect; explicit denies,
expired grants and inactive users are excluded via shared Notify selection plus row scopes. No salary in alert
payload. Dashboard lists the next 14 days; indefinite and expired periods do not appear. No automatic renewal
or notification of unsigned drafts. Employment numbering defaults EMP-{yyyy}-{seq:4}. Summary PDF HR.01 uses
the shared house frame and NOT SIGNED on drafts; original signed scan remains the source document.

Employee imports create only; existing code/login cannot be overwritten. Username and exact unambiguous
department-name references, per-row reason, same-file duplicates and current constraints checked. Shared
Importer commits all rows atomically; it never creates logins or contracts. SQL reference resolution is in
the repository. Manifest import columns remain free of Auth/DB calls at load time.

Tests: docker compose exec -T --user www-data app php tests/employees.php. Includes maximum cents/overflow,
source evidence, signed freezes, employment/link/history guards, real concurrent stale-snapshot overlapping
signers (one winner), source scopes, audit/search privacy, atomic imports, forms/CSRF/navigation and all exports.
Run fixture suites sequentially; affected custody, products_assets and projects regressions also pass.

Manual check: Employees → New employee; enter a fictional code/name/hire date without a login and save with
reason. Add a fixed-term draft, verify date/salary validation, upload its signed scan and Record signed contract.
Confirm fixed terms/files and PDF, then prepare a renewal after the old end date. A competing overlapping
signature must fail. Compare a metadata-only account: no private ID, salary, contract notes, papers or protected
PDF. Preview an employee import with a missing later reference; no earlier employee may survive confirmation.
Guide §18 and screenshots 212–218 use DEMO-EMP-001 only; company test DB stays untouched.


## Phase 6.2 resignation and clearance

Migration 0042 adds resignations, immutable employee snapshots and one live exit per employee. Employee edits,
new contract terms and signatures freeze while any live resignation exists. Draft edits invalidate Finance
confirmation; only never-reviewed, unconfirmed drafts soft-delete. Employment with any exit history stays retained.
Original signed employment dates and salary are never rewritten. No payroll, cash, budget or expense posting.

Permissions hr.resignations.view/create/edit/submit/finance/approve/delete/export/documents are independent.
Clearance scopes follow the employee login (own), login/manager (assigned), department or all. Clearance readers
need not receive the separate employee-register permission: Finance has clearance metadata without private HR.
Write creation additionally needs the actual employee view/create scope. Documents are ALL-scope only plus
record view scope. Lists/search omit sensitive reasons and Finance notes; audit redacts them without documents.
Employees index embeds and links clearance; the only fallback sidebar appears when Employees is inaccessible.

Two separately owned signed scans are mandatory: resignation (HR edit) and resignation_clearance (Finance).
The Finance confirmer is neither creator nor departing login, confirms all five manual checks and supplies a
reasoned settlement note. Confirmation freezes files and cannot be silently replaced. Signed scan reads and file-management state checks
use current row locks even if the request began before confirmation. A different submitter requests the shared employee_resignation
approval; final HR actor differs from requester, Finance confirmer and departing login, and needs scoped approve
plus document access. Reject/cancel restores draft and clears Finance attestation. Repeat scans/current checks on
attestation, submission and finalization; last working day must have arrived before finalization.

Live checks read ALL linked sources, never a viewer-filtered subset. Only counts are shown to avoid financial
value/source disclosure. Custody uses exact posted settlement children, not cached settled totals; all draft/pending
advances, nonzero remainders and pending children/reversals block. Every live assigned asset counts, including
retired/lost. Draft/pending transfers use the beneficiary's permanently fixed user link. Beneficiary user_id cannot
change even before transfer history, preventing an identity race. Untyped/unlinked transfers and cheques cannot be
automatically attributed: cheques have only free-text counterparty. Finance must manually resolve these, verify assets/
custody without logins and confirm signed final settlement. This limitation is explicit on screen and in the guide.

A users row anchor serializes clearance with custody parents, asset custodian saves and external transfer writers.
New advances/assignments/transfers/reversal liabilities are blocked while pending or cleared; settlement and source
cleanup remain possible. FOR UPDATE obligation reads defeat stale transaction snapshots. Full final approval,
employee status resigned, linked account is_active=0 and session_version bump are one transaction with audit.
HR refuses ALL super accounts; remove that role via Users first (existing last-active-super protection applies).
Users updateAccount locks the same anchor and prevents reactivation after clearance. IDs and historical financial
records remain unchanged. Rehire uses a fresh login/employment identity; no implicit reversal of clearance.

A27 reminds scoped clearance readers within seven days (including overdue), resolves after cleared; dashboard
window 14 days. Numbering resignation defaults EXIT-{yyyy}-{seq:4}. Metadata exports CSV/XLSX/PDF; protected
HR.02 clearance summary, NOT CLEARED watermark until complete. No bulk workflow import: signed individual
manual review is required.

Run tests/resignations.php sequentially with employees/custody/transfers/products_assets. Tests cover source
checks, evidence freezes, distinct actors, exact child-derived balances, pending reversals, current final guards,
real shared approval rollback, disablement/session bump/reactivation guard, no-login manual clearance, scopes,
redaction, fallback navigation, real competing stale-snapshot asset and evidence writers, HTTP/CSRF and exports.
Manual: New resignation → two signed scans → independent Finance confirmations → independent submission →
HR approval on/after last day. Try an assigned retired asset and an unposted linked transfer; both must block.
Guide §18.1/screenshots 219–223 and seed use only fictional employees. Company database untouched.

---

## Finance-party clearance — 9 November 2026

Clearance checks include open custody held through a finance party linked to the employee's login.
Cancelled derived transfer custodies do not create outstanding balances. Unlinked/no-login employees
retain the explicit manual Finance review checklist. Loan/salary accounting conversions do not substitute
for the signed final settlement or provide payroll calculations.
