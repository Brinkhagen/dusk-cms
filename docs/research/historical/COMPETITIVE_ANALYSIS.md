# Competitive and technical reference analysis

Status: initial desk research, 2026-12-11. Official documentation reviewed; no competitor installation, security audit, benchmark or feature-parity certification was performed. These references guide independent design, not code copying. Documentation changes over time.

## Comparable concepts

| Reference | Documented approach / relevant strength | DUSK takeaway and boundary |
| --- | --- | --- |
| [WordPress custom post types](https://developer.wordpress.org/plugins/post-types/registering-custom-post-types/) and [roles](https://developer.wordpress.org/plugins/users/roles-and-capabilities/) | PHP CMS with extensible post types and capabilities; content types can be decoupled from themes. | Preserve portability, installation familiarity and scoped editing; native content contract rather than WordPress runtime or global hooks. Do not present open-source licensing as unique. |
| [Drupal editorial workflow](https://www.drupal.org/docs/user_guide/en/planning-workflow.html) and [Content Moderation](https://www.drupal.org/docs/8/core/modules/content-moderation/overview) | Revisionable entities can support independent live and working revisions, role-sensitive moderation transitions. | Typed fields/references and explicit revision approval; simple UI for everyday editors, no premature general workflow engine. Drupal CMS and visual builder/Daedalus references need hands-on follow-up. |
| [Joomla workflow documentation (4.x)](https://docs.joomla.org/J4.x%3AWorkflow) | Configurable stages/transitions and category access. This is a historical version-specific guide, not a current full-version audit. | Model authorization at operation, object and transition level. Do not require editors to administer workflows. |
| [Ghost hosting](https://docs.ghost.org/hosting/) | Focused publishing product; recommended production stack includes Node, MySQL and server tooling. | Focused writing and coherent first-party experience; keep DUSK's PHP-hosting requirement. Editor interaction design merits separate hands-on study. |
| [Backdrop content types](https://docs.backdropcms.org/documentation/content-types), [layouts](https://docs.backdropcms.org/documentation/build-with-blocks-and-layouts) and [requirements](https://docs.backdropcms.org/documentation/system-requirements) | Field-based authoring, layout templates and familiar PHP/database deployment. | Lower editorial friction with reusable field definitions and layouts; validate our own PHP requirements instead of adopting unsupported runtime versions. |
| [Grav requirements](https://learn.getgrav.org/2/basics/requirements) | PHP CMS that stores content in files and does not require a database. | Readable portable documents and simple deployment are useful; retain DUSK's relational revision and transaction invariants. |
| [Astro rendering](https://docs.astro.build/en/guides/on-demand-rendering/) | Static HTML by default; per-request rendering needs a suitable runtime adapter. | Prioritize meaningful HTML and small public JavaScript; no mandatory build after each CMS edit or Node server. Optional frontend integrations later. |
| [Next.js deployment](https://nextjs.org/docs/pages/getting-started/deploying) | Node/Docker and adapter deployment; static output supports a more limited feature set. | Learn from rendering and preview strategies; do not make a JS application server a prerequisite for native publishing. |
| [EmDash plugins](https://docs.emdashcms.com/plugins/overview/), [MCP](https://docs.emdashcms.com/reference/mcp-server/) and [WordPress migration](https://docs.emdashcms.com/migration/from-wordpress/) | Astro-integrated content system, two distinct extension trust models, scoped machine access and documented migration. | Important modern reference for a unified content contract and safe client grants; preserve DUSK's independent PHP-native architecture. |

## EmDash: closer technical reference

The [configuration reference](https://docs.emdashcms.com/reference/configuration/) and [developer migration guide](https://docs.emdashcms.com/coming-from/wordpress/) describe an Astro-based system with configurable collections, taxonomy records, public rendering components and administrative integration. Native plugins are configured through the application build; they share the host process. Sandboxed plugins instead declare capabilities and run through a configured [platform-specific runner](https://docs.emdashcms.com/deployment/plugin-sandbox/): Cloudflare Workers or a Node-hosted workerd process. Registry installation requires an available runner. This is a genuine distinction between process isolation and declared API capabilities, not a reason to claim PHP sandboxing.

The [REST contract](https://docs.emdashcms.com/reference/rest-api/) distinguishes supported external operations from private administrative routes. The [MCP server reference](https://docs.emdashcms.com/reference/mcp-server/) documents bearer tokens, scoped consent, separate roles and revision conflict handling. The [AI tools guide](https://docs.emdashcms.com/guides/ai-tools/) describes external clients. DUSK should adopt the underlying concept (one content lifecycle, separate authentication, least privilege and revision-aware writes), not copy its API or enable machine access by default.

Its documented WordPress import workflow covers assessment, collections, content and media/URL handling. DUSK M6 should continue its own reviewed WXR workflow with explicit loss reports, verified media and route mapping. Neither product should be assumed to reproduce arbitrary legacy plugin layouts.

For DUSK's ordinary PHP-hosting profile, declarative extensions remain restricted data and reviewed PHP is trusted process code. Real process-isolated execution belongs to separately proven enhanced hosting profiles (#6). No mandatory Node runtime, Worker runner, cloud account or service is proposed. DUSK already uses Twig SSR, Doctrine DBAL with MariaDB/MySQL, and a compiled React admin under the accepted ADRs.

## Research decisions and limits

- Keep ADR-001 and ADR-004 until a measured, reviewed alternative justifies change. Follow #125 and the separate Symfony trial; no mixed-major upgrade or rewrite.
- Validate one supported shared-hosting journey, one migrated small business site and one editorial site before expanding platform scope.
- Evaluate actual editor task completion and accessibility, install/upgrade recovery and controlled public-rendering workloads. Compare equivalent fixtures and hardware; document methodology, versions and limitations.
- Follow up on Drupal CMS/Canvas or other named page builders, Daedalus, current Joomla fields/ACL, Ghost editor and EmDash deployment/collection/editor flows through official versioned docs and isolated hands-on evaluation. The exact Daedalus project was not independently identified in this intake.
- No ranking of products, feature parity promise, security guarantee, adoption claim or copying of protected implementation assets follows from this research.

See [requirements](PRODUCT_REQUIREMENTS.md) and [feedback register](COMMUNITY_FEEDBACK.md).
