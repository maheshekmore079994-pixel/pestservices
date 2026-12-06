# Existing system alignment review

Date: 2026-12-05

## Scope and handling

Reviewed the seven files supplied under `storage/existing system` as read-only source evidence. The files contain client addresses and employee names, so this note records structures, counts, and reusable rules rather than copying operational rows.

## Source inventory

| Source                            | Operational purpose                                 | Observed structure                                                                                                         |
| --------------------------------- | --------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| Pesticide Record Sheet (DOCX/PDF) | Point-in-time physical pesticide/material checklist | 30 product/material rows with product name, package/net weight, total quantity, and one or more sticker-code ranges        |
| Chemical Stock Report Sheet 2026  | Per-container stock/sticker register                | 32 sticker rows; opening stock, purchase date, used date, used quantity, and balance columns                               |
| Roban Cake Record Sheet           | Per-cake use and exception register                 | 1,166 populated codes; site, service date, technician, returned packet, and faulty-cake evidence                           |
| Glue Trap record sheets           | Per-trap allocation/use register by size            | 581 small-trap codes and 94 big-trap codes; site, service date, technician, and source columns                             |
| Job Slip Report Sheet 2026        | Numbered service job register                       | 60 job-slip numbers; 30 rows currently have client/site, service, date, and technician details; given/return columns exist |
| Sign Sleep Record Sheet           | Issued signed-slip/job-slip custody register        | 150 codes; site/address, service date, technician, issued-to and issued-date fields                                        |

All six workbooks contain zero formulas. Their balances, completeness, and traceability therefore depend on manual entry rather than a controlled calculation.

## What the current process actually proves

The physical sticker process establishes individual identity for a container, bait cake, gel item, gas unit, or trap. Staff later add a site, service date, and technician to that identity. Returned packets and faulty material are exceptions to ordinary consumption. Separately, numbered job slips and signed slips are issued to technicians and expected back.

This is stronger than an aggregate stock register, but the evidence is split across files and uses free text to join product, technician, site, and visit. That explains why management can count stickers yet still struggle to justify a complete audit chain.

The application must produce this chain:

`purchase/receipt -> product batch -> evidence token -> issue to technician -> appointment/job slip -> site visit -> used/returned/faulty/lost outcome -> stock movement -> approval/reconciliation -> cost and export`

## Canonical application mapping

| Existing field/process            | Canonical application record                            | Rule                                                                                                        |
| --------------------------------- | ------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| Pesticide/material name           | `products`                                              | Configurable organization catalogue; keep source aliases for import matching                                |
| Net/package weight                | Product packaging/conversion definition                 | Store a canonical base unit and a versioned package-to-base conversion                                      |
| Sticker/code                      | `barcode_tokens`                                        | Unique inside the organization; retain the printed code permanently after the physical sticker is destroyed |
| Purchase/opening stock            | `stock_movements` receipt plus `product_batches`        | Opening balances are posted movements, never editable balance cells                                         |
| Used quantity/balance             | Consumption/return movements and balance projection     | Derive balance from the ledger; never import a balance without reconciling its movements                    |
| Site name/address                 | `clients` and `service_sites`                           | Import through a reviewable matching queue; never match by display name alone                               |
| Service date/service abbreviation | Appointment/service visit and configurable service type | Preserve original abbreviation as source metadata while mapping to a controlled service type                |
| Technician/free-text names        | `users` plus assignment                                 | Resolve aliases to an organization member; reject ambiguous multi-name strings for manual review            |
| Given/from/issued date            | Token or job-document custody event                     | Append an issue event with issuer, recipient, device/server time, and branch/location                       |
| Return packet/faulty cake         | Token reconciliation outcome                            | Use explicit returned, waste/faulty, approved-loss, and reversal workflows with reason/evidence             |
| Job slip number/signed slip code  | Appointment work-order/document identity                | Unique organization numbering; issue and return are append-only custody events                              |
| Pesticide checklist date          | Stock-count session                                     | Freeze counted lines, compare with ledger expectation, and approve variances through compensating movements |

## Import and data-quality gates

1. Import into a staging batch, never directly into live ledgers.
2. Preserve source filename, worksheet, row number, raw values, import checksum, and import actor.
3. Normalize code spacing and case without replacing the original code text.
4. Require explicit mapping for product aliases, service abbreviations, technician aliases, client/site aliases, and units.
5. Reject duplicate token codes. The Roban workbook currently contains one duplicate populated code and repeated serial-number sequences; those require source review rather than automatic merging.
6. Detect shifted columns and wrong cell types. One big-trap row contains a date in the site-name column, and the chemical opening quantity `31` is formatted by Excel as a 1900 date.
7. Separate package count from quantity. Examples mix counts, litres, millilitres, grams, kilograms, boxes, and partial-container balances.
8. Report blank required joins. Many preprinted token rows have a code but no visit/site/technician yet; import them as available tokens, not consumed stock.
9. Reconcile imported opening stock to the dated pesticide checklist before posting a signed opening-balance batch.
10. Produce an exception report and require an administrator to approve or reject every unresolved row.

## Decisions applied to the build

- Keep one configurable product/token system instead of creating separate database tables for Roban cake, glue traps, chemicals, and each future material.
- Keep disposable sticker identity separate from reusable equipment asset identity.
- Keep job-slip/document custody separate from stock custody, while linking both to the same appointment/service visit.
- Add administrator-created staff accounts with controlled roles and branch scope so technician aliases have a stable destination.
- Save interface language on the staff account; preserve imported notes and source labels in their original language.
- Keep the PWA-first architecture. Scanner, offline issue/use/return, and evidence capture belong in the responsive PWA and versioned API before separate native applications.

## Next aligned implementation sequence

1. Equipment asset register and append-only custody events with permanent barcode lookup.
2. Visit/work-order record with job-slip number, issue/return custody, technician assignment, and configurable service codes.
3. Token generation/import, technician issue, visit consumption, return/fault/loss reconciliation, and variance approval.
4. Staged legacy import with dry-run, mappings, row-level errors, approval, and immutable import manifest.
5. Stock-count/checklist session and reconciliation export matching the supplied pesticide checklist.
