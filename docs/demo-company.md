# Meridian Buildworks demo workspace

The owner-requested temporary bootstrap creates one new isolated company for product demonstrations after the production login page is first visited. It runs as terminable middleware after the normal response is sent, only for a successful GET of `/` on `sitetrack.pro` (or `www`). There is no extra public route and no request parameter can select another company, dataset or password. Existing companies are not reset or copied. Every sample client, contact and operational entry is fictional. No email is sent and no real telephone numbers are included.

## Automatic activation

After Hostinger deploys this source, visit `https://sitetrack.pro/` once. Allow the background request termination to complete, then refresh. The `X-SiteTrack-Demo-Setup` response header changes from `pending` to `ready` only after the whole database transaction has committed. The demo company code is `STPDEMO`. The owner receives the random plaintext credentials separately; source includes only bcrypt verifiers. No credentials are returned by this header or the page.

The first correct demo-admin sign-in can also invoke the same setup through the existing CSRF-protected, rate-limited login form. This fixed fallback validates the supplied password against the demo verifier before creating anything, and the normal authentication check still runs after creation. It accepts no alternate code, dataset or account parameters. It is restricted to the live hostname and does not depend on a hosting environment label or background-worker lifecycle.

The cache lease prevents simultaneous setup attempts. The database company code and a durable company-event marker prevent duplicates even after a cache clear. An existing unrelated company using the code is never modified (`existing` status). Failure rolls back the whole new workspace and logs a generic message without secrets. Missing existing schema installation reports `waiting`. The bootstrap never resets a password or adds rows after successful installation.

### Remove temporary activation later

Set `TemporaryShowcaseBootstrap::ENABLED` to `false`. To remove the activation code entirely, also remove the `BootstrapShowcase` middleware registration and the `installForOwnerLogin` call from LoginController before deleting the two temporary classes. This disables automatic setup without deleting the company, its users, or any records. Remove activation before any later intentional demo-company deletion to avoid recreating it. Keep the reusable dataset builder and console command if desired.

## Optional manual creation

To create a different demo code manually, run from the existing Laravel application directory:

```sh
php artisan company:create-demo ANOTHERDEMO --as-of=2026-12-04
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

Use company code `STPDEMO` and the credentials handed to the owner for automatic activation, or your alternate code and the credentials printed by the optional console command, at `https://sitetrack.pro/`.

`admin`, `md`, `sales`, `qms`, `accounts`, `engineer1`, `engineer2`, `engineer3`, `incharge1`, `incharge2`, `incharge3`.

These accounts exercise the existing company roles and permissions. None receives platform administration. Email addresses use reserved `example.invalid` domains; change an account to a controlled address if password recovery needs to be tested.

## Validation

`DemoCompanyTest` checks existing-company preservation, generated credentials and lack of platform access, new-company page rendering, all financial/quantity reconciliations and refusal to overwrite a previously created workspace. The normal application/tenancy suite remains required. Local test data is rolled back and is not a substitute for creating and checking the live workspace.

AutomaticDemoTest additionally checks once-only installation, password preservation across cache clears, refusal to modify an existing company, concurrency leases, transactional failure and strict environment/domain/method/path eligibility.
