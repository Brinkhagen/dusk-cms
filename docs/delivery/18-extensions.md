# Step 18 — Native extension lifecycle

Planned, not authorization or evidence.

## Entry conditions

17. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner installs a restricted native extension and theme package.

## Implementation scope

Versioned manifest, dependency/capability check, declarative rendering, trusted PHP separate reviewed fingerprint approval, uninstall/recovery.

## Acceptance criteria

- [ ] Denied capability, modified archive, version conflict and unsafe upload rejected; uninstall preserves content; no false sandbox claim.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Public marketplace and OS-isolated legacy execution.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Define versioned manifest, dependency graph, declarative capabilities and compatibility. Reject executable uploads in restricted mode; separate reviewed trusted PHP exact fingerprint approval. Test archive abuse, unauthorized activation, denied capabilities, dependency conflict, uninstall data preservation and failure recovery. Trusted PHP is not sandboxed.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/maintenance-ecosystem.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
