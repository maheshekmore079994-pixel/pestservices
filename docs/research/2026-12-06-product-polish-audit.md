# Product polish and information-architecture audit

Date: 2026-12-06

## Finding

The current build has sound tenancy, authorization, audit, client, appointment, and inventory foundations, but several navigation entries imply complete modules when they are only anchors or foundation pages. This creates the wrong product expectation and makes otherwise working CRUD feel unplanned.

## Evidence

- `/clients` combines client identity, service-site listing, site CRUD, filters, and summary cards. `/clients#service-sites` does not point to an actual section.
- Client and inventory queries are server-paginated, but controls only show previous/next and disappear for small datasets.
- Client rows have actions but no primary inspection interaction or detail/history surface.
- Audit events and flash toasts exist in the backend, but audit history has no user-facing workspace and destructive actions lack confirmation.
- Roles are configuration presets. Administrators can customize a staff member's permissions, but cannot create or manage a reusable role preset.
- Products, balances, recent stock movements, receiving, and barcode guidance share one inventory page even though they have different tasks and review frequencies.
- The real-data seed covers the dated 29-product checklist and four material-token workbooks. Job-slip, signed-slip, client/site, technician-alias, and service-code data remains documented but is not yet approved into business records.

## Reference patterns

- Jobber separates a client billing/contact identity from properties where work is performed and attaches work history to the client/property context.
- PestPac exposes location/customer information and recent history in a side information panel instead of forcing users to edit or leave the list to inspect context.
- Mature RBAC products provide read-only system roles plus organization-defined custom roles, granular permissions, scope, assignment counts, and audited changes.

Sources:

- <https://help.getjobber.com/en/articles/client-basics/>
- <https://help.getjobber.com/en/articles/properties/>
- <https://workwave.my.site.com/pestpac/s/article/Communication-Center-User-Guide>
- <https://learn.microsoft.com/en-us/entra/identity/role-based-access-control/best-practices>

## Corrected information architecture

1. **Clients** — billing/contact identity, searchable directory, detail panel, activity and service-site summary.
2. **Service sites** — its own paginated route with client, branch, address, status, access notes, and direct CRUD.
3. **Appointments** — schedule and dispatch; completed visit evidence becomes a later separate workspace.
4. **Inventory** — product/balance overview, stock movement ledger, barcode registry/scanner, and stock locations as separate routes.
5. **People & access** — staff accounts, reusable role presets, permission matrix, and organization activity.
6. **Equipment, finance, reports** — clearly labelled foundation/planned routes until their vertical workflows exist.

## Interaction rules

- Clicking a list row opens an inspection panel; editing is a deliberate secondary action.
- Every icon-only action has an accessible label and visible tooltip/title.
- Destructive or state-ending actions require confirmation and explain downstream impact.
- Mutations return visible success/error feedback; sensitive mutations also appear in activity history.
- Lists use server pagination with numbered pages, total range, filter persistence, and mobile-safe controls.
- Pages expose one primary action and keep filters/actions aligned in a consistent toolbar.

## Data boundary

The remaining spreadsheets must enter a staging and mapping review—not direct CRUD seeding—because free-text client, site, technician, and service labels are not reliable foreign keys. “Full import” means preserving every source row and resolving mappings with approval; it does not mean silently turning ambiguous rows into completed visits or stock movements.
