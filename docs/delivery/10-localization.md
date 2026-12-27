# Step 10 — Languages and internationalization

Planned, not authorization or evidence.

## Entry conditions

09. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Editor publishes independent DE/EN translations.

## Implementation scope

BCP47 locales, translation relation, localized routes, hreflang, RTL logical CSS, date/time/plural catalogs.

## Acceptance criteria

- [ ] Draft translation invisible; no mixed strings; locale route conflicts and fallback tested; RTL and long labels verified.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Machine translation service.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Separate UI locale and content locale, BCP47 validation, explicit fallback, stable localized route, hreflang, independent draft/live pointers. Test locale collision, unpublished translation denial, plural/date/number formats, long labels, RTL logical CSS and keyboard. No forced translation provider.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/content-design.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
