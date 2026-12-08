# ADR 0004: Work orders and physical job documents have separate ledgers

- Status: accepted
- Date: 2026-12-08

## Context

The legacy registers use an appointment-like row to plan service and separate numbered job-slip and signed-slip sheets to record paper handed to a technician and returned to the office. Treating those sheets as appointment fields would lose both the frozen instructions the technician actually received and the custody trail for each physical number. Treating a returned slip as a completed visit would also overstate evidence because materials, findings, acknowledgement, and supervisor review are separate controls.

Commercial pest-control field tools similarly distinguish scheduled work from work-order execution, material/form capture, signatures, and office-visible completed forms. ISO documented-information guidance also requires suitable identification, traceability, controlled change, and retained evidence rather than a silently overwritten status.

## Decision

- An appointment is the scheduling record. A work order is a frozen executable revision derived from it, including branch, client, site, service, timing, instructions, and assigned technician snapshot plus a canonical hash.
- Work-order lifecycle events are append-only and retry-safe: `prepared -> issued -> started -> submitted -> custody_reconciled`, with cancellation allowed only from draft.
- Cancelling a draft preserves that revision and permits a replacement work order after the appointment is corrected. Only one non-cancelled work order may exist for an appointment.
- A physical job slip or signed slip is a permanent organization-scoped identity with a normalized unique code. Its custody lifecycle is append-only and single-use: `available -> issued -> returned`, or `issued -> lost -> recovered_returned`.
- Issuing a physical/hybrid work order must supply exactly one available document for each configured required type, in the same branch, and transfers custody to the currently active assigned technician.
- A submitted work order cannot reconcile physical-document custody until all required documents are returned or recovered.
- `submitted` and `custody_reconciled` do not mean that a service visit is complete. Visit evidence, material reconciliation, customer acknowledgement, approval, and any correction/versioning workflow remain a separate future boundary.
- Historic spreadsheet rows enter a staged mapping and review process later; they do not directly create live work orders, custody events, or completed visits.

## Consequences

- Office staff can explain which numbered paper was issued, to whom, for which frozen assignment, and whether it was returned, lost, or recovered.
- Technicians see and execute only assigned work orders, while preparation, issue, reconciliation, and registration remain independently permissioned and branch-scoped on Laravel.
- Offline/mobile clients can replay commands safely through idempotency keys and request fingerprints, while Laravel owns numbering, state, and final acceptance.
- Appointment completion through the generic scheduling endpoint is disabled until the reviewed visit-completion workflow exists.
