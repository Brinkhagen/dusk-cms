<p align="center"><img src="assets/branding/banner.svg" alt="DUSK CMS — The modern, open-source alternative to WordPress" width="100%"></p>

<h1 align="center">DUSK CMS</h1>
<p align="center"><strong>Free forever. Community-funded. Built for the future.</strong></p>
<p align="center">
<img alt="License: GPL-3.0-or-later" src="https://img.shields.io/badge/license-GPL--3.0--or--later-171B29">
<a href="https://github.com/Brinkhagen/dusk-cms/actions/workflows/foundation.yml"><img alt="Foundation checks" src="https://github.com/Brinkhagen/dusk-cms/actions/workflows/foundation.yml/badge.svg"></a>
<img alt="Status: planning" src="https://img.shields.io/badge/status-planning-8B5CF6">
<img alt="Funding: community funded" src="https://img.shields.io/badge/funding-community--funded-171B29">
<img alt="Platform: self-hosted" src="https://img.shields.io/badge/platform-self--hosted-171B29">
</p>

> **Development status:** DUSK CMS is in the architecture and planning phase. No installable release is available yet. Features below are goals, not implemented capabilities.

## Our vision

DUSK CMS is an independent content management system being developed by BRINKHAGEN as a modern, open-source alternative to WordPress. It aims to combine an approachable publishing experience with a modular architecture, extensibility, security and measurable performance.

DUSK is not a WordPress fork. The core is intended to remain free, self-hostable and independent of mandatory cloud services or paid subscriptions.

## What we are building

| Area | Planned capabilities |
| --- | --- |
| Content | Pages, posts, custom content types, revisions and media |
| Experience | Installation wizard, responsive administration and visual editing |
| Extensibility | Native plugins, themes and documented APIs |
| Security | Granular permissions, secure updates, audit logging and secure defaults |
| Performance | Caching and reproducible benchmarks |
| Portability | Import, export, backup, recovery and WordPress migration |
| Publishing | SEO, multilingual content and REST API |

## Technical direction

PHP 8.5+ and Symfony 7.4 LTS, TypeScript/React, Twig, Doctrine DBAL and MariaDB/MySQL. The accepted architecture is a modular monolith with compiled frontend assets and a secure web root, targeting ordinary PHP hosting without mandatory Node.js, Docker or cloud services at runtime. Compatibility and deployment claims require validation.

## Project documentation

| Guide | Purpose |
| --- | --- |
| [Architecture](ARCHITECTURE.md) | System boundaries and technical stack |
| [Database design](docs/database.md) | Logical schema and migration strategy |
| [Security architecture](docs/security-architecture.md) | Threat model and verification requirements |
| [Native extensions](docs/extensions.md) | Plugin and theme contracts |
| [DUSK Legacy](docs/legacy.md) | Optional WordPress compatibility and migration |
| [Deployment](docs/deployment.md) | Installation and hosting requirements |
| [Bundled capabilities](docs/modules.md) | Free built-in security, performance, SEO and other modules |
| [Marketplace](docs/marketplace.md) | Future independent extension distribution |
| [Roadmap](ROADMAP.md) | Milestones and acceptance criteria |
| [Engineering](docs/engineering.md) | Development, testing and release standards |
| [Architecture decisions](docs/decisions.md) | Accepted decisions and unresolved risks |
| [AGENTS.md](AGENTS.md) | Coding agent instructions |
| [Codex development](docs/codex-cloud.md) | Environment and first implementation task |
| [Contributing](CONTRIBUTING.md) | Contributor workflow |
| [Security policy](SECURITY.md) | Responsible reporting |
| [Funding](docs/funding.md) | Community funding plans |

The repository currently contains documentation and initial development checks, including a standalone PHP runtime capability probe. The [first foundation CI run](https://github.com/Brinkhagen/dusk-cms/actions/runs/47212719455) passed documentation checks and PHP 8.5/8.6 tests. These are foundation checks, not CMS, hosting or security certification. It does not contain an installable CMS yet. Track implementation in [GitHub Issues](https://github.com/Brinkhagen/dusk-cms/issues).

## Design and user experience

DUSK will ship with a consistent, responsive administration interface, Light/Dark/System appearance modes and a shared UI component library for native extensions. The accessibility target is WCAG 2.2 AA. See the [DUSK Design System](DESIGN.md) for the accepted design direction and implementation requirements.

## The DUSK ecosystem

| Project | Purpose |
| --- | --- |
| DUSK CMS | Independent CMS core |
| DUSK Legacy | Optional WordPress compatibility layer |
| DuskCommerce | Native e-commerce extension |
| DuskBuilder | Visual page editing |
| DUSK Converter | Conversion and analysis of existing extensions |
| DUSK Marketplace | Discovery and distribution of plugins and themes |

All ecosystem components are planned. WordPress compatibility will be evaluated through automated tests; no third-party plugin or theme compatibility is currently claimed.

## Roadmap

- [x] Initial architecture, threat model and licensing decisions
- [ ] Development environment, CI and testing standards
- [ ] Installable core prototype
- [ ] Content, authentication and administration
- [ ] Native plugin and theme APIs
- [ ] Migration tools and optional compatibility experiments
- [ ] Public preview, security review and performance benchmarks
- [ ] Stable release and ecosystem expansion

See [ROADMAP.md](ROADMAP.md) for milestone gates. The roadmap is directional, not a release commitment.

## Security and performance

Security is a design requirement. We intend to use established security components, least-privilege access, automated checks and a documented vulnerability reporting process. Performance comparisons will be based on reproducible benchmarks rather than unverified claims.

## Community and funding

DUSK is intended to be community-funded through voluntary support, crowdfunding and GitHub Sponsors. Funding channels are not yet announced. Follow this repository and use [GitHub Issues](https://github.com/Brinkhagen/dusk-cms/issues) for non-sensitive ideas and discussion.

## License

Project-owned software and documentation are licensed under **GPL-3.0-or-later** unless explicitly stated otherwise. See [LICENSE](LICENSE) for the full GPLv3 text. Third-party components and trademarks remain subject to their own terms.

---

<p align="center">An independent project by <strong>BRINKHAGEN</strong>.</p>
<p align="center"><sub>WordPress and other third-party product names are used for identification only. DUSK is not affiliated with or endorsed by their respective owners.</sub></p>
