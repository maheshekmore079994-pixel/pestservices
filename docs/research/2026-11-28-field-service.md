# Field-service and compliance research — 2026-11-28

## What established products consistently do

Pest-control platforms connect multi-site customers, recurring scheduling, dispatch, mobile service completion, customer portals, payment status, device tracking, and reporting in one operational chain. The requirements are reflected by [FieldRoutes](https://www.fieldroutes.com/solutions/pest-control-software), [FieldRoutes commercial pest control](https://www.fieldroutes.com/solutions/commercial-pest-control), [PestPac](https://www.pestpac.com/), [PestPac commercial pest control](https://www.pestpac.com/features/commercial-pest-control-software), and [GorillaDesk device tracking](https://gorilladesk.com/features/device-tracking-software/).

The implementation implication is not to digitize isolated registers. The system must connect service evidence to inventory and finance.

## Traceability and barcode findings

- Supplier identifiers may include GTIN, batch/lot, expiry, and serial data. Preserve these attributes when parsing GS1 labels; custom internal labels should use opaque identifiers without claiming GS1 compliance. Sources: [GS1 barcode standards](https://www2.gs1.org/standards/barcodes), [GS1 2D guidance](https://ref.gs1.org/guidelines/2d-in-retail/), and [GS1 Digital Link syntax](https://ref.gs1.org/standards/digital-link/uri-syntax/1.7.0/).
- Field consumption must retain per-entry actor, time, quantity, and job linkage. ServiceTitan documents the operational value of recording consumption while work is in progress in its [inventory consumption audit trail](https://help.servicetitan.com/release-hub/docs/track-inventory-consumption-for-transfer-to-jobs-in-the-field-mobile-app).
- Offline field work must clearly separate locally captured activity from connectivity-dependent inventory/payment confirmation. See [ServiceTitan offline capabilities](https://help.servicetitan.com/docs/servicetitan-field-mobile-app-offline-capabilities).

## India-specific findings

The data model must support licensed commercial pest-control records, an insecticide-wise register, batch/manufacture/expiry/invoice/quantity balances, segregated expired stock, licence details, and relevant employee records. Exact state-specific formats, retention, GST treatment, and authorized products require sign-off from Nature Pest Services' licensing adviser and accountant before production.

Primary references:

- [Insecticides Act, 1968](https://www.ppqs.gov.in/sites/default/files/insecticides_act_1968_0.pdf)
- [Insecticides Rules, 1971](https://ppqs.gov.in/sites/default/files/insecticides_rules_1971.pdf)
- [2025 Gazette amendment supporting digital records](https://egazette.gov.in/WriteReadData/2025/266389.pdf)
- [FSSAI catering-sector pest-control guidance](https://fssai.gov.in/upload/uploadfiles/files/Guidance_Document_Catering_Sector_19_01_2018%281%29.pdf)
- [Digital Personal Data Protection Act](https://www.meity.gov.in/static/uploads/2024/06/2bf1f0e9f04e6fb4f8fef35e82c42aa5.pdf)
- [Digital Personal Data Protection Rules, 2025](https://www.meity.gov.in/documents/act-and-policies/digital-personal-data-protection-rules-2025-gDOxUjMtQWa?pageTitle=Digital-Personal-Data-Protection-Rules-2025)

## Security and audit baseline

Authorization follows least privilege, default denial, per-request enforcement, and authorization tests per the [OWASP Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html). Business audit events require tamper detection, restricted access, export logging, and sensitive-value filtering per the [OWASP Logging Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet). The target baseline is [OWASP ASVS Level 2](https://owasp.org/projects/asvs).

## Reports required to close the audit gap

- Supplier/receipt/batch/transfer/technician/visit/site consumption traceability
- Issued versus consumed/returned/waste/missing reconciliation and variance value
- Lot movement, near-expiry, quarantined, expired, and disposal registers
- Technician product usage versus service norms
- Equipment custody, overdue returns, condition, repair, and calibration
- Job cost and margin, unbilled visits, receivables, cash/gateway settlement
- Licence, SDS, training, medical, and document expiry
- One exportable evidence dossier per completed visit

## Service-completion evidence cross-check â€” 2026-12-08

- A [Rentokil service-completion slip hosted by FSSAI](https://hygiene.fssai.gov.in/files/docs/34514_baskin%20pdf_merged.pdf#page=1) records the service location, service type, areas treated, target pests, materials/chemicals, quantity, technician, customer acknowledgement, observations, and recommendations. Decision: these are structured visit-version fields, not a single free-text note.
- The [Pennsylvania pest-control contract reporting specification](https://www.emarketplace.state.pa.us/FileDownload.aspx?file=4400001699%5CContractFile.pdf#page=137) requires service-report details including locations serviced, materials used, findings, recommendations, and technician/customer signatures. Decision: keep field evidence tied to the exact visit and require independent office acceptance before completion.
- [Rentokil ServiceTrak guidance](https://www.rentokil.com/dam/jcr%3Aea4fb857-1153-4d43-ac5d-e5d07fa1d624/ren-my-service-trak-pestfaq-website.2023-08-25-11-33-51.pdf#page=2) emphasizes visit details, pest activity, recommendations, materials, and audit-ready trend information. Decision: preserve granular evidence now so later reports can aggregate without reconstructing facts from paper or free text.
