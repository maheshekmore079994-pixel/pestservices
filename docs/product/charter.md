# Product charter

## Outcome

Nature Pest Services must be able to explain every service visit and every material expense without relying on a discarded sticker or handwritten register.

The evidence chain is:

`client → site → agreement → appointment → work order → technician → issue → use/return/loss → service evidence → review → invoice → payment → audit export`

## Users

- Owner / system administrator
- Branch manager
- Dispatcher / service coordinator
- Inventory storekeeper
- Technician / team leader
- Sales / CRM
- Accountant / cashier
- Read-only auditor
- Client portal user

Roles are presets. Enforcement uses granular permissions plus organization, branch, warehouse, assigned-visit, and field-level scopes.

## Non-negotiable controls

1. Consumable products are identified by SKU and batch/lot; expiry and unit are mandatory when applicable.
2. Reusable equipment has a permanent asset tag and custody history.
3. A disposable sticker is a one-time scan token, not the source of inventory truth.
4. Stock is an append-only movement ledger. Corrections reverse and repost; they never overwrite history.
5. `issued = consumed + returned + waste/damage + approved loss` for every visit allocation.
6. Expired, quarantined, recalled, or unavailable stock cannot be issued through the normal workflow.
7. Technicians cannot approve their own loss, adjustment, refund, or reopened visit.
8. Completed visits and posted financial records are versioned or reversed, never silently edited or hard-deleted.
9. Offline commands are idempotent and become office-verified only after server validation.
10. Every sensitive export and privileged action is audited.

## Product principles

- Optimize for a technician using one hand, outdoors, with poor connectivity.
- Show exceptions and reconciliation work, not merely totals.
- Prefer compact screens with clear status, progressive disclosure, keyboard access, and strong mobile targets.
- Keep customer notes in their original language; translate interface and controlled master data separately.
- Use UTC storage, organization/site timezones, integer minor currency units, and decimal quantities with explicit units.
- Build evidence into normal work so audit preparation is an export, not a reconstruction project.

## Success measures

- A representative month-end audit can be answered entirely from the application.
- Physical stock counts reconcile to the ledger or produce traceable approved exceptions.
- Duplicate scans and offline retries do not duplicate consumption.
- Managers can identify expired stock, technician variances, missing equipment, unbilled work, receivables, and document expiry immediately.
- A field pilot completes visits on target devices with acceptable scan speed, offline behavior, and multilingual PDFs.
