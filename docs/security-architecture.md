# Security architecture and threat model

Status: accepted security requirements; controls must be implemented and verified. Target OWASP ASVS 5.0 Level 2 for core web workflows, with stronger controls where risk requires. No claim of certification. See [SECURITY.md](../SECURITY.md) for reporting.

## Trust boundaries and threats

| Boundary | Representative risk | Mandatory mitigation / evidence |
| --- | --- | --- |
| Internet to public/admin HTTP | injection, XSS, CSRF, enumeration, DoS | Symfony validation, bound SQL, safe rendering, request limits, negative tests |
| Anonymous to installer | installation takeover, arbitrary config | out-of-band setup secret, HTTPS, one-time lock, fail-closed checks |
| User to privileged action | IDOR, privilege escalation, session theft | deny-by-default policy on every endpoint, object-level checks, session rotation and MFA |
| Untrusted uploads to filesystem | executable files, archive traversal, decompression abuse | quarantine, type/size checks, no execution, safe extraction and quotas |
| Extension to core | supply-chain compromise, arbitrary code | restricted contracts, explicit trusted mode, OS isolation when claiming isolation |
| Site to external network | SSRF, tracking, secret exfiltration | outbound policy, allowlists for managed services, DNS/IP/redirect validation and timeouts |
| Release/update infrastructure | malicious package, key theft, rollback/freeze | signed metadata, independent trust root, expiry and rollback checks, recovery drills |
| Database / backups / logs | disclosure, tampering, data loss | least privilege, private storage, secret redaction, encryption where appropriate, restore tests |
| CI / maintainer account | compromised actions or credentials | scoped tokens, pinned actions, no secret-bearing untrusted PRs, review gates |

## Security baseline

- Use Symfony Security, password hashing and vetted WebAuthn/TOTP libraries; no custom authentication or cryptography. Argon2id support is required for the initial target; calibrate cost on realistic hosting and rehash on login. Use strong passwords without arbitrary composition rules; rate-limit login and recovery without leaking account existence. MFA and recovery flows are designed early; require strong authentication for critical maintenance roles before stable release.
- Cookie-based same-origin sessions with Secure over HTTPS, HttpOnly, appropriate SameSite, regeneration after login/privilege change and revocation. CSRF protection for mutations including login/installer and admin actions. Access checks are server-side, not menu visibility. API tokens are scoped, expiring, hashed at rest and shown only once.
- Validate and normalize all boundary input; enforce object ownership and authorization for each read/write. Use prepared statements and explicit allowed SQL identifiers. Escape output by context, sanitize rich content using an allowlist, and deploy restrictive CSP, frame, MIME and referrer policies. Enforce HTTPS for production admin; trust proxy headers only from configured proxies. HSTS is opt-in after verifying HTTPS deployment; the CMS cannot issue certificates or configure every server.
- Store secrets outside the web root, never commit, log or return them. Use environment/config-file separation and file permissions; separate keys by purpose. Protect backups with access controls; optional encryption needs documented key recovery. Audit critical actions and security events without sensitive payloads.
- Validate media via file signatures and safe decoding, bound dimensions/size, reject executable content, sanitize or disallow active formats such as SVG by default, generate storage names server-side, and prevent script execution. Uploaded extensions are separate from media. Reject archive absolute paths, traversal, links, device files, duplicate/conflicting paths, extreme compression and size/count limits; stage outside public storage.
- Restrict outbound access for imports, webhooks and extension operations; reject loopback, private, link-local and metadata endpoints by default and re-check DNS resolution and redirects. A host-level firewall is needed against arbitrary trusted code.
- Safe mode never loads arbitrary PHP/JS in the core privilege boundary. Trusted PHP plugins have the site's effective privileges; manifest permissions do NOT sandbox them. Legacy is off by default. True isolation requires OS/container process controls and scoped credentials; shared hosting may not provide these.
- Keep error output generic in production, debug off, logs private, dependency versions locked and patches timely. Never weaken a failed security check to pass CI.

## Initial identity boundary

The owner credential verifier requires an installed private attempt and a matching ownership record before it can return an account UUID. It uses a prepared query and native Argon2id verification, including dummy work for an unknown account. Any future login route must add rate limiting, CSRF, secure cookie flags and session rotation. Login session issuance and account enrollment have separate acceptance criteria.

## Updates and package trust

Use an established, reviewed signed-update design (evaluate TUF rather than inventing a protocol). Pin initial trust roots, verify signatures, package digest, length, expiry, version monotonicity and metadata consistency before extraction; separate offline root/recovery keys and online release roles, rotate and revoke keys, and protect against rollback/freeze. HTTPS alone or a digest fetched from the same compromised server is insufficient. Support verified offline bundles. No unsigned automatic installs; trusted developer overrides must be explicit, auditable and not silently weaken safe mode.

Stage packages outside executable directories, validate compatibility and dependencies, lock activation, backup and verify recovery, publish atomically where possible, and handle schema failure explicitly. Normal web requests should not have unrestricted write access to code. On shared hosting, use a constrained maintenance path or documented manual signed update; never claim an unsafe host offers equivalent guarantees. Disable unavailable security capabilities rather than pretending they work.

## Verification and release policy

Operator diagnostics must use a fixed output schema or fixed result messages. For deployed database access use
`php bin/check-database-access`. To inspect privilege scope, query only the required fields in
`INFORMATION_SCHEMA.SCHEMA_PRIVILEGES`. Avoid account definitions, `SHOW GRANTS`, environment dumps,
request headers and bodies, debug traces, and raw server logs in shared output. MariaDB can include password
verifiers in grant statements. Treat verifiers as credentials and replace an exposed account before retesting.

Maintain an ASVS mapping by requirement ID, owner, applicability and test evidence. Require negative permission tests, session/CSRF tests, injection/XSS tests, upload and archive edge cases, installer race tests, dependency scans, secret scanning, update signature/expiry/rollback tests, restore drills and manual review of high-risk changes. Third-party audits are a release goal, not a completed certification. A critical unresolved vulnerability, failing recovery test or unknown trust boundary blocks release. Publish advisories, patch supported releases, communicate affected versions and never release exploit details before coordinated mitigation.

References: [OWASP ASVS](https://owasp.org/www-project-application-security-verification-standard/), [OWASP Cheat Sheets](https://cheatsheetseries.owasp.org/), [TUF](https://theupdateframework.io/).

Owner sign-in upgrades an outdated Argon2id hash after successful verification. The database update checks the previous hash and the current installation ownership record before replacing the hash. The Symfony session keeps a credential fingerprint and loses authorization when the stored hash changes. Active sessions therefore require a fresh sign-in after password replacement.

## Delegated administration

The installation owner remains bound to the private installation attempt and its singleton ownership record. An enabled delegated administrator can use the protected admin shell. Only the installation owner may list, create or disable delegated accounts. Account creation grants the administrator role implicitly and rejects caller-supplied role fields. Disabling an account is permanent through this interface. Session refresh checks the current account and credential fingerprint on every protected request. Account creation uses a transaction and case-normalized unique email addresses. Account mutations require the configured HTTPS origin and a single-use token scoped to account management.

Before updating an existing developer installation, take a database backup and run the registered migrations before switching the web code. The migration registry is append-only and its declared order applies across module namespaces. No existing owner credentials are rewritten by the access migration.

Signed-in users can change their own password by presenting their current password, a single-use token scoped to password change, and the configured HTTPS origin. The endpoint accepts no account ID and limits attempts independently from sign-in. The update compares the previously verified hash and checks that the account is still active. Success invalidates the current session, and other sessions fail credential-version refresh.

Creating or disabling a delegated administrator and changing a password writes a corresponding audit event in the same transaction. The record contains the event type, actor and target public identifiers, and a UTC timestamp. It carries no email addresses, tokens, credentials or password hashes. If the event cannot be written the account change rolls back. Keep the audit table outside web access and back it up with the database.

Signed-in administrators can list and revoke their own other sessions. Revocation checks the
authenticated account on the server and requires the configured HTTPS origin and a single-use,
operation-specific CSRF token. The administration lists when each session started and its current
expiry. Its management identifier is distinct from the private cookie and cannot authenticate.
Private session state and the database record must both be valid. Idle and maximum lifetimes remain
30 minutes and eight hours respectively. Password changes and account disabling clear the associated
registry entries. Manual revocation and its audit event commit together. Requests that have already
passed authorization may complete while revocation is in progress.

The first upgrade to this registry requires each administrator to sign in again. Migrate before
switching the release. Older builds cannot enforce the registry after a code rollback. In that case,
invalidate private admin session files before returning the rollback to service so revoked sessions
cannot resume.

The owner dashboard surfaces recent security notifications from real audit events for account changes, manual
session revocation and approval of trusted PHP. Opening or explicitly refreshing the activity panel loads the recent
audit window. The inbox retains acknowledgements in the current browser and does not change the audit log.
It sends no outbound messages and runs no background polling.
