# Disposable Plesk verification at dev.duskcms.org

This runbook prepares an operator-controlled M2 acceptance test. It requires a disposable Plesk subscription that is already authorized for this exact development hostname. Record the Plesk version, PHP handler, filesystem, PHP patch, database server version and package revision in the test report. Keep passwords, tokens, private keys, private paths and raw stack traces out of shared evidence.

## Access and isolation

- Use the Plesk panel and a temporary terminal identity authorized for the isolated subscription. Use a separate database and database account, with no grants on other databases. Use fixture credentials and synthetic accounts.
- Establish DNS and certificate ownership out of band. Require valid TLS for `dev.duskcms.org`. Protect all paths at the virtual host or network boundary with a tester IP allowlist or VPN before uploading anything. Apply the same boundary to nginx-served static assets if nginx serves them. From outside the boundary, test that both the site and a static asset are denied.
- Use PHP 8.5 or 8.6 with ctype, DOM/XML, fileinfo, filter, intl, mbstring, OpenSSL, PDO with pdo_mysql, session, sodium, ZIP and Argon2id support. Use Apache with PHP-FPM for this test and a virtual host that passes trusted HTTPS server metadata into PHP. PHP must not trust a client-supplied forwarding header. The chosen PHP executable must be available to the isolated terminal operator.
- The package root and executable files must be owned and controlled by the deployment identity. Give the effective PHP worker read and traversal access. It must not be able to modify executable files or change their mode or owner. Provide a separate private writable `var/` subtree owned by the PHP worker. If the subscription forces code and PHP execution to share an account that can change code permissions, stop and ask the Plesk administrator for an isolated layout.
- Use an on-host disposable MariaDB 11.4 or MySQL 8.4 database with a dedicated schema and `utf8mb4_unicode_ci`. If a remote database is required, provide a verified CA file outside the web root and use the database TLS settings in the [database guide](https://github.com/Brinkhagen/dusk-cms/blob/main/docs/development-database.md#connect-and-migrate).

## Package and virtual host

1. From the approved development revision, run `bash scripts/build-developer-zip.sh`. Record the full Git SHA and archive SHA-256. Transfer the ZIP and its checksum over the authorized channel and validate with `sha256sum --check dusk-developer-<revision>.zip.sha256`. Treat this unsigned package as a developer artifact.
2. In **Websites & Domains → dev.duskcms.org → Hosting Settings**, point **Document root** at the extracted package's `public` directory. Extract into a fresh private directory such as `dusk-test` under the isolated subscription and set the document root to `dusk-test/public`. Keep the ZIP, checksum, `bin`, `config`, `vendor`, `src`, `migrations`, `var` and `setup-verifier.html` outside the served root. Remove any alias into that parent directory.
3. In **PHP Settings**, select the supported PHP-FPM handler and turn off `display_errors`. In **Apache & nginx Settings**, configure Apache to route paths that are neither files nor directories to `public/index.php` using the host's supported front-controller configuration, such as `FallbackResource /index.php` within the public directory. Keep normal static asset handling. If nginx is enabled, verify its proxy and static-file rules preserve the boundary on every path.
4. Configure `DUSK_ADMIN_ORIGIN=https://dev.duskcms.org` in the effective PHP-FPM environment for this virtual host. Set `APP_ENV=prod` for the acceptance test. Ask the Plesk administrator to apply these through the subscription's supported PHP-FPM pool configuration:
   ```ini
   env[DUSK_ADMIN_ORIGIN] = https://dev.duskcms.org
   env[APP_ENV] = prod
   ```
   Verify what PHP-FPM actually receives through private operator access. Shell exports, client headers and configuration files inside the document root do not establish these settings. Record the effective `memory_limit`, `post_max_size`, execution timeout and PHP-FPM request termination timeout. Check that the isolated setup completes within those limits. Keep runtime inspection outside the served tree.
5. Provision `var/setup`, `var/setup/sessions`, `var/identity/sessions` and `var/identity/rate-limits` as canonical, PHP-worker-owned directories with mode `0700` on a local filesystem. Ensure the worker can write the private Symfony cache beneath `var/`. Verify cross-process file locking, hard-link publication and atomic same-directory rename.

## Operator-controlled installation

Run the CLI as the PHP subscription worker from the package root, using the same PHP version and extensions as PHP-FPM. Use a privately supplied `DUSK_DB_NAME`, `DUSK_DB_USER` and `DUSK_DB_PASSWORD`. Set `DUSK_DB_HOST`, `DUSK_DB_PORT` and an unused `DUSK_DB_PREFIX` for the isolated schema. Set the CA path when applicable. Do not copy fixture credentials from Docker Compose. Do not write secrets to shell history or Apache directives.

```bash
php bin/check-install-database
php bin/issue-setup-token
php bin/complete-setup < /private/path/setup-input.json
php bin/check-installed
php bin/save-database-config
```

The token command prints a private one-time token. Place it in a temporary JSON file with string fields `token`, `email` and `password`, owned by the worker with mode `0600`, outside the public directory. Remove the input file after the attempt and keep the setup state. The saved database file is optional if PHP-FPM receives the complete private database environment. When using the file, omit all `DUSK_DB_*` variables from PHP-FPM so it uses `var/setup/database.json`. Begin each interruption checkpoint from a separate disposable snapshot or fresh directory and schema.

## Acceptance record

| Check | Expected observation |
| --- | --- |
| Access from outside the tester boundary | Site and asset requests are denied |
| TLS from an authorized workstation | Hostname and certificate chain validate without an override |
| `GET /health` | HTTP 200 with `{"status":"ok"}` |
| `GET /setup` before and after the CLI run | HTTP 404 and no setup cookie |
| Public private-path checks | `/composer.lock`, `/config/services.php`, `/vendor/autoload.php`, `/var/setup/state`, `/var/setup/database.json` and `/setup-verifier.html` are never served |
| Public package assets | The installed admin login loads compiled scripts and styles over HTTPS |
| Admin access | Anonymous access redirects to sign-in. The owner signs in, signs out and loses access. Verify delegated account enrollment, denied account management and revocation when included in the tested revision |
| Before migrations, after partial DDL, before owner commit | Attempt remains sealed. Recovery does not publish credentials or mark the instance installed. Preserve evidence and restore the isolated snapshot after the test |
| After owner commit before local completion | `php bin/recover-setup` finalizes the matching attempt. `php bin/check-installed` passes. A second recovery and the original token cannot restart setup |

Record HTTP statuses, redacted cookie attributes, code ownership and permission evidence, package checksum, migration history and each checkpoint outcome. A workstation check cannot substitute for verifying PHP-FPM on Plesk.

The public installer stays disabled. A representative browser-installer test requires a reviewed restricted fixture and separate authorization for that test. This runbook does not add a route or upload any fixture. Retain the tester boundary until the operator removes the disposable subscription and its database.
