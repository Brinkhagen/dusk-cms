# DUSK CMS — system architecture

Status: accepted baseline, v0.1 (2026-12-03). Implementation and validation pending. Changes to accepted decisions require a recorded rationale in [docs/decisions.md](docs/decisions.md). This is a target architecture, not a feature-completion claim.

## Product boundaries

DUSK is an independent, self-hosted, single-site CMS with a modular monolith, not a WordPress fork or a mandatory SaaS. Native sites run without Legacy, Marketplace, a cloud account or an external network connection. No core feature is paywalled. Prioritize a small, reliable publishing kernel; independently deploy marketplace, converter and future services. Multi-site, distributed tenancy and microservices are not v1 requirements.

## Baseline stack

| Layer | Decision |
| --- | --- |
| Backend | PHP 8.5 minimum, Symfony 7.4 LTS components and FrameworkBundle, strict types, PSR conventions |
| Admin | TypeScript strict mode, React, Tailwind semantic tokens, Vite, accessible shared component library |
| Public site | Server-rendered HTML with Twig, progressive enhancement, minimal JavaScript |
| Persistence | Doctrine DBAL, explicit repositories, versioned migrations, MariaDB/MySQL |
| Cache / jobs | Filesystem or database fallback; optional Redis and dedicated workers |
| API | REST JSON, versioned OpenAPI contract, Symfony validation and authorization |
| Development | Composer, npm lockfile, Docker Compose, GitHub Actions |
| Quality | PHPUnit, PHPStan, coding standard, ESLint, Vitest, Playwright, dependency and security checks |

PHP 8.5 and 8.6 are the initial test targets; use current supported patch releases. MariaDB 11.4 LTS and MySQL 8.4 LTS are initial compatibility targets; confirm the hosting matrix before announcing support. Node.js is build-time only (choose supported LTS and pin it with the first scaffold). Review support lifecycle at each minor release. References: [PHP support](https://www.php.net/supported-versions.php), [Symfony 7.4](https://symfony.com/releases/7.4).

## Context and dependencies

```mermaid
flowchart TD
    Browser[Public visitor / administrator] --> HTTP[HTTP kernel and security middleware]
    HTTP --> Admin[Admin routes / REST]
    HTTP --> Public[Public rendering]
    Admin --> App[Application use cases]
    Public --> App
    App --> Domain[Domain modules and policies]
    App --> Ports[Repository and service ports]
    Ports --> DB[(Site database)]
    Ports --> FS[Private media and storage]
    Ports --> Cache[Local cache / optional Redis]
    App --> Events[Typed events / job outbox]
    Native[Native extensions] --> SDK[Versioned extension contracts]
    SDK --> App
    Legacy[Optional legacy runtime] --> Bridge[Restricted compatibility bridge]
    Bridge --> SDK
    App -. optional outbound requests .-> Market[Separate Marketplace service]
```

Dependencies point inward: domain code owns invariants, application services coordinate use cases, infrastructure implements ports, and presentation calls application services. No module directly mutates another module's internal tables. Use an explicit composition root and dependency injection; no service locator or global WordPress-like state. Keep shared primitives small. Do not introduce a message broker, ORM, microservice or abstraction without a demonstrated need. In-process events are typed, synchronous and bounded; durable side effects use a transactional outbox with idempotent jobs.

## Modules and first repository layout

```text
src/
  Kernel/                 HTTP boot, configuration, module registration
  Shared/                 minimal common value objects and contracts
  Identity/               users, sessions, authentication, authorization
  Content/                items, types, translations, revisions, publishing
  Media/                  validated uploads, assets, derivatives
  Taxonomy/               terms and relationships
  Routing/                slugs, canonical URLs, redirects
  Settings/               validated scoped configuration
  Extensions/             contracts, manifests, lifecycle and capabilities
  Themes/                 template resolution and render context
  Maintenance/            jobs, backup and update coordination
  Audit/                  security events and retention
  Modules/                bundled optional feature modules
config/                   framework and module configuration
public/                   front controller and built assets ONLY
assets/admin/             TypeScript/React design system and screens
templates/                trusted core templates
migrations/               DB schema migration history
tests/                    unit, integration, functional, browser, security
scripts/                  deterministic development/release tooling
docs/                     architecture, decisions and operational guides
```

Layout is a planned structure; do not generate empty directories or speculative classes. Each business module may contain Domain, Application, Infrastructure and Presentation when justified. Native extension contracts should be extracted into an SDK only after the boundary is proven. Begin in this repository; separate Legacy, commerce, converter and marketplace when their independent lifecycle justifies it.

## HTTP, API and rendering

Public requests use the front controller, route resolution, authorization of unpublished content, render context and cache policies. Admin uses same-origin secure sessions, CSRF protection for state changes and server-side authorization. External API tokens are separately scoped, revocable and stored hashed; never use browser local storage for session secrets. Expose /api/v1; use stable resource IDs, allowlisted filtering/sorting, bounded pagination, request limits, consistent problem responses, and optimistic concurrency for edits. Version breaking contract changes; document errors, pagination and permissions in OpenAPI. Keep REST resources independent of storage schema. Do not expose stack traces, secrets, unpublished content or internal file paths.

Public sites must not require React hydration or Node.js. Twig autoescaping remains on; untrusted theme templates get a restricted context and explicit allowlists. Render structured content with safe blocks and sanitization; no unreviewed raw HTML or template evaluation. Preview uses short-lived authorized tokens and private/no-store caching. See [DESIGN.md](DESIGN.md) and [docs/extensions.md](docs/extensions.md).

## Operational architecture

All mutable state lives outside the public directory. Separate executable code, private configuration, media, caches, sessions, backups and staged updates. Ship a prebuilt ZIP including production dependencies and compiled assets. Support normal hosting with PHP-FPM/Apache or compatible setup, a database and secure document-root configuration; no shell, Composer, Node, Redis or Docker required for ordinary production installation. Support bounded synchronous/cron jobs on shared hosting and dedicated workers on VPS. Fail closed if secrets or uploads can be served or executed. See [docs/deployment.md](docs/deployment.md).

Release packages must be reproducible, versioned, checksummed and signed. Updates require trusted metadata, preflight, backup, maintenance lock and tested recovery. Prefer code read-only during normal requests; updates require an explicitly privileged path. Runtime failure must not silently enable debug mode or insecure fallbacks.

## Architecture validation gates

- A clean install from ZIP on representative shared hosting/Plesk and on Docker, with only public/ exposed.
- Equivalent CRUD and migration tests against both database engines; demonstrate safe recovery.
- Threat model and mapped ASVS controls; negative authorization, CSRF, XSS, upload and update verification tests.
- Demonstrate a native extension lifecycle without unrestricted execution in safe mode; prove isolated Legacy before compatibility claims.
- Verify frontend accessibility, behavior in all appearance modes, and reproducible performance measurements before public promises.
- Maintain [ROADMAP.md](ROADMAP.md), [docs/engineering.md](docs/engineering.md) and [docs/security-architecture.md](docs/security-architecture.md).

## Open technical risks

Secure installation on limited hosting, crash-safe upgrades across non-transactional DDL, extension isolation, legacy behavioral compatibility, rich-content schema evolution and signed update distribution require proof-of-concept work. No security, performance or compatibility guarantee is implied by this design.
