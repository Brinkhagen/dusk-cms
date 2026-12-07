# Native plugin and theme architecture

Status: accepted boundary design; SDK and package schema are not yet released. Avoid freezing API signatures before a reference implementation and compatibility tests.

## Extension types

1. **Restricted extensions** (default target): declarative manifests, validated block/field/form definitions, scoped operations through the host, controlled UI. No arbitrary PHP, shell, JavaScript in the admin, or direct SQL. Complex untrusted code, if supported later, runs in a genuinely isolated worker with resource limits and a capability broker.
2. **Trusted native plugins**: reviewed PHP packages loaded explicitly into the application process. An administrator with dedicated permission must acknowledge that they can read data/secrets and modify site behavior with process privileges. A manifest is a declaration and policy aid, not a sandbox.
3. **Legacy extensions**: separately governed by [legacy.md](legacy.md), off by default. No automatic trust escalation from restricted to trusted mode.

An initial release may offer only bundled restricted modules and trusted developer plugins; do not market sandboxed arbitrary-code execution until proven. Native plugins consume only documented contracts, not kernel internals or another module's tables.

## Package format and lifecycle

A package ZIP contains a root dusk.json manifest, optional assets/templates, and code only for the declared trusted kind. Manifest version, reverse-domain or similarly collision-resistant extension ID, name, SemVer version, kind, DUSK API range, PHP requirements if applicable, required and optional dependencies, capabilities, entry points, migrations, SPDX license, publisher and artifact digest/signature are validated. Detached trusted repository metadata authenticates the package; a manifest cannot authenticate itself. Exact schema and canonical signing format require review before v1.

Lifecycle: discover -> download/upload -> quarantine -> verify trust and dependencies -> stage -> install/migrate -> activate -> health check. Deactivate stops registration and jobs; uninstall preserves data by default with a separate authorized purge flow. Upgrades use ordered resumable migrations, version compatibility and recoverable activation. Handle dependency cycles, incompatible ranges, duplicate IDs and invalid manifests before executing code. Activation failure leaves the last known safe configuration or a safe recovery state. Persist state and granted capabilities, expose diagnostics without secrets and allow emergency disable without loading the faulty code.

## SDK direction

Define versioned typed contracts for content reads/writes, media, scoped settings, rendering blocks, navigation contributions, event subscriptions, jobs and extension-owned schema. Every host operation checks both user authorization and extension capability when applicable. Core events have documented payload, order, mutation rules and lifecycle; prefer typed immutable events, explicit extension points and bounded synchronous work. External tasks use jobs. Namespaced IDs, routes, settings and migrations prevent collisions. No global mutable hooks, service container access for restricted extensions, or hidden reflection into core internals.

Capability examples: content.read, content.write, media.read, settings.own, jobs.own, network.request (separate constrained policy). Deny by default; show purpose, data access and changes on upgrade. Revocation must take effect. For restricted extension features, generate/validate UI through shared controls; see [DESIGN.md](../DESIGN.md).

## Theme contract

Native themes declare metadata, engine/version compatibility, templates, regions, design tokens, assets and validated settings. Use Twig autoescape, sandbox allowlists, safe view models and no arbitrary PHP or global object access for standard themes. Treat custom JS as executable browser code; restrict admin injection, define separate trusted public scripts and CSP policy. Do not allow arbitrary raw HTML bypass. Template hierarchy starts with explicit route/content-type templates, then fallback. Prevent path traversal and cross-package template loading. Assets are scoped and versioned, not loaded globally. Content remains portable and independent of theme. Support preview, accessibility checks, safe fallback and switching without data loss.

### Bundled default theme manifest

The bundled default theme is the first reference for the theme contract. Its `src/Theme/Presentation/dusk.json` declares API level 1, an identifier, one local stylesheet and the three supported public view roles. The application resolves view roles to plain Twig filenames from the bundled template root. The host supplies the view model and navigation, escapes output and retains its same-origin content security policy. The manifest cannot register executable code, a remote stylesheet or a template path outside the bundled root.

This first contract applies to the shipped default theme. Package installation, selection of external themes, third-party Twig, and trusted PHP lifecycle support require separate implementation and security checks.

### Restricted reference extension

The bundled reading-time extension renders an estimate on published posts. The public controller passes plain text already selected for the published response. The extension receives no database connection, draft content, user records, executable settings, or network client. Its local manifest must declare API level 1, the bundled identifier and exactly the published-text capability. A missing, malformed or expanded declaration withholds the contribution. The theme renders the numeric result as ordinary escaped markup.

The installation owner can disable and re-enable the module in the administration. The server requires the normal HTTPS owner session and a one-time CSRF token. Revision checks reject stale saves. Changes are audited in the same transaction. The state migration preserves the previous enabled behavior. If the state is unavailable, published posts omit the estimate and stay readable.

External package discovery, upload, lifecycle state, user-granted capabilities and signing are separate work.

## Compatibility and distribution

Use SemVer for public SDK/API contracts after stable v1; pre-1.0 changes are recorded and migration guides provided. Maintain golden fixtures and reference extensions, test lifecycle, dependency resolution, denied capabilities, rendering escapes, failure/recovery and backward compatibility. Core extensions and marketplace discovery must remain optional for offline sites. Package rights, publisher identity and security policy are defined in [marketplace.md](marketplace.md). No guarantee of third-party plugin compatibility or security from review alone.
