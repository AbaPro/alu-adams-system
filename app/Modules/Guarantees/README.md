# Letters of guarantee (خطاب ضمان) — Phase 7.4

Open **Finance accounts → Letters of guarantee**. The sidebar entry appears only when Finance accounts is
unavailable. Migration 0046 adds `letters_of_guarantee` and `guarantee_changes`.

A guarantee belongs to an issuing bank and a bank account at that bank (same currency), optionally a client,
project and contract (the contract must belong to the project; the project fills the client). Types: bid,
advance payment, performance (final), retention release, other. The cash margin = amount × margin % (half-up
cents); the default % is a setting.

Workflow: draft → **Request approval** (bank letter attached unless `guarantees.require_papers` is off; the
account must cover margin + commission) → second-person Finance approval → active. Approval appends account
ledger debits `lg_margin` and `lg_commission` (source line 0) through the Finance append boundary, account
locked before the guarantee, and sets the issue date (today when empty). Rejection or withdrawal returns the
draft. Only never-reviewed drafts can be deleted.

Active guarantees change only through a reasoned change record (`guarantee_changes`, one pending per
guarantee): amendment/extension (new amount, expiry, margin %, bank reference, extra commission) or release.
The margin difference is calculated at request time; at approval the request is stale if amount, margin or
expiry changed meanwhile. Increases append `lg_margin`, decreases and the release append `lg_margin_release`,
commission appends `lg_commission`, each with source line = change id. The history table plus the audit log
are the change log. Papers stay addable while active and lock while an approval is pending.

The general ledger (Accounting 7.2) posts margins to *Letter of guarantee cash margins* and commission to
*Bank fees*. The guarantee amount itself is an off-balance commitment shown in the list (filter Active).

Alarm `guarantee_expiry` reminds view holders (all scope, or the creator for own scope) on the configured
days before expiry (default 30, 14, 7, 1, 0) and once after expiry until released.

Tests: `tests/guarantees.php`. Guide: USER-GUIDE §13.15.
