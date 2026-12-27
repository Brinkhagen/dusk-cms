# Step 17 — Signed release and updates

Planned, not authorization or evidence.

## Entry conditions

16. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner verifies, upgrades and recovers a signed package.

## Implementation scope

Trust root, signature/digest/expiry, anti-rollback, key rotation/revocation, preflight, maintenance lock and manual panel fallback.

## Acceptance criteria

- [ ] Tampered/expired/replayed package denied; interrupted DDL recovery; prior supported version upgrade and restore; exact artifact evidence.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Automatic production deployment and marketplace.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Review maintained signed-update implementation and TUF threat model. Verify independent trust root, digest/length, expiry, version monotonicity, revocation and key rotation; bounded extraction. Test tampered, expired and replayed artifacts; failed migration recovery, panel-only manual path and prior version upgrade. Do not equate code rollback with DB restore.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/maintenance-ecosystem.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
