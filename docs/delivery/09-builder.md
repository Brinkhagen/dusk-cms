# Step 09 — Visual builder

Planned, not authorization or evidence.

## Entry conditions

08. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Designer edits and publishes responsive layout.

## Implementation scope

Accessible block primitives, drag/keyboard ordering, undo/redo, responsive preview, copied vs shared components, versioned schema and safe rendering.

## Acceptance criteria

- [ ] Pointer/keyboard equivalent; saved roundtrip; no layout change by author; shared impact explicit; preview private; no unsafe script.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Arbitrary JS/CSS execution, third-party builders.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Evaluate maintained editor primitives (document model, accessibility, licensing, bundle, SSR safety) and record choice. Structure tree/canvas/inspector; keyboard reorder equivalent to drag, focus restore, undo/redo, responsive preview, bounded document depth, conflict-safe save. Test serialized roundtrip, shared component impact, unsafe markup rejection and mobile content editing.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/content-design.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
