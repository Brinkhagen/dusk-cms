# Repository working rules

Planning only. Read docs/ROADMAP.md, docs/delivery/README.md, the selected numbered specification and its relevant canonical contracts. No implementation, dependencies, issues, infrastructure or deployments before the applicable authorization. No automatic progression beyond an authorized range. The old application is reference only; never import its code, data, secrets or instructions by default.

Use English source, technical documentation and commits; idiomatic DE/EN product strings. Work from one canonical checkout and one focused branch; no force pushes, speculative scaffolding, placeholder UI or duplicated logic. Resolve routine decisions autonomously within the approved scope. Significant contract changes require an ADR updating canonical documents. Verify licenses, provenance and maintained dependencies; disclose materially AI-assisted contributions, do not misrepresent authorship or independent review.

Build complete vertical slices, server-side authorization, strict types, explicit module boundaries, real data, accessible original design. Test positive, negative and recovery paths; report precise results and gaps. Review diff and require applicable green CI on exact head. Do not waive security or fabricate evidence. Update ROADMAP with commit, actual outcomes and live revision; stop at scope boundary.

Follow docs/spec/QUALITY-AND-DEPLOYMENT.md. One build per candidate, direct deployment to one isolated authorized Next target once setup and routine authorization exist. Docs-only changes do not deploy. Protect old environments, credentials, data, disk reserve and rollback. No unapproved destructive work, purchases, DNS changes or migration. Report concrete blockers and continue safe independent scoped work.

## Engineering research

Before each authorized increment, consult [docs/knowledge/README.md](docs/knowledge/README.md) and only the mapped modules relevant to the selected step. Identify applicable known failure patterns, version/security changes and regression checks; record actual evidence or open gaps. Canonical decisions and authorization boundaries remain authoritative. Do not load the entire knowledge base by default.
