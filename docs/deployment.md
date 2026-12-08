# Deployment, installation and operations

Status: requirements and validation plan. No production-ready installer yet.

## Hosting profiles

- **Standard:** PHP 8.5+ supported patch, PHP-FPM or compatible PHP web handler, HTTPS, MariaDB/MySQL, writable private data directory, configurable or verifiably protected public document root. No mandatory terminal access, Composer, Node.js, Redis, Docker or cloud account.
- **Enhanced:** VPS/Plesk with dedicated workers, optional Redis, controlled process isolation and managed backups. Plesk/cPanel-specific setup guides must be tested, not assumed.
- **Development:** isolated Docker Compose with PHP, web server, database, optional Node build tools; loopback ports; disposable databases; no production credentials.

Initial PHP capabilities: ctype, DOM/XML, fileinfo, filter, intl, mbstring, OpenSSL, PDO with pdo_mysql, session, sodium, ZIP and Argon2id. Image processing can use a reviewed GD/Imagick adapter; validate required extensions and limits for each release. Installer verifies HTTPS, filesystem access, disabled dangerous exposure, database version/collation/privileges, memory/time limits, URL/rewrite behavior, and reports actionable errors. Required extensions may be refined by the scaffold and tests.

The [database guide](development-database.md#connect-and-migrate) describes current PHP connection settings. The migration CLI is an engineering tool for the scaffold. PHP-FPM and Plesk deployment and the non-shell installer flow still require validation.

## Permanent live development

`dev.duskcms.org` serves the verified development revision. The public frontend and the normal DUSK sign-in are reachable over HTTPS without a network allowlist or HTTP password prompt. The development virtual host uses a dedicated PHP-FPM worker and database. The site advertises `noindex`, and the application continues to return 404 for the installer. The development deployment policy is recorded in [AGENTS.md](../AGENTS.md#live-development-at-devduskcmsorg).

For each deployment, build a developer ZIP from a reviewed Git revision and verify its digest and extracted HTTP behavior. Stage it outside the live document root and check that PHP can read the application code without being able to modify it. For schema changes, back up the development database and run the registered migrations using a temporary operator account. Keep the current release serving requests until the new package is ready. Carry the private runtime directory forward during the release switch and retain the prior package. Roll back the code on a failed health check when the schema is backward compatible. Keep database restoration separate and use it only after confirming the recovery point.

Verify the public homepage, normal sign-in, core asset loading, anonymous denial of protected data, the locked installer and isolation of private paths after a release. Record the deployed commit, checksum and check results in the corresponding pull request. Hosting control panel and operator procedures on this dev host are separate from the shared-hosting product workflow.

## Install from release ZIP

1. Download a verified release archive with production Composer dependencies, compiled admin assets, license notices and integrity metadata.
2. Extract into a hosting account. Point the domain document root to public/; keep configuration, private storage, dependencies, migrations, backups, logs and staging outside public/. If document-root changes are unavailable, support an alternative layout only after proving server-specific deny rules cannot be bypassed. Fail closed otherwise.
3. Protect initial setup with a one-time secret established out of band (e.g. a random token in a private file via hosting file manager); do not allow the first unauthenticated visitor to create the administrator. Require HTTPS in production; no default password.
4. Preflight database connection and least privileges, validate site configuration, create schema with serialized resumable migrations, create administrator securely, persist config atomically and disable installer after success.
5. Redirect to login/dashboard. Provide recovery instructions without exposing DB credentials or stack traces. Concurrent setup requests must not create multiple owners. Reopening setup after installation requires explicit authenticated/out-of-band recovery, not a URL parameter.

The goal is comparable simplicity to WordPress, subject to safe hosting requirements. An unsupported host should get a clear diagnostic instead of a weaker installation.

## Storage, updates and jobs

The prebuilt package namespaces the Symfony cache by source revision. Replacing the code keeps private configuration and sessions available and builds the new cache in the existing writable private directory. Unpack each package with its manifest intact. This requires no shell action from the hosting customer.

Use private writable data and public immutable asset directories. Store user media outside executable paths; serve safely via controlled responses or a non-executable asset host. Separate configuration secrets from source. Use database/filesystem cache by default; optional Redis adapter. Jobs support periodic cron where available and bounded request-safe work; expose pending work when cron is missing. Do not silently run long backups or downloads on ordinary page requests. Use leases, idempotency, bounded retries and observability.

Updates verify signed metadata and package digests, lock maintenance, preflight resources and schema compatibility, verify backup/restore paths, stage and activate. Use safe atomic switches when supported and document manual signed update fallback. Shared hosting may require owner file-manager privileges to replace code; no unrestricted web-writable core as default. Distinguish application rollback from DB restore. Provide export/import, tested backup restoration and retention. Site functionality does not depend on marketplace availability.

## Acceptance matrix

Test clean ZIP install without build tools, incorrect DB credentials, missing extension, unsafe document root, no HTTPS, setup takeover/race, interrupted migrations, unsupported host, upgrade and recovery on both database engines, subdirectory/base URL behavior, PHP-FPM and typical Apache/Plesk configurations. Run public request and admin workflow tests with Redis absent. Test accessibility and translated setup UI. Document exactly which hosts/versions were verified.

See [Native site backups](backups.md) for owner-controlled archives and recovery on the installed runtime.

## Local developer package

Run `bash scripts/build-developer-zip.sh` from a committed revision to build an unsigned ZIP and a SHA-256 checksum under `dist/`. The builder uses the committed tree and locked dependencies in a temporary directory, so uncommitted changes and local configuration stay out of the archive. It includes the Symfony runtime, production Composer dependencies, frontend license notices and the compiled admin. The package records its source revision in `PACKAGE.txt` and includes the private operator runbook as `PLESK-TEST.md`.

Run `bash scripts/check-developer-zip.sh dist/dusk-developer-<revision>.zip` to verify the checksum and exercise the package on a loopback PHP server. To reproduce manually, extract the package to an empty directory, make its destination writable for the PHP process and run `php -S 127.0.0.1:4173 -t public` from the extracted root. Request `/health` and `/build/admin/index.html`. This package is for developer verification. Shared-hosting setup and the installer are separate gates.


## Operator-side setup authorization

On a disposable developer installation, create `var/setup` outside the public directory with mode 0700 and ownership matching the PHP setup account. Run `php bin/issue-setup-token` as that account from a private terminal. The token is printed once and expires in 15 minutes. Keep it out of logs, URLs and command arguments. Only its SHA-256 verifier is stored.

The setup authorization service validates tokens in constant time and atomically consumes a successful claim under a nonblocking lock. It preserves an in-progress marker to disable new claims and issuance. Recover a stuck attempt through operator inspection, preserving both the marker and the stable lock file. Complete a disposable CLI setup using `php bin/complete-setup < /private/path/setup-input.json`. Provide a JSON object with `token`, `email` and `password` string fields using a private input file or pipe. Supply the database settings through the private process environment. The command checks the database before mutation, consumes the token, applies the registered migrations and commits the owner transaction before recording installation locally.

Use a dedicated unused table prefix. An interrupted attempt stays disabled. If the owner transaction committed before local completion, run `php bin/recover-setup` with the same private database configuration. It checks that the database ownership record matches the recorded attempt and finalizes only that attempt. If no matching owner transaction exists, preserve the marker and use operator inspection and a verified restoration procedure. This command verifies the shell-controlled setup path. Browser setup, outward-facing authentication and recovery before the owner transaction have separate acceptance criteria.

## Preserve database settings outside the web root

By default, the application and maintenance commands use private `DUSK_DB_*` process settings. After verified setup, run `php bin/save-database-config` with those settings if the host requires file-based configuration. The command verifies the installed owner and creates `var/setup/database.json` with mode 0600. It refuses to overwrite a file. The setup directory must be canonical, outside the document root, and owned by the PHP account with mode 0700.

On subsequent requests, omit the entire environment configuration to use the file. Partial environment configuration fails validation. Serve only `public/` and back up the private setup directory and database together. File publication requires a local filesystem with hard-link support. Continue using the environment configuration if the host cannot meet the filesystem requirements.

## Prepare a verifier without a server shell

Open the packaged `setup-verifier.html` on a trusted workstation. Use it without a network connection. Download `state.txt` and upload it as `var/setup/state` on a fresh instance, keeping the directory at mode 0700 and the uploaded file at mode 0600. Keep it outside `public/` and set ownership to the PHP setup account. Preserve any pre-existing state and lock files. Save the displayed token securely and use it within 15 minutes. Keep the workstation clock accurate.

This prepares the verifier for the same setup state format used by the CLI. The browser installer has separate acceptance criteria. The verifier page ships outside the web root and never handles database settings or the owner password.

## Local Apache hosting proof

Run `bash scripts/check-apache-hosting.sh dist/dusk-developer-<revision>.zip` with Docker. The default fixture runs Apache with mod_php inside the Docker build. Pass `fpm` as the second argument to run Apache with PHP-FPM over a Unix socket. Both use loopback inside the build and verify TLS with a short-lived fixture certificate. Both fixtures verify the public document root, Symfony fallback routing, compiled admin assets and PHP requirements through a temporary HTTP fixture. It saves no runtime image and removes the temporary package copy. The fixture never ships in the developer package.

See the [installer design](installer.md) for the controls required before exposing setup, including verification on a representative Plesk host.

After setup or recovery, use `php bin/check-installed` to verify that the private state and committed account refer to the same installation attempt. The command keeps database and filesystem diagnostics private.

See the [disposable Plesk verification runbook](plesk-disposable-test.md) for the operator-controlled test at the development hostname.
