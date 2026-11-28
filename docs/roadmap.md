# Delivery roadmap

## Phase 0 — foundation (current)

- Product charter, sourced domain research, ADRs, learning log, and repository skill
- Official Laravel/React starter with strong authentication options
- Compact branded application shell and module map
- Organization/branch tenancy foundation, client/site records, appointments, and append-only audit events
- CI-ready test, formatting, analysis, type-check, and build commands

Exit: clean build and tests, documented architectural boundaries, no misleading mock operational data.

## Phase 1 — client and service operations

- Organization onboarding, branches, employees, roles, permissions, and scopes
- Clients, contacts, multiple service sites, service catalog, agreements, checklists
- Appointment calendar, recurring visits, assignment, status history, reminders
- Search across client, site, phone, work-order number, barcode, and invoice

Exit: office can replace the client and appointment registers.

## Phase 2 — stock, expiry, barcode, and custody

- Products, units/conversions, suppliers, purchase receipts, batches/lots, FEFO
- Warehouses, vehicles, technician custody, quarantine, stock counts
- One-time consumable scan tokens and permanent equipment tags
- Receive, reserve, issue, consume, return, transfer, waste, loss, reversal, and approval workflows
- Expiry, variance, custody, and traceability reports

Exit: every issued unit and asset has a defensible lifecycle.

## Phase 3 — technician PWA and service evidence

- Offline assigned visits, check-in/out, scans, treatment details, dosage, photos, signature/OTP, recommendations
- Encrypted local outbox, idempotent commands, resumable attachments, visible sync/conflict state
- Office verification and visit evidence dossier / PDF

Exit: technicians complete a full visit in poor connectivity without paper.

## Phase 4 — finance and audit

- Estimates, invoices, credit notes, sequential receipts, payments, refunds, cash settlement
- Expense capture, evidence, job costing, approvals, period locks
- PDF/CSV/XLSX exports and time-limited audited export jobs
- Receivables, profitability, settlement, compliance, and audit-pack reports

Exit: management can justify operational spend and revenue from ledger evidence.

## Phase 5 — packaging and scale

- Client portal, notifications, route optimization, accounting/payment integrations
- Desktop packaging only for validated scanner/printer/offline needs
- Native mobile wrapper or client only where device integration materially improves the PWA
- Advanced forecasting and anomaly detection after reliable data exists
