# DUSK Legacy — optional WordPress runtime

Proposed Step [25](../delivery/25-legacy.md) research; not implementation or a compatibility guarantee. Prerequisites: stable CMS Step 19, owner-authorized scope, demonstrated enhanced-host isolation, separately maintained upstream WordPress/PHP/DB versions. Standard shared hosting stays native-only if isolation is unavailable. See [security contract](../spec/SECURITY.md).

## Architecture options and recommendation

| Approach | Benefits | Failure modes / decision |
|---|---|---|
| Reimplement WordPress PHP functions inside DUSK | Small bridge for narrow data formats | Global hooks, bootstrap, query semantics, options, roles, cron, AJAX, theme hierarchy and direct SQL create unbounded parity/security work; reject general in-process emulation. Narrow pure mapping adapters only. |
| Actual WordPress runtime on separate execution boundary | Existing WordPress behavior, ecosystem and updates; differential reference available | Higher hosting cost, isolation and patch responsibility; preferred first feasibility experiment. Not equivalent to compatibility for every plugin. |
| PHP/WASM WordPress Playground | Disposable browser previews, small reproducible smoke fixtures | Changed DB/runtime semantics and resource limitations; not sole compatibility, hosting or security evidence. |
| Native conversion | Independent DUSK capabilities and long-term maintenance | Partial mappings, manual redesign; separate [converter](converter.md) track. |

WordPress plugins depend on action/filter priority, ordering and side effects, and on WordPress globals; actual WordPress should own those, not the native kernel. Record chosen upstream release, PHP version, extension set, database and plugin/theme digests. Start one site and a curated fixture set; multisite, arbitrary external dependencies and commercial license servers are separate investigations.

## Trust boundaries and hosting

- Legacy process/container/VM uses distinct site-specific OS identity, document root, DB/schema user, encryption key, secrets, temporary directory and storage. No native filesystem mounts or shared database credentials. No privileged container, host network, Docker socket, host device, writable core image or access to cloud instance metadata. Read-only base image with bounded data volumes where supported.
- Stronger isolation (dedicated VM or reviewed sandboxed container) for untrusted execution. Namespaces, PHP open_basedir, disabled PHP functions and a different database prefix alone are not isolation. Verify escape resistance; container packaging alone is not a security guarantee.
- Deny outbound network by default; per-package allow authorized provider destinations, DNS and resolved IP enforcement, redirect revalidation, bounded time/bytes. Separate controlled fetching service for installation. No native admin cookie, bearer key or service secret visible to plugins. Do not mount native backup directory.
- Hard CPU/memory/disk/I/O/concurrency/time/pid quotas; terminate runaway requests; circuit breaker on repeated failure. Native site continues with documented fallback, isolated logs, no queue explosion. Credential rotation and kill switch available to owner.
- Isolated runtime admin on separate origin, host-only cookies, CSP and frame policy; no untrusted HTML/scripts in native admin. Prefer explicit deep link with separate login initially. Future single sign-on requires reviewed audience-scoped, one-time, short-lived exchange; never share session cookies or passwords. Explicitly identify WordPress and third-party components; do not hide platform identity as a security control.
- Patch upstream core and PHP independently of native release; lock per-runtime revisions, pre-update snapshot, restore drill, supported-version/EOL policy. Stop provisioning unsupported PHP/runtime versions.

## Bridge contract (illustrative, not final API)

Native application use cases call a narrow authenticated connector. Use versioned schema and strict validation. Service identity cannot become native owner; permissions are intersection of operation, current user grant, site and resource scope. Server-side checks at request and deferred job execution. No arbitrary PHP evaluation, generic RPC, SQL execution or WP hook forwarding. Use bounded pagination, structured redacted errors, request ID, expiry/nonce, idempotency key and optimistic version checks as applicable. Private transport plus mutually authenticated service identity or an equivalently reviewed mechanism; explicit rotation/revocation. Never accept caller-supplied tenant identity without verifying the binding.

| Proposed operation | Direction | Outcome |
|---|---|---|
| inventory, health, compatibility | native -> legacy | redacted runtime/version/package data |
| prepare, activate, deactivate, update | owner-approved native -> broker | state transition for a pinned, reviewed digest, not a path or remote URL |
| export preview | legacy -> native | typed staged records only, no executable markup or credentials |
| render route | optional gateway -> legacy | full legacy response on assigned route/origin, no native script execution |
| disable / revoke | owner -> broker | invalidate grants, stop jobs, retain recoverable site data |

Lifecycle: unavailable -> provisioned -> inventory -> package quarantined -> compatibility assessed -> owner review -> isolated activation -> verified or rollback -> disabled -> explicit purge. Activation cannot occur directly from catalog. Failure records reason, artifact fingerprint and recovery state. Separate owner approval for destructive removal. Audit correlation IDs, version and result without secrets or private record contents.

## Content, plugin settings, themes

Legacy tables and files remain authoritative for legacy functionality. Native content is not a renamed wp_posts table. Read-only explorer uses explicit projections, field redaction, row limit and allowlisted tables; no arbitrary SQL console, hidden secrets, password hashes, session tokens or cross-site data. Native edits never silently write legacy tables. Synchronization defaults to none; use explicit export/import with origin ID, revision/digest, conflict and deletion policy. Do not bidirectionally mirror shared content without a separately designed consistency protocol.

Plugins requiring wp-admin screens, wp-cron, REST, AJAX, Gutenberg, shortcodes, widgets, custom tables and filesystem writes are exercised inside their WordPress runtime; scope each and record unsupported operations. Public integration begins with separate origin or explicit route map to full legacy pages. Avoid mixed PHP execution, arbitrary script injection, shared global cookies or unreviewed same-origin proxy. Route ownership, canonical URLs, sitemap and cache policy must be explicit; no native admin/API route overlap; private and personalized responses never cached publicly. WordPress themes need actual WordPress templating/block behavior; they cannot be dropped into native Twig. Native theme conversion requires explicit template and component mapping plus visual and accessibility review.

## Build and verification sequence

1. Establish capability and hosting matrix; demonstrate native site fully usable with no Legacy installed.
2. Provision isolated test instance from verified upstream and independently prove DB/files/network denial, bounded resources, cookie separation and removal.
3. Build read-only inventory connector and error/revocation tests before any activation. Test a project-owned minimal hook fixture with upstream reference.
4. Add approved package lifecycle, destructive rollback and redacted diagnostics; test updates, plugin conflicts, restart/crash and recovery.
5. Add route and export experiments separately after security review. Verify representative classic/block theme and one data-owning plugin; publish exact tested operations and exclusions only.
6. Independent security and interoperability review before wider distribution; no automatic enablement or universal parity claim.

See [verification matrix](verification.md) and [sources](sources.md) for differential testing and upstream reference.
