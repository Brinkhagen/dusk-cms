# DUSK Hub, marketplace and external directory

Scope anchors: [Step 18](../delivery/18-extensions.md), [Step 21](../delivery/21-marketplace.md); WordPress installation depends additionally on separately accepted [Step 25](../delivery/25-legacy.md) runtime. Native extension lifecycle remains the authority. Catalog browsing, artifact acquisition, trust verification, installation and activation are different actions.

## Two catalogs, one clear interface

| Native DUSK catalog | WordPress.org directory |
|---|---|
| DUSK packages, publishers, explicit supported SDK/runtime ranges | External plugin/theme metadata via official WordPress directory interfaces |
| Independent signed metadata and immutable artifacts, security/review state | Upstream descriptions, versions, compatibility hints and source URL; no inferred DUSK approval |
| Native restricted declarative packages or explicitly approved trusted PHP (Step 18) | Never execute in native PHP; download only into authorized Legacy quarantine or converter input |
| Verified compatibility evidence | Unknown until matching environment and operation-level test result recorded |

Use explicit source badges, separate plugins/themes tabs, compatibility filters and accessible install/activate progress. Display version, license, author, homepage, package source, review status, data access, dependencies, tested runtime and last verification. WordPress ratings are upstream ratings, not DUSK reviews. No mandatory external login for local core; optional publisher identity for submissions. For proprietary packages, users supply authorized archives themselves; no access circumvention or automatic redistribution. Keep WordPress identification accurate.

## External provider adapter

WordPress developer references document plugin and theme directory query interfaces, including search and detail. Treat response schema and availability as upstream-dependent: pin/test against official release, use a small provider interface (search, details, resolve package reference) and normalized versioned DTO. No WordPress bootstrap in native process. Validate action, slugs, locale, pagination, response shape/length and URL; strip or safely render upstream HTML; use controlled icons/screenshot delivery to avoid tracking/XSS. No arbitrary URL proxy. Cache by source/query/locale/page/version with bounded TTL, stale timestamp and size; offline cached results marked stale, retries with exponential backoff and circuit breaker, rate limit and clear unavailable state. Respect service usage policies; do not mirror the entire directory.

Illustrative catalog entry: source, kind, slug, displayName, publisher, version, upstreamUrl, license, supportedCoreRange, supportedPhpRange, dependencies, integrityEvidence, reviewState, compatibilityEvidenceRef, metadataFetchedAt. Distinguish upstream assertions from DUSK observations. No user/site identifiers in default queries; explicit consent before network access. Exact endpoint parameters, quotas/terms and compatibility must be verified at implementation; no undocumented endpoint as a stable guarantee.

## Supply chain and lifecycle

Native signing follows [security](../spec/SECURITY.md) and Step 17: select maintained TUF-compatible verification; separate offline/threshold root from delegated release keys, verify signed metadata/role/version/expiry, artifact length and hash, persistence of trusted metadata versions, rollback/freeze protection, key rotation/revocation/recovery. Root distribution independent of the catalog; never trust a package's own key by default. Artifact checksum alone (especially received with the archive from same server) is not publisher authenticity. WordPress third-party packages must not be labelled DUSK-signed; assess upstream available integrity evidence; record resolved source, hash, version and review. Do not silently downgrade verification.

Workflow:
- Publisher submits package + manifest + rights/notice evidence, SDK and runtime ranges, dependency lock, SBOM, source/build linkage and test instructions. Quarantine, no execution on upload. Review security, permissions, source and compatibility with independently attributable review and reproducible evidence where applicable.
- Immutable approved version is signed and indexed. Updates require complete re-verification of new fingerprint; permission expansion explicitly reviewed. Catalog revocation stops new installs and warns installed owners; unsafe updates blocked, documented explicit recovery path (no unilateral destructive deletion).
- Site owner selects version, reviews source/trust/capabilities/compatibility, downloads only from validated allowed sources using SSRF-safe redirect/IP policy, bounded quotas and timeouts. Stage outside webroot, verify signature/digest/length and archive layout; reject path traversal, links, duplicate paths, executable uploads in restricted mode and manifest mismatch.
- Check dependency graph, conflicts, storage and supported environment. Enable only under native lifecycle or isolated Legacy broker with explicit grants. Serialize activation; retain previous verified artifact and backup, handle schema migration with recovery procedure. No automatic broadening of permissions. Uninstall preserves user content by default; destructive purge separately approved.
- Offline manual install uses same trust checks; imported trusted metadata must be current according to policy. Catalog failure does not disable installed features. If metadata is expired or revoked, block new activation/update (document owner recovery and offline signed distribution), not silently accept.

## Testing

Mock both directory APIs for malformed, oversized, stale, unexpected schema and rate-limited output; exercise exact upstream read-only query on approved network with recorded source/version. Verify invalid signature, same-source swapped hash, rollback/freeze, key compromise/rotation, revoked publisher, dependency cycle, capability escalation, cross-site access, ZIP traversal/bomb, unauthorized activation, interrupted activation/recovery and catalog outage. DUSK core must install/render with no network. Use [verification](verification.md), [sources](sources.md).
