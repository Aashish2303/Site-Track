# Company workspaces and self-signup

This release upgrades the existing Laravel/MySQL application. It does not use the separate Next.js/Supabase project.

## User experience

- `/signup` creates a new company and its administrator. Signup is free with a default limit of three sites, configurable in `config/tenancy.php`.
- `/` accepts company code, username and password. User accounts belong to one company. Usernames can repeat across companies. An email identity cannot be assigned to another company while its account exists.
- Each new company receives seven initial roles (including Site Incharge), its own work/material/issue categories and units, and blank client, vendor and project directories. Existing role/permission controls remain available to its administrator.
- `/user/company` shows the code, plan and site allowance and links to team management and company settings.
- `/platform` is a separately guarded platform-administrator page for company plans, status and site limits. New signups cannot grant this privilege.
- Recovery forms also accept the company code. Public signup is rate-limited and rejects privilege/ownership fields. Email syntax is validated, but the release does not claim to verify email ownership. Configure production SMTP before relying on recovery delivery.

## Activate on Hostinger

Pushing code does not execute migrations. The repository workflow verifies the application; its old UI uploader is not a full-application deployment. Use the existing Hostinger Git integration to deploy the reviewed commit and preserve `.env`, `APP_KEY`, uploads, private storage and existing database credentials.

1. Back up the existing database, application files and `storage/app/private` using Hostinger. Keep the backup outside the public document root.
2. Enable maintenance mode in the Laravel application directory: `php artisan down`.
3. Deploy the reviewed full application and install locked PHP dependencies with `composer install --no-dev --prefer-dist --no-interaction`.
4. Run `php artisan migrate --path=database/migrations/workflows --force`.
5. Run `php artisan optimize:clear`, then `php artisan view:cache`.
6. Run `php artisan up` and verify signup and two-company access before onboarding customers.

Never import the original `database.sql` over production. The additive migration labels existing application records as Company #1. Its code is `AASHISH`, and existing usernames/password hashes remain intact. Existing sites remain available with a legacy allowance of at least 100 sites. Defaults for new companies do not copy any existing company's clients, contacts, records or SMTP secrets.

The active Company #1 account with username `admin` and original administrator role receives platform access during installation. If the intended owner has another username, use the console-only `php artisan company:platform-admin AASHISH OWNER_USERNAME`. This selects an existing account and does not create or reveal a password. Do not grant platform access through the tenant role editor.

The migration is resumable and forward-only. Keep maintenance mode enabled if any DDL step fails, repair the cause and rerun. Do not drop company columns or tables to roll back. An older single-company application must not run against a database containing multiple companies.

## Isolation design

`CompanyContext` resolves company membership from the authenticated account. A submitted company ID cannot select the workspace. Suspension takes effect on the next request. The connection's `CompanyQueryBuilder` scopes both Eloquent and direct query-builder calls, including validation, joins, reports, exports, updates and deletes. It groups caller predicates before adding the boundary so `orWhere` cannot escape it. Writes stamp ownership and reject references to other companies. Project creation and administrator updates lock the company row to enforce limits and preserve a company administrator.

Module/permission definitions are platform metadata. Roles, grants and settings are company-owned. Stable role keys resolve engineer/incharge assignments within each company, even if a display name is edited. File handlers first look up an authorised record, then serve private storage. New companies use separate upload and SMTP-secret paths. Streaming callbacks retain their company context. The existing project selection boundary still applies inside a company.

Trusted maintenance commands and the narrow onboarding/bootstrap paths use explicit system access. Do not introduce business-data `DB::select`, `DB::statement`, a second unguarded database connection, or arbitrary raw SQL into request handlers. Background jobs must establish their company context explicitly. A shared MySQL application account is not PostgreSQL row-level security, and direct privileged database access remains an operational trust boundary.

## Verification

Run the existing feature suite and `CompanyTenancyTest` against the isolated MariaDB fixture and both workflow migrations. Tests cover duplicate usernames, signup, every listed company table's read boundary, OR conditions, joins, foreign writes/deletes, forged parent references, project selection, private files, reports, privileged routes, suspension and site limits. Use synthetic accounts and records for production acceptance, then remove them through an approved cleanup process.

Before enabling signup for customers, verify a fresh company can add users and a project, upload and retrieve evidence, and export reports while a second company's data remains inaccessible. Confirm SMTP recovery delivery and record the tested deployment commit. Billing and self-service paid upgrades are outside this release.
