# Nature Pest Services

## Mandatory workflow

- Use `$naturepest-development` for product, architecture, database, security, inventory, scheduling, field-work, reporting, mobile/offline, or UI changes.
- Read the relevant ADRs before changing a recorded architectural decision.
- Add a dated entry to `docs/learning-log.md` when implementation or verification changes what the team knows.
- Treat stock, payments, completed visits, approvals, and audit events as ledgers: correct with linked compensating records, never silent destructive edits.

## Product boundaries

- Laravel is the authoritative backend and MySQL is the production system of record.
- React/TypeScript is the web client. Deliver a responsive installable PWA before introducing separate desktop or native-mobile codebases.
- Every business record is organization-scoped; operational records are additionally branch-scoped where applicable.
- Authorization is server-side, deny-by-default, and action/scope based. Never rely on hidden UI controls.
- Store quantities with an explicit unit, money as integer minor units plus currency, and timestamps in UTC.

## Verification

- Backend: `composer test`
- PHP formatting: `composer lint:check`
- PHP static analysis: `composer types:check`
- Frontend lint/check: `npm.cmd run check`
- Frontend types: `npm.cmd run types:check`
- Production build: `npm.cmd run build`

Run the smallest relevant checks while iterating and the complete stack before handing off substantive code changes.
