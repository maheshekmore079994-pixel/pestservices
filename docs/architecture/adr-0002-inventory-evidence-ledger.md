# ADR 0002: Inventory and visit evidence are append-only ledgers

- Status: accepted
- Date: 2026-11-28

## Context

Physical stickers are currently collected and discarded after technicians report usage. This can deter casual misuse but cannot prove quantity, batch, dosage, return, loss, or approval during an audit.

## Decision

Use separate identities and lifecycles:

- Consumable SKU: product identity.
- Product batch/lot: manufacture/expiry and traceability identity.
- One-time token: visit allocation identity with an explicit quantity/unit; usable once.
- Reusable asset: permanent serial/barcode with custody, condition, service, and calibration history.

All stock changes are append-only movements. A balance is a projection of the ledger. Corrections use linked reversals and replacement movements. Completed visit evidence is versioned, hashed, and linked to the underlying movements, scan events, actors, attachments, acknowledgements, approvals, invoice/payment, and expenses.

## Required invariants

- A movement has organization, location, actor, timestamp, reason, source, quantity, unit, and idempotency key.
- Posted quantity is always in the product's canonical base unit; entered units and conversion versions belong to the command evidence.
- A transactionally locked balance projection prevents concurrent overspend and is continuously reconcilable to the append-only movement ledger.
- No normal movement can create negative available stock.
- Expired, quarantined, or recalled stock cannot be issued/consumed.
- A unique token or serialized asset scan cannot be applied twice.
- Reuse of an idempotency key with a different canonical request fingerprint is rejected.
- Visit allocation reconciliation is mathematically complete before operational close.
- High-risk exceptions require a different approver.

## Consequences

The system preserves evidence after the sticker is destroyed. Reports reconcile to the same ledger used for balances. Database and service tests must assert invariants under retries, concurrent commands, reversals, and offline reordering.
