# Primary source register

Reviewed 2026-12-27. These are upstream standards, primary vendor/project docs and advisories consulted through web retrieval. Versioned references where available; dynamic docs and advisory feeds must be checked again at the applicable step. Paraphrased engineering guidance, no copied implementations. Sources establish behavior and threat models, not DUSK compatibility or compliance. Where an exact dependency/tool/provider version has not yet been selected, verification is an entry/acceptance task, not a claim.

| ID | Primary source and applicable version | Evidence/use |
|---|---|---|
| S01 | [PHP supported versions](https://www.php.net/supported-versions.php), [Dec 17 2026 releases](https://www.php.net/news/2026-12-17-1/php-8-2-37-php-8-3-38-php-8-4-29-php-8-5-14-and-php-8-6-1-released) | PHP 8.3–8.6 target; 8.3 security ends Dec 2027; patch lifecycle, no obsolete support. |
| S02 | [Symfony 7.4 LTS](https://symfony.com/releases/7.4), [7.4 setup](https://symfony.com/doc/7.4/setup.html), [8.2 release](https://symfony.com/releases/8.2) | Minimum PHP 8.2 upstream, 7.4 maintenance through 2029; 8.2 requires 8.4. No major substitution. |
| S03 | [DBAL 4.2 transactions](https://www.doctrine-project.org/projects/doctrine-dbal/en/4.2/reference/transactions.html), [Migrations implicit commits](https://www.doctrine-project.org/projects/doctrine-migrations/en/current/explanation/implicit-commits.html) | Transaction demarcation/retryable errors and DDL incompatibility. Recheck exact locked minor. |
| S04 | [MySQL 8.4 deadlocks](https://dev.mysql.com/doc/refman/8.4/en/innodb-deadlock-detection.html), [MariaDB JSON](https://mariadb.com/docs/server/reference/data-types/string-data-types/json) | Lock contention and distinct JSON representation; validate both LTS engines. |
| S05 | [Twig 3 sandbox](https://twig.symfony.com/doc/3.x/tags/sandbox.html), [3.32.1 security announcement](https://symfony.com/blog/twig-3-32-1-released), [GHSA-7p85-w9px-jpjp](https://github.com/advisories/GHSA-7p85-w9px-jpjp) | Sandbox/escaping security and historical vulnerability; no assumption patched versions are invulnerable. |
| S06 | [React TypeScript](https://react.dev/learn/typescript), [Vite backend integration](https://vite.dev/guide/backend-integration) | Typed UI, build manifest; exact React/TS/Vite/Node versions open. |
| S07 | [PHPUnit supported versions](https://phpunit.de/supported-versions.html), [Composer CLI](https://getcomposer.org/doc/03-cli.md) | Tool/runtime floor and actual platform check; exact lock at 01. |
| S08 | [OWASP ASVS 5.0.0](https://asvs.owasp.org/), [CSRF prevention](https://cheatsheetseries.owasp.org/cheatsheets/Cross-Site_Request_Forgery_Prevention_Cheat_Sheet.html) | Security target/checklists, not certification. |
| S09 | [WCAG 2.2 W3C Recommendation](https://www.w3.org/TR/2024/REC-WCAG22-20241212/) | AA target, keyboard, input, focus and alternatives. |
| S10 | [GitHub dependency review](https://docs.github.com/en/code-security/concepts/supply-chain-security/dependency-review), [GitHub Advisory Database](https://github.com/advisories/) | Continuous dependency/advisory review; not a current SBOM scan. |
| S11 | [GNU license list](https://www.gnu.org/licenses/license-list.html), [GPLv3 guide](https://www.gnu.org/licenses/quick-guide-gplv3.pdf) | GPL compatibility/provenance; exact package terms reviewed after lock. |
| S12 | [CISA SBOM FAQ](https://www.cisa.gov/sites/default/files/2024-07/SBOM%20FAQ%202024.pdf) | Inventory and supply chain evidence. |
| S13 | [MySQL 8.4 InnoDB backup](https://dev.mysql.com/doc/refman/8.4/en/innodb-backup.html) | Consistent logical/physical backups, adapt to both DBs and host limitations. |
| S14 | [PHP session security INI](https://www.php.net/manual/en/session.security.ini.php), [Symfony 7.4 trusted proxies](https://symfony.com/doc/7.4/deployment/proxies.html), [OWASP password storage](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html) | Actual runtime session settings, proxy trust, hashing costs. |
| S15 | [Azure VM architecture guidance](https://learn.microsoft.com/en-us/azure/well-architected/service-guides/virtual-machines-review), [Azure Backup architecture](https://learn.microsoft.com/en-us/azure/backup/backup-architecture) | VM security and backup consistency; not actual DUSK configuration proof. |
| S16 | [Azure GitHub OIDC](https://learn.microsoft.com/azure/developer/github/connect-from-azure-openid-connect) | Candidate federated CI auth only if authorized. |
| S17 | [AWS Well-Architected security](https://docs.aws.amazon.com/wellarchitected/latest/framework/security.html) | Optional workloads isolated, least privilege; no AWS runtime dependency. |
| S18 | [ProseMirror](https://prosemirror.net/), [guide](https://prosemirror.net/docs/guide/) | Structured schema/transaction editor candidate, selection open. |
| S19 | [Lexical introduction](https://lexical.dev/docs/intro) | Editor state/node alternative, selection open. |
| S20 | [RFC 5646](https://datatracker.ietf.org/doc/html/rfc5646), [Unicode UTS 35 CLDR](https://unicode.org/reports/tr35/tr35.html) | Language tags, locale data; ICU version varies across host. |
| S21 | [Google canonicalization](https://developers.google.com/search/docs/crawling-indexing/canonicalization), [localized versions](https://developers.google.com/search/docs/specialty/international/localized-versions) | SEO guidance not search ranking guarantee or access control. |
| S22 | [OWASP upload](https://cheatsheetseries.owasp.org/cheatsheets/File_Upload_Cheat_Sheet.html), [SSRF](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html), [XXE](https://cheatsheetseries.owasp.org/cheatsheets/XML_External_Entity_Prevention_Cheat_Sheet.html) | Untrusted files, remote requests, XML/archives. Parser-specific validation required. |
| S23 | [WordPress WP-CLI export](https://developer.wordpress.org/cli/commands/export/) | WXR scope, attachment files/options excluded. |
| S24 | [OWASP ASVS 5.0.0](https://asvs.owasp.org/) and S22 | Form/input and transfer safety requirements; concrete parsers still open. |
| S25 | [RFC 9110](https://datatracker.ietf.org/doc/html/rfc9110), [RFC 9111](https://datatracker.ietf.org/doc/html/rfc9111) | HTTP conditional request and cache semantics; replaces older RFC 723x guidance. |
| S26 | [Web Vitals](https://web.dev/articles/vitals) | LCP, INP, CLS metrics; field vs lab, no Next evidence. |
| S27 | [OpenAPI 3.1.1](https://spec.openapis.org/oas/v3.1.1.html) | Selected API contract line. |
| S28 | [RFC 9457](https://datatracker.ietf.org/doc/html/rfc9457) | Problem details supersede RFC 7807. |
| S29 | [RFC 9700](https://datatracker.ietf.org/doc/html/rfc9700/) | OAuth 2.0 security BCP, external adapters only. |
| S30 | [TUF specification](https://theupdateframework.github.io/specification/), [TUF security](https://theupdateframework.github.io/security.html) | Update threats, trust model; exact verifier/protocol version remains open. |
| S31 | S10–S12 and S30 | Extension/marketplace provenance, trust and license review. |
| S32 | [Stripe webhooks](https://docs.stripe.com/webhooks), [idempotent requests](https://docs.stripe.com/api/idempotent_requests) | Example payment provider behavior, API version differences; not a selected provider. |
| S33 | [GitHub Actions building blocks](https://docs.github.com/en/enterprise-cloud@latest/actions/how-tos/write-workflows/choose-what-workflows-do/find-and-customize-actions) | Pin verified full SHA, review updates. |

Historical DUSK evidence: [evidence](evidence.md). Source maintenance: before implementation or dependency update recheck document version, advisory status, release notes, conflicting vendor behavior and actual locks; add date, evidence link and rationale when changed. Supersede obsolete references rather than silently changing D01–D10. Never use docs as permission to deploy or mark tests passed.
