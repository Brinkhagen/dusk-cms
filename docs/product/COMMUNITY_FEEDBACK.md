# Community feedback and product discovery

Status: product discovery, not an implementation or release acceptance record.
Recorded 2026-12-11. Baseline: [40ef190](https://github.com/Brinkhagen/dusk-cms/commit/40ef190c96b897e70dc97883b6b73dec89b65930).

## Intake and privacy

Feedback below is paraphrased from the maintainer's account of public LinkedIn, Reddit and other community discussions. Original post dates and permalinks were not supplied; 2026-12-11 is the intake date, not a claimed publication date. Do not reproduce private conversations, identify individuals unnecessarily, infer endorsement, or claim that this small qualitative sample represents the market. Add original public permalinks only when available and appropriate. Separate what someone reported from what DUSK proposes.

Use stable feedback IDs, link existing issues before creating new ones, and update status only on reviewed evidence. Capture reproducible task outcomes, not likes or impressions. Technical criticisms are hypotheses to test, not verified defects merely because they were reported.

| ID / source | Reported feedback | User problem | Product response (proposal) | Priority / effort | Dependencies / issue | Status and acceptance signal |
| --- | --- | --- | --- | --- | --- | --- |
| CF-01 / public web designer and SEO discussion | Clients want to change text without breaking designs, avoid recurring plugin upkeep, and publish legible HTML, semantic headings and consistent structured business facts. Control crawler access without specialist knowledge. | Editing and discoverability are too dependent on technical configuration and third-party plugins. | Protected templates, native SEO, business profile and crawler rules. | P1 / L | #135, #136; #108, #125 | Partial: SSR and baseline SEO exist. Verify content-only edit preserves layout, valid HTML and published facts, predictable robots policy. |
| CF-02 / public website migration and writing discussion | A site owner reports moving from WordPress to an Astro-based site because of performance, plugin maintenance, backend friction and a preference for document collaboration and AI-assisted article preparation. | The CMS interface can become a barrier to writing, reviewing and publishing. | Focused editor, review lifecycle, external content API, optional document import and optional MCP clients. | P1 editorial, P2 integrations / L | #136, #137, #138; #108, #127 | Partial: native draft/editor/preview exist. Validate independent pilot writing, review, import and publication tasks with no AI account. |
| CF-03 / public CMS comparison | EmDash and newer frameworks were suggested as modern alternatives. | Developers want clear architecture, safe extensions and modern integrations. | Study isolated vs trusted extensions, typed collections and scoped client access; retain PHP deployment baseline. | P2 research / M | #6, #137, #125 | Native declarative and reviewed PHP extension models exist; external process isolation and client API remain separate research/delivery. |
| CF-04 / r/PHP technical discussion | Questions about Symfony LTS choice, Pages.php responsibilities, SQL boundaries, publishedPosts performance and code quality including AI-assisted development. | Developers need maintainable, auditable, measured software. | Complete the existing engineering audit; require review, reproducible regressions and explicit framework decisions. | P0 / L | #125; #126, #130, #131, #133, #134 | In progress. No duplicate audit. Accept only current reviewed PR evidence; no blanket speed/security claim or cosmetic provenance changes. |
| CF-05 / public Drupal discussion | Drupal's data model and developer experience were valued; Drupal CMS, page-building tools, Daedalus and Backdrop were mentioned, with concerns about editorial UI. | Structured content should be powerful without requiring a complicated editor. | Versioned fields and references, protected templates, simple role-aware authoring. | P1/P2 / L | #136, #108 | Pages/posts and typed blocks exist; general fields and editorial permissions need validation. Study reference tools before adopting patterns. |
| CF-06 / public CMS and r/foss discussion | WordPress is already free software; why another CMS, and what is independent about DUSK? | A new CMS must justify switching and demonstrate a credible migration and ownership model. | Independent native runtime, free core, cohesive built-in essentials, bounded WordPress migration, pilot adoption and hosting evidence. | P0 release / L | #127, #108, #125, #6 | Product hypothesis, not proof of superiority. Validate real migrations and ordinary compatible PHP hosting; acknowledge alternatives. |

P0 = release-critical existing gates; P1 = candidate for initial release where pilot evidence and readiness justify it; P2 = subsequent product work; P3 = exploratory. S/M/L are relative estimates, not dates.

## Maintainer product ideas, not direct user quotations

- Centralized public business facts reused across templates and metadata.
- A content-only mode with layout and publication controls separately authorized.
- Provider-neutral draft-first content API and optional MCP adapter; no mandatory AI.
- Local document workflows, internal-link suggestions and transparent semantic checks without ranking promises.
- Optional site export/headless or external frontend consumers only after a stable, safe content contract and demonstrated demand.

See [product requirements](PRODUCT_REQUIREMENTS.md), [reference analysis](COMPETITIVE_ANALYSIS.md) and [roadmap](../../ROADMAP.md). Issue #127 coordinates product scope; #125 and #108 remain the owners of the existing audit and M6 work.

## Repeatable discovery cycle

1. Collect and anonymize: date of intake, source category, public permalink if supplied, paraphrase, evidence/uncertainty.
2. Identify the underlying task and failure; distinguish requests, hypotheses, defects and design ideas.
3. Match a requirement and existing issue. If there is no match, propose one scoped issue with acceptance criteria, risk, priority and dependencies.
4. Validate with consenting pilots in isolated sites and synthetic fixtures. Track attempts, completion, elapsed time, assistance, errors and follow-up use; never publish customer content without permission.
5. Review the roadmap at milestone boundaries. Keep evidence, decisions, rejected alternatives and unresolved questions. Do not close a requirement just because a PR exists.
