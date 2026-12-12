# Step 01 — Engineering foundation

Planned, not authorization or evidence.

## Entry conditions

None; baseline reviewed and owner authorizes. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

A fresh checkout builds a minimal branded entry with real DB readiness.

## Implementation scope

Resolve supported patch locks; module dependency checks, CI, package layout, local DB fixtures, branded DE/EN entry, safe readiness and disk preflight.

## Acceptance criteria

- [ ] Both DBs build and respond; outage fails readiness and recovers; no private exposure; actual responsive light/dark browser evidence; exact CI head.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Installer, identity, future navigation; no live deployment until isolated target authorized.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.
