# Bundled capabilities and native modules

Status: planned scope. Basic protection cannot be disabled by removing optional modules. Core APIs are designed before modules; develop the smallest usable vertical slice first. All BRINKHAGEN core capabilities below are planned to remain free; no premium tier is required.

| Capability | Core baseline | Optional bundled/native feature scope |
| --- | --- | --- |
| DUSK Security | auth, authorization, CSRF, input validation, secure uploads, rate limits, secure sessions and update verification | site integrity checks, security dashboard, advanced rule management and alerting |
| DUSK Performance | efficient queries, cache contracts, invalidation, asset build | page/object cache configuration, image optimization, Redis adapter, profiling |
| DUSK SEO | canonical URL, robots controls, meta fields, sitemap capability | Open Graph, structured data, redirects, SEO diagnostics |
| DUSK Backup | backup/recovery contracts and safe maintenance | scheduling, retention, export destinations, restore UI |
| DUSK Media | safe asset management | derivatives, compression, responsive image variants |
| DUSK Languages | locale-aware data model and translated UI | content translation workflows and locale routing |
| DUSK Forms | validation, CSRF, rate limits, field contracts | forms, submissions, anti-spam adapters, retention |
| DUSK Mail | secure mail transport configuration | SMTP diagnostics, templates, queued notifications |
| DUSK Consent | privacy-conscious defaults | consent categories and scripts under user control; local legal review |
| DUSK Redirects | canonical routing and safe redirect API | redirect manager, import and loop diagnostics |
| DUSK Migration | portable export and import contracts | WordPress dry-run and native data import |
| DuskBuilder | structured blocks and revisions | visual layout, responsive preview, reusable blocks |
| DuskCommerce | none in the initial publishing kernel | separate native commerce extension; tax/payment/legal requirements need their own review |

Security modules do not replace server TLS, host WAFs, OS patching or malware protection outside their visibility. Caching must not leak authenticated, personalized or draft content; invalidate correctly and benchmark. No module loads heavy assets or services unless needed. All share [DESIGN.md](../DESIGN.md) and the [extension contracts](extensions.md). Do not claim parity with commercial WordPress plugins until features and tests support it.

Delivery priority: safe installer and publishing slice -> native extension/theme contracts -> basic bundled security/performance/SEO/backup capabilities -> builder and migration -> marketplace and optional Legacy experiments -> advanced modules and commerce. Implement only roadmap-scoped work, with tests and release criteria.

## Security activity

The installation owner can open **Security activity** in the administration. This shows up to 20 recent security audit
events for account administration, password changes and extension lifecycle or approval changes. The dashboard reads
the existing append-only audit table and returns event types and UTC timestamps. Actor and target identifiers stay in
the private audit table. The authenticated endpoint is owner-only and private, and reports unavailable audit storage
without substituting sample events.


## Search and sharing

Pages and posts store optional search titles, descriptions and an indexing preference with each content revision.
Publishing activates that revision's metadata. A revision restored as a draft remains private until it is republished.
The native theme uses the content title if the search title is empty. It emits canonical URLs, Open Graph metadata,
and WebPage or Article microdata. Filtered lists and pagination omit canonical and indexing hints for the unfiltered page.

Set `DUSK_PUBLIC_ORIGIN` to the canonical HTTPS origin through the hosting configuration. The authenticated origin is
the fallback. Request Host headers never choose canonical URLs. Indexing is off by default on new installations and
development previews. The hosting operator can enable it with `DUSK_ALLOW_INDEXING=1`. Then the site's robots file links
the sitemap. It contains only published, non-trashed, indexable entries. A per-revision indexing opt-out still takes
effect. The single XML sitemap reports unavailable when capacity is exceeded. Filtered lists and opt-out documents
send a noindex directive even while the site allows indexing.
The owner can also run live **Security status** checks for PHP capabilities, administration HTTPS, cookie policy,
the private rate-limiter directory, document root, debug/error display and audit reads. Each result describes the
individual check. The status view does not bypass host enforcement or change security settings.

The developer ZIP carries a deterministic private inventory of packaged code, assets, dependencies and locks. The
owner can compare it against the installation in the dashboard. The scan reports altered or missing listed files and
unexpected entries under the public directory, uses bounded reads and leaves files untouched. A source checkout
without an inventory reports unavailable. An installed inventory is a drift baseline, not a signature, malware scan or
proof of clean provenance. Compare against a separately retained, verified release when investigating suspected tampering.
A reviewed external PHP package continues to use its own staged integrity contract.


## DUSK Default 2027

The native theme uses the existing public view roles, navigation, content blocks and restricted palette hook. It provides
responsive editorial views, a shared masthead and footer, local system typography, and a single stylesheet without
external asset calls. The installation owner sets the website name, tagline, logo, system/light/dark appearance,
one of the built-in palettes and grid or list layout through **Website appearance**. An active restricted theme
package takes precedence over the built-in palette. Revoking it restores the owner's default immediately.

The first image of the published post serves as its cover on listing and detail views. Other image blocks retain their
normal body positions. Selecting a library image as the logo exposes only that selected image at the fixed `/site-logo`
route. It does not publish private media at their regular addresses. Clearing the logo restores the name-only header.
Future builder work can provide content for the same typed public view roles and published block projection.


## Public rendering performance

Packaged releases reuse compiled Twig templates from the private release-specific Symfony cache. The installation owner
can additionally enable rendered HTML caching, private browser revalidation and public Server-Timing in **Performance**.
The settings default to off unless the host opted into revalidation or timing through the existing environment options.
Settings changes take effect on the next request.

The optional rendered cache uses 256 fixed slots per packaged revision, each limited to 256 KiB. It compares a digest of
the current render inputs before serving a slot. Publication, navigation, appearance and other template input changes
invalidate immediately. It still loads and verifies the current projection, so measured savings reflect template work
and transfer, not query elimination. Cookies, authorization headers, sessions, query strings, previews and unsuccessful
requests bypass rendered caching. Eligible revalidation uses the response content hash and a private browser cache.
The owner can measure the anonymous home request using the real Server-Timing response and see whether the rendered
cache served it. The settings file is private under `var/performance`. Rendered cache files are disposable.


## Native content transfer

On the active Pages or Posts screen, export a current draft as a versioned `dusk-content` JSON file. It carries title,
body, blocks, classification and SEO fields. The original text format (version 1) is still supported. Version 2
includes referenced native images, their alt text, and digests, up to 2 MiB of decoded images per file. Imports validate
the entire inventory and image formats, require an explicit destination slug, and assign new private image IDs. The
draft and media records commit in one transaction. Duplicate slugs leave existing content untouched and trigger
cleanup of the rejected import's private files. If storage or database failure prevents confirmation of the
transaction outcome, a private import journal allows the next media import to reconcile abandoned files and preserve
committed media. Exported drafts are private downloads. Application settings,
revision history and full database backup use separate contracts.

The owner can transfer the saved site name, tagline, color mode, palette and listing layout using a
`dusk-appearance` version 1 file. Loading that file fills the existing appearance form for review. The active logo
and other installation settings are retained. The change only applies after saving with the normal owner and revision
checks. The file excludes media references, credentials, navigation, application settings and code.


## Administration and content languages

The publishing panel has a separate English or German content selector. Editors can create a standalone item in either
language or add a linked translation from an existing item. An item ID is shared by its translations, while slugs,
drafts, revisions, publication, trash and SEO metadata belong to the selected language. Existing URLs and English content
continue to work. A German publication adds a route under `/de/`. The public theme links between published sibling
translations. The sitemap and canonical tags use each publication's localized route. The public menu shows destinations
with a publication in the requested language.

The draft transfer is imported into the language selected in the editor. It carries neither the source language nor
a translation link. A transferred item starts as a separate draft in the destination installation.

The sign-in screen and dashboard offer a German and English language selector. The choice is local to the browser
and covers the admin catalog, date formatting and document language. Switching language reloads the administration.
Additional catalogs type-check against the English keys. API identifiers and package-authored or public content retain
their own language. The administration preference does not change the selected content language.


## Bundled standard theme gallery

The owner-only gallery selects and previews four first-party theme IDs with a fixed, host-owned stylesheet registry.
The gallery stores appearance overrides per theme in a revisioned record. The original Default 2027 appearance is
used for installations without a gallery override. The site name, tagline and logo stay shared. Resetting a theme
removes its override and leaves content, identity, other themes and the active theme selection intact. Activate
Default 2027 to return to the original public layout. Missing profile assets and invalid selection state fall
back to the default view. Development stylesheet variants and previews require no external requests.

Previews show the current published home data using the chosen theme. Only the installation owner can open one.
They do not change the active theme, return private no-store and noindex headers, and do not invoke reviewed PHP
extension callbacks. The original native content model, public routes, media visibility and SEO apply after activation.
Restricted packages retain their data-only palette hook. Temporary test fixtures are separate from installation data.

The Horizon homepage links to selected published navigation destinations. Studio gives native post covers and text-only
projects distinct treatments. Journal promotes the newest published story and follows it with the remaining posts.
All four use the same local platform fonts and published media, with no bundled third-party imagery. Test captures use
the fixture's original generated pixel as both site logo and featured media; representative demo imagery belongs to M5.5.

The Default layout preserves the editorial post feed. Horizon adds a two-column site introduction and service links
from published pages, with horizontally structured news cards. Studio presents an asymmetric portfolio and text projects
with readable fallbacks. Journal builds a lead story and briefs, with category links taken from actual published revisions.
Horizon, Studio and Journal each ship distinct home, archive and document templates in the prebuilt package.
Horizon combines the article cover and heading in a feature header, Studio pairs a full-width project image with
project notes, and Journal uses an editorial title and a focused reading column. The first-party profile registry
chooses the fixed views and falls back to Default if an override is missing. The templates share the reviewed
native content fragments, including their published-only media and SEO metadata. Small-screen navigation uses a
native disclosure and requires no script.

Set `DUSK_THEME_EVIDENCE_DIRECTORY` to an output directory when running the Chromium setup fixture to record light and
dark captures at the tested screen sizes and raw loopback load times and response sizes. The application workflow
publishes that evidence. The timing samples are single fixture measurements and are not production benchmarks.
