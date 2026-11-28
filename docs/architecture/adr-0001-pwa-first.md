# ADR 0001: PWA-first multi-platform delivery

- Status: accepted
- Date: 2026-11-28

## Context

The product needs web, desktop, and mobile use, but the highest-risk work is the shared audit, inventory, authorization, and offline synchronization model. Starting three independent clients would multiply delivery and consistency risk before field workflows are validated.

## Decision

Build a responsive installable React PWA on Laravel 13 first. Laravel remains authoritative for tenancy, authorization, workflow state, inventory/financial ledgers, final numbering, approvals, and conflict resolution. Design versioned JSON endpoints and idempotent commands so a focused technician client can reuse the backend later.

Package desktop only when validated hardware or offline requirements require Tauri/Electron capabilities. Add a native or wrapped mobile client only when scanner, camera, background sync, or device policy requirements exceed the PWA.

## Consequences

- Office, tablet, and initial field workflows share one client and design system.
- Field research can change workflow without synchronizing three codebases.
- Offline behavior still requires explicit local outbox, attachment, conflict, and revocation design; PWA does not make this automatic.
- Native packaging is deferred, not rejected.
