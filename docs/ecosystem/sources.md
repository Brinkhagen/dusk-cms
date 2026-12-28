# Ecosystem research register

Research date: 2026-12-28. Links point to upstream reference material and existing open-source implementations. Findings are research observations, not DUSK tests, dependency selections, service terms approvals or legal conclusions. Verify exact versions, license terms, API contracts, maintenance, security advisories and demonstrated behavior before each authorized increment; pin revisions and record actual evidence. Respect canonical Next architecture. Materially AI-assisted synthesis; independent review pending.

| Source | Observation and DUSK decision |
|---|---|
| [WordPress plugin API](https://developer.wordpress.org/reference/functions/plugins_api/) | Upstream plugin installer supports querying information; prototype provider adapter separately from native trust/installation. |
| [WordPress theme API](https://developer.wordpress.org/reference/functions/themes_api/) | Separate theme metadata interface; normalize source and kind, verify actual query/response and terms. |
| [WordPress hooks](https://developer.wordpress.org/plugins/hooks/) | Callbacks participate in actions/filters; global execution semantics make generic function-name substitution insufficient. |
| [Classic theme hierarchy](https://developer.wordpress.org/themes/classic-themes/basics/template-hierarchy/) and [block templates](https://developer.wordpress.org/themes/core-concepts/templates/) | Theme selection is runtime/context-dependent; test full separate WP page or explicitly map native layout rather than treating theme ZIP as Twig. |
| [WordPress license](https://wordpress.org/about/license/) and [Plugin Directory guidelines](https://developer.wordpress.org/plugins/wordpress.org/detailed-plugin-guidelines/) | Upstream GPL terms and directory rules matter; source acquisition is not blanket rights for all assets/services. Review compatibility and preserve required notices. |
| [WordPress core repository](https://github.com/WordPress/WordPress) | Actual runtime is available for a pinned, independently licensed reference; maintain its lifecycle separately; no copied core in native kernel. |
| [WP-CLI export](https://developer.wordpress.org/cli/commands/export/) | WXR omits settings and raw attachment files; design additional asset mapping, loss report and explicit wider scope. |
| [WordPress export internals](https://developer.wordpress.org/reference/functions/export_wp/) | Export scope depends on supported content types. Verify fixtures and source eligibility. |
| [WP-CLI search-replace](https://developer.wordpress.org/cli/commands/search-replace/) and [implementation docs](https://github.com/wp-cli/handbook/blob/main/commands/search-replace.md) | Serialized value handling and dry run are upstream precedents; native migration uses typed mappings, preserves primary identity, does not execute foreign objects. |
| [WordPress Playground architecture](https://wordpress.github.io/wordpress-playground/developers/architecture/) and [database implementation](https://wordpress.github.io/wordpress-playground/architecture/wordpress-database/) | PHP/WASM runs WP and translates MySQL queries to SQLite; useful for disposable previews, not equivalent to real server/database semantics. |
| [Playground limitations](https://wordpress.github.io/wordpress-playground/limitations/) and [maintainer report on compatibility and version selection](https://make.wordpress.org/playground/2026/08/24/run-any-era-of-wordpress-in-playground/) | Runtime constraints and PHP/version matching are real; pin the tested environment and avoid universal compatibility claims. |
| [Playground maintainer update](https://make.wordpress.org/playground/2025/10/23/things-you-might-have-missed-about-the-playground-project-over-the-past-few-months/) | Cron behavior required specific compatibility work, including testing with WP Crontrol; include scheduling in differential test suite. |
| [WordPress support discussion](https://wordpress.org/support/topic/trying-to-install-in-playground-so-i-cna-run-wp_cli/) | A concrete reported SQLite drop-in setup problem illustrates bootstrap variance. Anecdote only, not prevalence or an audited finding. Verify on own fixtures. |
| [nikic/PHP-Parser](https://github.com/nikic/PHP-Parser) | AST supports PHP parsing and transformation; no semantic parity guarantee. Prototype bounded static inspection without executing input. |
| [Rector](https://github.com/rectorphp/rector) | Existing AST-based refactoring framework demonstrates rule-driven transforms; compare measured cost against custom visitors, no dependency choice until authorized. |
| [gVisor security model](https://gvisor.dev/docs/architecture_guide/security/) | Sandboxed containers add isolation but mounted files and allowed network remain accessible; test actual policy, not brand/name. Dedicated VM is alternative. |
| [OWASP file upload](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html) | Layered upload defenses; apply archive normalization, resource limits, storage separation and authentication. |
| [OWASP SSRF prevention](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html) | Control destinations and redirects, validate DNS/address and enforce network policy for catalog and remote assets. |
| [TUF overview](https://theupdateframework.io/docs/overview/) and [security model](https://theupdateframework.io/docs/security/) | Threat model covers compromised keys, stale/rolled-back metadata and update tampering; follow canonical signed release contract and evaluate maintained verifier. |
| [OWASP ASVS](https://owasp.org/www-project-application-security-verification-standard/) | Existing canonical security target; map actual controls and negative evidence rather than claim certification. |
| [WCAG 2.2](https://www.w3.org/TR/WCAG22/) | Existing accessibility target; test real flows with assistive technology and language variants. |

## Open research before implementation

- Verify representative upstream API responses, provider access/usage terms and package integrity metadata, without sending private site data.
- Verify plugin/theme fixture licenses, exact PHP/WordPress/DB support and upstream lifecycle; confirm permissions for any commercial example.
- Compare real isolation hosting profiles and resource budgets; do not infer suitability from container availability.
- Lock AST/static analyzer dependencies, inspect maintenance and licenses; measure mapping accuracy against independently authored fixtures.
- Obtain consented migration pilot data and supported hosting, independent security/architecture review and actual compatibility evidence. No hands-on upstream plugin demonstration, production migration, cloud provider or runtime test was performed for this planning change.
