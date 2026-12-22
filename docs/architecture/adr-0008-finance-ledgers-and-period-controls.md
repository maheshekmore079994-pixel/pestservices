# ADR 0008: Finance ledgers, independent controls, and period locks

- Status: accepted
- Date: 2026-12-22

## Context

Nature Pest Services needs estimates, invoices, collections, refunds, expenses, and audit-ready close controls. These records explain stock and service spend during an audit, so treating them as editable CRUD would allow posted evidence to be silently rewritten. Field collectors also need narrower access than office finance staff: permission to collect cash must not reveal or make collectible every invoice in a branch.

## Decision

1. **Money and documents use explicit evidence fields.** Money is stored as integer minor units with a currency. Document lines retain quantity, unit, unit price, tax rate, tax amount, and totals. Numbered estimates, invoices, and credit notes are organization and fiscal-year scoped; an issued record is corrected through a linked credit note or later document, never by rewriting its business fields.

2. **Payments and refunds are append-only entries.** A payment reduces an invoice balance and a refund links to the original payment. Refund totals cannot exceed the collected amount and refund authorization is independent from collection. Every retry carries an idempotency key and canonical request fingerprint; a replay is reauthorized and a changed payload is rejected.

3. **Cash custody is separate from invoice settlement.** A collector declares the payments physically held, and an authorized office actor records settlement and variance as a separate event. Declaration-to-payment links and settlement totals are integrity-checked. Field collection is limited to invoices whose work order is currently assigned to that collector; office payment managers retain branch scope.

4. **Expenses have submission and independent decision stages.** A submitted expense is immutable business evidence. Approval or rejection is appended as a decision by an authorized actor other than the submitter. Where supplied, the work order must belong to the same organization and branch.

5. **Accounting periods close through an append-only lock chain.** Lock and unlock commands are recorded with actor, reason, effective period, request fingerprint, and the preceding lock state. Commands affecting a locked period are refused. Unlocking does not erase the prior close.

6. **The database protects posted projections.** MySQL/MariaDB and SQLite triggers block deletion of finance documents and expenses, block changes to issued document business fields and submitted expense business fields, and block insertion, update, or deletion of issued document lines. The standard ledger triggers protect payment, cash, expense-decision, and period-lock events. `naturepest:verify-integrity` verifies trigger presence, tenant links, document totals, balances, refund limits, cash links, document references, and expense/work-order links.

7. **Finance evidence is exportable.** Audit packs include finance documents, lines, payment/refund entries, cash declarations and settlements, expenses and decisions, and period locks. The existing sealed manifest and export ledger apply unchanged.

## Consequences

- Posted finance facts are corrected with linked compensating evidence, not delete/update operations.
- Controllers filter page data, while every domain action independently repeats membership, permission, branch, assignment, state, period-lock, and idempotency checks so API and offline callers cannot bypass the rules.
- MySQL is configured to use InnoDB explicitly because the local server defaulted to MyISAM; transactional ledger guarantees may not depend on a server default.
- A clean MySQL migration and representative real-data seed are release gates because SQLite does not expose MySQL's identifier limits, storage-engine defaults, or `TIMESTAMP` range.
