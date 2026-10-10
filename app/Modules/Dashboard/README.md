# Phase 6.3 — people activity and operational indicators

People activity reuses audit_log, selected metadata only: timestamp, actor, action, entity type/ID. It never
selects JSON before/after, reason, IP, attachment names or content. hr.activity.view_all defaults to HR/Admin;
hr.activity.export is separate. Scope follows actor user_id (own), current actor department (department), all;
assigned conservatively follows own because audit events have no assignment relation. Filter choices use the
same view scope; export independently intersects view and export scope. Missing/deleted actors retain stable
IDs and a generic fallback. This key grants no mutation, source view, salary, private HR or finance permission.
The original planning note for implicit read-every-module was narrowed: cross-module accountability metadata
is global when granted ALL; source content always uses its own permission and sensitive-field boundaries.
Existing system.audit.view remains independently administered; this new view does not widen it.

Dashboard role summaries derive from source access, not a hard-coded role bypass. Fourteen named current
count metrics cover Commercial, Projects, Technical, Supply, Production/site, Finance and HR. Each metric
reuses the source ListQuery definition and public baseWhere (including source scopes/soft-deletes/parents),
counts DISTINCT source IDs and adds its explicit status/date condition. No money, salary, ratios, scores,
historical trends or summed heterogeneous units. Production is unit+discipline assignments, not distinct
physical windows. Revision lists count revisions. Finance counts overdue positive outstanding source rows,
requires source/report/balance grants and never combines currencies. Server date determines current/overdue.
KPI report shows counting unit/definition and source-register link; links open the full scoped register, not
an implicitly filtered detail list. No historical as-of selector: all values are current at generation.

Permissions dashboard.kpis.view/export intersect each source view/export. Additional report own scope uses
source creator, except HR uses employee login; department/assigned grants conservatively fall back to that
owner where there is no matching report relationship. A narrower report never broadens source scope.
Global export needs report export AND corresponding source export, source export scope and report export
scope. Unauthorized indicators are omitted (may yield fewer indicators/smaller values than screen).
Metric definition builds parameterized UNION scalar counts in the repository; shared Export provides CSV,
XLSX and PDF, audited once. Only fixed metric identifiers/conditions are SQL; request area is validated/bound.
No new tables or snapshots, no financial/stock writes, no scheduled alarms, no writable KPI values.

Navigation: Dashboard links KPI report and People activity; Employees also links People activity. Neither
gets a sidebar entry. Existing sources retain their main/parent navigation. Reports have no search index or
import: both derive existing records. Defaults add four new permissions, preserving existing overrides.

Manual: compare admin Dashboard against Sales/Finance/HR; only accessible source indicators appear. Open
Operational KPI report, select Area, read counting unit/definition and export each format. Narrow source
export scope and compare counts; deny balances and Finance indicators disappear. Open People activity,
filter actor/date/action/type, export and verify no JSON/private values/reasons/IP. A metadata-only activity
user cannot open or mutate another source by virtue of this permission.

Verified 2026-10-09: tests/dashboards.php (scopes, explicit denies, private-value exclusion, source/report
export intersection, HTTP, CSV/XLSX/PDF and navigation), employee/finance-report/stage regressions, full PHP
syntax and smoke pass. Form-label audit covers 211 authenticated pages/2,295 controls plus field metadata.
Install and fictional seed repeat without permission/schema changes or duplicate metric rows. Guide sections
3 and 18.2 contain five new and three refreshed visually reviewed screenshots; both report PDFs reviewed.
Company test database untouched. Phase 6 complete; next is Phase 7 optional integrations.
