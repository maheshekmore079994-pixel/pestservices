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
