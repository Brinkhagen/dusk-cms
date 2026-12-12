# Step 02 — Browser installer

Planned, not authorization or evidence.

## Entry conditions

01. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner installs a fresh site through panel and browser.

## Implementation scope

Preflight, setup secret, DB migration lock, single owner transaction, private configuration, resume and clean completion.

## Acceptance criteria

- [ ] Concurrent setup creates one owner; replay/HTTP/private path denied; interrupted install recovers; panel-only representative fixture.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Public unrestricted setup, updates, sample content.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.
