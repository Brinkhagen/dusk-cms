# DUSK documentation

The engineering foundation is the source of truth. Product illustrations in the root [README](../README.md) represent a design direction, not implemented screens or a released CMS.

## Architecture and product

| Guide | Purpose |
| --- | --- |
| [Architecture](../ARCHITECTURE.md) | System boundaries and accepted stack |
| [Database design](database.md) | Logical schema and migration strategy |
| [Security architecture](security-architecture.md) | Threat model and verification requirements |
| [Native extensions](extensions.md) | Plugin and theme contracts |
| [DUSK Legacy](legacy.md) | Optional WordPress compatibility and migration |
| [Deployment](deployment.md) | Installation and hosting requirements |
| [Installer design](installer.md) | Setup authorization, preflight and recovery |
| [Bundled capabilities](modules.md) | Free built-in security, performance, SEO and other modules |
| [Marketplace](marketplace.md) | Future independent extension distribution and converter |
| [Design system](../DESIGN.md) | UI, appearance modes and accessibility baseline |
| [Brand assets](../assets/branding/README.md) | Provisional identity and illustration usage |
| [Roadmap](../ROADMAP.md) | Milestones, acceptance criteria and backlog |

## Engineering and community

| Guide | Purpose |
| --- | --- |
| [Engineering](engineering.md) | Development, testing and release standards |
| [Development databases](development-database.md) | Compose, migration and compatibility workflow |
| [Local development](development.md) | Install, start and verify the Symfony kernel |
| [Architecture decisions](decisions.md) | Accepted decisions and unresolved risks |
| [AGENTS.md](../AGENTS.md) | Coding agent instructions |
| [Codex development](codex-cloud.md) | Cloud environment setup and startup |
| [Contributing](../CONTRIBUTING.md) | Contributor workflow |
| [Security policy](../SECURITY.md) | Responsible reporting |
| [Code of conduct](../CODE_OF_CONDUCT.md) | Community participation |
| [Funding](funding.md) | Community funding plans |
| [License](../LICENSE) | GNU GPLv3 license text |

No installable CMS exists at this stage. The initial standalone PHP runtime capability probe and foundation checks are development tools, not an installer or a guarantee of production compatibility. Follow [GitHub Issues](https://github.com/Brinkhagen/dusk-cms/issues) for actual implementation work.
