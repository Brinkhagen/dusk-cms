# Step 24 — Commerce catalog and checkout

Planned, not authorization or evidence.

## Entry conditions

19; independent scope approval. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Merchant creates products and completes a test order.

## Implementation scope

Exact money, stock, cart, order state, checkout, tax/shipping jurisdiction configuration, provider tokenized test payments and refund path.

## Acceptance criteria

- [ ] No duplicate charge/order, inventory consistency, webhook replay denial, reconciliation; legal/provider review before live sales.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Live payment activation, regulated markets without verification.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.
