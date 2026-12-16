# ADR 0005: Visit completion is a guarded projection of independent evidence

- Status: accepted
- Date: 2026-12-08

## Context

A scheduled appointment, a returned paper slip, and a technician-entered service note each prove different facts. None alone proves that the planned service occurred, that issued materials were fully accounted for, or that an independent office reviewer accepted the evidence. The legacy sticker process also separates physical issue/use/return evidence from later office entry, but it cannot reliably explain unresolved returns, losses, corrections, or who approved an exception.

Reference service-completion records consistently capture treatment areas, materials or chemicals, findings, recommendations, technician identity, and customer acknowledgement. The application must retain those facts without allowing a technician to self-approve completion or an office user to silently rewrite submitted evidence.

## Decision

- A service visit is the field-execution record linked one-to-one with an issued work order. Only the currently assigned, active branch technician can start it and submit evidence.
- Each submission creates an immutable, canonically hashed evidence version. Corrections create a new revision linked to the previous version; they never overwrite the accepted history.
- Required evidence includes actual end time, treated areas, pest observations, methods, findings, actions, checklist results, and either a typed customer name/role acknowledgement or a documented refusal. Recommendations are optional.
- Review is an independent action. The submitter cannot review their own evidence even when they otherwise hold the review permission.
- Every material issue creates an allocation from branch warehouse stock into the assigned technician's custody. Field outcomes are append-only and must satisfy `issued = consumed + office-received return + approved waste/damage/loss` before reconciliation.
- A later recall, quarantine, inactive-product state, or expiry does not erase what happened to material that was validly issued. A truthful consumption exit may be posted only through the exact open allocation and assigned technician/takeover command; generic stock commands remain blocked and the later restriction stays visible in the audit chain.
- A technician may report a return, waste, damage, or loss but cannot confirm or approve their own exception. Waste, damage, and loss reduce stock only after an independent authorized decision. Return stock is posted only for the office-counted quantity; a count mismatch rejects the report and requires corrected outcomes. Expired, recalled, or quarantined material must enter quarantine.
- Evidence may be submitted before office exception resolution, but every issued quantity must already have a field outcome or unresolved exception report. Office reconciliation may continue after submission; final completion remains blocked until every allocation is reconciled.
- Visit completion is allowed only after the current evidence version is approved, every material allocation is reconciled, and the work order's digital submission or physical-document custody requirement is satisfied. Completion then projects the visit, work order, and appointment to `completed` in one guarded transaction.
- Laravel remains the authoritative command boundary. Client-side capability checks improve presentation only; every action is re-authorized and organization/branch scoped on the server.
- If the assigned technician becomes inactive or loses branch access after starting work, a separately permissioned office takeover may submit evidence or record material outcomes. Takeover is forbidden while the technician remains available and retains the original custody identity, takeover actor, and mandatory reason for independent review.
- A posted final material outcome on a reconciled allocation may be corrected only through a two-step compensating chain (added 2026-12-16): a `correction_requested` event proposes a different final outcome; a different authorized approver, who is also neither the original outcome actor nor the original exception reporter, approves or rejects it. Approval atomically appends a `reversal` stock movement linked to the original movement, reposts the corrected movement, reverses and reposts the one-time barcode transition, writes the replacement event with `reversal_of_id`, and re-checks `issued = effective outcomes`. Superseded outcomes stay visible and are excluded from every effective-total calculation; the quantity cannot change and a reversal cannot be reversed.
- Attachment storage with sniffed types, SHA-256 fingerprints, capture timestamps, content scanning, and a manifest sealed into the evidence hash was delivered on 2026-12-16 (`visit_attachments`, `StoreVisitAttachment`, ADR 0006 covers the database triggers). Package-unit conversion evidence and a durable offline outbox remain explicit production gates; the current UI must not claim offline completion until those controls exist.

## Consequences

- Management can trace a completed service from its schedule and frozen work order through field evidence, material movements, barcode transitions, acknowledgements, review, and completion event.
- A pending return or loss remains a visible exception instead of being treated as stock returned or written off from a technician report alone.
- Retry-safe idempotency keys support future mobile synchronization without allowing changed replays to mutate accepted evidence.
- The operational workflow is split into technician visits, supervisor review, and material reconciliation workspaces rather than adding unrelated actions to the work-order list.
