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

## Implementation contract and verification detail

Production package: resolve Composer against PHP 8.3 platform, verify actual supported runtime patches and DB engines; separate tooling floor. Pin CI Actions and image digests, lock dependencies, enforce module dependency graph. Measure baseline cold/warm readiness, disk/memory. Document configuration schema, fresh checkout commands and artifact digest. Tests: unavailable database, missing extension, invalid configuration, private path denial and build reproducibility. No future module scaffolding.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/technology-stack.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
