# Step 23 — Editorial integrations

Planned, not authorization or evidence.

## Entry conditions

19; stable API and authorization. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Author imports documents or grants external draft access.

## Implementation scope

Markdown/DOCX safe conversion, optional OAuth/PKCE and MCP adapter, explicit draft-only scopes, provider-neutral contracts.

## Acceptance criteria

- [ ] Macro/remote ref denied, revocation, exact draft review and loss report, no external default publish.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

Mandatory AI/cloud or live collaborative sync.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Document parsers must reject macros/executable content and remote references by default. Import as reviewed drafts with loss report; provider-neutral scoped grant and revocation, OAuth/PKCE when needed, optional MCP adapter. Test stale revision, forbidden publication, malformed documents and no cloud or AI requirement.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/api-integrations.md), [document import](../knowledge/media-transfer.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
