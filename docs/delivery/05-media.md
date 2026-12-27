# Step 05 — Media library

Planned, not authorization or evidence.

## Entry conditions

04. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Editor uploads and selects images safely.

## Implementation scope

Private immutable assets, verified MIME/decode, variants, alt text, usage tracking, quota and picker.

## Acceptance criteria

- [ ] Reject executable/oversized/corrupt files; replacement preserves references; public published variants only; accessible picker.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Remote import, video processing.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Media: streaming upload, MIME and decode validation, byte/pixel quota, generated immutable storage keys, private originals and permitted public variants; bounded derivative jobs. Test executable disguise, decompression abuse, invalid dimensions, replacement preserving prior references, failed DB write and orphan reconciliation. Accessible picker and localized alt text.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record exact revision, actual test outcome and remaining evidence in the roadmap.

Engineering research: [step-specific patterns and regression tests](../knowledge/media-transfer.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
