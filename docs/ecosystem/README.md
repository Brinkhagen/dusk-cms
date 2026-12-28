# DUSK ecosystem — engineering blueprint

Status: proposed research, 2026-12-28. The planning-only Next baseline remains authoritative; none of these features is implemented, tested or authorized by this document. The historical main application is reference only. See [roadmap](../ROADMAP.md), [architecture](../ARCHITECTURE.md), [product](../PRODUCT.md) and [delivery standard](../delivery/README.md). Related historical product discussion: [issue #142](https://github.com/Brinkhagen/dusk-cms/issues/142). Do not carry historical implementation evidence into Next.

## Product direction

One independent CMS first, an ecosystem around it second. Build community through [DUSK for WordPress](https://github.com/Brinkhagen/dusk-for-wordpress), but do not require WordPress for native CMS sites. Shared product specifications, brand, accessibility, fixtures and authorized portable components may be reused after provenance and architecture review; platform-specific adapters stay separate. Avoid overlapping features, global hooks and direct cross-module database writes. The canonical Next module owns the data and the use cases, regardless of app branding.

| Product / family | Native ownership and delivery reference |
|---|---|
| DUSK AI Bridge | Integrations; explicit provider consent, draft-only by default; 13, later 23 |
| DUSK Backup | Maintenance; native backup, recovery and update recovery; 16–17 |
| DUSK Doctor | Maintenance; bounded health, updates, diagnostics, recovery; 01–02, 16–19 |
| DUSK Media | Media; metadata, immutable variants, safe usage-aware cleanup; 05 |
| DUSK Search | Discovery; native local search, indexes, published-only results; 12 |
| DUSK Forms | Forms; builder, submissions, validation, retention; 14 |
| DUSK Consent | Forms/Integrations; opt-in scripts, consent records, revocation; 14, later 23/26 |
| DUSK Fields | Content; structured typed fields, schema versions and migrations; 06 |
| DUSK Mail | Forms/Integrations; optional SMTP, minimal diagnostics, queue/retry; 14, later 23 |
| DUSK Builder | Design; versioned layouts/components, accessible responsive editing; 08–09 |
| DUSK SEO | Discovery/Routing; redirects, public metadata, sitemap; 11 |
| DUSK Shield | Identity/Maintenance; security, audit, hardening, no false protection claims; 03, 17–19 |
| DUSK Hub | Extensions; native app discovery and lifecycle; 18, later 21 |
| DUSK Identity | Identity/Design; access and optional agency branding; 03, later 20 |
| DUSK Migration | Integrations; portable import and WordPress-to-DUSK transfer; 14–15 |
| DUSK Legacy | Optional enhanced-hosting external compatibility runtime; 25 |
| DUSK Commerce | Future separate product; 24; no initial release promise |
| DUSK Converter | Future local developer tooling, optional service gated by 18/21/25; no dedicated numbered step or authorization |

Numbers above are scope anchors, not new commitments: the selected step's specification determines what can actually ship. Later work needs separate authorization. Core capabilities should remain bundled where appropriate, not made dependent on separately installed apps. Identity/Doctor/Shield must reuse authorization and maintenance services instead of implementing parallel security engines.

## Boundary map

```mermaid
flowchart TD
  Owner[Site owner] --> Core[DUSK native CMS]
  Core --> Native[Native modules and SDK]
  Core -. optional .-> Hub[Native catalog adapter]
  Hub --> Catalog[Verified DUSK catalog]
  Hub -. optional metadata only .-> WPDir[WordPress.org directory]
  Core -. optional scoped bridge .-> Legacy[Isolated WordPress runtime]
  Legacy --> WPDB[(Separate WordPress DB and storage)]
  Migration[Migration dry-run and mapper] --> Native
  Legacy -. authorized export only .-> Migration
  Converter[Local converter or optional isolated service] --> Review[Human review and native package verification]
  Review --> Native
```

DUSK owns publishing, identity, authorization, routing, native records and backups. Hub is optional; catalog outages do not block installed sites. Legacy is off by default; unavailable on hosts that cannot demonstrate process, network, filesystem and DB isolation. A WordPress theme/plugin remains legacy code until migrated or converted and independently verified. Browsing a catalog is not proof of compatibility. A converted extension can be restricted declarative content or separately reviewed trusted PHP; it never bypasses Step 18 trust policy.

## Product experience

- Original DUSK brand from the [canonical design system](../../DESIGN.md); accessible responsive Light, Dark and System UI; do not copy proprietary admin interfaces.
- Every app is internationalization-ready from day one: stable translation keys, plural rules, locale-formatted fields, language negotiation, RTL logical CSS, no embedded UI text in screenshots. DE/EN baseline; additional locales through reviewed community contributions with coverage and fallback. Never advertise every language as complete without actual verification.
- All project-owned features free/open source with no paid feature gates, mandatory accounts, telemetry or external AI service. Optional external services may charge for their own infrastructure. Preserve license and attribution obligations; license purchase alone does not establish redistribution permission.
- Show capability, source, supported environment, exact version, trust state, last verification and reason when unavailable. No fake ratings, demos or misleading WordPress endorsement.

## Engineering handoff

| Guide | Purpose |
|---|---|
| [Legacy runtime](legacy-runtime.md) | Runtime design, compatibility contracts, hosting and isolation |
| [Migration](wordpress-migration.md) | Data maps, offline transfer, cutover and recovery |
| [Marketplace and Hub](marketplace.md) | Native signing, external directory adapter, package lifecycle |
| [Converter](converter.md) | Static analysis, restricted native transformations, service safeguards |
| [Verification](verification.md) | Delivery gates, fixture matrix, test recipes and measurements |
| [Research register](sources.md) | Upstream primary sources, real projects and evidence gaps |

Read the relevant guide before an authorized increment. Any contract change requires ADR review; this proposal is subordinate to the canonical architecture, security and release gates. Materially AI-assisted research; independent engineering review remains required.
