# DUSK Converter — migration of extension behavior to native packages

Future research after the native SDK and trust lifecycle (18), with separate authorization for a converter service after the ecosystem track (21) and any Legacy differential harness (25). No promise to convert all plugins/themes. Prefer a local, offline CLI first; do not make a cloud converter necessary to use DUSK. The converter assists developers, not an automatic distributor of third-party works.

## Pipeline

1. **Rights and scope.** Request authorized source archive, requested features, license/provenance and redistribution terms; distinguish open-source code, commercial rights and independently licensed assets/dependencies. Refuse unclear redistribution; keep private packages private. Preserve required license texts, copyright/attribution, source availability obligations and notices. No rebranding to conceal required attribution, license-check removal or bypass of paid service entitlements. Avoid private source in public GitHub.
2. **Admission.** Store content-addressed input outside webroot; normalize/validate archive paths, reject links, traversal, encrypted/unbounded nested archives, duplicates and extreme ratios. Bound files, depth, bytes, memory and parser wall time. Do not include or execute PHP, shell, Composer scripts, npm scripts, test hooks or uploaded tool config; parse text only. Record artifact digest, detector/rule versions and requested target SDK.
3. **Inventory.** Parse PHP using a maintained AST tool such as nikic/PHP-Parser; examine dependencies, headers, functions/classes, static hooks, option/post/meta access, shortcodes, AJAX/REST, cron, SQL, file/network, admin pages, permissions, i18n, JS/CSS/templates and assets. Detect dynamic includes, eval/reflection, obfuscation/encoded payload, runtime-generated names, direct global mutations and object deserialization. Flag unknown instead of guessing. JS uses separately reviewed parser; dynamic behavior remains unknown.
4. **Plan.** Produce machine-readable findings with location, rationale, dependency, target native capability, confidence and proposed action (mapped / manual / legacy-only / blocked). User selects permitted features. No transformation that simply removes authorization, sanitation, lock or licensing logic.
5. **Transform supported cases.** Versioned deterministic rules with fixtures and generated-diff report. Emit SDK manifest and typed DTOs, use native authorization/application ports, no global WP compatibility shim in native runtime. Prefer declarative output. AST transform prototypes may use Rector or a custom visitor after measured evaluation. Resolve dependencies from approved lock/allowlist using separate trusted worker; never execute arbitrary project build scripts with credentials.
6. **Validate.** Schema validation, static analysis, dependency/license/SBOM scanning, capability and API contract tests, UI/accessibility and i18n tests. Where separately approved, run original fixture in disposable isolated WordPress and converted fixture in isolated native DUSK, compare user-visible behavior and data invariants. Test adversarial/negative paths; compare allowed outputs rather than source similarity. No assertion of equivalence for untested behavior.
7. **Deliver.** Export result ZIP/source + original input hash, target SDK, mapping/rule report, dependency and notice manifest, unresolved findings, test evidence and required manual actions. Generated package remains quarantined/untrusted until human review and Step 18 trust flow. No auto activation, signing, marketplace submission or production deployment.

## Candidate mapping rules (not implemented)

| WordPress idiom | Candidate DUSK mapping | Guardrail |
|---|---|---|
| static post type / taxonomy registration | versioned content collection and fields | only known schema, explicit upgrades and identity |
| static shortcode output | restricted native component with typed input | contextual escaping; dynamic callbacks manual |
| simple option registration | namespaced validated settings schema | secrets use native secret handling, no raw option dump |
| REST registration | scoped OpenAPI use case / handler | explicit auth, method, validation and object scope |
| cron event | bounded durable native job | lease, idempotency, retry/cancel and auth recheck |
| plugin admin menu/forms | native DUSK screens / declarative schema | original UI and real flows; authorization |
| translations | native translation catalog and locale management | preserve allowed translations/notice, RTL review |
| direct wpdb queries, dynamic hooks, theme PHP | manual redesign or Legacy only | no textual SQL rewrite, no arbitrary code in native core |
| Elementor or other builder data | format-specific data adapter | map documented data only; preserve unsupported report; no proprietary UI clone |

Prototype CLI contract (illustrative, not commands available today): inspect input, plan against SDK version, convert approved rule set, verify report, export staged candidate. Commands are pure/local by default and never execute input. Document exit codes for invalid input, unsupported/partial, policy rejection, test failure and reviewed candidate; zero exit status is not approval. Rule registry keyed by source feature/version and SDK range, with tests for idempotence, stable diff and no silent loss. Preserve evidence and reproducibility even if optional AI suggestions are used; no source sent to AI or external tool without explicit authorization, no credentials or private data in prompts, treat suggestions as untrusted code.

## Optional online converter service

Separate service from DUSK Core and marketplace; core works without it. Explicit upload authorization and rights; per-project access control, TLS, encryption at rest and per-job ephemeral sandbox with no shared secrets/volumes, deny outbound by default, hard quotas, no exposed Docker socket. Untrusted testing only on separately authorized hardened workers (prefer dedicated VM/sandbox boundary), no hosted runner secrets, no arbitrary shell through web API. Queue job state: uploaded -> quarantined -> analyzed -> review required -> transformed -> validating -> export available / partial / blocked / failed -> expired/deleted. Retry uses same digest and rule version; never re-run unknown upload automatically. Separate download authorization, expiring links bound to user/job and audit of access, no public packages by default.

Proposed retention to validate before pilot: delete expired uploads/results within 24h after completion or user deletion request, redact logs (no source or secret payloads), documented bounded backup lifecycle and retention exceptions. Provide deletion confirmation, cancel and local-only mode; publish privacy policy and actual limits before accepting uploads. Do not train on uploaded material or share with vendors by default. Capacity/operational cost, jurisdiction, independent security review and owner authorization are unresolved.

## Decision gate

Start with two independently authored small GPL-compatible fixtures: simple shortcode and settings/typed content. Compare manual native implementation cost versus converter-assisted result; measure time, mapping coverage by feature, false positives/negatives, unsupported functionality, security and manual edits. Only expand after evidence. If dynamic code cannot be mapped confidently, recommend Legacy or manual native implementation. See [verification](verification.md) and [sources](sources.md).
