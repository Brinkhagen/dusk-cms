# Step 06 — Structured content

Planned, not authorization or evidence.

## Entry conditions

05. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner defines a collection and edits typed items.

## Implementation scope

Versioned fields, text/number/date/reference/media validation, taxonomy, collection list, schema migration preview.

## Acceptance criteria

- [ ] Invalid types and dangling refs rejected; schema change preserves old revisions; searchable projections and bounded lists.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Arbitrary workflow engine and custom scripts.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Versioned field definitions and type-specific validation, stable field IDs, schema compatibility preview, bounded typed projections; no arbitrary executable fields. Test required fields, number/date/reference validation, reference deletion, schema changes preserving revisions, pagination and filter index plans. Start with one real collection workflow.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/content-design.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
