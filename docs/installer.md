# Installer design and verification

Status: shell-controlled setup implemented and browser protocol proposed for [#5](https://github.com/Brinkhagen/dusk-cms/issues/5). The developer package has no installation endpoint.

## Supported-host checks

Before setup, exercise the actual web SAPI against the same PHP version, extension and Argon2id requirements as the CLI. Require HTTPS through a known server configuration. Forwarded headers are usable only from explicitly trusted proxies. Resolve the real configured document root and compare it with the package's public directory. Verify rewrite behavior and use a harmless fixture to detect accidental file exposure. A successful local path comparison alone does not establish that the web server has no aliases.

Private storage must be outside the document root and writable by the PHP account. The hosting preflight tests restrictive file creation, competing locks, hard-link publication and same-directory rename in private storage after the HTTPS, public root and immutable-code checks. It removes its temporary files and reports unsafe storage if any operation fails. Reject symlinks in installer-owned paths. The executable tree must be protected from writes by the web account. Check memory and execution limits against measured setup operations before declaring a host supported. Report actionable configuration messages in the authorized setup context and generic failures in public responses.

Use the existing DBAL connection policy. Check the supported engine/version, schema collation and account privileges in a disposable, dedicated schema. Set bounded timeouts. Abort on pre-existing or unknown schema state. A read-only connection check does not demonstrate migration permissions. Test migration and failure recovery on MariaDB and MySQL. Keep credentials and raw database errors out of responses and diagnostic logs.

## Setup authorization and durable state

1. An operator explicitly enables setup by placing a verifier for a high-entropy one-time secret in a private file through the hosting control plane. Setup starts disabled. Never put the secret in a URL, a release artifact or a public file.
2. The browser sends the secret in a POST over HTTPS. Verify it in constant time against the configured verifier. Apply rate limits, uniform failure responses, no-store responses and strict same-origin checks. On success, rotate the Symfony session and issue a short-lived setup grant scoped to the enabled setup attempt. Use Symfony CSRF protection for every mutation and invalidate the grant on exit.
3. Before any mutation, take a nonblocking exclusive lock on a stable private lock file and re-read state. Never remove the lock file during an attempt. Persist an in-progress state atomically before DDL. Keep durable phase data and staged secrets in private files with restrictive permissions. The database migration runner also takes its existing database advisory lock.
4. Apply reviewed schema migrations. Treat DDL as potentially committed after any interruption. Create the first owner and mark database setup complete in one transaction, using a unique singleton row to prevent duplicate initial owners. Hash the owner password with the approved Symfony hasher.
5. Atomically publish the validated private configuration and record completion before enabling normal administration. Consume the operator verifier and invalidate setup grants. Installed or ambiguous state always disables anonymous setup, even if a stale verifier still exists.
6. Recover interrupted setup only through an operator-controlled procedure. Check schema migration history and ownership state before resuming the recorded attempt. Use a fresh verifier, and retain the original one-time ownership invariant. An incomplete attempt must never permit a fresh anonymous owner registration.

The private completion state and database completion record must agree before the site handles authenticated traffic. Fail closed on missing, inconsistent, unreadable or corrupt state. Test file locking and rename on the target filesystem instead of assuming they are reliable on network storage.

The browser grant service checks the actual HTTPS request and the configured origin, rotates the session on activation, and consumes distinct Symfony CSRF tokens for activation and installation. Its five-minute grant can be used once against the matching pending attempt. The setup session uses a host-only __Host-DuskSetup cookie with Secure, HttpOnly and SameSite=Strict, accepts only cookies and uses private file storage under var/setup/sessions. The Apache fixtures check those attributes, rejection of an unissued session ID, and no cookie issuance over HTTP.

Keep the route disabled until rate limiting, orchestration, and target-host acceptance checks are verified.

The browser setup grant also applies a shared eight-attempt sliding window per resolved client address. Configure trusted proxies explicitly before treating client addresses as authoritative. The limiter stores its data and flock files in an operator-provisioned 0700 directory on a local filesystem. It refuses to proceed when writes fail. A valid grant can drive the same migration and owner transaction as the CLI. This private service still has no public route.

## Evidence required before exposing setup

| Scenario | Expected handling |
| --- | --- |
| Missing or incorrect secret, expired grant, replay, cross-origin request | Setup disabled or request denied with no persisted changes |
| No HTTPS, spoofed proxy headers, missing capabilities or unsafe root/storage | Unsupported-host result and no configuration or database writes |
| Incorrect credentials, unsupported engine or insufficient schema privileges | Generic public error and scoped operator guidance |
| Two concurrent submissions | One attempt holds the lock; no duplicate first owner |
| Interrupt after staging, during DDL, or between DB commit and file publication | Public setup remains disabled until controlled recovery |
| Successful installation with stale verifier or setup session | Setup remains disabled and the grant cannot be reused |

The local Apache fixtures exercise the package through mod_php and Apache with PHP-FPM over a Unix socket. Both check public-root isolation, rewrites, packaged assets, and PHP requirements. The HTTP probe rejects a spoofed HTTPS forwarding header. The HTTPS probe validates the fixture certificate and accepts the actual secure request even when a client supplies a contradictory forwarding header. Plesk, a real installer session, database write privileges and interruption tests have separate acceptance criteria.

## Installed owner access

Set `DUSK_ADMIN_ORIGIN` to the exact HTTPS origin, including a non-default port if used, without a path or trailing slash. Provision `var/identity/sessions` and `var/identity/rate-limits` as private 0700 directories owned by the PHP user on a local filesystem. Keep them outside `public/` and retain the existing installation marker. Build or package the admin assets before serving `/admin`.

The owner signs in at `/admin/login`. The Symfony Security firewall checks the installed owner and requires `ROLE_OWNER` before granting access to `/admin`. Login and logout require distinct, single-use CSRF tokens and the configured origin. The session ID rotates after login and logout, and the session expires after 30 minutes idle or eight hours from sign-in. Its host-only cookie is separate from the setup session. The static admin preview contains no installed account data.

Run `bash scripts/check-admin-http.sh mariadb` and `bash scripts/check-admin-http.sh mysql` against the disposable development databases. The loopback test drives the Symfony HTTP kernel and simulates the HTTPS indication supplied by a trusted web server. The separate Apache fixtures provide the real TLS hosting checks. The browser test exercises the compiled sign-in and sign-out controls against intercepted responses. Multi-user authorization and the public installer remain gated by the M2 acceptance criteria.

## Browser setup configuration recovery

The internal browser setup path stages validated database settings with mode 0600 under the claimed setup attempt before running migrations. Runtime configuration ignores the staged file. The setup service publishes `var/setup/database.json` after the owner transaction commits and then records the installed state. Publication refuses to replace an existing configuration.

After an interruption, preserve the setup state, its stable lock file and the matching staged configuration. The recovery command checks the staged database first and publishes its settings only after confirming the matching committed owner. It can finish publication if interrupted after linking the final pathname, or record completion if the final file was already published. If no matching owner committed or the files are inconsistent, recovery stops for operator inspection. Keep both paths private and use a local filesystem with hard-link support.

## Internal setup wizard verification

The server-rendered wizard uses the existing setup verifier, HTTPS and origin checks, private session, single-use CSRF tokens, database preflight, migration registry and owner transaction. It accepts local database connections in the current fixture. The application router has no installer route.

Run `bash scripts/check-setup-wizard.sh mariadb` and `bash scripts/check-setup-wizard.sh mysql` as a non-root user against the disposable Compose databases. The temporary loopback-only router tests disabled setup, cross-origin rejection, an incorrect token, activation with session rotation, the migrated owner and private settings, and replay denial. It simulates the HTTPS indication supplied by a trusted web server. The separate Apache fixtures check real TLS and public-root isolation. The admin CI also runs the complete Chromium workflow on both databases. It generates and downloads the verifier offline, places it in private storage as a hosting file manager would, then installs over a loopback TLS proxy and verifies login, logout and denied access after logout. To repeat the browser test locally, build the assets, install Chromium through Playwright, and set `DUSK_WIZARD_BROWSER=1` for the same commands. The browser test trusts only its ephemeral fixture certificate key. These checks complement the deployment acceptance test on representative hosting.

## Recovery checkpoints exercised in the database matrix

The fixtures retain the real private attempt and staged settings before DDL, after the first real migration statement commits without a ledger entry, and after a connection closes with an uncommitted account insert. In each case recovery refuses to publish the settings or mark the instance installed. The old token cannot claim a new attempt. The partial-DDL fixture also reruns the migration registry and proves a second run is a no-op.

The post-commit fixtures recover both a pending hard-link publication and an already-published configuration before the final installation marker. These are controlled interruption states on the supported database engines. Reproduce the deployment-specific checkpoints on the representative host before enabling browser setup.

The same matrix checks that adding the delegated-access schema preserves an existing installation's owner and that recovery refuses a committed owner whose attempt does not match the private state.
