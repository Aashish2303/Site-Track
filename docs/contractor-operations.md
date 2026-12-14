# Contractor operations: setup and walkthrough

This additive release implements wage explanations and attendance history, inspected deliveries and supplier responses, site transfers, day-end exceptions, client variations, weekly accountant packs, and measurement-linked running account bills. It does not add speech capture or change the existing font.

## Activate on Hostinger

Back up the database and `storage/app/private` outside the public document root. Deploy the full reviewed application, preserving `.env`, `APP_KEY`, existing records and private uploads. Run from the Laravel directory containing `artisan`:

```sh
php artisan down
php artisan migrate --path=database/migrations/workflows --force
php artisan optimize:clear
php artisan view:cache
php artisan up
```

The migration is additive and resumable. It creates new tables and permissions and adds nullable delivery metadata and an attendance revision counter. It does not import `database.sql` or reset data. New navigation is permission-based, so the new capabilities are hidden until the migration installs them. If a migration fails, keep maintenance mode enabled, repair the cause, rerun it, then bring the app up. Do not run destructive rollbacks or regenerate `APP_KEY`.

The repository's GitHub workflow tests this release. A repository push alone does not execute production migrations. The older UI-only uploader is not suitable for this release. Confirm the deployed commit and migration status before telling customers the new workflows are live.

## Roles

New permissions appear in the existing role editor, under the relevant material/labour/BOQ/report modules. Existing roles receive sensible defaults; newly created companies receive the same defaults. Company administrators retain all new capabilities. MD/QMS/Accounts can see financial screens; engineer/incharge/sales roles cannot obtain those screens simply through an accidental permission grant. Non-finance users can record quantities and proposed changes without seeing estimates or bills. Commercial variation attachments and financial event snapshots are finance-only.

Independent review requires two authorised users: the creator and latest editor cannot approve their own measurement, and the preparer cannot issue their own bill. A company administrator can create another authorised user through normal team management. Client approval records represent staff-entered evidence of an actual external client confirmation, not a message sent by the system or an electronic signature.

## Wage explanations

Choose a site, open **Wage explanations**, select dates, subcontractor and trade, and drill into the closing balance. Opening balance carries earlier wages less earlier advances/payments. Each dated movement explains the calculation and running balance; the Excel statement includes the same entries and captured correction history. A negative balance is prepaid credit.

Attendance corrections require a reason and matching revision. Snapshots preserve old headers and crew rows before replacement. Changes predating this release have no reconstructed history. Attendance remains crew-by-trade counts, not individual worker identity. Existing contractor-ledger payments are not silently reclassified as labour payments.

## Inspected delivery

Open an existing central purchase order's deliveries. Enter arrived and rejected quantities, DC, inspection reason and optional photo/PDF. Accepted quantity is computed on the server and is the only quantity added to central stock. For 50 arrived and 3 rejected, stock increases by 47 and the order still needs 3 accepted goods. Order unit must match the stock material unit; conversions are not guessed.

Open the inspection to record the supplier's named response, replacement due date and evidence. A replacement delivery links to the original rejected inspection. Partial accepted replacements reduce its outstanding balance; rejected replacements stay outstanding against that original inspection. No delivery can exceed the remaining order quantity; completed orders reject additional receipts. Legacy receipts remain accepted as originally recorded and are labelled legacy, without invented inspection evidence.

Goods are received into central stores, following the app's existing order flow. They enter site stock through the existing assignment flow. Delivery evidence is company-private; there is no automatic WhatsApp/email or claim of supplier electronic signature.

## Site transfers

From the source site's **Site transfers**, dispatch material to another company-owned site. Dispatch deducts source stock and records stock in transit; central stock is unchanged. Switch to the destination workspace to confirm one or more receipts. Only confirmed quantities increase destination stock. The outstanding balance remains in transit. Over-receipt, wrong-site receipt and backdated stock shortages are rejected. History and optional evidence are kept for both sites.

Material reports include transfers in received/returned columns: confirmed incoming transfers are receipts; dispatched outgoing transfers are stock leaving the site. They are not purchases or consumption. Keep different materials and units separate.

## Client changes

Record the request, requester, date, location, description, quantity, unit and evidence before execution. Proposals can be revised with a reason; decided requests are frozen. A financial reviewer records the agreed rate and client's confirmation reference, along with the decision basis. Approval creates exactly one extra BOQ item and links it to the request. Rejection creates none. This does not mark work as completed or automatically post an invoice.

## Measurement book and RA bills

Record an item against this site's BOQ, date, location, dimensions and measurement basis. Count, length, area and volume methods compute quantity on the server and check dimensional compatibility with the BOQ unit. Use metres for Cum/Sqm/Rmt and feet for sqft/Rft; no implicit conversion occurs. Direct quantities require a measurement explanation. Another authorised user reviews them. Approved quantity cannot exceed BOQ scope; approve the client variation first when scope increases.

The measurement book is the billing evidence source and does not independently increment DPR completion, avoiding double counting with the existing DPR workflow. Corrections reset review and preserve the old snapshot. A measurement reserved by a draft or issued bill cannot be edited.

**RA bills** prepares one draft per site from all approved, unbilled measurements through its bill date. Every line freezes its description, unit, rate, prior issued quantity, current quantity and amount. Measurements are reserved atomically to prevent double billing. Another financial user can approve and issue it. Issued bills are immutable. A draft can be voided with a reason, releasing reservations while retaining its lines, original measurement links and event history. Bill numbers cannot be reused. Excel and PDF contain source measurement references and previous/current/cumulative quantities.

Retention, deductions and tax additions are explicit accountant-reviewed amounts, never inferred statutory calculations. The output is a reviewable RA statement, not an automatically certified tax invoice. Issuing it does not create a payment or another ledger posting. Issued corrections/credit notes and automated statutory filing are not provided by this release.

## Day-end review

Select a date to review attendance gaps, delayed/carry-forward work, pending progress verification, unreceived site transfers, undecided changes and pending measurements. Financial reviewers also see site expenses missing evidence. The review respects visible modules. A recorded review preserves the exception summary and note; it does not dismiss underlying exceptions or certify that all physical work was recorded. If the summary changes, the screen requests another review.

## Weekly accounts

Choose a date within the week. The pack includes crew balances, detailed attendance, labour payments, vendor/subcontractor ledger rows, site expenses, bill summaries, repeated-reference warnings and invoice-versus-order differences. Running bills and advances may explain differences; flags are for review, not an assertion that a record is wrong.

Record incidental site expenses only when not already entered as another payment. Attach private photos/PDFs to an expense, vendor-ledger entry, subcontractor-ledger entry or labour payment. The workbook contains authenticated evidence links; the ZIP includes actual files with the workbook and a review note. ZIP limits are 100 files and 50 MB; larger packs require individual evidence downloads rather than silent omission. Missing stored files block the ZIP export. Temporary ZIP files are private and deleted after delivery.

A weekly review saves the exported snapshot and a fingerprint. Changed source rows, attendance detail or evidence mark that review stale. This is a recorded review, not an immutable accounting-period lock or a Tally integration. The separate streams are never blindly summed into a misleading combined payment total.

## Acceptance checks

Use synthetic records in two companies and at least two sites. Verify wrong-company records, files and exports are inaccessible. Test repeated submissions and changed-payload reuse; source/destination stock reconciliation; 50/3/47 damaged delivery and replacement; wage corrections and advances; client approval once; measurement self-approval denial, correction revisions and BOQ limits; duplicate billing prevention, draft void and frozen issued bills; and stale day/week reviews. Verify Excel/PDF contents and evidence ZIP, plus Android form layout. Preserve the test results with the reviewed commit.
