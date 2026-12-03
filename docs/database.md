# Database architecture

Status: accepted logical design; physical schema and migrations are implementation work. Initial targets: MariaDB 11.4 LTS and MySQL 8.4 LTS; verify supported patch versions and hosting availability. One installation owns one logical database (or an installer-validated table prefix in a shared database). No central marketplace dependency.

## Rules

Use InnoDB, utf8mb4 and explicitly tested collations common to both engines. Use UTC timestamps with microsecond precision where necessary; localize only at presentation. Internal primary keys are unsigned BIGINT; externally exposed entities have unique opaque public IDs (UUIDv7, encoded consistently through tested libraries). Never authorize by obscurity of IDs. Use foreign keys, explicit unique constraints, typed values and indexed relationships. Do not require database superuser privileges. Prefix all DUSK tables consistently using a validated prefix, never untrusted SQL identifiers. Use Doctrine DBAL bound parameters, not string concatenation; identifiers and sort directions use allowlists.

## Logical entities

| Table family | Keys, ownership and invariants |
| --- | --- |
| users, roles, permissions, user_roles, role_permissions | Unique normalized login/email; password hash only; role assignments unique; permission checks deny by default |
| user_preferences, sessions, authenticators, recovery_codes, api_tokens | Per-user preferences; expiry/revocation; hash tokens and recovery codes; protect authenticator secrets; never store raw bearer tokens |
| content_types, field_definitions | Unique stable namespaced type/field keys, schema version, validation and declared searchable fields |
| content_items | Stable public ID, content type, author, timestamps, lifecycle; no WordPress post-type overloading |
| content_translations | Unique item + locale; draft and published revision references; localized publication state |
| content_revisions | Append-only revisions, parent translation, author, title, structured blocks and validated field values, schema version |
| routes, redirects | Unique normalized path per locale/routing scope; reference published translation; prevent redirect loops; reserve system routes |
| taxonomies, terms, content_terms | Unique taxonomy key and term slug within parent scope; join uniqueness; validate tree cycles |
| media_assets, media_variants, media_usages | Unique storage key, verified type/size/hash, owner and alt metadata; derivatives and usage tracked; no executable uploads |
| settings | Namespaced, schema-validated settings, separate secret storage; no arbitrary serialized PHP objects |
| extension_installations, extension_grants, extension_migrations | Unique extension ID, version, type, status, package digest, grants; record lifecycle and schema migration independently |
| themes, theme_settings | Active theme selection, version and validated configuration; switching does not rewrite published content |
| audit_events | Append-oriented actor/action/target/time/request ID/outcome; minimize personal data; retention policy and restricted access |
| jobs, outbox, job_attempts | Idempotency key, claim lease, attempts, available-at, status, safe failure details; retry/dead-letter behavior |
| schema_migrations, update_history, backup_records | Version/checksum, completion state, recovery references; do not store backup archives in SQL |

Names are logical and can change before the initial migration. Tables for optional modules are added by that module's versioned migrations, not as unused schema in every install.

## Content and publication

Separate stable identity, locale and immutable revision. A draft can coexist with a published snapshot. Publish atomically after validation and authorization: set the revision pointer, update canonical routing and enqueue cache invalidation/search work. Enforce that revision pointers belong to the same translation (composite FK where practical, plus transaction-level checks). Use optimistic version checks to prevent lost updates. Preview never changes published state. Archiving and deletion are explicit; references and retention decide when physical deletion is permitted. Preserve old revisions until retention policy permits deletion.

Store rich blocks and flexible field values as versioned JSON with application-side schema validation. Do not make a universal unindexed key-value table the main content model. MariaDB and MySQL differ in JSON semantics; portable queries and dedicated typed projections/index tables for declared searchable fields are the default. No dependence on engine-specific JSON indexing before tests.

## Index and transaction design

Index foreign keys and high-frequency query shapes: content type/state/time, locale/path, term lookups, session expiration, queued status/available-at, audit time and actor. Unique keys use normalized values with explicit collation decisions; test case, Unicode and nullable uniqueness behavior on both engines. Avoid N+1 queries and unbounded scans; use cursor pagination for large activity streams. Database transactions cover one consistency boundary; use outbox rows for asynchronous effects. Never call external services inside a transaction.

## Migrations and recovery

Version every migration, preserve checksums, and serialize migration execution. MySQL-family DDL may auto-commit; do not promise a transactional rollback. Use expand/migrate/contract, resumable data backfills, backups and explicit recovery procedures. Test fresh install, upgrade from each supported prior release, interrupted migrations and restoration. Downgrade only when code and schema are compatible; otherwise restore a verified backup. No destructive changes on uninstall by default. Importers stage data, record source IDs/checkpoints, deduplicate on retries and sanitize untrusted content.

The M1.2 runner acquires a server-side advisory lock per database and prefix before initializing the ledger or planning versions. It uses the migration connection for the entire operation and releases the lock on disconnect. A concurrent invocation fails immediately. Use a single writable primary and direct sessions when migrating. Advisory locks apply to connections on the same server; they do not coordinate failover, writer changes or independent primaries.

The forward-only CLI checks registered migration source files against pinned SHA-256 values before applying changes. Keep version files and their checksums immutable in reviewed source. The Doctrine ledger records applied versions, not the checksum of each historical execution. Unknown recorded versions block execution. Future migrations must implement and test safe reruns for each DDL step. The fixture demonstrates the case where a table exists but its version was never recorded.

Before a real schema change, take a verified backup and restrict writes. If a migration fails, inspect the ledger and actual schema through private operator access. Retry only after confirming the state matches a documented retry point, or restore from the verified backup. Do not edit the ledger to hide a failure. The foundation has no upgrade orchestrator or automatic rollback.

## Privacy and testing

Use fixture-only data in development/CI, never customer databases. Limit PII in logs, backups and indexes; document deletion/export, retention and backup expiry. Prove concurrent publication, FK integrity, query plans, locale/slugs, extension migration ownership, and recovery on both engines before schema freeze. No production migration is supplied by this document.
