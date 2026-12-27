# Step 14 — Forms and portable content

Planned, not authorization or evidence.

## Entry conditions

13. Owner authorizes this increment; read current ROADMAP and shared delivery standard.

## Objective

Owner publishes a form and exports/imports native content.

## Implementation scope

Validated fields, submissions, spam/retention, SMTP optional; versioned JSON/media manifest, Markdown when lossless, dry run.

## Acceptance criteria

- [ ] Submission authorization, deletion/retention, retry safe notifications; native roundtrip preserves IDs/refs or maps explicitly; no secrets exported.
- [ ] Relevant positive/negative integration, security and recovery tests on exact commit; no unresolved scoped release blocker.
- [ ] Actual applicable UI in DE/EN, light/dark, keyboard and representative mobile/desktop; evidence recorded, not mockups.
- [ ] Reviewed diff, applicable CI, documented contracts and recovery; authorized runtime changes delivered once to isolated Next target and checked in browser, or precise live blocker recorded.

## Out of scope

External CRM, live document sync.

## References and handoff

[Delivery standard](README.md), [product](../PRODUCT.md), [architecture](../ARCHITECTURE.md), [quality](../spec/QUALITY-AND-DEPLOYMENT.md), [security](../spec/SECURITY.md), [design](../../DESIGN.md). Update [ROADMAP](../ROADMAP.md) with actual commit, evidence and remaining gaps. Stop at scope boundary.

## Implementation contract and verification detail

Forms: versioned field schema, validation, bounded submission, rate limit, explicit consent where needed, restricted listing/export, retention/delete and retry-safe optional SMTP. Transfer: versioned JSON/manifest and media digests, dry-run, unknown schema and loss report, rollback. Test native roundtrip, no credentials or private sessions exported.

Use [domain contracts](../spec/DOMAIN-INVARIANTS.md), [screen catalog](../spec/SCREEN-CATALOG.md) and [release gates](../spec/RELEASE-GATES.md). Record actual outcome at exact revision; retain unresolved evidence.

Engineering research: [step-specific patterns and regression tests](../knowledge/media-transfer.md); [lookup and consultation rules](../knowledge/README.md). Apply relevant checks within this step's scope; no new authorization or accepted evidence.
