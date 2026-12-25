# Progress log

Short, dated delivery reports belong here. Reusable findings and decisions belong in `docs/learning-log.md`; architectural changes belong in ADRs.

## 2026-12-05 — private back office and inventory office workflow

Completed:

- Replaced the public landing route with staff authentication/dashboard routing.
- Disabled public registration while retaining password reset, verification, MFA, and passkeys.
- Added server-generated authorization capabilities and permission-filtered menu, submenu, and sub-submenu navigation.
- Delivered product catalogue, stock locations, batch/expiry visibility, ledger-based receiving, movement history, cost masking, and protected barcode lookup.
- Added realistic local-only browser demo data for clients, appointments, products, batches, locations, and balances.
- Removed obsolete public registration and welcome React pages.

Verification:

- Backend: 98 tests, 511 assertions.
- PHP formatting and static analysis: passed.
- Frontend formatting, lint, and TypeScript: passed.
- Production build: passed.
- Runtime: `/` redirects to `/login`, `/register` returns 404, and protected modules redirect unauthenticated users.

Next:

- Staff/role administration UI and invitation workflow.
- Equipment custody and permanent barcode lifecycle.
- Visit allocation/reconciliation linking issued, consumed, returned, waste, and approved loss.
- Versioned mobile API and installable offline technician PWA.

## 2026-12-05 — admin access, staff management, and source alignment

Completed:

- Moved the Fortify authentication surface to `/admin/*`; `/admin/login` is now the staff login and `/login` is not exposed.
- Added account-persisted language settings alongside appearance settings.
- Added administrator-created staff accounts with role presets, branch scopes, activation state, optional password reset, and audit events; public registration and invitation flows remain disabled.
- Added inactive membership enforcement to organization authorization and password authentication.
- Reviewed the supplied pesticide checklist, job-slip register, signed-slip register, chemical stock sheet, and material sticker registers; documented canonical mappings, import gates, exceptions, and the aligned delivery order.
- Added append-only equipment custody schema groundwork for the next equipment screen.

Verification completed so far:

- Full backend suite, PHP formatting, and static analysis: passed (107 tests, 566 assertions).
- Frontend formatting, lint, and TypeScript: passed.
- Production build: passed.
- Runtime: `/admin/login` returns 200, `/login` returns 404, and `/` redirects to `/admin/login`.
- Headless Chrome visual review: admin login, team desktop/mobile, and language mobile layouts passed; the interactive CUA host remains blocked by Windows desktop permissions.

Next:

- Finish the equipment asset/custody UI and permanent barcode workflow.
- Add work-order/job-slip custody linked to appointments.
- Add sticker-token import, issue, use, return/fault/loss reconciliation, and approval.
- Run the complete verification stack and browser-check the admin login, language, and team flows.

## 2026-12-06 — real catalogue seed, visible permissions, and operations analytics

Completed in this run:

- Added a local/test-only existing-system importer and seeded 29 real catalogue products plus 1,872 unique material sticker records from the supplied workbooks; one duplicate source row is reported and skipped.
- Preserved workbook filename, sheet, row, legacy site/technician/return/fault details, and mapping status without inventing stock ledger balances or completed visits.
- Added barcode-aware inventory search, imported package/register context, and per-product sticker counts.
- Added administrator-editable action permissions on top of role presets, with branch scope, status, and permission changes retained in audit metadata.
- Hardened staff deactivation, passkey login, shared multi-organization identities, last-administrator protection, and branch-scoped dashboard/team queries.
- Reworked the private admin login into a responsive premium split layout with the Natu mascot, subtle scanner/entry animations, and reduced-motion support.
- Added live dashboard service trend, monthly status distribution, completed/unassigned metrics, and a drill-down management attention queue.
- Added server-side permission enforcement to equipment, finance, and reports placeholder routes; those modules remain visibly marked as planned rather than presented as completed.

Data verification:

- QA database now contains 32 products (3 demo + 29 imported) and 1,872 legacy sticker tokens.
- 1,149 historical sticker rows are flagged for visit/client/site reconciliation before they can support ledger or completed-visit claims.

Verification:

- Backend: 115 tests, 615 assertions passed.
- PHP formatting and static analysis: passed.
- Frontend formatting/lint and TypeScript: passed.
- Production build: passed.
- Headless Chrome desktop/mobile review passed for the admin login, analytics dashboard, imported inventory, and staff permission matrix; no browser console errors were reported.

Next:

- Build the equipment asset register and custody workflow on the completed append-only schema.
- Add the work-order/job-slip custody model and a staged alias-mapping review for real clients, sites, technicians, and service codes.
- Implement sticker issue/use/return/fault/loss reconciliation and stock movement posting with approval.
- Build finance ledgers and audit exports before enabling revenue, collections, profitability, or receivables charts.

## 2026-12-07 — operational workspace polish and custom access roles

Completed in this run:

- Separated client accounts from branch-scoped service locations and added client/site drill-down sheets, complete account and address fields, guarded archive confirmations, filters, and server-side pagination.
- Split inventory catalogue, append-only stock movement history, and barcode/sticker evidence into focused workspaces instead of mixing unrelated panels on the product page.
- Added organization-scoped custom role CRUD alongside read-only system presets, explicit permission selection, assignment counts, assigned-role archive protection, and audit events.
- Added a permission-controlled organization activity log with search, action/result filters, pagination, and evidence details while preserving append-only audit records.
- Corrected navigation routes and module capabilities so service sites, movements, barcodes, roles, and activity no longer depend on placeholder hash links.
- Recorded the UI/domain research, the corrected information architecture, legacy-import limits, reusable findings, and the explicit permission-snapshot decision in ADR 0003.

Verification:

- Backend: 124 tests, 703 assertions passed, including cross-organization role IDs, assigned-role archive conflicts, activity scope, service-site branch scope, stock movement separation, and barcode registry scope.
- PHP formatting and static analysis: passed.
- Frontend formatting/lint and TypeScript: passed.
- Production build: passed; Laravel Wayfinder generated the new route types.
- QA database migration: passed and the local QA server starts on `127.0.0.1:8099`.
- Interactive visual review is pending because the browser access host reported unavailable; command-level, route, test, type, and build verification are complete.

Next:

- Restore the browser access host and visually inspect the client detail sheet, service-site workspace, role matrix, activity evidence sheet, movement ledger, and barcode registry at desktop and mobile widths.
- Build the staged client/site/technician/service alias-mapping review before importing job-slip and signed-slip history.
- Continue with equipment custody, work-order/job-slip custody, and visit issue/use/return/waste/loss reconciliation.

## 2026-12-07 — equipment register, custody, and maintenance evidence

Completed in this run:

- Replaced the equipment placeholder with a responsive asset register, scanner-friendly permanent tag search, branch/status/condition/attention filters, server pagination, detail sheet, and exception metrics.
- Added permanent asset registration and audited static-detail editing while making asset code and custody projections immutable outside the domain transition action.
- Added idempotent assignment, transfer, return, maintenance start/completion, missing report, and recovery transitions with server-derived source custody and strict state rules.
- Added append-only maintenance, inspection, repair, and calibration evidence with provider, reference, condition, performed time, and next-due details.
- Added administrator-only linked correction of the latest eligible custody event; originals remain visible and maintenance completion requires a compensating service workflow instead of reversal.
- Added organization/branch-scoped equipment lookup and reference validation for assets, locations, staff, actors, and correction targets.
- Added authorization inside the reusable registration/transition command boundary, two-person correction approval, stable retry evidence, and explicit rejection of duplicate registration commands and unsafe legacy projection restoration.
- Added three realistic local QA assets covering available, technician-assigned, and maintenance-attention states.

Verification:

- Backend: 141 tests, 829 assertions passed.
- Equipment-specific hostile tests cover HTTP/action replay, changed retries, duplicate registration, direct projection mutation, unsafe condition release, illegal/wrong-branch custody, hidden-branch mutation, missing/recovery, maintenance evidence linkage and immutability, two-person corrections, command permissions, cost/staff-data masking, and barcode lookup scope.
- PHP formatting and static analysis: passed.
- Frontend formatting/lint, TypeScript, and production build: passed.
- Authenticated runtime: `/equipment` returns HTTP 200 with all three seeded QA assets.
- Interactive screenshots remain pending because the Windows browser host returns access denied before a browser surface is available.

Next:

- Add maintenance certificate/attachment hashing and storage before claiming complete calibration-document evidence.
- Reconcile any legacy equipment without a branch before making branch ownership non-null, and enforce database-level ledger immutability/tenant constraints before production audit certification.
- Build work-order and job-slip custody linked to appointments and technicians.
- Build visit material allocation and issue/use/return/waste/loss reconciliation on the stock and barcode ledgers.

## 2026-12-08 - work orders and physical slip custody

Completed in this run:

- Added a dedicated work-order workspace linked to appointments, clients, sites, branches, and assigned technicians, with server pagination, filters, exception metrics, responsive queue, and evidence detail timelines.
- Added frozen appointment revisions with a canonical snapshot hash and append-only, idempotent lifecycle evidence for prepare, issue, start, submit, custody reconciliation, and draft cancellation.
- Added permanent single-use job-slip and signed-slip identities with append-only registration, issue, return, loss, and recovery custody events.
- Required exactly one matching available paper for each physical/hybrid document type, transferred custody to the active assigned technician, and blocked reconciliation until every required paper is returned or recovered.
- Disabled generic appointment completion until the separate visit-evidence and material-reconciliation workflow exists; submitted or custody-reconciled work orders do not claim visit completion.
- Added granular work-order/document permissions, technician assigned-only data scope, branch-scoped options and metrics, server-side action authorization, replay fingerprints, audit events, and reusable cancelled-draft revisions.
- Recorded the scheduling/work-order/document boundary in ADR 0004 and added reusable findings to the learning log.
- Added local QA seed data for one issued physical work order with `DEMO-JS-001` and one draft digital work order.

Verification:

- Backend: 155 tests, 907 assertions passed, including stale snapshot, removed technician branch, changed replay, cross-branch document, guessed cross-organization routes, cross-permission, assigned-only scope, immutable evidence, single-use recovery, and generic-completion tests.
- PHP formatting and static analysis: passed.
- Frontend formatting/lint, TypeScript, Wayfinder generation, and production build: passed.
- Clean QA migration and BrowserDemo seed: passed; 29 legacy products and 1,872 sticker tokens remain aligned without inventing movement or visit history.
- Authenticated runtime: `/work-orders` returns HTTP 200 with two seeded orders, one active custody item, and `DEMO-JS-001` linked to the physical work order.
- Headless Chrome desktop and 390px mobile rendering passed with no horizontal overflow or alert errors; primary actions, filters, search, and the mobile sidebar trigger have 44px touch targets.
- The interactive Windows browser host still returns access denied (`0x80070005`); headless rendered QA supplied the visual verification instead.

Next:

- Build the visit execution record: checklist/findings, pest/method/area evidence, customer acknowledgement, attachments with hashes, supervisor review, and versioned completion corrections.
- Link visit material allocation to the stock/barcode ledgers and enforce `issued = consumed + returned + waste/damage + approved loss` before visit completion.
- Add the staged job-slip/signed-slip import mapping review for legacy client, site, technician, and service aliases; never post ambiguous spreadsheet rows directly to live evidence.

## 2026-12-09 - guarded visit execution and material reconciliation

Completed in this run:

- Added separate field-visit, independent-review, and material-reconciliation workspaces with filters, server pagination, responsive cards, permission-aware navigation, and inline command errors.
- Added immutable, canonically hashed service-evidence revisions with checklist, findings, areas, pests, methods, customer acknowledgement/refusal, correction requests, independent review, and guarded completion.
- Added append-only visit material issue/outcome/return/waste/damage/loss/reconciliation evidence linked to stock movements, batch/expiry controls, one-time tokens, technician custody, and the work order.
- Enforced the quantity equation, two-person return/exception decisions, rejected physical-count variance, recalled-return quarantine, stable command idempotency, branch/organization scope, and direct work-order completion bypass rejection.
- Added delayed truthful consumption for an exact previously issued allocation after later recall/expiry, while keeping generic restricted stock movement blocked.
- Added audited office takeover for evidence and material outcomes only after the assigned technician is inactive or removed; the original custody identity, acting user, and reason remain visible.
- Added Hindi and Marathi controlled workflow labels and persisted locale-aware dates; full screen-copy translation remains incremental.
- Recorded the external service-record references, ADR 0005, and reusable hostile-review findings.

Verification:

- Full backend suite: passed (180 tests, 1,055 assertions).
- PHP formatting and PHPStan: passed with zero errors.
- Frontend formatting/lint and TypeScript: passed.
- Production bundle: passed (2,348 modules) with `RAYON_NUM_THREADS=1` after the Windows Rust bundler exhausted memory with unrestricted workers.
- Clean QA migration and BrowserDemo seed: passed; the real-data seed retained 29 catalogue products and 1,872 sticker tokens while skipping the one known duplicate row.
- Browser smoke testing is intentionally deferred at the user's request until the development gates are further settled.

Mandatory next gates:

- Add independently approved post-reconciliation material reversal/repost commands linked to original events and movements; never edit posted evidence.
- Add attachment storage, capture/upload timestamps, hashes, malware controls, and review evidence.
- Add the encrypted offline outbox, conflict queue, device/replay controls, and real-device recovery tests before claiming offline completion.
- Demonstrate MySQL tenant-integrity/immutability controls, package-unit conversion evidence, representative rollback/restore, and an audit-pack export before production deployment.

## 2026-12-16 - approved material corrections and Field Ledger design refresh

Completed in this run:

- Finished the post-reconciliation material correction gate: request, independent approve/reject, linked stock reversal and repost, barcode reversal and corrected terminal transition, replacement event with `reversal_of_id`, reconciliation reaffirmation, audit events, and two new granular permissions.
- Excluded superseded outcomes from the quantity equation in the domain total, controller accounting, completion guard, and ready-to-reconcile count, and surfaced superseded/pending-approval evidence in the allocation timeline with request and decision dialogs.
- Added a hostile test file for the correction chain: token and bulk corrections, chained corrections, three-party independence, missing permission, rejected requests, double decisions, open-allocation and same-outcome rejections, recalled stock forced into quarantine, cross-organization 404, and HTTP permission enforcement.
- Introduced the "Field Ledger" visual system: warm paper surfaces, deep forest sidebar frame around an inset workspace, lime signal accent, Instrument Serif display headings, semantic `signal`/`ink` tokens, reusable `page-shell`, `eyebrow`, `stat-tile`, `hero-mesh`, `grain`, and `ruled` utilities, and a matched dark theme.
- Redesigned the dashboard (greeting hero with live date, accent-barred metric tiles, ruled seven-day pulse chart, stacked monthly status bar, calendar-style upcoming visits, attention queue, evidence-chain card) with new English, Hindi, and Marathi labels.
- Reworked the shell: sticky translucent header with date/organization pill and light/dark/system toggle, token-driven logo and avatar, and an "Evidence protected" seal replacing the external footer link.
- Replaced the generic planned-module placeholder with a phase-aware page that lists delivery slices, the exit gate, and which prerequisites already exist.
- Recorded the correction decision in ADR 0005 and the reusable findings in the learning log.

Verification:

- Backend: 186 tests, 1,120 assertions passed, including the six new correction tests.
- PHP formatting and PHPStan: passed with zero errors.
- Frontend formatting/lint and TypeScript: passed.
- Production build: passed with `RAYON_NUM_THREADS=1`; Instrument Serif is bundled alongside Instrument Sans.
- Clean QA migration and `BrowserDemoSeeder` (which chains the equipment, work-order, visit-execution, and legacy seeders): passed.
- Headless Chrome render of login, dashboard (light, dark, 1440px, 390px, open mobile sidebar), inventory, visit materials, and finance: no console errors and no horizontal overflow.

Mandatory next gates:

- Consolidate the effective-outcome predicate into one query scope before building reports on visit material totals.
- Add attachment storage, capture/upload timestamps, hashes, malware controls, and review evidence.
- Add the encrypted offline outbox, conflict queue, device/replay controls, and real-device recovery tests before claiming offline completion.
- Demonstrate MySQL tenant-integrity/immutability controls, package-unit conversion evidence, representative rollback/restore, and an audit-pack export before production deployment.
- Seed a reconciled demo allocation so the correction request and decision dialogs appear in rendered QA, not only in tests.

## 2026-12-16 - database immutability controls, restore rehearsal, and the reports workspace

Completed in this run:

- Added driver-aware database triggers (SQLite and MySQL/MariaDB) that reject `UPDATE`/`DELETE` on all twelve append-only ledger tables and reject inserts whose organization differs from the parent record, generated from a single `LedgerIntegrity` definition that also drives verification.
- Added `naturepest:verify-integrity` (trigger presence, tenant boundaries, reversal links, balance-equals-movements, negative balances, reconciliation equation, visit version/hash) with human and `--json` output and non-zero exit on failure.
- Added `naturepest:restore-rehearsal`, which compares a restored copy against the live ledgers by row count and primary-key SHA-256 and verifies the copy's integrity controls, plus `docs/runbooks/backup-restore.md` covering backup, rehearsal, deployment gating, least privilege, and audit-pack evidence.
- Added sealed audit-pack exports: per-ledger CSVs for the period, stock snapshot, integrity verdict, hashed manifest, `export_jobs` ledger row with the pack hash, export and download audit events, permissioned and organization-scoped downloads with `X-Content-SHA256`, seven-day expiry, and one-year period limit.
- Replaced the `/reports` placeholder with a Field Ledger workspace: period selector, material totals, technician variance, batch traceability, expiry watch, exception queues, live integrity verdict, and the export ledger with generate/download controls.
- Centralized the effective-outcome predicate in `MaterialAccounting` (query scopes, literal SQL aggregate, and in-memory accounting) and used it across the domain, controllers, completion guard, and reports.
- Recorded the decision in ADR 0006 and the reusable findings in the learning log.

Verification:

- New tests: ledger integrity (trigger presence, raw update/delete blocked, cross-tenant insert blocked, balance drift detected, missing trigger detected), audit-pack export (hash verification of every file, period filtering, permission/scope/expiry/audit of export and download, period validation), and restore rehearsal (faithful copy certified, incomplete copy refused, unknown connection fails cleanly).
- Full stack results are recorded below once the complete run finishes.

Mandatory next gates:

- Add attachment storage, capture/upload timestamps, hashes, malware controls, and review evidence.
- Add the encrypted offline outbox, conflict queue, device/replay controls, and real-device recovery tests before claiming offline completion.
- Record package-unit conversion evidence before production deployment.
- Deliver the finance ledger (estimates, invoices, receipts, payments, expenses, period locks).

## 2026-12-16 - attachment evidence with hashes, capture time, and content controls

Completed in this run:

- Added the append-only `visit_attachments` ledger (trigger-protected and tenant-checked like every other ledger) storing kind, original name, sniffed MIME type, size, SHA-256, dimensions, caption, device capture time, upload time, uploader, scan engine and findings, idempotency key, and an optional `supersedes_id` retake link.
- Added `StoreVisitAttachment`: assigned-technician or takeover authorization, in-progress/correction-required status gate, size and per-visit limits, idempotent replay with fingerprint check, server-side MIME sniffing, pluggable scanning (`AttachmentScanner` with a built-in heuristic engine and a ClamAV adapter), content-addressed private storage with post-write hash verification, and audit events for accepted and refused files.
- Sealed current attachments into the submitted evidence hash through an attachment manifest, so later swaps require a new revision.
- Added permissioned, branch-scoped, audited viewing with `nosniff`, sandbox CSP, `no-store`, and `X-Content-SHA256` headers; images render inline, documents download.
- Added the evidence panel to the visit workspace: thumbnail grid with kind, caption, capture time, size, hash prefix and replaced state, camera-first upload with kind and caption, retake flow, and inline server errors.
- Included `visit_attachments` in the audit pack and the integrity verification.

Verification:

- New tests: content-addressed upload with manifest sealing, idempotent replay and fingerprint mismatch, post-submission upload refusal, audited scoped viewing; six hostile files (renamed script, HTML as PNG, JPEG/PHP polyglot, PDF with JavaScript, SVG, ZIP) refused with audit events and nothing written to storage; stranger and reviewer refusals, retake chain with single-replacement rule, append-only guard, cross-organization 404.
- Full stack results recorded in the commit for this stage.

Mandatory next gates:

- Add the encrypted offline outbox, conflict queue, device/replay controls, and real-device recovery tests before claiming offline completion.
- Record package-unit conversion evidence before production deployment.
- Deliver the finance ledger (estimates, invoices, receipts, payments, expenses, period locks).
- Run a ClamAV-backed upload rehearsal on the staging host; only the heuristic engine is exercised by automated tests.

## 2026-12-16 - encrypted offline outbox, replay receipts, and installable shell

Completed in this run:

- Added `device_registrations` (projection) and the trigger-protected `sync_receipts` ledger; included receipts in the audit pack and integrity verification.
- Added `ReplayCommandBatch` and `POST /sync`: per-command validation with the online FormRequest rules and permission, execution through the existing domain actions, capture-time controls (clock skew rejected, stale commands become conflicts), duplicate suppression, tampered command-id detection, device registration and revocation (`team.roles.manage`), receipts listing for the current user, and audit events with source `offline_sync`.
- Added the client outbox (`lib/outbox.ts`): IndexedDB storage encrypted with a non-extractable AES-GCM key, device id, batch replay with CSRF, reconciliation of queue entries against receipts, and a conflict queue that stays until dismissed.
- Added `useOutbox` and the header `SyncIndicator` (online/offline, pending count, conflicts, manual sync, receipt ids, dismiss with audit note) and made visit start and evidence submission queue offline or on network failure.
- Added the installable shell: web manifest with brand icons and field shortcuts, meta tags, production-only service worker (shell cache plus offline fallback page, never caching sync, attachments, exports, or writes).
- Recorded the decision in ADR 0007 and findings in the learning log.

Verification:

- New tests: batch replay applies start and submit through the lifecycle with one receipt each, identical replay returns the same receipts without side effects, tampered command id is refused and audited without a duplicate receipt, missing capture time and clock-ahead commands rejected, stale commands become conflicts, invalid payload rejected, unknown command type fails validation, revoke requires administrator permission and refuses later batches with 403, receipts endpoint is scoped to the user, raw and model updates on receipts are blocked.
- Not verified here: real-device behaviour (flaky radio, background suspension, storage eviction, installed-app lifecycle). This remains a required field rehearsal before offline completion is claimed.

Mandatory next gates:

- Run the real-device offline rehearsal (airplane mode start/submit, reconnect replay, device revocation) on Android and iOS and record the results.
- Record package-unit conversion evidence before production deployment.
- Deliver the finance ledger (estimates, invoices, receipts, payments, expenses, period locks).

## 2026-12-22 - finance ledger release candidate and MySQL rehearsal

Completed in this run:

- Delivered estimates, invoices, credit notes, payments/refunds, cash declarations/settlements, expenses/decisions, and accounting period locks with organization/branch scope and server-side action permissions.
- Added assignment-scoped field collection, independent refund/expense/cash controls, request-fingerprint idempotency, posted-record protection triggers, finance integrity rules, sealed audit-pack coverage, and the responsive finance workspace.
- Forced MySQL/MariaDB tables to InnoDB and shortened overlong migration identifiers discovered by a clean MySQL deployment rehearsal.
- Made the real workbook import preserve and flag an out-of-range 1956 date instead of guessing a correction; the representative seed now imports 29 products and 1,872 sticker tokens.

Verification:

- Clean MySQL migration and `BrowserDemoSeeder`: passed.
- MySQL integrity check after representative seeding: healthy; 62/62 triggers installed and zero violations.
- Representative MySQL dump/restore: certified across 53 tables; row counts and primary-key hashes matched and all restored integrity controls passed.
- Sealed MySQL audit pack: archive SHA-256 matched, all 25 manifest file hashes matched, and embedded integrity was healthy.
- Full backend suite: 208 tests and 1,482 assertions passed; Pint and PHPStan passed.
- Frontend formatting/lint, TypeScript, and production build passed; the build transformed 2,352 modules.

Remaining environment gates before production traffic:

- Repeat the certified backup/restore and audit-pack proof on the staging host with deployment credentials and retain its evidence.
- Run a ClamAV-backed staging upload rehearsal.
- Run the Android and iOS offline/reconnect/device-revocation field script.
- Record approved package-to-base-unit conversions and perform a sealed audit-pack export rehearsal.

## 2026-12-24 — live review log and technician field mode

Completed:

- Reviewed every live screen as owner and technician at desktop and phone widths and recorded findings with status in `docs/product/review-2026-12-23.md`.
- Added a permission-derived field mode: a technician home ("My day") with today's visits as large cards and one-tap Start / Finish & submit, carried-over work, the week ahead, and open-material count; a simplified "My visits" list with status chips instead of filters; plain-language materials screen; collapsed photo panels; no audit vocabulary.
- Added a phone bottom tab bar for every role, chosen from permissions, with a "More" button that opens the full menu.
- Added mobile-number sign-in (normalised, unique `users.phone`), a mobile field on the staff form, a language switch on the login screen that persists for the session, and warmer sign-in copy.
- Fixed finance sidebar anchors, labelled schedule row menus, and moved the one-time "Imported stickers to reconcile" task out of the owner's attention list.

Verification:

- Backend: 213 tests, 1,598 assertions; Pint and PHPStan passed.
- Frontend formatting, lint, TypeScript, and production build passed.
- Rendered QA: technician home, visits, materials and login captured at 1440 px and 390 px with no console errors, no horizontal overflow, and no unlabeled buttons; sign-in by mobile number in three formats verified.

Next:

- Employee tracking (duty clock-in/out, on-duty location pings, visit location stamps, office "Team on the ground" view) with ADR 0009.
- Office polish from the review log: date pickers, inventory button labels and legacy filter, finance copy and period-lock disclosure, 40 px table icon buttons.
- Install guide for Android and iOS home-screen installation.

## 2026-12-24 — duty sessions and team presence (employee tracking)

Completed:

- Added opt-in duty sessions with Start/End duty on the technician home, an "On duty" header chip, interval location pings only while on duty and only from the clock-on device, and audit events for both transitions (ADR 0009).
- Stamped the device position into the immutable visit start and submit events, online and through offline replay, and recorded a visit-linked ping.
- Added the office "Team on the ground" view (`/team/live`, permission `tracking.view`): on-duty staff, last-seen time and accuracy, stale marking, current visit, Open in Maps, call, today's duty time; branch-scoped; auto-refresh.
- Added `tracking.duty` and `tracking.view` permissions (technician and dispatcher presets), tracking configuration, and the daily `tracking:prune` retention command.

Verification:

- Backend: 216 tests, 1,687 assertions; Pint and PHPStan passed.
- Frontend formatting, lint, TypeScript, and production build passed.
- Rendered QA: technician home with duty switch and office live view captured at desktop and phone widths; no console errors, overflow, or unlabeled buttons.

Deployment note:

- Retention needs the scheduler: add `* * * * * php artisan schedule:run` on the host (or run `php artisan tracking:prune` daily) and run `php artisan migrate --force` for the `phone` column and tracking tables.

Next:

- Office polish from the review log; install guide for Android and iOS.

## 2026-12-24 — office polish and phone install guide

Completed:

- Labelled inventory row menus, readable schedule status options with an "All statuses" label, plainer finance heading, and a collapsed accounting-period list (recent and locked months first).
- Wrote `docs/runbooks/install-on-phone.md`: account setup, Android and iPhone home-screen installation, what the technician sees, and a troubleshooting table.
- Updated the live review log statuses.

Verification:

- Frontend formatting, lint, TypeScript and production build passed; finance, inventory and schedule re-captured with no console errors or unlabeled buttons.

## 2026-12-24 — technician My day spotlight, journey strip, team-on-duty tile

Completed:

- Rewrote the technician home as "My day": progress ring, duty toggle, open-materials shortcut, "Up next" spotlight with relative timing, address, access notes, Navigate and Call, numbered list of the rest, day-complete and empty states with the mascot.
- Added a five-step journey strip and Navigate and Call buttons to field-mode visit cards; the shared visit presenter now exposes scheduled end, priority, instructions, client and site contact phone, address, coordinates and access instructions.
- Owner dashboard: "Technicians on duty" tile linking to Team on the ground (tracking viewers only), metric tiles become links when they have a destination, setup tasks separated from exceptions.
- Demo seeder grants the technician `tracking.duty`.

Verification:

- `composer test` 216 tests pass; Pint and PHPStan clean; frontend format, lint, TypeScript and production build pass.
- Technician My day and visits, and owner dashboard, captured from the local MySQL app on port 8000 at phone and desktop widths: no console errors, overflow or unlabeled buttons.

Local check:

- `php artisan serve` on http://127.0.0.1:8000 against the local MySQL database. Owner demo@naturepest.local / NaturePest!2026; technician 9876543210 (or amit@naturepest.local) / password.
- Demo appointments are dated 21–22 Dec, so the technician sees them under "Still open from earlier days" rather than in today's ring.

## 2026-12-24 — review-log closure and Android wrapper

Completed:

- Review log items 4.2, 7.1 and 7.2 closed: 40 px icon buttons via the shared button size, inventory "Stock on hand" filter, native date pickers kept on purpose.
- Android wrapper (`android/`): Trusted Web Activity project opening the live site, adaptive icon and splash from the PWA icons, GitHub Actions workflow that builds a debug APK on every change and a signed release bundle when secrets exist.
- `/.well-known/assetlinks.json` served from `naturepest.android.*` config; ADR 0010; `docs/runbooks/android-app.md`; phone install runbook points to it.

Open:

- 8.3 roadmap items (client portal, notifications, route ordering) stay deferred.
- 8.4 environment gates: ClamAV staging rehearsal, real-device offline tests, package-to-base-unit conversions.
- Android: create the signing key, add the four GitHub secrets, set `NATUREPEST_ANDROID_FINGERPRINTS` on the server, then publish through Play internal testing.

## 2026-12-25 — route ordering

Completed:

- `PlanRoute` action (suggest, apply, leg distances), `GET /schedule/route` Day plan page with technician/day picker, nearest-site suggestion, up/down reordering, per-leg distance, whole-day Google Maps link; `appointments.route.planned` audit event.
- Technician My day follows the planned order and offers "Open today's route in Maps"; schedule rows show "Stop N".
- Tests: suggestion order with an unpinned site last, manual order and stale-list rejection, permission split (view vs plan).

Next: SMS/WhatsApp notifications, then the client portal.

## 2026-12-25 — outbound messaging

Completed:

- `outbound_messages` ledger, `MessageGateway` with `log` and `twilio` drivers, trilingual templates, `QueueMessage` with idempotency and E.164 normalisation, queued delivery job with bounded retries, scheduler drain.
- Hooks: visit booked / moved / cancelled / technician on the way message the client; new assignment messages the technician.
- Settings → Messaging (administrators): master switch, channel, sender name, per-event toggles, send a test. Messages sent page (`messages.view`) with filters and failure detail.
- ADR 0011, `docs/runbooks/messaging.md` (Twilio, DLT, WhatsApp templates, troubleshooting). Six feature tests; full suite 229 passing.

Next: client portal (report link for the "service done" message), then the go-live runbook.

## 2026-12-25 — client portal

Completed:

- `clients.portal_token`, `PortalLinks` (issue, rotate, URLs), guest routes `/portal/{token}`, `/portal/{token}/visits/{visit}`, `/portal/{token}/attachments/{attachment}` behind a per-IP throttle.
- Office: "Client portal link" in the client row menu with copy, WhatsApp share, preview and reset; audit events `client.portal_link.created` / `.rotated`.
- Client pages: home (sites, upcoming visits, report list with plain-language status) and sealed visit report (pests, areas, observations, actions, products used, recommendations, photos, checklist, acknowledgement, seal date, integrity code). Separate minimal layout, phone-first.
- Completing a visit messages the client with the report link (`VisitNotifier`).
- ADR 0012, `docs/runbooks/client-portal.md`, four feature tests; full suite 233 passing, PHPStan clean, build clean.

Next: go-live runbook and deployment.

## 2026-12-25 — go-live runbook

- `docs/runbooks/deploy-release.md`: HTTPS prerequisite, build paths (server or local upload), full `.env` checklist for messaging, Android and portal, ordered release commands with integrity gate, single cron line that also drains the message queue, post-deploy people set-up, phone smoke test, rollback rule (never `migrate:rollback` in production), and the 8.4 items that stay open.

## 2026-12-25 — git deployment from cPanel

- `release` workflow publishes tested code plus built assets on the `release` branch; `deploy.sh` on the server pulls it, installs packages, migrates, verifies integrity and rebuilds caches with the site in maintenance mode. Runbook: `docs/runbooks/cpanel-deploy.md`.

## 2026-12-25 — first git-based deployment to live

- `~/admin.naturepestservices.com` on the cPanel host adopted in place (`git init`, fetch `release`, `git reset --hard`), `.env` extended, `bash deploy.sh` run: five migrations applied, integrity check 62/62 triggers and no violations, site live on build of `ea63d3d`. Verified from outside: login page serves the new asset hashes, asset-links and manifest answer, portal routes respond.
- Still to do on the host: cron entry for `schedule:run`, AutoSSL for the subdomain, then `APP_URL` to https and one more `deploy.sh`.
- 2026-12-24 evening: Let's Encrypt certificate issued and installed for `admin.naturepestservices.com` with acme.sh (AutoSSL is disabled on the GoDaddy account). HTTPS verified from outside: login 200, issuer Let's Encrypt, valid to 2027-03-24, auto-renewal cron in place.

## 2026-12-25 — Get the app page and Android release pipeline

Completed:

- `/get-app` (`GetAppController`, `pages/get-app.tsx`, `lib/install-prompt.ts`): install prompt, per-platform steps in en/hi/mr, Android APK download when configured, share and copy link. Linked from the user menu and the sidebar for every role.
- Android: `app/build.gradle` quoting fixed (first successful build), version code from the CI run number, workflow publishes the signed APK as release `android-latest`; release signing key generated and stored outside the repository (`F:\Mahesh\naturepest-android-signing`).
- `docs/runbooks/android-app.md` rewritten for the key, the release link and the in-app page; `NATUREPEST_ANDROID_APK_URL` added to config and `.env.example`.

Next: owner adds the four signing secrets in GitHub, runs the android workflow, then sets the fingerprint and APK URL on the server.

## 2026-12-25 — Android APK shipped with the site, login simplified

Completed:

- Signed release APK (version code 1001) built locally with the release key and committed at `public/downloads/naturepest-field.apk`; served by the app itself, so the **Download Android app** button appears after the next deploy with no secrets or `.env` change. Key fingerprint is the config default, so asset links verify. Android workflow now installs its own SDK packages (platform 34, build-tools 34.0.0) instead of trusting the runner image, and uses version codes 1000 + run number.
- Login page: passkey button and language pills removed; both live under Settings (Security, Language). Sidebar "Evidence protected" card removed. "Install on this computer" renamed to "Desktop app (Windows and Mac)" with a one-line explanation, in en/hi/mr.
- Review log: items 5.2 and 8.1 were already delivered; statuses corrected. Open: 8.4 environment gates only.

Next: owner deploys (`bash deploy.sh`), installs the APK on one phone and confirms it opens full screen; then Play Store listing if wanted.

## 2026-12-25 — Android app verified on a real phone, security headers

Completed:

- Live asset-links fixed (empty env value no longer overrides the release-key fingerprint), five-minute cache, no cookies on the statement route. Confirmed with Google's verification service and on the owner's phone: the installed app opens full screen, no browser bar.
- Baseline security headers on every response (`SecurityHeaders` middleware, test). Login hides the "Add to Home screen" hint inside the installed app.
- Full suite 235 passing, PHPStan clean, build clean; deployed by the owner through `bash deploy.sh`.

Next: signed-in walkthrough of the technician screens inside the Android app on the phone; Play Store listing when the owner wants it.

## 2026-12-25 — signed-in phone walkthrough and partner pack

- Walked every main page inside the installed Android app on the owner's phone (dashboard, clients, schedule, visits, materials, stock, equipment, finance, reports, team, team live, messages, activity, get the app, settings): all render full screen with live data and no errors.
- Bug found and fixed on the phone: the menu drawer opened from the "More" tab stayed open after choosing a page. `AppSidebar` now closes it on every Inertia navigation. Deployed.
- Partner pack produced outside the repository in `tmp/partner-walkthrough/`: getting-started PDF (install, sign in, the five tabs, first-week order, good to know), 16 phone screenshots, and a 75-second screen recording made on the phone with touch indicators.
