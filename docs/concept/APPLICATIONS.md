# Product portfolio

All first-party core capabilities free. Core safety cannot be disabled. Bundled modules load assets and work only when needed. Names are conceptual; no empty navigation entries.

| Area | Scope and workflow | Boundary |
|---|---|---|
| Core | install, settings, identity, roles, media, content, routes, themes, revisions | mandatory |
| Publishing | pages/posts, typed fields, collections, taxonomy, review, scheduling, preview | v1 |
| Builder | visual layout, reusable blocks, responsive preview, global styles, protected slots, template versioning | v1; no arbitrary script |
| SEO | metadata, canonical, sitemap, structured business data, redirects, crawler policy | v1; no ranking guarantee |
| Languages | admin locale, content translation, hreflang, RTL, independent drafts | v1 |
| Forms | form builder, validation, spam controls, submissions, retention, SMTP notification | v1 |
| Search & performance | search projections, cache invalidation, image variants, diagnostics | v1 |
| Security | access, MFA, audit, integrity, health, abuse limits | v1 |
| Backup | encrypted full site snapshot, verify, restore, portable exports, retention | v1 |
| Converter | WordPress WXR and reviewed media/route mapping, loss report, rollback | v1; no universal theme/plugin compatibility |
| API | public read and scoped draft operations, webhooks later | v1 |
| Extension SDK | declarative packages, reviewed trusted code, compatible lifecycle | v1 basic; broader ecosystem later |
| Marketplace | optional separate catalog, publisher/review, signing/revocation | later |
| Connect | external editorial clients, Markdown/DOCX, optional MCP and provider adapters | later, draft-first |
| Agency tools | versioned config promotion, multisite management, roles across sites | later; no forced central service |
| Commerce | products, stock, cart, checkout, orders, tax, shipping, payments, refunds | later; jurisdiction/payment-specific verification |
| Legacy runtime | compatibility research with actual isolation | optional later; no core dependency |
| Static/headless | static exports and external frontends | later expansion beyond v1 read API |

Commerce uses exact minor currency units, idempotent provider webhooks, explicit order/payment state, no card storage; legal/tax and provider scope separate. Marketplace failure must not stop published sites. No premium gating of first-party functionality.
