# Learning log

This is an append-only record of findings that should influence later runs. Record evidence and the resulting decision; do not use it as a general activity diary.

## 2026-11-28 — greenfield foundation

- The provided GitHub repository was empty. The project can adopt the current official Laravel React starter without legacy migration constraints.
- Current official starter: Laravel 13, React 19, Inertia 3, TypeScript, Tailwind 4, shadcn/ui, Fortify authentication. Decision: use the official starter and keep application code in one modular deployment initially.
- A sticker alone cannot prove chemical consumption. Decision: model SKU, batch, one-time allocation token, serialized asset, scan event, and movement separately.
- Audit readiness depends on the chain from service evidence through inventory and finance. Decision: prioritize the ledger/reconciliation spine ahead of route optimization or advanced CRM automation.
- Weak field connectivity is expected. Decision: every future field mutation must have a client-generated idempotency key and visible sync state; offline completion remains pending verification.
- Separate web, desktop, and mobile codebases would slow validation. Decision: responsive PWA first, packaging only after real device requirements are demonstrated.
- India-specific pesticide records and DPDP obligations are material but exact local formats require professional confirmation. Decision: preserve necessary structured data now and treat jurisdictional sign-off as a production gate.

## 2026-11-28 — hostile inventory review

- Aggregate-only balance checks can read stale data during concurrent issue commands. Decision: maintain a transactionally locked `stock_balances` projection and reconcile it to append-only movements; serialize initial organization commands until MySQL concurrency tests prove a narrower lock boundary.
- Idempotency keys without payload comparison can hide changed retries. Decision: store a canonical request fingerprint and reject key reuse with a different payload.
- Mixing entered units in one balance corrupts quantities. Decision: the ledger accepts only the product base unit; a later conversion boundary must preserve entered quantity, unit, and conversion version as evidence.
- Eloquent model guards are not database immutability. Decision: restrict parent deletion and describe the current trail as application-enforced append-only/tamper-evident groundwork; production database privileges, hash manifests, and restore tests remain release gates.
- The disposable sticker needs its own digital lifecycle independent of stock quantity. Decision: persist every token transition as an append-only scan event with a request fingerprint; permit consumption only from `issued`, so duplicate scans and offline retries cannot silently consume twice.

## 2026-11-28 — first usable office slice

- A newly registered owner previously reached an empty dashboard with no way to establish the tenant boundary. Decision: make organization and first-branch setup an explicit, audited transaction before allowing operational records.
- Client records and physical service locations have different lifecycles and audit meaning. Decision: keep billing/contact identity on the client and visitable addresses on organization-scoped service sites; archive either record instead of hard-deleting service history.
- Visual QA failed before opening the application because the Windows Computer Use native pipe was absent. Decision: treat the desktop helper as test infrastructure, document its setup separately, and keep command-level verification running while the helper is repaired.

## 2026-11-28 — scheduling control boundary

- Organization membership alone is too broad for dispatch work. Decision: appointment queries and mutations use the employee's allowed branch set, and every client, site, branch, and technician reference is revalidated server-side.
- Appointment state is operational evidence, not an editable label. Decision: allow only explicit forward/controlled rollback transitions and append every change to status history with actor, reason, server time, and a matching audit event.
- Office-entered local appointment times can become ambiguous evidence. Decision: require an IANA timezone with local input, convert to UTC on the Laravel boundary, and retain the chosen timezone for display and audit context.
