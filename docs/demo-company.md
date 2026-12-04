# Meridian Buildworks demo workspace

A console-only task creates a new isolated company for product demonstrations. It is never called by ordinary signup, HTTP routes, migrations or deployments. Existing companies are not reset or copied. Every sample client, contact and operational entry is fictional. No email is sent and no real telephone numbers are included.

After deploying the source, run from the existing Laravel application directory:

```sh
php artisan company:create-demo STPDEMO --as-of=2026-12-04
```

The existing company/workflow migrations must already be installed. No new migration is required. On success, the command prints the company code, record counts and fresh random passwords for each account. Save that output privately for the requested credentials handover. Only password hashes are stored; passwords are not committed to Git. A rerun using an existing company code refuses to change anything.

The full creation is one transaction. A validation or database failure rolls back the new company and all its records. The free plan's existing three-site limit is respected; no platform privileges or billing changes are granted.

## Sites

- Skyline Residences [DEMO] — Gachibowli, Hyderabad; residential structure and fit-out.
- Orion Business Park [DEMO] — Kokapet, Hyderabad; commercial construction.
- Lakeview Villas [DEMO] — Tellapur, Hyderabad; villas nearing finishing.

Activity spans the 30 days ending on `--as-of`; older purchasing and subcontract work orders establish opening balances. Project BOQs, reported and approved progress, material inventory, wages and payments reconcile. Approval states, held indent items, pending/partial/complete deliveries, unresolved/resolved issues and extra BOQ work are represented. Illustrative progress percentages are computed from the sample BOQ, not hardcoded to the project descriptions.

## Sample operational records

| Record | Count |
| --- | ---: |
| Projects / clients | 3 / 3 |
| BOQ items | 90 |
| Daily work / daily progress | 450 / 270 |
| Labour entries / category rows | 108 / 432 |
| Labour payments and advances | 36 |
| Materials / vendors / subcontractors | 40 / 28 / 12 |
| Site receipts / returns / usage | 240 / 120 / 720 |
| Indents / line items / quotations | 60 / 360 / 135 |
| Purchase orders / deliveries | 120 / 160 |
| Issues | 108 |
| Subcontractor / vendor ledger entries | 180 / 120 |

No fabricated photo is presented as actual project evidence. The regular progress-photo upload remains available for testing with clearly labelled demonstration images.

## Accounts

Use company code `STPDEMO` and the username/password printed after successful creation at `https://sitetrack.pro/`.

`admin`, `md`, `sales`, `qms`, `accounts`, `engineer1`, `engineer2`, `engineer3`, `incharge1`, `incharge2`, `incharge3`.

These accounts exercise the existing company roles and permissions. None receives platform administration. Email addresses use reserved `example.invalid` domains; change an account to a controlled address if password recovery needs to be tested.

## Validation

`DemoCompanyTest` checks existing-company preservation, generated credentials and lack of platform access, new-company page rendering, all financial/quantity reconciliations and refusal to overwrite a previously created workspace. The normal application/tenancy suite remains required. Local test data is rolled back and is not a substitute for creating and checking the live workspace.
