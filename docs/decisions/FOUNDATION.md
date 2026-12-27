# Foundation decisions

Selected as design baseline, not proven runtime. Re-evaluated independently of historical implementation. Sources reviewed 2026-12-12; exact patched dependencies and licenses verified at Step 01. Revisit only on measured incompatibility or lifecycle change; record superseding ADR.

| Candidate | Hosting reach | Lifecycle/engineering tradeoff | Decision |
|---|---|---|---|
| PHP + Symfony 7.4 LTS | ordinary PHP hosting | mature security, DI, HTTP; long maintenance; controlled components | selected |
| PHP + Laravel 13 | ordinary PHP hosting | expressive ecosystem; shorter annual major cadence, useful alternative | not selected |
| PHP + custom lightweight kernel | ordinary PHP hosting | less framework overhead possible, more custom security and lifecycle responsibility | reject |
| Node/Next/Astro SSR | requires supported JS server or adapter | strong frontend ecosystem; static output cannot replace dynamic CMS | optional external frontend |
| Go/Rust/JVM/.NET | typically executable/service hosting | good typed server ecosystems; excludes ordinary PHP-only plans | reject for core |
| WordPress fork | broad familiar hosting | inherited global contracts and compatibility burden | reject |

D01 PHP 8.3 minimum while security-supported; recommend 8.4+, target supported 8.3–8.6 matrix at bootstrap. PHP 8.3 EOL Dec 2027, 8.4 Dec 2028; raise minimum before unsupported runtime is shipped, provide upgrade notice. PHP 8.2 ends Dec 2026; no obsolete versions. Symfony 7.4 requires 8.2+, security through Nov 2029. Sources: https://www.php.net/supported-versions.php ; https://symfony.com/releases/7.4 ; https://laravel.com/php/docs/deployment .

D02 MariaDB 10.11 LTS / MySQL 8.4 LTS minimum candidates; recommend MariaDB 11.4+ maintained LTS. InnoDB transactions, common SQL subset, real dual-engine tests. MariaDB 10.11 community maintenance ends Feb 2028. WordPress recommends these minimum database lines, a compatibility signal not evidence of actual provider coverage. PostgreSQL excellent but not universally offered on PHP hosting; SQLite reduces setup friction but locking, backup and shared filesystems need independent proof; neither required in v1. https://mariadb.org/about/ ; https://wordpress.org/about/requirements/ .

D03 DBAL over ORM for explicit query and transaction boundaries; portable relational projections plus versioned JSON documents; avoid unbounded EAV or database-specific JSON indexes. D04 Twig SSR for public, React + TypeScript strict for editor/admin, Vite build only. Alternatives Vue/Svelte and server-only HTML: viable; React selected for rich accessible editor ecosystem, server-only insufficient for desired builder interaction, no runtime benchmark superiority claim. Choose compatible maintained editor primitives at Step 09 after license and accessibility spike; no invented drag/drop or rich text engine. Sources: https://twig.symfony.com/ ; https://react.dev/ ; https://vite.dev/ ; https://www.doctrine-project.org/projects/dbal.html .

D05 self-contained same-origin identity using maintained Symfony components, password hashing and reviewed MFA library; no mandatory Keycloak. D06 REST/OpenAPI 3.1 plus HTTP semantics and RFC 9457 errors; GraphQL optional future. D07 separate declarative extensions from explicitly trusted PHP; real isolation only on enhanced hosting when independently demonstrated. D08 GPL-3.0-or-later, dependency license review, original brand preserved. D09 signed distribution based on TUF threat model and maintained verification implementation; proof of key lifecycle before auto-update. D10 modular monolith, optional external marketplace; no premature microservices.

The selected framework resembles the old stack because the hosting and lifecycle constraints favor it, not because old code is required. No prior implementation or test is accepted as new proof.

Supplementary [engineering research](../knowledge/README.md), [stack and alternatives](../knowledge/technology-stack.md) and [source register](../knowledge/sources.md) explain implementation risks and verification. They do not supersede D01–D10; significant changes still require a superseding ADR and measured evidence.
