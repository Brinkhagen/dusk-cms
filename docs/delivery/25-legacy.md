# Step 25 — Legacy compatibility research

Planned, not authorization or evidence.

## Entry conditions

19; enhanced hosting isolation proven. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Evaluate supported legacy behaviors in isolated fixture.

Supplementary feasibility blueprint: [Legacy runtime](../ecosystem/legacy-runtime.md), [verification](../ecosystem/verification.md) and [converter research](../ecosystem/converter.md). Actual WordPress sidecar is a proposed feasibility approach, not accepted architecture or authorization for a converter service.

## Implementation scope

Define compatibility matrix, separate process/credentials, differential tests, explicit opt-in.

## Acceptance criteria

- [ ] No cross-boundary access, unsupported functions fail closed, no core dependency; publish limits.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Universal WordPress runtime compatibility.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Define compatibility target matrix, actual separate execution identity/process and constrained filesystem/network/DB privileges before executing legacy code. Differential test fixtures, explicit unsupported operations and escape tests. No in-process PHP sandbox claim or required legacy runtime.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.
