# ADR 0007: Encrypted offline outbox with server replay receipts

- Status: accepted
- Date: 2026-12-16

## Context

ADR 0001 committed to a PWA-first client and ADR 0005 required a durable offline outbox, conflict handling, and device/replay controls before the product may claim offline completion. Field technicians regularly lose connectivity inside plants, basements, and rural sites, yet the ledgers (visit start, evidence submission, material outcomes) must stay authoritative, idempotent, and auditable regardless of how a command arrived.

## Decision

1. **Commands are queued, never results.** When the browser is offline, or a request never reaches the server, the field command (type, route parameters, payload, device capture time) is stored in an IndexedDB outbox encrypted with a non-extractable AES-GCM key generated in that browser profile. The UI shows "saved to outbox" and never marks the visit or material as done; only a server receipt does.

2. **Replay goes through the same domain actions.** `POST /sync` accepts a batch of at most fifty commands from a registered device. Each command is validated with the same FormRequest rules and permission as its online route and executed by the same domain action (`ManageServiceVisitLifecycle::start/submit`, `ManageVisitMaterialAllocation::recordOutcome`). The offline path can therefore never do more than the online one; idempotency keys and request fingerprints apply unchanged.

3. **One append-only receipt per command.** `sync_receipts` is a trigger-protected ledger keyed by organization and command id. Statuses: `applied`, `duplicate` (same id and payload replayed), `rejected` (invalid, unauthorized, missing capture time, device clock ahead of the server, unknown record, or command id reused with a different payload, which never overwrites the original receipt), and `conflict` (the ledger no longer allows the command, or it is older than the replay window, so a person must re-enter it online with a reason). Every receipt also writes an audit event with source `offline_sync`.

4. **Device and replay controls.** Devices self-register on first sync (`device_registrations`); an administrator with `team.roles.manage` can revoke a device with a reason, after which every batch from it is refused with 403 and queued commands surface in the device's conflict queue. Capture times more than five minutes ahead of the server are rejected; commands older than 72 hours (configurable) become conflicts rather than silently rewriting history.

5. **The service worker is only a shell cache.** `public/sw.js` caches build assets and an offline fallback page; it never caches `/sync`, attachments, exports, or any non-GET request, and the outbox does not depend on it. The web manifest makes the app installable with field shortcuts.

6. **Scope of offline commands.** Visit start, evidence submission, and material outcome are replayable. Attachments (photos, signatures) are not queued offline in this iteration: they are large, content-scanned on upload, and sealed into the evidence hash at submission, so an offline submission without its photos would produce a weaker evidence revision. The UI keeps photo upload online-only and the submission manifest reflects what was actually uploaded.

## Consequences

- Automated tests prove replay, duplicate suppression, tampered command ids, capture-time controls, permission enforcement, device revocation, receipt listing, and ledger immutability on the server. They do not prove behaviour on real phones with flaky radios, background tab suspension, or storage eviction; that remains a documented field rehearsal before offline completion is claimed to customers.
- A conflict is a decision for the office, not a retry. The receipt and audit event already record the attempt, so re-entering online with a reason keeps the evidence chain intact.
- The outbox key is per browser profile; clearing site data destroys queued commands that have not been replayed. The indicator makes pending counts visible so technicians sync before clearing or switching devices.
