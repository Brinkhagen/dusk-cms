# DUSK CMS development roadmap

Public, milestone-based roadmap. No promised dates or unverified capabilities. Work proceeds in small reviewed changes, with evidence gates. A phase is complete only when its acceptance criteria are demonstrated.

| Milestone | Scope | Exit criteria |
| --- | --- | --- |
| M0 — Foundation | README, license, architecture, data/security model, design, contributor and agent rules | Documents published; risks tracked; repository guardrails and Codex environment verified before implementation |
| M1 — Engineering scaffold | PHP/Symfony, Composer lock, Docker, database matrix, React/TypeScript build, CI | Clean checkout builds; local/Codex/CI smoke tests; no secrets or unpinned dependency installation |
| M2 — Secure install and identity | ZIP layout, preflight, one-time setup, initial migrations, login, sessions, authorization | Clean install on representative host; takeover, CSRF, authorization and recovery tests |
| M3 — Publishing prototype | content types, pages/posts, draft/publish, revisions, routes, media, basic admin and theme | Installable developer preview; end-to-end publish and recovery workflows on both DBs |
| M4 — Native extension SDK | manifest, registration, theme API, restricted operations, trusted opt-in, lifecycle | Reference plugin and theme, capability-denial tests, failure recovery, documented contracts |
| M5 — Bundled essentials | security dashboard, performance, SEO, backup, localization, import/export | Real controls and restore drills; cache isolation; accessibility and benchmark baseline |
| M6 — Builder and WordPress import | structured visual editor, responsive preview, dry-run migration | Keyboard-accessible editor, roundtrip content, tested migration fixtures and reports |
| M7 — Distribution | signed release/update, optional marketplace, publisher/review flow | Verified metadata, key rotation/revocation and rollback/recovery; offline core |
| M8 — Public beta / v1 | quality gates, documentation, security review, support policy | No unresolved critical issues; reproducible install, upgrade, restore and benchmarks; transparent limitations |
| Future — Legacy / ecosystem | isolated Legacy, converter, advanced modules, commerce | Separately gated research and independent releases; verified compatibility per version |

M0 status: documentation baseline established; the [first foundation CI run](https://github.com/Brinkhagen/dusk-cms/actions/runs/47212719455) passed all three jobs (documentation, PHP 8.5 and PHP 8.6). Codex environment setup and repository security settings still require verification. No production release exists. Legacy experiments can run in parallel after the native interfaces and isolation design stabilize; they do not block a reliable native CMS.

M1.1 verification for [#2](https://github.com/Brinkhagen/dusk-cms/issues/2) passed in clean source copies on PHP 8.5.13 and 8.6.0. PHPUnit reported 6 tests and 27 assertions on each runtime. The production-only install returned HTTP 200 with `{"status":"ok"}` on both. See the [verification commands](docs/development.md#verification).

M1.2 verification for [#3](https://github.com/Brinkhagen/dusk-cms/issues/3) exercised the fixture migration and transactions on MariaDB 11.4.14 and MySQL 8.4.13. Both engines passed the local compatibility suite on PHP 8.5.13 and 8.6.0. The CLI failed safely when each database was stopped and succeeded after restart. HTTP liveness remained available during each outage. See the [development database guide](docs/development-database.md).

M1.3 adds the [#4](https://github.com/Brinkhagen/dusk-cms/issues/4) admin shell, appearance controls and static build. The shell does not yet expose site or account data. See the [admin verification commands](docs/development.md#administration-shell).

M2 verification for [#5](https://github.com/Brinkhagen/dusk-cms/issues/5) includes read-only database preflight and the developer ZIP on Apache with mod_php and PHP-FPM. The fixtures verify trusted test TLS, reject spoofed forwarding headers and check that private files stay outside the served root. The [representative Plesk acceptance record](docs/plesk-disposable-test.md#m2-acceptance-record-for-2026-12-05) records the protected developer installation and opens M3.

The M2 operator CLI creates an Argon2id-protected first owner on MariaDB 11.4 and MySQL 8.4. The database enforces a single initial owner and recovery reconciles only a committed transaction with the matching private attempt. Setup, replay denial, recovery and subsequent HTTP liveness were verified from clean source packages with production dependencies. The internal browser workflow uses the offline setup verifier, a one-time grant and private configuration staging. Local Chromium tests completed setup, owner sign-in and sign-out on both databases over loopback TLS. The public application router leaves setup disabled.

## M3 completion and M4 entry

M3 is complete as a developer preview. [PR #51](https://github.com/Brinkhagen/dusk-cms/pull/51) delivered structured content, publish-scoped media, revision preservation, site navigation and the default Twig theme. Its [application checks](https://github.com/Brinkhagen/dusk-cms/actions/runs/47927708208) verified the installable ZIP, Apache with mod_php and PHP-FPM, and the Chromium publish and recovery flows on MariaDB 11.4 and MySQL 8.4. The [database matrix](https://github.com/Brinkhagen/dusk-cms/actions/runs/47927708145) passed for both engines on PHP 8.5 and 8.6. The public development host serves a verified preview. The public installer remains disabled.

[PR #52](https://github.com/Brinkhagen/dusk-cms/pull/52) starts M4 with the manifest-driven bundled theme and the restricted reading-time reference extension. [PR #54](https://github.com/Brinkhagen/dusk-cms/pull/54) adds owner controls and recovery for that reference.

[PR #55](https://github.com/Brinkhagen/dusk-cms/pull/55) adds separately authorized registration, installation, activation, deactivation and removal of restricted declarative packages. [PR #56](https://github.com/Brinkhagen/dusk-cms/pull/56) demonstrates explicit approval and revocation of a fixed, reviewed PHP entry shipped in the build. The restricted theme reference uses the same package lifecycle and restores the default palette on deactivation. See the [extension preview contracts](docs/extensions.md) for capability checks, compatibility and recovery.

## M4 completion and M5 entry

M4 is complete as a developer preview. PRs [#55](https://github.com/Brinkhagen/dusk-cms/pull/55),
[#56](https://github.com/Brinkhagen/dusk-cms/pull/56), [#57](https://github.com/Brinkhagen/dusk-cms/pull/57)
and [#58](https://github.com/Brinkhagen/dusk-cms/pull/58) were integrated in order.

| Acceptance criterion | Verified result |
| --- | --- |
| Manifest, registration and lifecycle | Restricted notice and theme ZIPs use a validated manifest and license. The administration registers, installs and activates compatible packages, and supports deactivation, uninstall and removal. Exact-version dependencies and explicit permissions fail closed. |
| Plugin and theme references | The default Twig theme and reading-time reference remain available. The [SDK guide](docs/extensions.md) documents the external notice, palette and reviewed PHP references, host API compatibility, and the upgrade and recovery contracts. |
| Trusted PHP opt-in | Offline release preparation verifies the complete package with independent publisher and reviewer signatures. Owner approval is tied to the exact staged fingerprint. The documented entry runs with full PHP-worker privileges. The web uploader rejects executable packages. |
| Security and recovery | Tests reject invalid signatures and archive structure, changed staged contents, denied capabilities, incompatible equivalents, cross-origin mutations and token replay. Tests also cover previous-version recovery, safe handling of a throwing entry and explicit revocation. An upgrade from the prior development ZIP retained its active shipped-PHP approval and left external PHP inactive. |
| Administration and hosting | The scoped extension panels passed light/dark Chromium accessibility and 390px layout checks. The [verified application workflow](https://github.com/Brinkhagen/dusk-cms/actions/runs/47942578027) exercised the panels and ZIP on Apache and PHP-FPM. The [database matrix](https://github.com/Brinkhagen/dusk-cms/actions/runs/47942578022) passed on MariaDB and MySQL across PHP 8.5 and 8.6. A prebuilt release on dev.duskcms.org passed public availability, login, owner boundary and installer closure checks. |

M5 is in progress. DUSK Security starts with the owner audit view in [PR #60](https://github.com/Brinkhagen/dusk-cms/pull/60)
and extends it with runtime status and release file comparison. Close M5 only after real login/session safeguards
and notifications, public cache isolation/invalidation and measurements, revision-aware SEO, tested backup/restore and
retention, German/English administration and content localization, and a validated portable import/export roundtrip.
Record any hosting-specific scheduling limits in the verification results. Central distribution, key rotation and marketplace
work remain in M7.

DUSK Default 2027 is a separate native theme package of work. Its acceptance includes configurable identity, logo,
colors and layouts, responsive navigation and article views with featured media, light/dark/system appearance,
accessibility and performance. It consumes the native theme and content contracts and prepares documented extension
points for the later builder. Its acceptance requires browser and accessibility evidence on the integrated theme.
[Issue #6](https://github.com/Brinkhagen/dusk-cms/issues/6) continues to track the open Legacy research.

**Version 1.0 release gate.** Install, upgrade and recover the prebuilt release on representative ordinary shared hosting through the hosting panel and browser without root, SSH, a command line, Composer or Node.js on the server. Approve public setup only after the security and recovery evidence passes on the supported hosting profiles.

## Initial issue backlog

- [#1 — Repository guardrails and Codex environment](https://github.com/Brinkhagen/dusk-cms/issues/1)
- [#2 — Symfony kernel](https://github.com/Brinkhagen/dusk-cms/issues/2)
- [#3 — Development services and DB matrix](https://github.com/Brinkhagen/dusk-cms/issues/3)
- [#4 — React admin shell](https://github.com/Brinkhagen/dusk-cms/issues/4)
- [#5 — Secure installer](https://github.com/Brinkhagen/dusk-cms/issues/5)
- [#6 — Extension and Legacy isolation research](https://github.com/Brinkhagen/dusk-cms/issues/6)

## Prioritized M1 tasks

1. Establish pinned, supported runtimes and Composer/Symfony minimal kernel with public/ isolation, locked dependencies and test environment.
2. Add Docker Compose with loopback-only ports and disposable database; support MariaDB and MySQL in CI.
3. Add a health endpoint that does not expose internals, and verify request/response behavior and production error handling.
4. Add PHPUnit, PHPStan, formatting and dependency audit; use fixture-only DB migrations and integration tests.
5. Bootstrap TypeScript/React/Vite admin shell and semantic tokens; no fake features.
6. Build a minimal distribution artifact and document repeatable local and Codex setup.

Review each task in a separate PR. No production deployment until the gates above are satisfied.

M2 administration uses the completed installation marker and a dedicated HTTPS session. The installation owner manages delegated administrators. The database compatibility workflow verifies server-side separation between the two roles, rejects caller-supplied privilege changes, and checks session revocation on access removal.
