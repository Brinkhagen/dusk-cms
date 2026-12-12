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
