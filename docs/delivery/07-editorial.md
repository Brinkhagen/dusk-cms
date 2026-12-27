# Step 07 — Editorial roles and review

Planned, not authorization or evidence.

## Entry conditions

06. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Author edits protected content and reviewer approves exact revision.

## Implementation scope

Separate designer/content grants, submit/request changes/approve/publish, audit, conflict and scheduled revision model.

## Acceptance criteria

- [ ] Author cannot publish/design; stale approval invalidated; previous live revision remains; due job idempotency and missed-run visibility.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Real-time collaboration and external clients.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Separate author, reviewer, publisher and designer privileges. Bind approval to exact content/layout/schema revision. Test edit-after-approval, unauthorized publish/layout, stale approval, scheduling timezone/DST, cancellation, missed scheduler and idempotent retry. Keep existing live snapshot until atomic publication.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/content-design.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
