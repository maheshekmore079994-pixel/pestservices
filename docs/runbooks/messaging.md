# Runbook: client and staff messages (SMS / WhatsApp)

Owner: administrator. The app can text clients when a visit is booked, moved, cancelled, on the way or done, and text technicians when a visit is assigned to them (ADR 0011). Until a provider is connected, messages are written to the server log only and shown as "Logged only" under **Messages sent**.

## What the office controls (no server access needed)

**Settings → Messaging** (administrators):

- Master switch, channel (SMS or WhatsApp), the name that starts each message.
- Which moments send a message. Default: all on.
- **Send a test** to any mobile number.

**Messages sent** (dispatchers, managers, administrators): every message with its outcome. Expand a row to see the full text, the provider reference and any error.

Phone numbers come from the client record (**Clients & sites**) and the employee record (**Team & access**). Any Indian format works; the system sends to +91 followed by the ten digits.

## Connecting a provider (server, once)

The app ships with a Twilio driver, which covers both SMS and WhatsApp from one account. Other Indian providers (MSG91, Gupshup, Kaleyra) can be added as a second driver later.

1. Create a Twilio account, buy or register a sender:
    - **SMS to India** requires DLT registration: register the business as a Principal Entity on a telecom DLT portal (Jio, Airtel, Vodafone Idea or BSNL), register a 6-character sender id, and register each template text below. Twilio documents the steps under "India SMS DLT". Approval takes a few working days.
    - **WhatsApp** requires a WhatsApp Business account connected to Twilio and Meta-approved message templates. For testing, Twilio's WhatsApp sandbox works immediately with phones that have joined the sandbox.
2. On the server, set in `.env`:

    ```
    NATUREPEST_MESSAGING_DRIVER=twilio
    TWILIO_SID=ACxxxxxxxx
    TWILIO_TOKEN=xxxxxxxx
    TWILIO_SMS_FROM=NPSRVC            # DLT sender id, or an E.164 number outside India
    TWILIO_WHATSAPP_FROM=whatsapp:+14155238886   # sandbox, or the approved business number
    ```

    then `php artisan config:cache`.

3. Make sure the scheduler runs: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. It delivers queued messages every minute (and prunes location pings). A dedicated `php artisan queue:work` process under Supervisor is optional and makes delivery near-instant.
4. Open **Settings → Messaging**, send a test to your own phone, then check **Messages sent**.

## Template texts to register

Register these with DLT / Meta exactly, replacing `{...}` with the provider's variable syntax (`{#var#}` on DLT, `{{1}}` on WhatsApp). The app fills the variables in this order.

| Event                     | English text                                                                                          |
| ------------------------- | ----------------------------------------------------------------------------------------------------- |
| Visit booked              | `{org}: {service} booked at {site} on {date} at {time}. Ref {number}.`                                |
| Visit moved               | `{org}: your {service} at {site} is now on {date} at {time}. Ref {number}.`                           |
| Visit cancelled           | `{org}: the {service} at {site} on {date} is cancelled. Ref {number}. We will contact you to rebook.` |
| Technician on the way     | `{org}: {technician} is on the way to {site} for {service}. Expected around {time}.`                  |
| Service done, report link | `{org}: service at {site} is complete. View your report: {url}`                                       |
| New visit for technician  | `{org}: new visit for you: {client}, {site}, {date} {time}. Open My day: {url}`                       |
| Test                      | `{org}: test message. If you can read this, messaging is set up correctly.`                           |

Hindi and Marathi versions are in `app/Domain/Messaging/Templates.php`; register them too if clients receive messages in those languages (the client language follows the organization's default language).

## If something does not work

| Symptom                                          | Cause and fix                                                                                                   |
| ------------------------------------------------ | --------------------------------------------------------------------------------------------------------------- |
| Everything shows **Logged only**                 | Driver is `log`. Set `NATUREPEST_MESSAGING_DRIVER=twilio` and the credentials, then `config:cache`.             |
| Rows stay **Waiting to send**                    | The scheduler or queue worker is not running. Check the cron entry; run `php artisan queue:work --once`.        |
| **Failed** with "unverified" or "not registered" | Trial accounts can only text verified numbers; Indian SMS needs the DLT sender and template approved.           |
| **Failed** with "63016" or template error        | WhatsApp outside the 24-hour window needs an approved template that matches the text exactly.                   |
| Client got nothing, no row in Messages           | The client record has no phone, or the event is switched off in Settings → Messaging.                           |
| Duplicate message feared                         | Not possible for the same event: the idempotency key blocks a second send. Check Messages sent for the one row. |
