# Step 12 — Search and performance

Planned, not authorization or evidence.

## Entry conditions

11. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Visitor searches and receives fast correct pages.

## Implementation scope

Published search projection, cache keys/invalidation, responsive images, diagnostics and benchmark fixture.

## Acceptance criteria

- [ ] No private content search/cache; publication invalidates; p95 and memory recorded; bounded pagination; equivalent benchmark methodology.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Mandatory Redis, external search service.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Reference fixture and budgets from quality contract. Measure cold/warm p95, queries, query plans, peak memory, asset bytes and errors under concurrent publish/read. Search projection contains only live eligible revisions. Test cache generation, stale invalidation, private/session bypass, bounded rebuild and no Redis dependency.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/search-performance.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
