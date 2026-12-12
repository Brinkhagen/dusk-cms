# Quality, delivery and operations

Targets, not measured SLA. Reference shared-host fixture: 1 vCPU equivalent, 512 MiB account budget, 128 MiB PHP memory, 10k content items/20k revisions, 5k media metadata, 2 locales, 5 concurrent editors and 20 public clients; record actual host/CPU, workload, cache, requests and p50/p95/p99. Adjust targets only through reasoned ADR.

| Measure | Initial target |
|---|---|
| public SSR p95 | <=200 ms warm, <=500 ms cold server time |
| admin read/write p95 | <=300/600 ms ordinary operations |
| PHP peak | <=96 MiB ordinary request on 128 MiB target |
| public web | p75 LCP <=2.5s, INP <=200ms, CLS <=0.1; lab proxy until field data |
| security | zero unauthorized successful reads/writes or private cache leaks |
| accessibility | WCAG 2.2 AA target; automated plus manual keyboard/screen-reader |
| backup | daily schedule where available, RPO <=24h and RTO <=2h on reference 1 GiB site, verify actual restore |
| installation | <=10 min unaided with host and DB ready |

Sources: https://web.dev/articles/vitals ; https://www.w3.org/TR/WCAG22/ . Other thresholds are DUSK targets. Test equivalent WordPress fixture with same host, features and cache; publish methodology and raw results, no fabricated superiority.

CI: PHPStan strict practical maximum, PSR-12, PHPUnit, architecture dependency tests, dual DB/runtime matrix, TypeScript strict, ESLint, Vitest, Playwright, axe plus manual UX, dependency/license/secret scanning, reproducible ZIP and SBOM. Test real workflows, negative cases, interrupted install/update/restore, archive abuse, concurrency, localization and visual regression. Pin third-party Actions SHA and image digest; lock dependencies. Human or independently attributable review; no fake approval.

One canonical workspace, scoped local/CI fixtures, one persistent Next live environment only after isolated path and DNS/TLS authorization. Proposed target next.dev.duskcms.org, not provisioned or approved. Old main/demo/dev remain unchanged. Separate DB, secrets, cookies (host-only), filesystem and service identity; no legacy data. No permanent staging chain or hosted per-branch copies. Build once from reviewed green commit, record digest, preflight disk and backup, serialized activation, safe migration, HTTPS smoke and actual browser checks, rollback on failure when schema compatible; DB restore separately confirmed. Docs-only changes no deploy. Keep current and previous verified release; protect recovery and unrelated projects. Bound CI artifacts 14 days initially, logs 7 days or documented operational need, cleanup only known disposable paths. Measure build/runtime disk and memory; no redundant builds/audits. Storage Box only after separate authorization, capacity, encrypted namespace, least privilege and tested restore; never expose keys. No infrastructure purchase or production cutover here.

Public distribution: SemVer, changelog, immutable tag, signed metadata/package, checksums, license notices, SBOM, security policy, supported versions and tested upgrade/restore. Independent review before stable release. Distinguish implemented/tested/deployed/released. No automatic production release; owner authorizes cutover separately.
