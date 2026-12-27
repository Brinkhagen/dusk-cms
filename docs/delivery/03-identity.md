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

## Implementation contract and verification detail

Implement stable capability identifiers and delegation ceiling from domain contracts. Session regeneration/revocation, Argon2id cost calibration, MFA enrollment/recovery, hashed one-time codes, rate limit and generic errors. Test cross-object denial, stale sessions, privilege escalation and secret-free logs. Define owner recovery without requiring cloud or SMTP; no silent bypass.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/identity-hosting.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
