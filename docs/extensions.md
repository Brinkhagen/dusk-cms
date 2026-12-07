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

The default theme owns the templates and stylesheet. The restricted theme package contract below lets the installation owner select a public palette while preserving the page structure, navigation, and admin appearance.

### Restricted reference extension

The bundled reading-time extension renders an estimate on published posts. The public controller passes plain text already selected for the published response. The extension receives no database connection, draft content, user records, executable settings, or network client. Its local manifest must declare API level 1, the bundled identifier and exactly the published-text capability. A missing, malformed or expanded declaration withholds the contribution. The theme renders the numeric result as ordinary escaped markup.

The installation owner can disable and re-enable the module in the administration. The server requires the normal HTTPS owner session and a one-time CSRF token. Revision checks reject stale saves. Changes are audited in the same transaction. The state migration preserves the previous enabled behavior. If the state is unavailable, published posts omit the estimate and stay readable.

The external package contract below covers manual registration and lifecycle. Discovery and publisher signatures remain part of the distribution milestone.

## Compatibility and distribution

Use SemVer for public SDK/API contracts after stable v1; pre-1.0 changes are recorded and migration guides provided. Maintain golden fixtures and reference extensions, test lifecycle, dependency resolution, denied capabilities, rendering escapes, failure/recovery and backward compatibility. Core extensions and marketplace discovery must remain optional for offline sites. Package rights, publisher identity and security policy are defined in [marketplace.md](marketplace.md). No guarantee of third-party plugin compatibility or security from review alone.

## Installing a restricted package

The installation owner opens **Extension packages** and registers a ZIP containing exactly `dusk.json` and `LICENSE.txt` at its root. The upload is capped at 64 KiB. Entries are read with separate expanded-size limits, a compression allowlist, and checks for regular files and encryption. The server stores validated manifest fields, the license and the ZIP's SHA-256 digest in the private database. The archive is neither extracted nor retained as executable code. An archive that declares `trusted-php` receives a separate rejection. The package digest identifies the uploaded bytes. It does not authenticate the publisher.

The reference manifest is [examples/restricted-notice/dusk.json](../examples/restricted-notice/dusk.json). Copy the repository's GPL text to `LICENSE.txt` and place that file and the manifest at the ZIP root. A desktop archive tool and the DUSK administration are sufficient. The CMS requires PHP's Zip extension, already part of the shared-hosting platform checks.

| Manifest field | Restricted API 1 |
| --- | --- |
| `schema`, `kind` | `1` and `restricted` |
| `id`, `name`, `version` | Namespaced ASCII identifier, readable name, and a stable three-component version |
| `api`, `license` | Required host API version and declared license identifier |
| `requires` | Map of other extension IDs to exact active versions. An empty map has no dependencies. |
| `capabilities` | Exactly `["theme.public_notice"]` or `["theme.appearance"]` |
| `notice` | Required for `theme.public_notice`. Plain text, up to 240 Unicode characters, rendered with Twig escaping. |
| `profile` | Required for `theme.appearance`. Selects the `forest` or `harbor` palette in the host stylesheet. |

Registration, installation and activation are separate operations. Activation requires a grant for this exact installed version and compatible active dependencies. Deactivation revokes the rendering capability and is blocked while another active package depends on the version. An inactive installed package can be uninstalled, leaving its registration for reinstall or explicit removal. To switch versions, install the new version, deactivate dependents and the old version, then activate the new one. The prior version can be restored by reversing those steps. The catalog serializes updates and writes the small public notice view and audit record in the same transaction. Public requests load that view without reading package licenses. Stale administration views receive a conflict and refresh. If the catalog is unavailable, the site omits optional notices. Dependency cycles and missing or incompatible transitive dependencies do not render any affected notices.

Owner operations use the existing HTTPS session, same-origin check and one-time CSRF token. `GET /admin/extensions` returns the catalog revision, package metadata and a mutation token. `POST /admin/extensions` accepts multipart registration with `package` and `revision`, or a JSON lifecycle request containing `id`, `version`, `action`, `revision` and `grants`. Only activation accepts a nonempty grant list. These administration routes are an internal preview contract. Arbitrary external Twig, PHP, JavaScript, filesystem and network access require separate contracts and security review.

### Restricted theme reference

[The Forest reference manifest](../examples/restricted-theme/dusk.json) uses the same ZIP layout and lifecycle as the notice. Activation requires an explicit `theme.appearance` grant and applies the palette to all public view roles. The palette responds to the browser's light or dark preference. At most one theme package is active. Deactivating it restores the default immediately, without changing content, navigation or admin appearance. A missing or invalid profile falls back to the default. A package can select a predefined profile and declare exact dependencies. The host owns the CSS, Twig, assets and layout.

For an upgrade rollback to a revision predating theme packages, remove registered theme packages before switching code and keep the original ZIPs for re-registration. When the current version cannot start, use the pre-upgrade database backup together with its matching code and recover any later content separately.

## Trusted PHP reference

DUSK ships a reviewed PHP reference module with a manifest and fixed entry class. It is disabled by default. In **Trusted PHP reference**, the installation owner reviews the SHA-256 identifier for the exact shipped manifest and entry file and explicitly authorizes that build to run with the PHP worker's privileges. Authorization uses the normal HTTPS owner session and a single-use token. An update that changes either file invalidates the approval. Revocation and approval are audited in the same transaction as the state change.

The reference runs in the application's process and shares the PHP worker's privileges. Its displayed capability describes the integration point and does not sandbox PHP. Only the fixed shipped entry is callable through this contract. The restricted ZIP uploader continues to reject archives claiming to be trusted PHP and never executes uploaded bytes. Externally authored PHP uses the independently reviewed release process below.


## Reviewed external PHP packages

DUSK exposes one versioned trusted PHP entry point in this preview. A publisher can submit the same package independently
of a DUSK release. A separate reviewer inspects the exact archive, checks the publisher key and software license, and signs
only those bytes. The release builder verifies both signatures offline. The installation owner approves the staged
package version through **Reviewed external PHP packages**. The PHP worker has its usual database, filesystem and
network permissions. Its declared capability identifies the hook. PHP is not sandboxed. The web application cannot run
archives uploaded through the restricted package form.

### Developer contract

[The external credit reference](../examples/trusted-credit) contains the manifest and entry. Copy its applicable license
text to `LICENSE.txt` and create an archive with exactly these three regular files at the root.

| Field | Reviewed PHP API 1 |
| --- | --- |
| `schema`, `kind` | `1` and `trusted-php` |
| `id`, `name`, `version` | Namespaced ASCII ID outside the reserved `brinkhagen` namespace, readable name, and a stable three-component version |
| `api` | Required host API version. A different API remains inactive. |
| `phpMin`, `phpMax` | Inclusive PHP version IDs, for example `80500` and `80699` |
| `entry` | `extension.php` |
| `capabilities` | Exactly `["theme.public_credit"]` |

The entry returns a parameterless PHP closure which returns a single plain-text credit of up to 240 Unicode characters.
The host invokes it on public theme rendering and escapes the result with Twig. The callback has no defined inputs and
receives no service container or other API object. Keep it deterministic and free of side effects. An exception,
invalid return or accidental direct output omits that contribution. API 1 has no package dependency resolution,
autoloading from other packages, lifecycle PHP callback, or extension migration hook. Restricted packages have their
own exact-version dependency contract. Use a new package version whenever code or any release file changes. The host
compares host API and PHP compatibility and requires separate approval even when a publisher reuses a version number.

### Independent signatures and offline staging

Agree the publisher key and reviewer key over a channel independent of the submitted archive. Match their SHA-256
fingerprints to the keys approved for this publisher and release. A key distributed in the package cannot establish
its own identity. The reviewer must inspect the exact files and check provenance, license and compatibility. Use an
isolated environment for executing unfamiliar code during review. A signature attests to the exact file and signer.

Using Ed25519 detached signatures, sign these byte strings. The public keys are 32-byte raw keys represented as 64
lowercase hex digits. Signatures are 64 bytes represented as 128 lowercase hex digits. The public key and signature
files can have a trailing line break. The rest of the signed message after the prefix is binary.

- Publisher message is ASCII `DUSK-Trusted-PHP-publisher-v1`, one LF byte, then the original ZIP bytes.
- Reviewer message is ASCII `DUSK-Trusted-PHP-review-v1`, one LF byte, the publisher public key in lowercase hex,
  one LF byte, then the same original ZIP bytes. This binds the review to the publisher.

The release builder stages the verified package in a fresh extracted DUSK release. Use the reviewed checkout or the
extracted release's stager on a trusted workstation or in a release build job.

```sh
php bin/stage-reviewed-extension reviewed.zip publisher.pub publisher.sig reviewer.pub reviewer.sig /path/to/extracted-release
```

The stager checks the two distinct signatures, the full ZIP SHA-256, three exact entry names, file types, compression,
encryption and expanded byte counts before staging. The signed ZIP is read into a private snapshot. Only verified
contents are published to the release's private source directory by an atomic rename. Failure leaves the existing
release untouched. Keep the two signatures and original archive with the review record. The release carries hashes of
all three files and the publisher and reviewer key fingerprints. At runtime DUSK validates the staged files again
before enabling or invoking the entry point.

Assemble the prebuilt release after staging, then use the hosting panel to deploy it outside the document root,
exposing only `public/`. Keep the release code protected from normal web writes. The shared-hosting operator can
deploy the prebuilt files and use the DUSK dashboard without SSH, Composer, Node.js or executing a command on
the server. Independent distribution, automatic updates, key rotation and revocation services are M7 work.

### Owner approval and recovery

1. Deploy alongside the current package version and apply normal DUSK migrations. In the dashboard open
   **Reviewed external PHP packages** and inspect identity, compatibility and the publisher, reviewer and archive
   fingerprints. The package is inactive until its installation owner accepts the full-privilege warning.
2. Approve the exact package fingerprint. A second version of the same publisher can replace it only with another
   explicit approval. An incompatible package cannot replace the active version. A different publisher requires
   revoking the old approval before accepting the new one. Stale requests and invalid permissions leave state unchanged.
3. Revoke approval from the dashboard to stop future invocations. Approval can be revoked even if its deployed files were
   removed. Missing or modified content is withheld. To return to an earlier version, keep the earlier verified package
   staged and approve it explicitly. Remove unwanted package files with the next prepared release after revoking approval.
4. If PHP interrupts public rendering, use the normal dashboard to revoke approval. The admin path does not invoke
   package code. A host operator can also set `DUSK_DISABLE_EXTERNAL_TRUSTED=1` in the PHP process environment or deploy
   a release that omits the package. Disabling only stops future invocation. If trusted code changed site data, restore a
   verified backup and investigate on the host. Arbitrary process exits, hangs and data changes are outside the callback
   error handling and cannot be isolated by this contract.

The owner administration API is an internal preview endpoint at `/admin/extensions/reviewed-php`. GET returns the
revision, session-scoped CSRF token, inventory and current approvals. POST accepts the revision, package ID, exact
archive and approval digests, and a boolean acknowledgement. A revocation supplies null digests. Both operations
require the owner session and expected HTTPS origin. Successful mutations are recorded in the existing audit log
in the same transaction. The platform never accepts executable payloads through this endpoint.
