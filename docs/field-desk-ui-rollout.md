# Field Desk UI rollout and rollback

This release changes presentation across the existing Laravel application: shared layout and component styling, dashboards, the project workspace and authentication pages. The existing Inter font is retained. Forms, routes, controllers, approval logic, permissions and data storage are unchanged. The construction photograph is illustrative; no sample inspection or drawing workflow is installed.

## Restore the earlier appearance

The pre-release source is preserved on GitHub at branch `backup/before-field-desk-ui`, commit `43c878888f2827ad3a842c4d67a074c35febb4f0`. Keep this branch.

For a rollback, revert the single Field Desk UI release commit on `main` and push the resulting revert commit. Use the existing Hostinger Git auto-deployment, or redeploy that revert from hPanel. Clear/rebuild the Blade view cache if the existing deployment does not do so. Do not reset the database or import `database.sql`. A code-only UI rollback preserves company records entered since the redesign.

If later application changes have landed, revert the UI commit rather than resetting `main` to the backup branch. This keeps later fixes and additions. New stylesheet/image assets left on the server after a revert are harmless because the restored views do not load them.

## Deployment

The existing Hostinger Git deployment remains the production delivery path. This release requires no migration, database changes, new environment variables, or dependency update. The UI-only packaging script also includes the scoped static image directory. No production uploads are packaged.

## Verification

Compile all Blade templates, build Vite assets, check the existing JavaScript, and validate the UI package checksums. Render the dashboard, project directory, project workspace, user administration, company administration and representative forms against the isolated test fixture. Review the resulting desktop layouts and responsive CSS. The GitHub workflow runs the complete application suite with its isolated MariaDB service before release. Production verification must confirm the new stylesheet is loaded on `https://sitetrack.pro/`; a push alone is not proof of deployment.

## Photo credit

Aerial construction photograph by Ivan Bandura / Unsplash: https://unsplash.com/photos/0-no6ywKMPY . This is decorative construction imagery, not an uploaded photo from a customer's project.
