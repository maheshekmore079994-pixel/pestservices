# ADR 0012: Client portal through capability links

- Status: accepted
- Date: 2026-12-25

## Context

Clients of a pest-control business want three things after a visit: proof that the work happened, what was found and used, and when the next visit is. Today they get a WhatsApp photo of a paper slip. Asking facility managers, housing societies and restaurant owners to create accounts and remember passwords would mean nobody uses the portal. The visit evidence already exists as sealed, hash-chained records (ADR 0005, ADR 0006), and the messaging layer (ADR 0011) needs a link to put in the "service done" text.

## Decision

1. **A link is the credential.** Each client can be issued one portal token (48 random characters, stored on the client row). The URL `/portal/{token}` shows that client's sites, upcoming visits and visit reports; nothing else is reachable. There is no sign-in, no session and no cookie. The office creates the link from the client's row, copies it, sends it by WhatsApp with one tap, and can reset it at any time, which invalidates the old link immediately. Creation and resets are audit events.

2. **Only sealed reports are shown in full.** A visit appears in the list as soon as it has started, but the report body (findings, actions, products used, photos, checklist, acknowledgement, integrity code) is served only when the visit is `completed`, that is, after independent review. Earlier states show "being checked by our office" with no evidence, so a client never sees a report that may still be corrected.

3. **Photos are served through the portal, scoped and filtered.** `/portal/{token}/attachments/{id}` streams only photo kinds, only scan-clean files, only from completed visits of that client, and only the current version of a superseded photo. Signatures and internal documents are never exposed.

4. **The "service done" message carries the report link.** Completing a visit queues the `visit.completed` message to the client with the exact report URL, issuing the token if the client did not have one. This is the only automatic distribution of the link.

5. **Rate limited and read only.** Portal routes are throttled per IP, perform no writes, and run outside the authenticated middleware group. Rendering reuses Inertia with a separate minimal layout, so the pages install nothing and work in any phone browser.

## Consequences

- Anyone holding the link can read that client's reports. This is the same trust model as a shared document link; it is acceptable because the office controls issuance and reset, the token is long, and the data is the client's own. A per-client passcode or OTP can be layered on later without changing the pages.
- Portal pages are branded for the organization and show a contact phone from the site's branch, so clients have a way back to the office without an app.
- Tests prove: link creation, idempotent re-post, rotation and permission; home scoping across clients; a completed report's content, message link and cross-client denial; and the waiting state for unchecked reports.
