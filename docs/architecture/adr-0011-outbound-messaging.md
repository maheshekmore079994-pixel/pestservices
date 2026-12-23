# ADR 0011: Outbound SMS and WhatsApp messaging

- Status: accepted
- Date: 2026-12-25

## Context

Clients of a pest-control business expect the same courtesy texts they get from any service company: "booked", "on the way", "done, here is your report". Technicians who do not open email need to be told when a new visit lands on their day. The office currently does this by hand from personal phones, which is unrecorded and inconsistent. Indian SMS requires a DLT-registered sender and approved templates; WhatsApp Business requires Meta-approved templates. Nothing in the product should depend on a specific vendor contract being signed first.

## Decision

1. **Messages are records first, deliveries second.** Every message the system decides to send is written to `outbound_messages` (`queued`) before anything leaves the server. Delivery updates the same row to `sent`, `logged`, `failed` or `skipped` with the provider id or error. The row is scoped to organization and branch, linked to the appointment or visit that caused it, and never deleted. The office sees all of it under _Messages sent_.

2. **One gateway interface, swappable by configuration.** `MessageGateway` has two implementations: `log` (default; writes to the application log, marks the row `logged`, delivers nothing) and `twilio` (SMS and WhatsApp through one API). The driver is `NATUREPEST_MESSAGING_DRIVER`; credentials live in `config/services.php`. Adding MSG91, Gupshup or a WhatsApp Cloud API client is one class and no schema change. The UI always says honestly whether delivery is connected.

3. **Templates live in code, in three languages, with a fixed placeholder set.** `Templates` holds the short texts (English, Hindi, Marathi) for: visit booked, moved, cancelled, technician on the way, service completed with report link, new visit assigned to a technician, and a test message. Clients receive the organization's default language; staff receive their own. Provider-side template ids (DLT, WhatsApp) are a deployment concern mapped in the provider console to these same texts.

4. **The organization decides what goes out.** Administrators choose the channel (SMS or WhatsApp), the name shown, a master switch, and which events send, under _Settings → Messaging_. Defaults are on, because the default gateway delivers nothing; turning on a real gateway is a deliberate server change. Clients and staff with no phone number simply receive nothing.

5. **Exactly once per event.** An idempotency key (template, related record, recipient number, variant such as the scheduled time) is unique per organization, so retries, double submits and replayed offline commands cannot send the same text twice. Delivery runs as a queued job with bounded retries, queued after the surrounding transaction commits, so a rolled-back booking never messages anyone.

6. **No inbound, no two-way yet.** Replies, delivery receipts via webhooks and client opt-out are not in this iteration. Opt-out is handled operationally by removing the phone or switching the event off; a per-client preference is the natural next step and fits the existing table.

## Consequences

- A cron entry running `schedule:run` is required on the host; it drains the queue every minute, so no long-running worker is strictly needed for a small team.
- Message bodies contain client names and sites; the log gateway writes them to `storage/logs`, which is already treated as sensitive. Retention of `outbound_messages` follows the organization's data policy; a prune command can be added like `tracking:prune` if volume requires.
- The technician "new visit" text links to the app; the client "service completed" text links to the client portal, which is the next slice.
- Tests prove: booking messages client and technician with the right numbers and languages, en-route and cancellation fire once each, switched-off events and missing phones send nothing, Twilio payloads and failures are recorded, and the page and settings are permissioned.
