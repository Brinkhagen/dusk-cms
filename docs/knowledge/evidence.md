# Repository evidence and historical regression seeds

Inventory baseline: [fe3e111](https://github.com/Brinkhagen/dusk-cms/commit/fe3e11144b2c568171b4107ebfa2419ce111a3d0) on next; all 26 steps NOT_STARTED, planning only, 67 recursive tree entries, no application manifest/lock/CI or runtime implementation in this baseline. Canonical documents are [product](../PRODUCT.md), [concept](../CONCEPT.md), [architecture](../ARCHITECTURE.md), [design](../../DESIGN.md), [decision record](../decisions/FOUNDATION.md), [roadmap](../ROADMAP.md) and specs under ../spec. Old default main at [40ef190](https://github.com/Brinkhagen/dusk-cms/commit/40ef190c96b897e70dc97883b6b73dec89b65930) has application files and different historical dependency floors: its composer/package manifests are reference only, not current Next lockfiles. Reviewed selected historical code and PRs, not an exhaustive security audit of the archived application.

| Historical source | Lesson / regression seed | Scope |
|---|---|---|
| [#126](https://github.com/Brinkhagen/dusk-cms/pull/126), [#130](https://github.com/Brinkhagen/dusk-cms/pull/130) | Bound list/projection queries; one historical 100k MariaDB case reportedly improved p95 ~11991 to ~188 ms; mixed workloads, no generalized speedup. | Step 06/12; repeat comparable seeded workloads on Next. |
| [#131](https://github.com/Brinkhagen/dusk-cms/pull/131) | Diagnostic redaction; seed secret-bearing logs/error messages and assert no leak. | All steps/19. |
| [#132](https://github.com/Brinkhagen/dusk-cms/pull/132) | WXR featured-image relation binding; exact source attachment mapping and missing-media report. | 15. |
| [#133](https://github.com/Brinkhagen/dusk-cms/pull/133), [#134](https://github.com/Brinkhagen/dusk-cms/pull/134) | Framework patch vs major; historical Symfony 8 native-session configuration experiment caused fail-closed installer. Verify effective session configuration on exact SAPI; preserve fail-closed behavior. | 01–03/17. |
| Historical PrivateHttpsSession, PublicHtmlCache and WordPressAssessment | Effective secure cookies; bounded cache entries and generation; bounded XML and unsupported-content reporting. Do not copy code by default. | 02/03/12/15. |

No historic passing tests or deployment are accepted for Next. No provider certified and no authorized isolated Next target evidenced. Public-safe Azure DEV/DEMO context is owner-supplied, not independently probed; see [hosting](identity-hosting.md). Exact dependency resolution, provider access, pilot and independent review remain open; see ROADMAP.
