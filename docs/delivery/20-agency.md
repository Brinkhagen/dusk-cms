# Step 20 — Agency configuration and management

Planned, not authorization or evidence.

## Entry conditions

19; separate authorization. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Agency promotes reviewed schema/layout without replacing live content.

## Implementation scope

Versioned config diff/apply, environment mapping, drift checks, optional independent site inventory.

## Acceptance criteria

- [ ] No content overwrite; conflict preview; rollback and permissions tested; no central dependency.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Shared multisite database and marketplace.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Separate schema/layout/config promotion from customer content. Use stable UUIDs and versioned manifest, preview diff and impact, dry-run, drift detection and rollback. Test conflict, missing reference, unauthorized change and no content overwrite. Optional site inventory never becomes core dependency.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/quality-later.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
