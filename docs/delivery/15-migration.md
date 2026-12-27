# Step 15 — WordPress migration

Planned, not authorization or evidence.

## Entry conditions

14. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Agency migrates a supported small site without losing known routes.

## Implementation scope

WXR assessment, reviewed drafts, media mapping with SSRF controls, redirects, unsupported blocks report, checkpoint and rollback.

## Acceptance criteria

- [ ] Fixture roundtrip, duplicate retry safe, malformed archive denied, private draft/media protected; explicit loss report and URL verification.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Universal plugin/theme replication, legacy PHP runtime.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

WXR fixtures cover pages/posts, locales, taxonomy, supported media, legacy layouts/shortcodes and duplicate IDs. Remote fetch off by default; opt-in fetch subject to SSRF controls and quota. Review route map, loss report and draft batch before publish. Test retry/checkpoint, malformed XML/archives, conflict, rollback and supported URL preservation. No parity claims.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/media-transfer.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
