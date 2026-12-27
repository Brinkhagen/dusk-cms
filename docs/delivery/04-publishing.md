# Step 04 — Pages and publication

Planned, not authorization or evidence.

## Entry conditions

03. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner creates, previews and publishes a real page/post.

## Implementation scope

Content type and immutable revisions, locale base, draft/live pointers, route reservation, Twig default theme, trash, optimistic save.

## Acceptance criteria

- [ ] Draft private, live revision persists until publish; conflict handled; restore draft; canonical route and cache boundary tested.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Rich builder, custom fields, search.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Define page/post schema and immutable revision transaction. Test create, edit, publish, private preview, restore, trash and canonical collision; stale saves return conflict without lost input. Public projection and private routes use separate cache policies; real SSR theme and empty dashboard state. Measure first-publish journey.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/content-design.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
