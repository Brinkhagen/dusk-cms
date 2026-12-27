# Step 08 — Themes and navigation

Planned, not authorization or evidence.

## Entry conditions

07. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Designer configures a native theme and reusable layout safely.

## Implementation scope

Template versions, slots, navigation, global styles, preview and rollback, versioned config export.

## Acceptance criteria

- [ ] Theme switch preserves routes/content; slot restrictions; impact preview; keyboard/mobile navigation; fallback recovery.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Third-party executable themes and marketplace.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Versioned template/layout and design tokens, navigation with cycle prevention, explicit activation and fallback. Test slot compatibility, template impact preview, theme change preserving URLs/content/media and restore of prior version. First-party default theme only, no executable uploaded theme trust.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/content-design.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
