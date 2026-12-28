# Ecosystem delivery, verification and evidence

This is a supplementary acceptance/checklist guide; canonical [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [release gates](../spec/RELEASE-GATES.md) and delivery specifications remain authoritative. No new numbered step, runtime work or authorization. All Next roadmap entries remain NOT_STARTED.

## Dependency and sequencing

| Stage | Authorized step | Stop/acceptance gate |
|---|---|---|
| Native foundation and essential apps | 01–14 | existing each-step contract; no speculative scaffolding |
| Native migration | 15 | WXR review/draft fidelity, explicit losses, retry/rollback; no third-party execution |
| Backup/update/extension trust | 16–18 | tested recovery, signature trust, capability restrictions and separate trusted PHP |
| Release | 19 | stable release/pilots and independent review as defined |
| Native Hub | 21 | verified packages, catalog outage and offline fallback; external listing is separate optional adapter, not installation |
| Legacy research | 25 | proven isolation before untrusted execution; specific operation-level results only |
| Converter | separate owner-approved future scope | SDK stable; local static first, independently reviewed output; service/worker separate authorization |
| International / agency / commerce | 20, 24, 26 | canonical entry conditions; no advance on this guide alone |

Marketplace listing may be evaluated independently but WordPress activation never precedes Step 25 isolation acceptance. No automatic progression or new GitHub issues. Record design choices as ADRs only when reviewed and accepted; do not change dependency ordering or architecture silently.

## Evidence contract

Compatibility is a versioned test observation, not a marketing score. Example fields (no tests have run): subject source + slug + exact digest; core release and PHP/DB version; architecture/host profile; runtime image digest; required plugin dependencies; locale/theme; operation (install/activate/admin settings/public output/data/cron/update/uninstall); expected behavior; fixture data digest; upstream baseline; actual status (not_tested, pass, partial, blocked, fail, unsupported); evidence path/commit; reviewer and tested date; limitations. Missing operation evidence means unknown; a passed activation alone is never fully compatible. Re-test on any relevant version, digest, manifest, PHP/DB or isolation profile change. Native core should not depend on the result.

| Representative fixture | Required operations | Current status |
|---|---|---|
| independently authored hook/option plugin | action order, filter return value, setting persistence, deactivation | NOT_TESTED |
| custom typed content + taxonomy plugin | write and query, export and native mapping, conflict/rollback | NOT_TESTED |
| form/cron/REST plugin | permission, retries, private submission, deny unauthorized network | NOT_TESTED |
| classic and block theme | template selection, route, assets, private cache, mobile/keyboard | NOT_TESTED |
| upstream WooCommerce or complex builder, if approved | inventory only initially; dependency/data/route/export review before expanding | NOT_TESTED |
| malicious synthetic fixture | attempted cross-boundary filesystem/DB/network/credential access and resource exhaustion | NOT_TESTED |

For upstream comparison use fixed licensed fixtures and identical supported runtime/PHP/DB, seeded synthetic content, time/locale, cache and deterministic dependency versions. Compare behavior, data invariants and permission outcomes; redact logs. Playground can assist fast previews but acceptance uses real isolated MariaDB/MySQL runtime, since browser SQLite translation changes semantics. Maintain independent project fixtures in repository; pinned third-party packages fetched only as permitted by license and policy, not private uploads. Record test scripts and inputs, exact head, results and failure logs; no real user data.

## Negative, recovery and UX test catalog

| Risk | Required evidence at applicable step |
|---|---|
| Archive and XML abuse | reject malformed/traversal, symbolic/hard links, duplicate paths, huge expansion, XML external entities and malformed typed data before execution; bounded memory/disk |
| SSRF & network | deny loopback/private/link-local/metadata and disallowed DNS rebind/redirect, enforce max bytes/time, fail safely when offline |
| Isolation / cross-site | legacy cannot access native files, DB, services, environment/secrets or admin cookies; converter cannot access another job or control plane; independent security review |
| Auth | revoked grants, replay, wrong site/actor, expired token, CSRF, object-level escalation, async job revocation; no unauthorized writes |
| Supply chain | manipulated archive, invalid/expired/revoked signatures, stale metadata, rollback/freeze, key rotation/recovery, dependency mismatch |
| Import | duplicate retry, collision, unsupported data, partial copy, interrupted batch, external asset failure, concurrent editor, cancel/rollback |
| Runtime | plugin/theme fatal error, crashed worker, runaway request, disabled runtime, upstream patch/restore, partial update, disk pressure; native stays healthy |
| UI/i18n | real settings, source badge, warning, evidence and recovery; light/dark/system, mobile/desktop, keyboard, screen reader, long translations/RTL; DE/EN baseline and per-locale evidence |
| Privacy | no external lookup with network disabled; no credentials/source in logs or GitHub, least data transfer; per-job access/delete/retention |
| Converter | parse errors, dynamic code unknown, unsafe generated capability, deterministic fixtures, reviewed diff, failed tests prevent promotion, no auto signing |

At each implementation increment, collect automated PHPUnit/PHPStan, architecture checks, dual DB/runtime, TypeScript/Vitest, Playwright/axe and manual evidence per canonical contract. Add end-to-end flows only for actual deliverables. Fuzz parsers with bounded synthetic fixtures, no exploit testing outside owned isolated environments. Docs-only work does not run runtime tests or authorize deployments.

## Performance methodology

Use canonical reference workload/budgets in quality contract for native site, establish baseline with Legacy/Hub off, compare same host/content/features/cache with optional component idle and active. Record exact CPU allocation, memory/disk limits, PHP/DB, runtime and build digest, p50/p95/p99, query counts, memory peak, asset bytes, jobs and timeout/errors. Compare cold/warm, concurrent editor/public reads, failure/recovery, route rendering and catalog outages. Measure separately legacy worker footprint, bridge latency, import records/second and peak memory, converter file count and parser throughput. Propose limits based on observed data and explicit hosting capacity; no invented performance gain, universal hosting or SLA claim. No mandatory telemetry; consented pilot or local CI only.

## Operational readiness

Per component: supported versions and EOL, security contact, signed release provenance, user-facing limitations/migration and recovery docs, incident owner, backups and tested restoration, emergency disable switch, privacy and optional service cost. A release must have independent review, current verification, no unresolved high/critical exploitable issue, and explicit owner authorization. Compatibility evidence and roadmap updated only after actual execution on exact revision. Retain prior verified package and recovery artifact; no live rollout from docs.
