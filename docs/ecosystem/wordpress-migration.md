# DUSK Migration — WordPress to native CMS

Scope anchor: [Step 15](../delivery/15-migration.md). This guide elaborates its planned WXR/draft/media/redirect contract, not authorization for broader migration. The old main WXR importer is a historical reference, not accepted evidence for Next. Full database/plugin migrations, live sync and legacy runtime are subsequent separately approved research.

## Choose a transfer path

| Input | Initial / later | Constraints |
|---|---|---|
| WordPress WXR XML | Initial | Exported content, authors/taxonomy/metadata as supported; not all settings or actual attachment bytes |
| WXR + explicit asset delivery | Initial supported subset | Local manifest and media; remote fetch off by default, individually authorized and bounded |
| DUSK for WordPress Migration connector / WP-CLI export | Later | Source owner grants read/export; versioned offline portable bundle, repeatable mappings |
| Full WP DB/files / third-party backup | Later adapter research | Isolated read-only restored fixture or strict data parser; never run installer scripts or import arbitrary SQL into native DB |
| Legacy runtime export | Later Step 25 | Scoped data-only bridge; explicit ownership and conflict policy |

Use a versioned manifest (source site identifier, exporter version, format version, source snapshot timestamp, byte lengths/hashes, supported types, assets and license). Generate independent mapping journal: source site + source type + stable ID -> native ID and last imported source fingerprint. Reject conflicting identities and unknown format; validate every record and enforce size/depth/item limits before access. Secrets, session tokens, plugin credentials, API keys, private SMTP config, password hashes and billing sensitive data are excluded by default. Import as drafts and require review before publication.

## Mapping inventory

| Source | Destination / policy |
|---|---|
| posts/pages, dates, status, authors | content item/revision/locale; preserve supported timestamps, author mapping with explicit identity review; drafts stay private |
| categories, tags and supported custom taxonomies | typed native fields or collections with stable ID mapping; unknown schema reported |
| images, captions, alt text, attachments | media library IDs and immutable bytes; validate type/size/decode; remap references; private access preserved |
| permalink, parent and language links | canonical route candidates, hierarchy and explicit redirect map; collisions/loops rejected |
| Gutenberg blocks / HTML | map allowlisted block types and sanitized text to native document schema; unknown blocks flagged, preserve authorized inert source in private assessment only |
| shortcodes, widgets, builder metadata | inventory and report; specific adapters may parse documented data formats; no arbitrary shortcode execution or copied themes/UI |
| metadata / SEO | explicit field mapping, canonical/redirect review; no blanket option or meta import |
| users, roles, password hashes | explicit identity linking or invitation/reset; never grant owner from source role automatically; no credentials copied |
| plugin-owned tables, commerce, forms, memberships | excluded default; explicit adapter and separate scope, privacy, integrity/rollback tests |

Use schema-defined mapping registry and typed transformer per source version; unknown content becomes a visible loss report, not a silently empty page. For serialized plugin values use a bounded, data-only parser that rejects objects/references or unsupported constructs, never PHP unserialize of arbitrary data. URL remapping is field-aware (HTML attributes/structured data), not naive replacement of serialized byte streams, primary keys, private tokens or arbitrary text. WP-CLI search-replace is a useful upstream reference for the source side, not a native migration mechanism.

## Job state and transaction design

1. Receive into private quarantine with generated name; XML streaming with external entities and network disabled; reject DTD, nested/archive tricks, invalid bytes and excessive sizes. Archives validate canonical paths and reject links, traversal, duplicates and over-budget extraction. Calculate digest and snapshot version.
2. Assess only: inventory counts by source type, supported/missing dependencies, routes, privacy and conflicts. Output a reviewable mapping/loss plan tied to digest, importer version, destination site, actor and expiring grant. Any change invalidates approval.
3. Stage validated records and allowed media outside published projection. Media downloads are explicit allowlisted HTTP(S) requests with DNS/IP verification, redirect revalidation, private/link-local/metadata denial and byte/time/concurrency limits. Verify content hash and type before promotion.
4. Apply in bounded transactions; record durable per-batch checkpoint, source-to-target mapping, created record IDs and revisions. Use native application services, not SQL insertion; recheck current permissions and version at each batch. Idempotency key derives from source identity, plan, batch and destination. Atomic commits per batch, no claim of global rollback across remote media or nontransactional operations.
5. Present review: compare counts, sampled rendered pages, broken links, unsupported data, media hashes, locales, canonical/redirects and permission tests. Publication remains an explicit separate authorization. Update cache/search via existing outbox, not bypass.
6. Resume only from matching snapshot and plan; repeated source import skips unchanged records and flags concurrent native edits. Cancel safely; remove only known unreferenced staged files. Rollback uses journal and reviewed pre-import backup; preserve unrelated edits, never delete an existing target without conflict review.

## Cutover and operational runbook (future authorized pilot)

Source is read-only for connector; take encrypted verified backups of both systems. Dry run on isolated destination, compare URL inventory and browser snapshots, then owner approves cutover window. Freeze source writes or explicitly account for delta; replay changed records with stable mapping. Validate TLS, authenticated/private pages, forms/mail, canonical routes, redirect loops, missing media, search indexing and accessibility. DNS change, live migration and rollback switching require separate owner authorization. Retain source and verified backups until recovery window ends; if acceptance fails, revert switch and reconcile destination writes before retry. Never publish or expose private source data in GitHub or test logs.

## Acceptance examples

Synthetic WXR fixtures: pages/posts, duplicate IDs, parent cycles, malformed XML/DTD, invalid Unicode, locale variants, private draft, same filename different bytes, missing image, remote redirect to blocked IP, unknown shortcode, field collision. Integration: checkpoint crash before/after commit, same snapshot re-run, conflicting destination edit, storage exhaustion, auth revoke mid-job, cancellation and rollback with unrelated content preserved. Assert exact record counts, source/native map, hashes, route responses and explicit unsupported record IDs. Test both supported databases and reference hosting; publish sanitized results only. See [verification](verification.md) and [sources](sources.md).
