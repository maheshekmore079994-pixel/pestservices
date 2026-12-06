# ADR 0003: Role presets with explicit permission snapshots

- Status: accepted
- Date: 2026-12-07

## Context

Nature Pest needs reusable roles without making a role label the authorization boundary. Staff can work across organizations and branches, custom roles must remain organization-scoped, and an administrator must be able to review the exact actions granted to each membership.

Automatically changing every assigned member when a role definition is edited would create a broad, surprising privilege change. Keeping only hard-coded roles would prevent each organization from matching its real office structure.

## Decision

System roles remain read-only presets defined by the application. Organization administrators may create, edit, and archive organization-scoped custom role presets. A membership stores the selected role key and an explicit permission snapshot; Laravel authorizes the action and scope from the active membership, never from the role label or hidden navigation.

Editing a custom role changes the preset for future assignments but does not silently rewrite permissions on existing memberships. An assigned role cannot be archived until its members are reassigned. Role changes and privileged membership changes are audit events.

## Consequences

- Administrators can model real office responsibilities while authorization remains granular and deny-by-default.
- Existing staff do not gain new privileges merely because a preset was edited.
- Administrators must explicitly review and save a member to apply a revised preset; a future audited bulk-apply action may streamline this.
- Mobile, PWA, and future desktop clients can use the same server-provided capabilities for presentation, while Laravel continues to enforce every endpoint.
