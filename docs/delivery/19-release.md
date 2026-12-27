# Step 19 — Stable CMS release gate

Planned, not authorization or evidence.

## Entry conditions

18. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Representative owners and agencies complete real publishing/migration/recovery.

## Implementation scope

Provider matrix, independent security review, ASVS mapping, accessibility, pilot tasks, release documentation, support policy and signed package.

## Acceptance criteria

- [ ] All release-blocking criteria evidenced, no critical/high exploitable findings, actual panel install/update/restore, measured budgets and pilot results; owner release approval.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Future modules and automatic production cutover.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Require documented independent security review, mapped ASVS controls, actual representative provider panel install/update/restore, pilot task results, accessibility and performance evidence, supported version policy and explicit owner release approval. Verify signed ZIP and clean installation from published bytes, not source alone. All unresolved critical/high exploitable findings block stable release.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/quality-later.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
