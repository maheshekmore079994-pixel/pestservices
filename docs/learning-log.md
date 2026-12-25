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

## 2026-12-05 — office inventory boundary

- A product batch is organization-wide, but its visibility becomes operationally branch-scoped through positive balances at allowed stock locations. Decision: branch staff see only batches, expiry metrics, balances, and movements tied to their permitted locations; the shared product catalogue remains organization-wide.
- `quantity_received` duplicates the append-only movement ledger and can drift under retries or later corrections. Decision: receiving never increments that legacy field; current quantity and receipt evidence are derived from idempotent movements and the locked balance projection until the redundant column is removed by a later migration.
- Barcode tokens do not yet carry a location or visit-allocation scope sufficient for branch-safe office lookup. Decision: restrict generic barcode lookup to organization administrators until allocation/location linkage supplies a defensible narrower scope.
- Recalled products can be incorrectly reactivated through an intermediate inactive status. Decision: generic product editing cannot move a recalled product to any other state; a future controlled release workflow must capture approver and evidence.

## 2026-12-05 — private back-office access

- The initial release is an internal operations platform for administrators and invited staff, not a public customer-acquisition site. Decision: `/` enters the staff authentication flow, public self-registration is disabled, and future staff provisioning must be an authenticated, permission-checked, audited invitation or administrator action.
- Navigation visibility needs one consistent permission source across responsive web, future PWA/API clients, and packaged applications. Decision: Laravel shares a server-derived role, module-capability map, and action-capability map; clients may use it for presentation, while every endpoint continues to enforce authorization independently.
- Nature Pest Services will supply its current operational data after the core workflows stabilize, but the product must remain reusable by other pest-control organizations. Decision: keep organizations, branches, roles, terminology, units, service types, numbering, and imports configurable; demo and customer-specific records stay outside production migrations and domain rules.

## 2026-12-05 — existing register alignment

- The supplied material registers assign a unique printed code to each chemical container, bait cake, trap, or other material and later add site, service date, technician, return, and fault evidence. Decision: keep one configurable product catalogue and model every printed sticker as a durable evidence token linked to append-only issue/use/return/fault/loss events; do not create product-specific register tables.
- The job-slip and signed-slip sheets track document numbers issued to technicians separately from material stickers. Decision: introduce work-order/document custody linked to the appointment and service visit rather than overloading stock or equipment custody.
- The source files contain no formulas and include type/column anomalies, duplicate codes, partial-container quantities, preallocated blank codes, and free-text aliases. Decision: legacy data must enter a staging/import review workflow with source lineage, mapping, validation, reconciliation, and administrator approval before any ledger posting.
- The physical checklist mixes package counts with millilitres, litres, grams, kilograms, boxes, and partially used containers. Decision: retain explicit canonical units and add versioned package conversions; never infer a movement quantity from a package label or a formatted Excel value.

## 2026-12-06 — legacy seed and management controls

- The four material workbooks contain 1,872 unique importable sticker identities and one duplicate row; 1,149 rows carry historical use evidence that still requires client/site/visit reconciliation. Decision: seed product and token identity with source-file/sheet/row lineage, but do not invent stock movements, balances, or completed visits from ambiguous legacy joins.
- The chemical workbook currently contains 32 Responsar rows, while other products exist only in the dated checklist. Decision: keep all 29 real catalogue products, attach imported sticker rows only to the product explicitly identified by their source workbook, and mark checklist quantities for review rather than treating them as ledger balances.
- Role names alone did not make effective access reviewable by an administrator. Decision: keep role presets for speed, expose granular action permissions in staff management, persist the selected action list, and continue deny-by-default enforcement on Laravel endpoints.
- Deactivating a membership must close every authentication path, including passkeys and an already-open session. Decision: active-membership checks now cover credential/passkey login and every authenticated request; permission changes and deactivation remain audited.
- Pest-control dashboard benchmarks prioritize exception queues and drill-down alongside owner, service, technician, collection, and retention scorecards. Decision: show only operational analytics backed by current authoritative data and defer financial/retention scorecards until those ledgers exist.

## 2026-12-07 — workspace and access-model correction

- Hash links and mixed-purpose overview panels made unfinished capabilities look like broken modules. Decision: clients, service sites, stock movements, barcode evidence, roles, and activity use dedicated task routes with their own filters, pagination, details, and authorization boundary.
- Client billing identity and the physical service location are related but operationally independent. Decision: keep a compact client account workspace with drill-down, and manage visitable locations in a separate branch-scoped service-site workspace.
- Configuration-only roles do not provide organization-specific CRUD, while automatically propagating role edits can create an unexpected privilege escalation. Decision: system and custom roles are presets, memberships retain explicit permission snapshots, assigned roles cannot be archived, and preset edits do not silently mutate staff access (ADR 0003).
- Audit events existed as protected evidence but were invisible to office users. Decision: expose an organization-scoped, permission-controlled activity workspace while keeping the ledger append-only; branch managers do not inherit organization-wide activity access.
- The current seed covers the product checklist and four material-register workbooks, not the complete operational history. Decision: job slips, signed slips, and client/site/technician/service aliases must pass through a staged mapping and reconciliation workflow before they can create visits or ledger claims.

## 2026-12-07 — equipment custody control

- An append-only custody table is insufficient if the searchable asset row can still be edited directly. Decision: asset code, branch, status, custodian, location, condition, and due-date projections change only inside the locked equipment transition action; ordinary updates are rejected at the model boundary.
- Equipment custody and equipment service evidence overlap but are not the same record. Decision: custody transitions retain who/where/condition evidence, while completed inspection, maintenance, repair, or calibration creates a separate append-only service entry with provider, reference, performed time, condition, and next-due evidence.
- A missing report is an operational exception, not an approved disposal or write-off. Decision: reporting missing clears the current projection while preserving the last known custody in the event; recovery requires a verified branch location, and retirement remains deferred until an approval workflow exists.
- Correcting an equipment mistake must not erase the original assignment. Decision: only the latest eligible custody event can be corrected, the correction links through `reversal_of_id`, restores a validated prior projection, and remains visible beside the original evidence.

## 2026-12-08 - equipment command and correction hardening

- Controller authorization is insufficient for commands that will later be called by mobile sync, imports, or scheduled work. Decision: reusable equipment registration and custody commands independently enforce active membership, granular action permission, and branch assignment; web authorization remains a separate first gate.
- A historical projection is untrusted input even when it was written by an older application version. Decision: a linked correction must pass the complete current status/location/custodian/condition invariant before restoration, and unsafe legacy projections become reconciliation exceptions.
- Registration is a single asset-creation fact, not a repeatable custody transition. Decision: only the dedicated organization-locked registration command may append `registered`; the generic transition command rejects duplicate or unsupported event types.
- Eloquent append-only guards protect normal application writes but do not prevent privileged raw SQL or guarantee composite tenant identity at the database layer. Decision: production database privileges/triggers and tenant-integrity verification remain a release gate; the product must not claim database-enforced immutability until that gate is demonstrated.
- Operational equipment visibility does not imply access to maintenance spend or the staff directory. Decision: equipment service cost requires a separate permission, assignment choices are returned only to authorized dispatchers/storekeepers, and staff email addresses are omitted from the equipment payload.

## 2026-12-08 - work-order and physical-document boundary

- The job-slip workbook separates planned service rows from `Given`/`Return`, while the signed-slip register assigns permanent codes and separately records issue evidence. Decision: freeze appointment data into a work order and retain each numbered paper as its own single-use custody identity; never reduce both controls to appointment columns.
- Returning a numbered paper proves office custody, not the chemicals used, findings recorded, customer acknowledgement, or supervisor acceptance. Decision: `submitted` and `custody_reconciled` remain pre-completion states, and the generic appointment endpoint can no longer mark an in-progress service completed.
- UI capability hiding can still leak office preparation choices in page data. Decision: option payloads, exception totals, and detail queries must be scope-filtered independently of button visibility; technicians receive only their assigned work orders and no unneeded appointment or available-slip options.
- A changed draft must not be issued from a stale appointment snapshot. Decision: issue revalidates the snapshot, appointment state, technician, and current branch assignment; cancelling the draft preserves its evidence and permits a replacement revision.
- A recovered single-use slip must remain traceable to its original work order. Decision: recovery ends at `recovered_returned`; it never restores `available`, and a dedicated test attempts reuse on a different work order.

## 2026-12-08 - guarded visit completion and material reconciliation

- A technician declaring unused material returned does not prove office custody. Decision: retain `return_reported` as an unresolved exception and post the return movement only after a different authorized office actor counts and accepts it; unusable batches are forced into quarantine.
- A loss report is evidence of an exception, not authority to reduce stock. Decision: only a different actor with loss-approval permission can post the loss movement; a rejected loss remains in history and allows the quantity to be accounted for by a later valid outcome.
- One-time sticker evidence and divisible bulk material need different outcome rules. Decision: a sticker-backed allocation accepts one full-quantity outcome, while untagged bulk allocations can be split across consumed, returned, waste/damage, and approved-loss entries.
- Submitted service notes are audit evidence, not an editable form. Decision: canonicalize and hash each immutable submission, link corrections as new revisions, and forbid technician self-review.
- Appointment, work-order, visit, paper custody, and material status are related projections with different proof thresholds. Decision: expose separate technician, reviewer, and inventory queues, and project all three operational records to completed only through the guarded visit-completion command.
- Responsive screens alone do not provide offline reliability. Decision: keep commands idempotent and record device capture time now, but label the current workflow as requiring online validation until a durable encrypted outbox, conflict handling, and real-device recovery tests exist.

## 2026-12-09 - hostile visit-control correction

- Requiring office reconciliation before evidence submission would delay or lose on-site facts, while allowing submission with unreported issued quantity can strand stock after the work order advances. Decision: require every issued quantity to have a field outcome or unresolved exception report before submission, allow independent office resolution afterward, and keep final completion gated on exact reconciliation.
- Controller-only removal of generic work-order start/submit still left mobile, import, or console callers able to bypass structured visit evidence. Decision: the authoritative work-order domain now rejects those transitions; only the service-visit lifecycle can project field start and submission.
- Technician-entered waste or damage is financially equivalent to a stock write-off. Decision: record it first as a report and require a different authorized office actor to approve or reject it before posting the waste movement.
- A technician-reported return quantity is not proof of what reached the office. Decision: office receipt records a physical count; a lower count rejects the report without moving stock, preserves both values, and requires corrected return/loss outcomes before reconciliation.
- A valid custody location can outlive a technician's branch access. Decision: revalidate active organization and branch membership at material issue time so stock is never issued to removed staff.
- Permission-driven module grouping can accidentally expose dead navigation links to custom roles. Decision: each submenu is gated by its own action capability, and visit-only or return-only roles receive only usable routes and options.

## 2026-12-09 - release-gate visit hardening

- A product can be recalled or a batch can expire after valid issue but before delayed field entry. Rejecting the truthful custody exit would force a false return/loss or permanently strand the visit. Decision: allow consumption only through the exact open issued allocation and assigned/takeover command while generic movement, issue, and transfer rules remain restricted.
- Deactivating a technician after field work previously stranded both service evidence and issued stock. Decision: permit a separately authorized office takeover only when the original technician is inactive or no longer branch-assigned; preserve the original custody identity, acting user, and mandatory takeover reason and retain independent review.
- Server rejection without visible dialog errors makes a guarded workflow look inert and encourages duplicate attempts. Decision: every visit/material command dialog owns a stable idempotency key, blocks duplicate submission, validates high-risk date/quantity inputs, and renders the first server/domain error inline.
- Append-only immutability alone is insufficient when an already reconciled outcome is later proven wrong. Decision: post-reconciliation material correction must be a separately approved reversal-and-repost chain linked to the original movement/event; it remains a mandatory production gate and may not be substituted with direct edits.

## 2026-12-16 - post-reconciliation corrections and the Field Ledger visual system

- Independence for a correction has three parties, not two: the requester, the actor who posted the original outcome, and the reporter of the original exception. Decision: the approver must differ from all three, and a second correction on the same allocation needs yet another independent approver because the first approver is now an outcome actor; small branches therefore need an owner/administrator fallback.
- Reopening the restricted-consumption rule to `reconciled` allocations would have let any later caller consume against closed allocations. Decision: the stock boundary accepts a corrected consume only when the allocation is reconciled, the command carries the approved-correction marker, and the actor holds correction-approval authority; the open-allocation path is unchanged.
- "Effective outcome" is now computed in four places (domain total, controller accounting, completion guard, and the ready-to-reconcile SQL count). Decision: every reader must exclude events that have a `reversal_of_id` pointer; consolidating these into one query scope is a follow-up before reports are built on them.
- The inset sidebar variant paints the sidebar colour as the whole page frame. Decision: a dark forest frame around a paper-coloured workspace works only when every shell component (logo, footer seal, avatar, header) uses `sidebar-*` tokens rather than hard-coded brand classes; the shared theme now also exposes `signal`, `ink`, `font-display`, and `page-shell`/`eyebrow`/`stat-tile`/`hero-mesh` utilities so pages stop re-declaring them.
- Headless Chrome reports `prefers-color-scheme: dark` by default, so a single capture pass silently verifies only dark mode. Decision: rendered QA must set the appearance explicitly and capture both themes plus a 390px mobile pass.
- `BrowserDemoSeeder` already chains the equipment, work-order, visit-execution, and legacy seeders; invoking them again individually fails on state that the first pass legitimately advanced. Decision: rendered QA runs only `BrowserDemoSeeder`, and the domain-action seeders stay idempotent rather than being made re-runnable from arbitrary states.

## 2026-12-16 - database-level immutability, restore rehearsal, and audit packs

- Model-level append-only guards do not protect against privileged SQL, imports, or future services. Decision: generate `BEFORE UPDATE`/`BEFORE DELETE` abort triggers and `BEFORE INSERT` tenant-match triggers for every ledger table from one PHP definition, and have the verification command read the same definition, so a missing or renamed trigger is detected rather than assumed.
- Laravel's `unprepared`/`whereRaw` helpers are typed `literal-string` under PHPStan, which rejects generated DDL. Decision: execute generated trigger statements through the PDO handle in one shared helper instead of weakening the static-analysis rule or inlining dozens of literal statements.
- A tenant-match trigger must treat a missing parent as a mismatch; otherwise an orphan insert would pass on SQLite because `NULL IS NOT NULL` semantics differ from MySQL's `<>`. Decision: SQLite uses `IS NOT` against the parent subquery and MySQL checks `<> OR IS NULL` explicitly.
- `stock_balances` keys batches by `batch_key` (`NO_BATCH` for unbatched stock), not by nullable `product_batch_id`. Decision: the balance-equals-movements check compares `coalesce(product_batch_id, 'NO_BATCH')` to `batch_key` so unbatched balances are verified rather than skipped.
- A backup that omits triggers restores cleanly and looks complete. Decision: the restore rehearsal certifies a copy only when row counts and primary-key hashes match and the copy passes the full integrity verification, which fails on missing triggers.
- Auditors need to verify evidence without trusting the application. Decision: audit packs carry a per-file SHA-256 manifest and their own hash is appended to a trigger-protected `export_jobs` ledger and to the audit trail, with every download audited; links expire, ledger rows do not.
- `now()` in Laravel 13 may return an immutable Carbon under static analysis, which rejects assignment to `Carbon`-typed model properties. Decision: use `Carbon::now()` where a mutable instance is required and accept `CarbonInterface` in report query signatures.

## 2026-12-16 - attachment evidence with content controls

- Client-declared MIME types and extensions are untrusted. Decision: sniff the stored bytes with `finfo`, require the magic bytes to agree with the sniffed type, and derive the stored extension from the sniffed type, never from the upload name.
- Image and PDF evidence can still carry active content (HTML/JS polyglots, PHP tags, PDF JavaScript, launch actions, embedded files, archives, executables). Decision: a built-in heuristic scanner refuses these before any byte reaches the evidence disk, and an optional ClamAV adapter runs after it; an unreachable antivirus refuses the upload rather than passing it unscanned.
- A refused upload is itself evidence of an attempted bypass. Decision: refusals write a `visits.attachment.refused` audit event with the sniffed type, hash, and findings, and the file is never stored.
- Photos that are not part of the hashed evidence can be swapped after review without changing the version hash. Decision: the submit command embeds a manifest of current, clean attachments (id, kind, SHA-256, size, capture time) into the evidence before hashing, so a retake after submission forces a new revision.
- Retakes must not erase the earlier photo. Decision: attachments are append-only and a retake links to the original through `supersedes_id` (unique, one replacement per file); the manifest lists only unsuperseded files while the originals stay visible as "replaced".
- Inline rendering of user-supplied files is an XSS vector even for images. Decision: evidence is served with `nosniff`, a sandboxing CSP, `no-store`, the SHA-256 header, inline only for images and as a download for PDFs, and every view is audited.
- A trigger migration that iterates the full ledger map breaks when a later migration adds a ledger. Decision: the original migration installs triggers only for tables that exist at its run time and each new ledger migration installs its own triggers through the shared helper.

## 2026-12-16 - offline outbox and replay receipts

- Queuing HTTP responses or optimistic local state would let the client declare a visit started or submitted without the ledger agreeing. Decision: queue commands only, encrypt them at rest, and change UI state solely on server receipts.
- Replaying offline commands through a sub-request would re-run CSRF and session middleware with a synthetic request and hide which rules applied. Decision: the replayer validates with the same FormRequest rules and permission and calls the same domain action directly, so authorization and idempotency are provably identical to the online route.
- A command id reused with a different payload cannot get a second receipt under the same unique key. Decision: the original receipt stays authoritative, the tampered attempt is written to the audit trail, and the client receives an unsaved `rejected` receipt so it stops retrying.
- A nonexistent target record is a client error, not a ledger conflict. Decision: `ModelNotFoundException` maps to `rejected`; only `DomainException` (the ledger moved on) and stale capture times map to `conflict`, because those need a human decision.
- Inertia's visit options expose success and validation callbacks but no network-exception callback in the typed API. Decision: detect "finished without success or error" in `onFinish` and route that case to the outbox instead of silently dropping the command.
- A service worker that caches writes or evidence would turn an offline fallback into a correctness bug. Decision: the worker caches only build assets and the offline page, never `/sync`, attachments, exports, or non-GET traffic, and the outbox is independent of it.

## 2026-12-22 - finance control and MySQL release rehearsal

- Idempotent replay is still an authorization attempt. A collector may lose assignment or an administrator may lose authority after the first command. Decision: every finance replay rechecks current authorization and compares a canonical request fingerprint; the original result is returned only for the same currently authorized command.
- A broad `finance.payments.collect` capability exposed branch invoices to field collectors. Decision: field collection is restricted to invoices linked to a work order assigned to that collector, while `finance.payments.manage` remains the explicitly broader office authority.
- SQLite success hid two MySQL production failures: WAMP defaulted new tables to MyISAM and Laravel-generated identifiers exceeded MySQL's 64-character limit. Decision: select InnoDB explicitly and require a clean MySQL migration, seed, and integrity verification before release.
- Legacy workbook row `NFS-DEC-540` contains Excel serial `20582` (1956) between 2026 records. Correcting it automatically would invent evidence, while inserting it into a MySQL `TIMESTAMP` fails. Decision: retain the raw value and a rejection marker in metadata, keep consumption based on the recorded site, leave `consumed_at` empty, and require human mapping review.
- Finance projections need database protection as well as append-only event ledgers. Decision: block deletion and posted-field mutation with triggers, include the projections in audit packs, and verify totals, balances, references, refunds, cash links, and expense links through the integrity command.
- A restore runbook that asks operators to add an application connection at incident time is not an executable control. Decision: ship the restricted `restored` connection with environment-only credentials and prove the documented dump, restore, row/hash comparison, trigger verification, and sealed audit-pack flow before release.

## 2026-12-24 - field mode for technicians

- The same screens cannot serve a dispatcher at a desk and a technician on a two-wheeler. Decision: the server derives a `fieldMode` flag from permissions (executes assigned visits, holds no review, completion, or dispatch authority) and the client renders simplified copy, large single-purpose buttons, collapsed detail, and a bottom tab bar for those users. Office layouts are untouched, and nothing is gated by `fieldMode` on the server, so it is a presentation decision, not an authorization one.
- Technicians do not remember work email addresses. Decision: `users.phone` is a nullable unique identifier, normalised to national digits, and the login form accepts either value in the same field; Fortify's `authenticateUsing` picks the lookup column from the shape of the input. Email stays required because password reset, verification, and passkeys depend on it.
- A language chosen before sign-in must survive until the user's saved preference is known. Decision: a guest `PATCH /locale` stores the choice in the session; the shared `locale` prop and the locale middleware fall back to the session when there is no authenticated user, and a saved user preference always wins.
- Full-page phone screenshots show a fixed bottom bar in the middle of the image. This is a capture artefact, not a layout bug; judge fixed elements from the viewport, not from stitched captures.

## 2026-12-24 - duty sessions and location tracking

- "Employee tracking" from a browser cannot mean continuous background trails: pages are suspended when the screen locks and iOS stops geolocation entirely. Decision: track presence per shift (explicit start/end duty), send the latest fix on an interval while the page is alive, and mark positions stale in the office view instead of pretending to be precise (ADR 0009).
- Location pings are personal data with a retention period, which conflicts with append-only ledgers. Decision: keep pings as expiring telemetry outside the trigger-protected ledgers, and copy the positions that are evidence (visit start and submit) into the immutable visit event metadata, so pruning never weakens the evidence chain.
- A device must not be able to report a position its owner did not agree to share. Decision: the server refuses pings with 409 unless there is an open duty session for that user from the same device id, and the client treats 409 as "refresh duty state", never as a retry.
- SQLite returns decimal columns as floats while MySQL returns strings. Decision: cast coordinates to floats at the presentation boundary so Inertia props are identical on both drivers and tests assert numbers.
- The technician role preset includes `appointments.dispatch` (technicians mark themselves en route or arrived), so a field-mode rule that excluded dispatchers by that permission would have excluded every real technician. Decision: field mode excludes office authority by `appointments.create`, `visits.review` and `visits.complete` instead.

## 2026-12-24 - technician "My day" spotlight and journey strip

- A list of equal cards makes a technician decide where to start; Excel never asked them to. Decision: the field home elevates one "Up next" visit (the in-progress one, otherwise the earliest open one) with its time, how late or how soon it is, the site address, access notes, and Navigate and Call buttons, and demotes everything else to a numbered list.
- Status words such as "submitted" and "reviewed" are office vocabulary. Decision: field mode shows a five-step journey strip (To do, Working, Sent, Checked, Done) on every visit card, with the "needs a fix" state coloured amber on the Sent step, so progress is read from shape and colour rather than terminology.
- Navigation and phone links need no new data model: the shared visit presenter already joins site address, coordinates and contact phone, so the same row feeds the office tables and the field buttons. Deep links go to Google Maps directions with coordinates when present and the address otherwise.
- Progress counters that reset at midnight hide carried-over work. Decision: the progress ring counts only today, and visits still open from earlier days stay in their own section rather than inflating or hiding the ring.
- Office dashboards that gain a tracking feature need a door to it. Decision: the metric tile row adds "Technicians on duty" linking to the team view only for users with `tracking.view`; the row is flow-column so a seventh tile does not break the grid.

## 2026-12-24 - Android wrapper and review-log closure

- "Where is the Android app?" is a distribution question, not a capability question. The PWA already does everything the field needs on Android; what non-technical staff lack is an ordinary Install button. Decision: ship a Trusted Web Activity wrapper of the same site (ADR 0010) instead of a second client, with the asset-links statement served by Laravel from environment values so the package and the site stay in agreement.
- A wrapper without a verified fingerprint still runs; it just shows Chrome's address bar. Decision: treat that as the documented degraded state and make the asset-links endpoint return an empty, valid list until a key exists, so nothing breaks before signing is set up.
- Nobody on the team has Android Studio. Decision: build the APK and bundle in GitHub Actions (Ubuntu runners ship the Android SDK) so the deliverable is a downloadable artifact, and keep release signing behind repository secrets.
- The "mm/dd/yyyy" complaint on phone date fields is Chrome's locale formatting, not the app's. Native pickers open the phone's own wheel in the phone's language; a custom calendar would be worse for the audience. Decision: closed as kept-on-purpose.
- Zero-balance legacy rows made the stock page three times longer than its useful content. Decision: a "Stock on hand" filter (any, in stock only, nothing on hand) rather than hiding legacy rows outright, so the imported catalogue stays auditable.
- The shared button's icon size was 36 px, below the 40 px touch guideline, and it was the source of every under-size target the review counted. Decision: raise it once in the shared component rather than per table.

## 2026-12-25 - route ordering (Day plan)

- Route order is advice to the phone, not a schedule change. Decision: `appointments.route_sequence` is a plain nullable position set by the office; scheduled times, statuses and assignments are untouched, and the technician's My day sorts by sequence first and time second, so an unplanned day behaves exactly as before.
- Road routing needs a paid API and a data-sharing agreement; most demo sites have no map pin yet. Decision: suggest with straight-line nearest-neighbour from the earliest stop, append unpinned sites in time order, label distances "as the crow flies", and hand the real navigation to Google Maps through a multi-stop directions link.
- Reordering must not race with the dispatcher's own changes. Decision: a manual order is accepted only when it names exactly the plannable stops of that technician-day; otherwise the request is rejected with a "reload the day" message instead of silently dropping a stop.
- Adding a foreign key to `appointments` makes SQLite rebuild the table, and the immutability triggers that reference it then fail. Decision: `route_planned_by` is a plain integer column; the planner is also recorded in the audit event.

## 2026-12-25 - outbound messaging (SMS / WhatsApp)

- Texting clients without a record of what was sent would recreate the WhatsApp-from-personal-phones problem the product replaces. Decision: every message is an `outbound_messages` row before delivery, linked to its appointment or visit, with the provider result written back; the office reads it under Messages sent (ADR 0011).
- No provider contract exists yet, and Indian SMS needs DLT registration that takes days. Decision: a `log` gateway is the default so the feature is complete and testable now; the UI states plainly that nothing reaches a phone until the driver is switched, instead of pretending.
- Validation rule keys cannot address array keys that contain dots (`events.appointment.scheduled` is read as a nested path). Decision: the settings form submits the list of enabled event keys and the server rebuilds the full map.
- Queued delivery after a rolled-back booking would message a client about a visit that does not exist. Decision: jobs are dispatched `afterCommit`, and an idempotency key per event guarantees a retry never sends twice.
- A small team should not need Supervisor to send texts. Decision: the scheduler drains the queue every minute, so the one cron line already required for retention also delivers messages.

## 2026-12-25 - client portal

- Clients will not create accounts to see a pest-control report; the link itself has to be the credential. Decision: one 48-character portal token per client, issued and reset by the office with audit events, read-only pages under `/portal/{token}` with no session (ADR 0012).
- Showing a report before review would let a client read evidence that may still be corrected. Decision: the report body, photos and products used are served only for `completed` visits; earlier states render "being checked by our office" with no evidence.
- Attachment URLs behind a login are useless in a WhatsApp message. Decision: the portal streams photos itself, scoped to the client's completed visits, photo kinds only, scan-clean only, current version only.
- The "service done" text needs a destination. Decision: completing a visit issues the token if missing and queues `visit.completed` with the exact report URL, so messaging and portal ship together.
- Larastan types an `array`-cast attribute without a docblock as `array{}|string`, which makes every offset read a reported error. Decision: declare `@property array<string, mixed>|null $evidence` on the version model instead of suppressing.

## 2026-12-25 - go-live preparation

- The live site answers on plain HTTP. Installable PWA, service worker, geolocation and clipboard are all HTTPS-only in Chrome, so none of the technician work shipped this week functions on the current address. Decision: HTTPS is step 0 of the deployment runbook, before any build or migration.
- Rolling back migrations in production would delete messages, route plans and portal tokens that are append-only by policy. Decision: code rollback only; additive schema stays, and data rollback means restoring a backup.

## 2026-12-25 - git deployment from cPanel

- Shared hosting has PHP but no Node, and the owner was uploading `public/build` as a zip by hand. Decision: GitHub Actions builds and force-pushes a `release` branch (code plus `public/build`); the server only ever `git reset --hard`s to it, so a deploy is one command in the browser Terminal and nothing is built or edited on the server.
- Deploying untested code is the main risk of push-to-deploy. Decision: the release branch only moves when `composer test` passes in the same workflow run.
- cPanel's default `php` is often 7.x while the app needs 8.3. Decision: `deploy.sh` probes the EasyApache 8.4/8.3 binaries before falling back to `php`, and runs composer through the chosen binary.
- The lock file was resolved on a PHP 8.4 machine and pins Symfony 8.1, which needs PHP 8.4.1, while CI and `composer.json` said 8.3; every CI run since then failed at `composer install`. Decision: the project requires PHP 8.4 everywhere (composer.json, workflows, `deploy.sh`, runbooks) rather than downgrading forty packages to fit an older runtime.

## 2026-12-25 - Android build and in-app install

- The Android workflow had never built: in a Groovy double-quoted string `\\"` is an escaped backslash followed by a string terminator, so the asset-links JSON broke parsing of `app/build.gradle` and Gradle reported the error at `android {`. Found by building locally with the command-line SDK after GitHub refused anonymous log access. Decision: write `\\\"` so the APK resource carries `\"`, verified with `aapt2 dump resources`.
- Debug-signed APKs cannot update each other and never pass asset-links verification. Decision: one persistent release key, kept outside the repository with the backups; the workflow publishes the signed APK as the GitHub release `android-latest` so a permanent download link exists, and the version code is the workflow run number so every build is an upgrade.
- "Download the app" must live inside the application, not in a runbook. Decision: a **Get the app** page for every role with the browser install prompt when the browser offers it, platform steps otherwise, the signed APK button when `NATUREPEST_ANDROID_APK_URL` is set, and a one-tap share of the link to a colleague.

## 2026-12-25 - shipping the APK with the website

- A Trusted Web Activity wrapper only opens the website, so it changes about once a year. Decision: build the signed APK once on the owner's machine and commit it under `public/downloads` (703 KB), served from our own domain. The website's release pipeline then distributes it with no GitHub secrets, no releases page and no extra `.env` keys; CI remains the path for Play bundles and uses version codes above the committed one.
- The signing-key fingerprint is not a secret (it is published at `/.well-known/assetlinks.json`), so it belongs in config as the default rather than in every environment's `.env`.
- The GitHub-hosted build failed at "Build debug APK" while the identical build passed locally; logs are not readable anonymously and posting them publicly was ruled out. The one environmental difference is the SDK on the runner image, so the workflow now installs `platforms;android-34` and `build-tools;34.0.0` explicitly and runs Gradle with `--stacktrace`.
- Login screens for non-technical staff should have one path. Passkey sign-in and language choice moved out of the login page into Settings, where each person sets them once.

## 2026-12-25 - why the installed Android app showed a browser bar

- Chrome verifies a Trusted Web Activity by downloading the site's `/.well-known/assetlinks.json` itself and it honours that response's `Cache-Control`. The live server had an empty `NATUREPEST_ANDROID_FINGERPRINTS=` line, so the file said "no app is trusted"; after the config fix the phone kept the empty copy for the full hour we had set, and Google's own verification service cached it too. Decision: an empty env value now falls back to the release key, and the statement is served with a five-minute lifetime, so a correction reaches installed phones quickly.
- Verified on a real phone over USB debugging (Xiaomi, Android 16, Chrome 159): after the cache expired the app opens full screen with the app's status-bar colour and its own icon, and the back button leaves the app rather than showing a browser tab.
- Public JSON such as the asset-links statement must not start a session or set cookies; the route now runs without the session, CSRF and Inertia middleware.
- The live site had no security headers at all. Decision: `SecurityHeaders` middleware on every web response (HSTS when HTTPS, nosniff, SAMEORIGIN frames, strict referrer policy, camera and geolocation limited to our own origin).
- Walkthroughs recorded by driving the real phone over `adb` (`screenrecord`, `input tap`) expose behaviour that emulated captures miss: the drawer-stays-open bug only showed up there. Two practical notes: `/sdcard/...` arguments must be passed with `MSYS_NO_PATHCONV=1` from Git Bash or Windows rewrites them, and menu tap positions shift when the current section is expanded, so start such sequences from the dashboard.
