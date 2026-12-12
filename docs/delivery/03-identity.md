# Step 03 — Identity and access

Planned, not authorization or evidence.

## Entry conditions

02. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner signs in and manages authorized users.

## Implementation scope

Sessions, password hashing, rate limit, MFA/recovery, roles, revocation and audit; real account screens.

## Acceptance criteria

- [ ] CSRF, enumeration, privilege escalation and stale session denied; recovery verified; accessible DE/EN sign-in.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

External OAuth and editorial workflow.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.
