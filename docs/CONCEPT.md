# Product and system blueprint

Greenfield baseline, 2026-12-12. This handbook specifies the new product, not implemented functionality.

| Canonical area | Document |
|---|---|
| Product and release boundaries | [PRODUCT](PRODUCT.md) |
| Full portfolio | [Applications](concept/APPLICATIONS.md) |
| Workflows and screens | [Experience](concept/EXPERIENCE.md) |
| Evidence and market | [Research](research/REFERENCE-ANALYSIS.md) |
| Technology and module structure | [Architecture](ARCHITECTURE.md), [decisions](decisions/FOUNDATION.md) |
| Data invariants | [Data model](spec/DATA-MODEL.md) |
| API contracts | [API](spec/API.md) |
| Trust and distribution | [Security](spec/SECURITY.md) |
| Installation and runtime | [Hosting](spec/HOSTING.md) |
| UX and brand | [Design](../DESIGN.md), [brand](../design/brand/README.md) |
| Operations and quality | [Quality and deployment](spec/QUALITY-AND-DEPLOYMENT.md) |
| Sequence and status | [Roadmap](ROADMAP.md), [delivery](delivery/README.md) |

One site, one content authority, multiple authorized views: public SSR, editorial workspace, visual design workspace and optional external clients. Marketplace is independent and optional. Core must work offline after installation, without external services. Site owner controls content, code deployment, access and recovery. Later multi-site and commerce are bounded product tracks, not prerequisites.

History: old main at 40ef190c96b897e70dc97883b6b73dec89b65930; archive branch preserves its complete tree and ancestry. Historical community research is retained in research/historical; current requirements supersede its old milestone references. Do not confuse historical screenshots or tests with Next evidence. Decisions are normative starting points; exact dependency locks and practical proof follow authorized implementation. No inherited application code.

## Detailed baseline supplements

[User problems](research/USER-PROBLEMS.md) · [Hosting evidence](research/HOSTING-EVIDENCE.md) · [Technology review](decisions/REVIEW-2026-12-12.md) · [Screen catalog](spec/SCREEN-CATALOG.md) · [Domain invariants](spec/DOMAIN-INVARIANTS.md) · [Release gates](spec/RELEASE-GATES.md)
