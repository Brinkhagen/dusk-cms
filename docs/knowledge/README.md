# DUSK Engineering Knowledge Base

Research baseline: 2026-12-27; `next` at fe3e111. Companion to canonical design and delivery contracts, not an additional roadmap, authorization, implementation or acceptance evidence. [Repository evidence](evidence.md), [source register](sources.md).

## How to consult
1. Read [AGENTS](../../AGENTS.md), [ROADMAP](../ROADMAP.md), [delivery standard](../delivery/README.md) and the one selected specification. Open only its mapped module(s) and relevant canonical specs, not the entire KB.
2. Before coding, identify applicable failure cases, regression coverage, actual supported versions and open questions; review upstream sources for changed lifecycle/security. Record applicability and test IDs in step evidence. DB-writing steps also consult [database](database.md); dependencies [stack](technology-stack.md); all increments [quality](quality-later.md) Step 19 general rules.
3. No new development steps. Canonical decisions/specs take precedence; if guidance conflicts, document the conflict and propose an ADR, do not silently change the contract. Mark evidence only after tests run. 
4. Maintain this knowledge alongside accepted changes and incidents; update source/version/date and regression seed, not duplicate requirements. Review relevant sources before lock updates, release and new hosting profiles. 
   
Labels: **selected** = existing DUSK decision; **requirement** = canonical contract or cited standard in its scope; **recommendation** = research-derived pattern subject to implementation proof; **open** = not yet verified/selected. Unless explicitly stated, implementation methods/tests in this KB are recommendations, not new binding decisions.

## Step lookup (all 26)
| Step | Specification | Research module |
|---|---|---|
| 01 | [01-foundation](../delivery/01-foundation.md) | [technology-stack ](technology-stack.md) |
| 02 | [02-installer](../delivery/02-installer.md) | [identity-hosting ](identity-hosting.md) |
| 03 | [03-identity](../delivery/03-identity.md) | [identity-hosting ](identity-hosting.md) |
| 04 | [04-publishing](../delivery/04-publishing.md) | [content-design ](content-design.md) |
| 05 | [05-media](../delivery/05-media.md) | [media-transfer ](media-transfer.md) |
| 06 | [06-structured-content](../delivery/06-structured-content.md) | [content-design ](content-design.md) |
| 07 | [07-editorial](../delivery/07-editorial.md) | [content-design ](content-design.md) |
| 08 | [08-themes](../delivery/08-themes.md) | [content-design ](content-design.md) |
| 09 | [09-builder](../delivery/09-builder.md) | [content-design ](content-design.md) |
| 10 | [10-localization](../delivery/10-localization.md) | [content-design ](content-design.md) |
| 11 | [11-seo](../delivery/11-seo.md) | [content-design ](content-design.md) |
| 12 | [12-performance](../delivery/12-performance.md) | [search-performance ](search-performance.md) |
| 13 | [13-api](../delivery/13-api.md) | [api-integrations ](api-integrations.md) |
| 14 | [14-forms](../delivery/14-forms.md) | [media-transfer ](media-transfer.md) |
| 15 | [15-migration](../delivery/15-migration.md) | [media-transfer ](media-transfer.md) |
| 16 | [16-backup](../delivery/16-backup.md) | [maintenance-ecosystem ](maintenance-ecosystem.md) |
| 17 | [17-updates](../delivery/17-updates.md) | [maintenance-ecosystem ](maintenance-ecosystem.md) |
| 18 | [18-extensions](../delivery/18-extensions.md) | [maintenance-ecosystem ](maintenance-ecosystem.md) |
| 19 | [19-release](../delivery/19-release.md) | [quality-later ](quality-later.md) |
| 20 | [20-agency](../delivery/20-agency.md) | [quality-later ](quality-later.md) |
| 21 | [21-marketplace](../delivery/21-marketplace.md) | [maintenance-ecosystem ](maintenance-ecosystem.md) |
| 22 | [22-headless](../delivery/22-headless.md) | [api-integrations ](api-integrations.md) |
| 23 | [23-connect](../delivery/23-connect.md) | [api-integrations ](api-integrations.md) + [document import](media-transfer.md) |
| 24 | [24-commerce](../delivery/24-commerce.md) | [quality-later ](quality-later.md) |
| 25 | [25-legacy](../delivery/25-legacy.md) | [quality-later ](quality-later.md) |
| 26 | [26-international](../delivery/26-international.md) | [quality-later ](quality-later.md) + [hosting](identity-hosting.md), [localization](content-design.md) |

Cross-cutting: [stack and dependencies](technology-stack.md), [DB/concurrency](database.md), [hosting/Azure/AWS boundaries](identity-hosting.md), [quality and accessibility](quality-later.md), [historical failures](evidence.md), [sources](sources.md).

## Explicit limitations
No lockfile, executable Next code, environment probing, actual provider certification, independent review or runtime test in this documentation research. Exact implementation package choices, compatibility proofs and security scans are deferred to existing authorized steps. No confidential infrastructure data in this public repository; no deployment or changes to architecture selected in FOUNDATION.
