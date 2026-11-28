---
name: naturepest-development
description: Plan, implement, review, or verify Nature Pest Services product changes. Trigger for work on clients, appointments, technicians, inventory, expiry, barcodes, equipment custody, visits, payments, expenses, RBAC, audit evidence, reports, exports, localization, offline/PWA behavior, or repository architecture.
---

# Nature Pest development

Build an audit-defensible field-service product, not a collection of digitized registers. Preserve the evidence chain from client and visit through stock/equipment, service proof, finance, and export.

## Before changing code

1. Read `AGENTS.md`, `docs/product/charter.md`, and any ADR that governs the change.
2. Inspect the current implementation and tests; do not assume the roadmap item already exists.
3. Identify the organization/branch scope, permission, workflow state, ledger effect, audit event, offline behavior, and export/report consequence.
4. For inventory, barcode, visit completion, payments, expenses, or approvals, read [references/control-checklist.md](references/control-checklist.md).

## Implementation rules

- Keep Laravel authoritative for authorization, tenancy, state transitions, final numbering, ledger validation, approvals, and offline conflicts.
- Scope business queries by organization and, where applicable, branch/warehouse/assignment. Test guessed IDs and export scope.
- Use explicit domain actions for workflow transitions. Do not scatter state changes across controllers or React components.
- Never edit or delete posted stock movements, completed visits, payments, receipts, refunds, approved expenses, or audit events. Use a version, reversal, or compensating record linked to the original.
- Separate product SKU, batch/lot, one-time allocation token, reusable asset, and scan event.
- Make retried/offline commands idempotent. Preserve device capture time and server receipt time.
- Translate interface keys and controlled labels; preserve user-entered notes in their original language.
- Keep screens compact and accessible: visible status, one primary action, progressive disclosure, keyboard support, and 44px touch targets for field actions.

## Verification

Run checks proportional to the change, then the full repository stack before substantive handoff. Add tests for invariants, permission/scope boundaries, state transitions, idempotent retries, and reversal behavior—not just successful CRUD.

Review the diff as a hostile auditor: attempt duplicate scans, cross-branch IDs, expired stock, self-approval, direct endpoint calls, offline replay, out-of-order commands, and silent data changes.

## Record learning

Append to `docs/learning-log.md` only when evidence changes a decision, reveals a reusable constraint, or invalidates an assumption. Include the date, finding, and consequence. Update an ADR when an architectural decision changes; do not hide that change in the learning log.
