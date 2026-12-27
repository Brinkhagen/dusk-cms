# Step 16 — Backup and recovery

Planned, not authorization or evidence.

## Entry conditions

15. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner verifies and restores a complete supported site.

## Implementation scope

Encrypted versioned DB/media/config snapshot, recovery key, preflight, schedule/retention, pre-restore recovery point.

## Acceptance criteria

- [ ] Wrong key/corruption denied; interruption and restore tested; RPO/RTO measured; no data loss in documented fixture.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Remote storage credentials without authorization.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Define version-bound snapshot manifest, schema, content, config, media and recovery key boundary. Verify encrypted package and reference integrity; stage restore, pre-restore snapshot, maintenance lock and durable recovery state. Test wrong key, corrupted archive, interrupted restore, disk exhaustion and measured RPO/RTO. Explicitly document exclusions and full-site recovery scope.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/maintenance-ecosystem.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
