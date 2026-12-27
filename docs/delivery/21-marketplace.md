# Step 21 — Marketplace and ecosystem

Planned, not authorization or evidence.

## Entry conditions

18; stable SDK and trust. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Publisher submits an optional verified package.

## Implementation scope

Separate catalog, publisher verification, review, signatures, revocation, compatibility and offline alternative.

## Acceptance criteria

- [ ] Catalog outage leaves sites working; invalid/revoked packages denied; no mandatory account for core.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Commercial marketplace services and arbitrary sandbox claims.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Separate optional catalog from site runtime. Define publisher identity, review, signed artifacts, compatibility metadata and revocation. Test catalog outage, invalid or revoked packages, dependency mismatch and offline installation. No forced cloud account or mandatory paid service.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/maintenance-ecosystem.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
