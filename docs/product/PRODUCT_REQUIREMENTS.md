# DUSK product concept and requirements

Status: proposed product direction for maintainer review, 2026-12-11. Baseline [40ef190](https://github.com/Brinkhagen/dusk-cms/commit/40ef190c96b897e70dc97883b6b73dec89b65930). This is a planning document, not a release, a stack change, an implementation mandate for active branches, or an approval to deploy. Existing issues and accepted ADRs govern current work.

## Product proposition

DUSK is an independent, community-funded, self-hosted open-source CMS for small and medium websites, agencies, developers and editorial teams. Its hypothesis is that a cohesive set of native publishing, design, SEO, security, performance and recovery tools can reduce everyday maintenance and make content creation safer, while allowing capable external clients and future frontends to use the same content contract.

The core remains free under the existing license; no mandatory subscription, premium feature gate, cloud, telemetry, AI account or proprietary API. Preserve ownership and portability of content. Native publishing and administration must work on verified compatible PHP hosting through the prebuilt package, without root, SSH, Composer or Node on the customer server. Modern does not mean latest dependency major at any cost. See [architecture](../../ARCHITECTURE.md), [decisions](../decisions.md) and [security architecture](../security-architecture.md).

## One platform, different ways to work

The following names describe product areas, not separate products, installed plugins or final UI labels.

| Area | User experience / responsibility | Initial delivery |
| --- | --- | --- |
| DUSK Core | Installation, users, permissions, routing, media, revisions, translations, native extension contracts | Reliable foundation and verified shared hosting (P0) |
| DUSK Content | Focused editor, pages/posts, field-based content, editorial tasks and review | Finish native authoring (M6); protected editor roles next (#136) |
| DUSK Builder | Visual layout, templates, responsive preview, reusable blocks and global styles | M6 (#108); separately authorize design changes |
| DUSK SEO | Native search metadata, business facts, canonical paths, sitemap, redirects, semantic checks and crawler policy | Existing M5 basis; #135 incremental |
| DUSK Connect / Content API (working name) | Versioned external content operations, document imports, optional MCP | #137/#138 after permissions and stable content contract; not the WordPress plugin |
| DUSK Maintenance | Built-in security, performance, backup/recovery, signed distribution | Existing M5 evidence; M7/M8 gates |
| DUSK Ecosystem | Safe declarative packages, reviewed extensions, themes and optional marketplace | Existing M4 model; distribution in M7; enhanced isolation research #6 |

The classic administration remains complete. Content-only and visual design modes are role-aware views of one CMS, not duplicate editors with conflicting state. External tools use application-level use cases, not direct database writes, browser-session impersonation or a second CMS. All interfaces share content identity, validation, revision and publication rules.

## Content and design model

Proposed conceptual model (not a frozen database schema):

- Content type: stable identifier, versioned field definitions, localized labels, validation and allowed references. Initial types are pages and posts; add a bounded vertical slice (e.g. service, location and public team profile) before arbitrary type creation.
- Content item: stable identity, type, locale group, route and revision references. Content revision: immutable validated field values, blocks, media references, terms and SEO. Draft, published and archived/trash state follow existing public visibility invariants.
- Layout/template: separate versioned design definition, allowed slots and block types; public theme resolves approved layout against a published content revision. Text editing must not silently change theme, navigation or layout definitions. Changes to layout and content have separate permission and recovery semantics; define compatibility and preview before implementation.
- Reusable components: first distinguish copied editable blocks (existing M6 capability) from live shared components whose changes affect many pages (future). Shared changes require explicit impact preview, permission, cache invalidation and recovery.
- Organization profile: owner-authorized public facts, organization/location/service/contact records and translations. Reuse typed values in contact sections, footer, search metadata and structured data; do not duplicate factual values across pages. Private admin/account data is never a public contact record.

Example agency journey: designer creates a service template and permitted slots; business editor updates a service description and image without changing layout; reviewer previews the exact revision and approves; publishing updates the public HTML, schema and cache together. Theme switch retains content identifiers, translations, URLs and revisions. A rejected or unapproved draft remains private. A simple blog can use default pages/posts without creating a schema.

### Editorial permissions and lifecycle

These are proposed defaults to validate in #136, not current implemented roles.

| Capability | Author | Reviewer/publisher | Designer | Owner |
| --- | --- | --- | --- | --- |
| Edit granted content drafts | Yes | Within granted scope | Only separately granted | Yes |
| Comment / submit for review | Yes | Yes | Within granted scope | Yes |
| Approve and publish exact revision | No by default | Yes | No by default | Yes |
| Change templates and design | No | No by default | Yes | Yes |
| Manage users, secrets, extension trust | No | No | No | Yes |

Draft -> submitted for review -> changes requested or approved -> published. Publication approval binds to the exact immutable revision and relevant layout/schema version; an intervening edit invalidates stale approval. Retain the previous live revision until a successful publication. Scheduled publishing requires a verified hosting-compatible scheduler, UTC and timezone semantics, idempotency, cancellation and missed-run recovery. Editorial comments and audit events have distinct access/retention policies. Begin with ordinary single-editor revision conflict handling, not mandatory real-time collaboration.

## Native SEO and machine-readable content

Preserve the accepted server-rendered Twig public HTML and current revision-bound SEO. New work in #135 should add business/schema fields, reviewed redirect mappings and simple crawler controls in compatible increments.

- Emit meaningful content without client JavaScript; semantic landmarks and coherent heading hierarchy. Preview validation should report specific fixable issues rather than a synthetic SEO score.
- Generate appropriate typed Schema.org JSON-LD only from validated, explicitly public and visible facts. Use safe encoding, stable canonical identifiers and locale-aware relationships; retain only supported schema types. No invented testimonials or ratings.
- Keep canonical HTTPS origin independent of untrusted Host headers. Include only published eligible content in the XML sitemap and localized alternates. Redirects need collision, cycle, private-path and open-redirect denial; imported URLs must be reviewed.
- Search indexing and supported training-crawler preferences are distinct where providers document a distinction. Keep the global indexing gate and conservative defaults; preview actual robots.txt. Robots is a voluntary crawler protocol, not access control; no universal training opt-out or removal guarantee.
- Editorial checks: headings, missing descriptions, image alt text, broken internal links and optional internal link candidates. Suggestions are reviewed, never silently inserted; local analysis works without AI. External links are not fetched by default.
- AI Search/GEO/AEO means improving accessible, well-structured, accurate and independently comprehensible content, not guaranteeing search placement or inclusion in model answers.

## Open content interfaces and document workflows

#137 and #138 are product proposals, not available integrations. Define a stable, versioned, documented content API before introducing external writes. Use the same authorization and domain use cases for UI, API and MCP. A grant intersects client scopes, user role, allowed objects and operation; no token can broaden user rights. OAuth/PKCE and revocable expiring credentials require threat-model and interoperability validation. Keep tokens out of logs and backups that expose them. Rate limit and use bounded requests. Never expose private draft or admin data on a public read endpoint.

Suggested initial external operations: read/search granted content; fetch a revision; create/update a draft with optimistic conflict check; request human review; retrieve safe status. Separate media and schema scopes later. No default external publish, deletion, user/settings changes, plugin installation or arbitrary code. Optional MCP is disabled until configured and tested; approval is human and tied to the exact revision. External data and AI output are untrusted. No mandatory external service or persistent worker.

Import Markdown and DOCX through a bounded, loss-aware conversion into native draft blocks/fields, preview the conversion and report unsupported parts. Do not execute macros/embedded scripts, follow remote references automatically or silently publish. Google Docs is an optional later provider adapter using minimum user-authorized scopes; local import/export remains usable with no cloud account. Do not promise live synchronized collaboration or provider compatibility before testing.

Example editorial journey: author drafts in an external document or local editor, imports or saves a native draft, reviews structure/link suggestions, requests approval, publisher previews and explicitly publishes. DUSK remains the source of truth for live content; repeat imports cannot silently overwrite published revisions. Provide export and clear loss reporting. External AI may prepare suggestions only with consent and the relevant grant; product workflows do not require AI.

## Requirement register and evidence

"Present" means implemented in the inspected developer-preview baseline, not production release acceptance. "Partial" means a foundation exists but requested scope is not complete. Priorities and relative effort are estimates subject to pilot and maintainer review.

| Requirement | Baseline / status | Priority / effort | Issue / acceptance |
| --- | --- | --- | --- |
| R-01 core quality/security and supported dependencies | In progress; audit PRs open | P0 / L | #125: reviewed measured SQL, architecture, diagnostics and framework lifecycle |
| R-02 install/upgrade/recover on ordinary compatible hosts | Partial; developer-preview evidence, final hosting gate open | P0 / L | #127, roadmap M7/M8: browser/panel only, recovery and signed release gates |
| R-03 native publishing, revisions, private preview, blocks | Present / M6 still open | P0 / L | #108: roundtrip, permissions, accessible preview and builder |
| R-04 supported WordPress import with route/media loss report | Partial; WXR draft import present | P0 / L | #108, #132: fixtures, reviewed mapping, rollback, private media |
| R-05 SSR, baseline SEO, canonical, sitemap, hreflang, Open Graph | Present with scope limits; WebPage/Article microdata | P1 / M | #135: preserve existing features, JS-off tests, semantic regression |
| R-06 business profile and typed schema, crawler preferences, redirects | Partial/planned; basic site identity and global indexing present | P1/P2 / L | #135: validated public facts, exact robots rules, safe redirects |
| R-07 structured fields and protected editorial/design roles | Partial; pages/posts and owner/delegated admin, no general schema UI | P1/P2 / L | #136: role-denial tests, field migrations, protected layout edits |
| R-08 revision-based review, comments, scheduling | Proposed | P2 / L | #136: exact revision approval, privacy and verified scheduler |
| R-09 external API and optional MCP | Proposed; private admin routes are not a supported external API | P2 / L | #137: scoped draft operations, revocation, conflict and review tests |
| R-10 Markdown/DOCX/Google Docs | Proposed | P2 / M-L | #138: safe draft conversion, loss report, optional provider grants |
| R-11 pilot adoption | Proposed | P1 / M | #127: consenting independent users, measurable task outcomes |
| R-12 extension distribution / enhanced isolation | Partial; M4 accepted preview, M7 distribution and #6 research open | P0 for release gates / L | M7/M8, #6: signed updates, rollback, explicit trust model |

## Delivery sequencing and release scope

1. Do not interrupt existing work. Finish #125 and #108, resolve current PR dependencies and acceptance checks. #127 remains the release coordinator.
2. Extend the native authoring and SEO foundation with the smallest pilot-relevant slices from #135 and #136. Use existing primitives; avoid new modules merely for naming.
3. Test willing pilot users on actual tasks: install/upgrade/restore, migrate supported WordPress content, edit a service without layout changes, publish and find a revision, verify structured output. Record time, success, failures, support required and repeat use. Do not treat feedback as promised market demand.
4. Stabilize M7 distribution and M8 release gates. Additional integrations/custom types/workflow features are candidates, not automatic v1 blockers; promote only with reviewed scope and evidence. Keep #137/#138 optional and staged after shared permissions/revision contracts. Commerce, universal legacy compatibility, arbitrary-code sandboxing and cloud services are not baseline requirements.

## Product quality gates

Maintain EN/DE user interface and English technical docs; international-ready localization, keyboard operation and Light/Dark/System consistency. Use actual accessible workflows, no placeholders. Require supported PHP and database matrix, secure setup, update, backup/restore, public/private access, cache invalidation, compatibility and independent review before claims. Preserve audit history and licenses. No production deployment or release authorization from this document.

See [community feedback](COMMUNITY_FEEDBACK.md), [reference analysis](COMPETITIVE_ANALYSIS.md), [roadmap](../../ROADMAP.md), [#127](https://github.com/Brinkhagen/dusk-cms/issues/127) and [#125](https://github.com/Brinkhagen/dusk-cms/issues/125).
