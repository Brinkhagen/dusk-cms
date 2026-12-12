# DUSK product baseline

Status: proposed for review; 2026-12-12. Baseline revision [40ef190](https://github.com/Brinkhagen/dusk-cms/commit/40ef190c96b897e70dc97883b6b73dec89b65930).

## Product direction

Build an independent, internationally accessible, self-hosted CMS that reduces the maintenance and editorial friction of existing systems. Free core, no mandatory cloud, tracking, subscriptions or proprietary service. Favor understandable workflows and measurable outcomes over feature count. Preserve existing source history and accepted evidence.

## Inventory and findings

The baseline tree contains 706 entries (files and directories), 19 files under docs/ and ten top-level backend module directories: Audit, Content, Extension, Identity, Installer, Kernel, Maintenance, Media, Shared and Theme. The repository has no published GitHub releases. These are inventory observations, not a source audit. Existing ADRs, tests and milestone evidence remain authoritative until reviewed and superseded.

The separate docs/community-product-strategy branch contains requirements, competitive research and community feedback. Reconcile those records with this baseline; do not duplicate or discard them. Existing issues #125 (engineering), #127 (product focus), #108 (builder/migration), #135–#138 (community requirements), #6 (isolation) and #1 (repository security) remain traceable.

Documentation sometimes combines original target requirements with later implementation evidence. Separate intended, implemented, tested, deployed and released status; preserve historical acceptance records. Review stale branches against their PRs before any cleanup. No deletion or history rewriting is authorized by this document.

## Sequential decision gates

| Gate | Output | Exit condition |
| --- | --- | --- |
| G01 inventory | Source, dependency, branch, issue and evidence register | Full reviewable inventory; gaps explicitly marked |
| G02 discovery | Community feedback and competitor research | Traceable problems, sources, target workflows and priorities |
| G03 requirements | Product scope and acceptance criteria | Every v1 requirement has owner, issue, dependency and measurable outcome |
| G04 architecture | ADR review, data/API/security boundaries | Alternatives assessed and risky assumptions tested; no speculative rewrite |
| G05 hosting | Runtime and provider compatibility matrix | Verified installation, update and recovery on representative low-cost hosts |
| G06 design | Existing DESIGN.md and real workflow review | Responsive, accessible, coherent first-party UI; real data and states |
| G07 delivery plan | ROADMAP.md and linked work items | Ordered slices; explicit dependencies and evidence requirements |
| G08 implementation | Reviewed incremental changes | Tests, security and performance evidence per slice |
| G09 release | Signed distribution and pilot acceptance | Existing M7/M8 gates, independent review, support policy and maintainer approval |

Gates are review requirements, not claims that work is complete. Existing authorized M6 work can continue without resetting accepted milestones. Changes to implementation scope require documented decisions.

## Hosting and research priorities

Current manifest requires PHP ^8.5; current ADR targets PHP 8.5/8.6, MariaDB 11.4 and MySQL 8.4. Evaluate PHP 8.4 and 8.3 compatibility with actual dependency resolution, source syntax and tests, alongside provider availability and lifecycle. PHP security support for 8.3 ends 2027-12-31 and 8.4 ends 2028-12-31 ([PHP lifecycle](https://www.php.net/supported-versions.php/), reviewed 2026-12-12). Do not change runtime requirements without reviewed evidence. Evaluate lower supported database versions, memory limits, subdirectory deployments, document-root restrictions, cron availability, Apache/Nginx/LiteSpeed and cPanel/Plesk/DirectAdmin. No shell or build tools required for normal customer operation. Fail closed where private files cannot be protected.

Extend discovery beyond existing references to Craft, Statamic, TYPO3, ProcessWire and hosted builders. Compare real tasks: install, edit without breaking design, publish, migrate, update, restore, export and extend. Treat community comments as qualitative evidence, not prevalence statistics. Preserve links and distinguish reported pain from verified defects.

Measure public rendering with reproducible fixtures and document field metrics separately from lab measurements. [Google Core Web Vitals](https://developers.google.com/search/docs/appearance/core-web-vitals) provides reference targets (LCP 2.5s, INP 200ms, CLS 0.1); no current DUSK attainment is asserted.

## Review and resource discipline

Use existing engineering, security, design and deployment documents rather than redundant policy copies. One canonical workspace, scoped temporary tests, bounded artifacts and logs, protected rollback and recovery assets. Do not remove active releases or unrelated work. Existing contributor disclosure and licensing obligations apply.

## Evidence still missing

Complete source-level audit, branch disposition, current CI execution, hands-on competitor tests, independent security review, real hosting matrix, user pilots and rendered UX acceptance. This document does not approve any deployment or architecture change.
