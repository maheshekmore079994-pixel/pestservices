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
