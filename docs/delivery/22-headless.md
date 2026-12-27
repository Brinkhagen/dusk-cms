# Step 22 — Headless and static export

Planned, not authorization or evidence.

## Entry conditions

19; stable API. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Developer consumes published content in external frontend.

## Implementation scope

Documented API client examples, webhook signing and retries, optional static export with loss report.

## Acceptance criteria

- [ ] Published-only data, replay denial, export works offline for supported features, explicit dynamic limits.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Mandatory Node runtime.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Use published-only versioned content contract, optional signed webhooks with durable retry and replay handling, static export manifest and explicit dynamic feature loss report. Test offline output, route mapping, inaccessible private content and external frontend examples. No mandatory Node server.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/api-integrations.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
