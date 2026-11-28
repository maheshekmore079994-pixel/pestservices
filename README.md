# Nature Pest Services

Audit-ready office and field-service management for pest-control operations. The product connects clients, sites, appointments, technicians, product batches, reusable equipment, visits, invoices, payments, expenses, and evidence in one traceable system.

## Current foundation

- Laravel 13 / PHP 8.4+
- React 19 / TypeScript / Inertia 3
- Tailwind CSS 4 and shadcn/ui primitives
- MySQL in production; SQLite remains available for local tests
- Responsive PWA first; desktop and mobile packaging follow validated field workflows
- Fortify authentication with email verification, two-factor authentication, passkeys, and password confirmation

Product decisions and delivery scope live in [`docs/`](docs/). The repository workflow is captured in [`.agents/skills/naturepest-development/`](.agents/skills/naturepest-development/).

## Local setup

```powershell
Copy-Item .env.example .env
composer install
npm.cmd install
php artisan key:generate
php artisan migrate --seed
npm.cmd run build
composer run dev
```

Configure `DB_CONNECTION=mysql` and the `DB_*` values in `.env` when a local MySQL service is available. Never commit `.env`.

## Quality checks

```powershell
composer test
composer types:check
npm.cmd run check
npm.cmd run types:check
npm.cmd run build
```

## Architecture at a glance

The first release is a modular Laravel application with a React/Inertia web client and versioned API boundaries for later technician clients. Laravel owns authorization, tenancy, workflow state, ledger validation, final numbering, and offline conflict resolution. See [ADR 0001](docs/architecture/adr-0001-pwa-first.md) and [ADR 0002](docs/architecture/adr-0002-inventory-evidence-ledger.md).
