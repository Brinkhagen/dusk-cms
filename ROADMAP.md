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
| M5.5 — Public interactive demo | isolated public demo after M5, bilingual examples, four native themes, completed native apps | isolation, automatic 24-hour reset, abuse controls, real workflows, tested recovery and explicit launch approval |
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

M5 is in progress. #62–#66 integrated revision-aware SEO, Default 2027, public response revalidation,
native text draft transfer and the German/English administration. The following acceptance work remains open.

| Area | Remaining acceptance work |
| --- | --- |
| Security | Session management (#78) is on development. Owner notifications (#82) have local verification and are in review. |
| Performance | Configurable rendered caching and measurements (#80) passed private-content exclusion and invalidation checks and are on development. |
| SEO | Verify the behavior for localized public content and the release hosting profiles. |
| Backup | Implement and verify the owner backup and recovery workflow in [#84](https://github.com/Brinkhagen/dusk-cms/issues/84). |
| Internationalization | Published content translations (#79) are on development. Verify remaining system and error flows on the target hosting profiles. |
| Transfer | Extend verified text import/export with portable media, settings and recovery in [#83](https://github.com/Brinkhagen/dusk-cms/issues/83). |
| Themes | The bundled gallery (#77) is on development. #81 adds visual and browser evidence. Complete editorial acceptance with the four linked theme issues. |

Record hosting-specific limits in the verification results. Central distribution, key rotation and the marketplace
remain in M7.

### Standard theme collection

Every standard prebuilt installation ships four free, open-source first-party themes. Their native Appearance gallery,
release packaging, shared view models and recovery contract are tracked in [#67](https://github.com/Brinkhagen/dusk-cms/issues/67).
Users select and configure them offline. The public designs have independent visual identities. The admin design stays
independent of public palettes, and brand violet is an optional accent.

- [DUSK Default 2027 and fallback (#68)](https://github.com/Brinkhagen/dusk-cms/issues/68)
- [DUSK Horizon (#69)](https://github.com/Brinkhagen/dusk-cms/issues/69)
- [DUSK Studio (#70)](https://github.com/Brinkhagen/dusk-cms/issues/70)
- [DUSK Journal (#71)](https://github.com/Brinkhagen/dusk-cms/issues/71)

The default theme upgrades existing installations without losing their current settings or content. Review each
theme's light, dark and system modes, responsive and zoom behavior, keyboard navigation, contrast, long German text,
original or redistribution-licensed local assets, screenshots and measurements. Test authorized previews, activation,
reset and fallback from a standard ZIP on MariaDB and MySQL. Keep settings versioned and separated per theme.
Content IDs, routes, navigation, published revisions, media and SEO survive switching. Shared typed template
regions support later builder integration. External restricted packages retain their data-only palette contract.

### M5.5 public interactive demo

Plan [M5.5 (#72)](https://github.com/Brinkhagen/dusk-cms/issues/72) for `demo.duskcms.org` after M5 and before the
M6 builder. Use the same reviewed application and four standard themes, plus all native apps accepted by then.
The demo has a public example website and sign-in, real theme switching and content management, polished local
sample images and pages/posts in German and English, and a security dashboard driven by the instance's actual events.
Normal installations remain clean with an optional, explicit sample import.

- [Isolated instances and automatic 24-hour reset (#74)](https://github.com/Brinkhagen/dusk-cms/issues/74)
- [Optional sample content and bilingual journeys (#73)](https://github.com/Brinkhagen/dusk-cms/issues/73)
- [Abuse controls, acceptance and launch approval (#75)](https://github.com/Brinkhagen/dusk-cms/issues/75)

The demo must enforce tenant and resource boundaries and have a tested, recoverable expiry/reset workflow before public
access. Run security and abuse tests and obtain the maintainer's explicit launch approval. Keep `dev.duskcms.org`
independent. The ordinary shared-hosting product does not depend on the demo or its enhanced hosting profile.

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
