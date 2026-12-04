# Engineering, quality and release standards

## Development standards

Use PHP strict types and PSR-compatible style; automated formatter and PHPStan at the highest practical strictness, no blanket ignores. TypeScript strict mode, no untyped escape hatches without justification, ESLint and deterministic formatting. Prefer Composer autoloading, explicit interfaces for external boundaries, constructor injection and clear errors. Tests cover behavior, not incidental implementation details. Use semantic commits (feat/fix/docs/test/refactor/chore) when practical. Record ADRs and preserve public contract compatibility after v1.

Use maintained dependencies and locked versions; review license, provenance, update history, vulnerabilities and necessity. Lock Composer and npm dependencies, pin CI actions to verified commits, pin build images by digest and keep an update process. No secrets in code, fixtures, logs or screenshots. Use disposable isolated test environments, least-privilege tokens and read-only CI by default.

## Test strategy

| Layer | Evidence |
| --- | --- |
| Unit | Domain rules, validation, permissions, manifest and data transformations |
| Integration | Real MariaDB/MySQL transactions, migrations, caching, storage and jobs |
| HTTP/functional | Authentication, authorization, CSRF, public routes, installer, API contract |
| UI | Vitest/component tests and Playwright workflows; both themes, responsive and accessibility checks |
| Security | Negative access tests, malicious uploads, safe archive handling, signed updates, dependency scans, manual review |
| Recovery | Interrupted install/update, rollback/restore, repeated jobs, backup integrity |
| Compatibility | Versioned SDK fixtures and differential Legacy tests |
| Release | Clean ZIP installation without development tools, upgrade and rollback/recovery |

The required Application jobs fail if the reusable admin and hosting workflow fails, is cancelled or is skipped. Foundation CI runs the documentation checker and PHP capability probes. Application CI installs the Composer lock, runs PSR-12, PHPStan and PHPUnit, audits dependencies, and exercises the production front controller over HTTP on PHP 8.5 and 8.6. Database compatibility CI runs pinned MariaDB and MySQL containers on both PHP versions, checks migration and transaction behavior, and exercises HTTP liveness during a database outage. See the [development guide](development.md) for the equivalent local commands. Require a reviewed PR and passing relevant checks before merge. Use least-privilege pull_request workflows and keep release signing separate from untrusted builds.

## Benchmarks

Establish budgets after measuring a representative baseline. Compare DUSK and an explicitly versioned WordPress setup using equivalent content, rendering behavior, PHP/database/server versions, hardware, cache configuration and request mix; report cold/warm runs separately. Include public page, list/search, publishing and admin workflows, p50/p95 latency, throughput, memory, CPU, DB queries, errors, cache hit rate and asset size. Publish harness, fixtures, configuration and raw results with repeated runs and limitations. Do not compare a bare endpoint to a fully featured page or present unverified speed claims.

## Releases

Use SemVer (0.x is pre-stable), changelog, immutable source tags, reviewed reproducible build, SBOM, third-party notices, hashes and signed artifacts/metadata. Build ZIP with production dependencies and compiled assets; no dev credentials, tests, private keys or node_modules in the distribution. Test install and upgrade from supported prior versions, accessibility and recovery. Critical vulnerabilities and failed recovery/security gates block release. Establish patch support windows and vulnerability disclosure before stable v1. Human maintainer approves release; no automatic production deployment.

## References

[Architecture](../ARCHITECTURE.md) · [Roadmap](../ROADMAP.md) · [Security](security-architecture.md) · [Deployment](deployment.md) · [Codex setup](codex-cloud.md).
