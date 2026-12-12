# Data model and consistency

Conceptual physical baseline: InnoDB, utf8mb4, common tested collation; UTC timestamps, BIGINT internal PK and UUIDv7 public ID (unique binary or canonical representation selected consistently in Step 01). One site per installation; validated table prefix optional only after testing. All references use foreign keys where supported; no authorization by IDs. Schema changes via checksummed ordered migrations, serialized lock, expand/backfill/contract, recovery for nontransactional DDL.

| Owner / tables | Required columns and constraints |
|---|---|
| identity users, roles, grants, sessions, tokens, factors | normalized unique login/email, hash only, status, role+scope+capability uniqueness, expiry/revocation, hashed bearer/recovery codes; encrypted MFA secret |
| content types, field_defs, items | stable type key, schema_version, typed field definitions, unique public ID, author, type, lifecycle |
| content locales, revisions | item+locale unique, draft/live pointers, optimistic version; immutable revision with locale FK, parent, author, schema version, title, slug candidate, JSON validated fields/blocks, SEO |
| review approvals | exact revision + layout/schema version, actor, state, time, invalidated on change |
| design templates, template_versions, components, style_versions | stable IDs, immutable version, allowed slots, schema, published pointer; no executable user content |
| routing routes, redirects, menu_items | unique locale+normalized path, live revision, destination allowlist, ordered tree with cycle prevention |
| media objects, variants, usages | immutable storage key, digest, MIME, length, dimensions, references, unique derivative specification |
| taxonomy terms, item_terms | unique taxonomy+slug, validated tree, unique relation |
| settings, public_business_profile | namespace/key uniqueness, typed versioned values, explicitly public fields; secrets separate |
| forms definitions, submissions | schema version, validated payload, consent timestamp, retention deadline, restricted access |
| search projections | item/locale/revision, typed searchable text and declared indexes; rebuildable |
| maintenance jobs, outbox, audit, backups, releases | unique idempotency key, lease, retry, actor/target/outcome, bounded retention, checksum, state and recovery reference |
| extensions packages, grants, migrations | unique package ID+version, digest, trust class, approval fingerprint, dependency/version state |

Publishing transaction locks translation/version, validates approved exact revision and layout compatibility, reserves route, sets live pointer and publication generation, writes audit/outbox. Existing live revision remains until commit. Preview never publishes. Scheduled work binds exact revision and uses UTC due time, lease and idempotency; missed runs visible. Restore stages media before DB switch, validates references and recovers prior snapshot on failure. Delete only unreferenced media after retention and explicit confirmation. Content export uses stable public IDs, versioned JSON + Markdown where lossless, media manifests/digests, no secret/session export. Config export excludes content and secrets; diff/apply is reviewed and versioned.

Indexes: unique public ID; locale/path; type/state/updated+id; revision parent/time; job status/due/lease; audit time; media digest; search declared typed projections. Use bound parameters, allowlisted identifiers; cursor pagination on stable sort+ID. Test Unicode, collision, concurrency and foreign-key behavior on both engines. No cross-module table mutation. Exact DDL and query plans are implementation deliverables, not fabricated evidence.
