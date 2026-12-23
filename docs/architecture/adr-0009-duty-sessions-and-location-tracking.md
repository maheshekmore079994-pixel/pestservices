# ADR 0009: Duty sessions and location tracking

- Status: accepted
- Date: 2026-12-24

## Context

The owner asked for employee tracking: knowing which technicians are working, where they are, and where a visit was actually started and finished. Technicians are non-technical and will use the installable PWA on their own or company phones. Continuous surveillance would be resented, is legally sensitive, and is technically unreliable from a browser (background tabs are suspended; iOS stops geolocation when the screen locks). The product already treats visit events as an immutable evidence ledger (ADR 0005, ADR 0006).

## Decision

1. **Tracking is opt-in per shift, by the person tracked.** A staff member with `tracking.duty` taps _Start duty_; this opens a `duty_sessions` row and is the only state in which their phone sends positions. _End duty_ closes the session and sharing stops. Both actions write audit events. There is no silent or always-on tracking, and the office cannot start a session for someone else.

2. **Positions are accepted only from an on-duty device.** `POST /tracking/pings` refuses batches with 409 when there is no open session or when the device id differs from the one that clocked on. The server never trusts a client claim of being on duty: the shared `duty` prop and every ping response come from the session table.

3. **Telemetry expires; evidence does not.** `location_pings` are personal data kept for `naturepest.tracking.retention_days` (default 90) and pruned daily by `tracking:prune`. They are deliberately not a trigger-protected ledger. The positions that matter to the business, where a visit was started and where its report was submitted, are copied into the immutable `service_visit_events.metadata.location` of the start and submit events (online and through offline replay), so they survive pruning and are covered by audit packs.

4. **Best effort on the device, never blocking.** The PWA asks for a position when duty starts or ends and when a visit is started or submitted, with a short timeout; if the phone cannot or will not provide one, the action proceeds without it. While on duty the page watches the position and sends the latest fix on the configured interval (default 120 s), batching missed fixes when offline. Because browsers suspend background pages, the office view marks positions older than `stale_after_minutes` (default 15) and explains the likely causes instead of implying the person is missing.

5. **The office sees presence, not a trail.** `/team/live` ("Team on the ground", `tracking.view`) lists on-duty staff with last-seen time, accuracy, an _Open in Maps_ link, the visit they are on, and today's duty time, scoped to the viewer's branches. Historical route playback is out of scope for this iteration; the retained pings allow it later if the business case and consent model justify it.

6. **Native background tracking is not adopted.** A store app with background location would give continuous trails but adds a second codebase and a far heavier consent burden (ADR 0001). The decision is revisited only if duty-time presence plus visit start/finish positions prove insufficient in the field.

## Consequences

- Technicians get an obvious, reversible switch and a visible "On duty" chip; nothing about their location is recorded off duty.
- Visit start/finish positions become part of the evidence chain and appear in sealed audit packs through the existing event ledger.
- The office gets a live presence board that degrades honestly (stale markers) rather than a map that looks precise but is not.
- Retention is enforced by a scheduled command, so a running scheduler is now a deployment requirement; it is listed in the deployment notes.
- Tests prove: explicit and idempotent clock-on, refusal of off-duty and wrong-device pings, permission enforcement, branch scoping of the live view, location sealed into the start event, and pruning that keeps sessions and visit records.
