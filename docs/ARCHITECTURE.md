# Architecture

Selected conceptual baseline; no implementation inherited. PHP request/response modular monolith, Symfony 7.4 LTS, Doctrine DBAL 4.x and migrations, Twig 3.x, React/TypeScript compiled admin and visual editor, Vite build-only. See [decision record](decisions/FOUNDATION.md). No Node, JVM, Redis, broker, container or external identity provider required on standard hosting.

```mermaid
flowchart TD
 Public[Public browser] --> HTTP[HTTP front controller]
 Admin[Editor and designer] --> HTTP
 Client[Scoped API client] --> HTTP
 HTTP --> Use[Application use cases]
 Use --> Domain[Domain policies and module ports]
 Domain --> DB[(MariaDB or MySQL)]
 Domain --> Media[Private storage]
 Domain --> Jobs[Database jobs]
 Jobs --> Worker[Bounded cron or optional worker]
```

Dependency direction: HTTP/UI -> application -> domain; infrastructure implements ports. Each module owns writes and migrations, other modules call typed use cases or consume durable outbox events. Avoid interfaces for trivial internals. Shared kernel contains IDs, time and error primitives only. No global mutable hooks, service locator, cross-module SQL writes or arbitrary serialized objects. One composition root. Module folders are created only when used.

| Module | Owns |
|---|---|
| Installation | preflight, setup state, migration lock |
| Identity | users, roles, sessions, tokens, MFA |
| Content | schemas, items, translations, revisions, review |
| Routing | canonical paths, redirects, navigation |
| Media | immutable objects, variants, usages |
| Design | layouts, components, styles, themes |
| Publishing | orchestrates validated snapshot, route and outbox transaction |
| Discovery | SEO, search projections, sitemap, crawler policy |
| Forms | submissions, consent, notification requests |
| Maintenance | backup, restore, update, jobs, diagnostics |
| Extensions | package lifecycle, trust, versioned SDK |
| Integrations | portable transfer, migration and external clients |

Public rendering loads only published snapshot and theme, SSR with escaped output; cache keyed by site origin, locale, route and publication generation, no private/session cache. Admin and API share use cases. Transactions cover state changes; outbox for deferred effects; no remote request inside DB transaction. Use optimistic concurrency and idempotent jobs. Optional enhanced hosting adds workers, Redis, object storage, read scaling after measurement; no different business authority. One installation per site initially. Marketplace runs independently; arbitrary trusted PHP runs with full process privileges and is never called sandboxed.

Physical structure at implementation: public/ only exposed; src/<Module>/, config/, templates/, assets/admin/, migrations/, tests/, private runtime outside document root. Build ZIP with compiled assets and vendor dependencies. No empty future modules.
