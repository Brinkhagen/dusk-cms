# Step 13 — Content API

Planned, not authorization or evidence.

## Entry conditions

12. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Authorized client reads public content and edits granted drafts.

## Implementation scope

OpenAPI contracts, public projection, scoped revocable tokens, ETags, idempotency, rate limits and errors.

## Acceptance criteria

- [ ] Negative object/scope tests; revoked token denied; stale writes fail; no external default publish; contract tests.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

MCP and OAuth provider adapters.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

OpenAPI 3.1 with request/response/error examples and contract tests, public-only projection, scoped hashed expiring tokens, revocation, per-object checks, bounded pagination, rate limits, ETag/If-Match and idempotency. Test cross-scope denial, stale writes and retry conflict. No default external publish.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/api-integrations.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
