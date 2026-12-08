# Architecture decision log

Accepted 2026-12-03 unless noted. Supersede decisions with rationale, alternatives, consequences and validation results; do not silently rewrite history.

| ID | Decision | Rationale / trade-off |
| --- | --- | --- |
| ADR-001 | PHP 8.5+, Symfony 7.4 LTS, TypeScript/React | Ordinary PHP hosting and ecosystem interoperability; supported runtimes and framework lifecycle over novelty. Validate 8.5/8.6 and refresh before end of support. |
| ADR-002 | Modular monolith, one site per installation initially | Simple ZIP deployment and clear boundaries without distributed operational cost; split independent services later. |
| ADR-003 | Doctrine DBAL, MariaDB/MySQL, explicit migrations | Hosting reach and portable relational invariants; both engines need real integration tests. |
| ADR-004 | Server-rendered public site, compiled interactive admin | No Node.js requirement in production; only load UI code when needed. |
| ADR-005 | Safe mode plus explicit trusted extension class | Arbitrary PHP cannot be safely permission-sandboxed in-process. Real isolation is a separate capability, not a label. |
| ADR-006 | Optional Legacy behind a bridge | Native DUSK has no WordPress runtime dependency; migration before compatibility; restrict unsupported hosting modes. |
| ADR-007 | GPL-3.0-or-later for project-owned software and documentation unless explicitly noted | Preserve downstream software freedoms; existing full GPLv3 text is retained. Review GPL-2.0-only combinations and all third-party terms before distribution. |
| ADR-008 | Prebuilt ZIP and secure public/ document root | Accessible deployment, but fail closed on hosts that cannot protect private files. |
| ADR-009 | ASVS 5.0 Level 2 and WCAG 2.2 AA targets | Evidence-based security and accessibility, not certifications. |
| ADR-010 | Shared design system and Light/Dark/System | Consistent admin and native module UI; branding remains adjustable. |
| ADR-011 | Signed packages and optional central catalog | Self-hosted offline operation plus trusted distribution; signing/key recovery must be tested before automatic updates. |
| ADR-012 | Core safety, optional native feature modules | Avoid plugin dependency for baseline protection and avoid loading unused functionality. |

## M1 administration implementation

Metronic 9.5.0 was evaluated for the separation of shell, components, navigation and appearance state. The reference checkout supplied no verified permission to redistribute its implementation with DUSK. The public shell uses the DUSK design specification and independently authored code. Runtime dependencies are React and React DOM (MIT). Tailwind is compiled at build time. Relative asset URLs let ordinary PHP hosts serve the output from the public directory.

## M4 reviewed PHP distribution

External trusted PHP enters the executable release tree only during offline preparation. The release builder verifies
distinct publisher and reviewer Ed25519 signatures against keys obtained independently of the archive. The review
signature binds the publisher key and all archive bytes. Runtime checks bind approval to the staged content and require
a separate owner decision after a change. Putting moderation and trust configuration in the release build keeps the
web uploader outside the executable boundary and lets an ordinary host run the prebuilt release. A staged package runs
inside the PHP worker with full application privileges. The manual path does not define the M7 repository, key
rotation, revocation, marketplace or automated update protocol.

## M5 native backup boundary

Native backups capture version-bound site data and immutable referenced media. They use authenticated encryption
and a recovery key stored outside the document root. Owner identity and executable approval state remain local
to the installation. Recovery stages immutable files before one database transaction and preserves an independently
verified pre-restore snapshot. This keeps the browser workflow compatible with ordinary hosting without granting
the web process the ability to rewrite code or execute uploaded SQL. See [Native site backups](backups.md) for scope,
failure behavior and scheduler requirements.

## Decisions requiring evidence before implementation is frozen

- Exact dependency versions/lockfiles, Node LTS, database minimums and supported PHP extensions.
- Physical schema, UUID encoding/collations, content-block schema and extension manifest/API version.
- Installer setup-secret UX, secure shared-host layout, update signing implementation/key custody and crash recovery.
- Isolation runtime, supported Legacy APIs and differential test matrix; no universal compatibility.
- Benchmark baselines, performance budgets, release support policy and final branding/trademark clearance.

Do not turn unvalidated candidates into public compatibility, speed or security promises.
