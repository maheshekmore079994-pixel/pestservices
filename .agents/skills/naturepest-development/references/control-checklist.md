# Audit and field-control checklist

Use the relevant sections before implementing or reviewing a high-risk workflow.

## Scope and authorization

- Organization scope on every business record and query
- Branch/warehouse/site/assignment scope where applicable
- Deny by default; server checks every request and export
- Field masking for cost, margin, salary, and personal data
- Requester cannot approve the same adjustment, loss, refund, write-off, or reopen action

## Stock and barcode

- Explicit quantity and unit; conversions are versioned and tested
- Batch/lot and expiry retained from receipt through consumption/disposal
- FEFO selection; expired/quarantined/recalled stock blocked
- Unique token/asset scans are single-application and retry-safe
- `issued = consumed + returned + waste/damage + approved loss`
- Partial-container measurement has an explicit business rule
- Corrections are linked reversals/reposts

## Visit evidence

- Client/site/work-order revision snapshot
- Assigned and actual technicians, timestamps, and configurable location evidence
- Checklist, findings, areas, pests, method, product batch, dose/concentration, quantity/unit, and equipment
- Attachments retain hash, capture time, upload time, and source
- Customer acknowledgement/signature/OTP or approved refusal reason
- Completion attestation, supervisor review, and versioned corrections

## Offline

- Client-generated command UUID and idempotency key
- Visible pending/failed/synced status
- Device time and server time preserved
- Duplicate, out-of-order, revoked-device, expired-token, clock-skew, and attachment failure tests
- Server validates balance and owns final state/numbering
- Conflict becomes an exception; never last-write-wins silently

## Finance and exports

- Money uses minor units and ISO currency
- Posted records reverse/credit/refund; no destructive changes
- Cash declaration and cashier settlement are separate
- Payment provider event IDs are deduplicated and signatures verified
- Export is permission-scoped, filtered, checksummed, time-limited, and audited
- Dashboard totals reconcile to ledger reports

## Observability and audit

- Actor, scope, action, target, result, reason, correlation/idempotency ID, server time, and device/offline metadata
- Sensitive secrets/payment details excluded
- Alertable events for repeated variance, negative-stock attempts, expired-stock attempts, role changes, refunds, export spikes, and logging failure
- Backup restore and representative audit-pack generation are demonstrated
