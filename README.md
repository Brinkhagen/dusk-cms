<p align="center">
  <img src="assets/branding/banner.svg" alt="DUSK CMS — The modern, open-source alternative to WordPress. Free forever. Community-funded. Built for the future. In early development." width="100%">
</p>

<h1 align="center">DUSK CMS</h1>
<p align="center"><strong>Own your website. Create without limits.</strong></p>
<p align="center">
  <a href="LICENSE"><img alt="License: GPL-3.0-or-later" src="https://img.shields.io/badge/license-GPL--3.0--or--later-171B29?style=flat-square"></a>
  <a href="https://github.com/Brinkhagen/dusk-cms/actions/workflows/foundation.yml"><img alt="Foundation CI checks" src="https://github.com/Brinkhagen/dusk-cms/actions/workflows/foundation.yml/badge.svg"></a>
  <a href="ROADMAP.md"><img alt="Status: early development" src="https://img.shields.io/badge/status-early%20development-6D28D9?style=flat-square"></a>
  <img alt="Self-hosted" src="https://img.shields.io/badge/platform-self--hosted-171B29?style=flat-square">
</p>
<p align="center">
  <a href="#the-vision">Vision</a> ·
  <a href="#the-experience">Design</a> ·
  <a href="#the-ecosystem">Ecosystem</a> ·
  <a href="ROADMAP.md">Roadmap</a> ·
  <a href="docs/README.md">Documentation</a> ·
  <a href="CONTRIBUTING.md">Contribute</a>
</p>

> **Early development.** DUSK is currently establishing its architecture and engineering foundation. There is no installable CMS release yet. The images below are design concepts, and all product capabilities are planned.

## The vision

DUSK CMS is an independent, community-funded alternative to WordPress, built from the ground up by BRINKHAGEN. Our goal is a publishing experience that feels like premium software while remaining free, open source and self-hosted.

- **Your website, your data.** No required cloud account, subscription or telemetry.
- **Everything essential, built in.** Common publishing, security, performance and maintenance capabilities should not require a pile of extra plugins.
- **Open by design.** A modular core, documented extension contracts and a public development roadmap.

## The experience

<p align="center"><img src="assets/branding/dashboard-dark.svg" alt="Dark mode administration design concept with example navigation, content and unmeasured site health. Not an implemented interface." width="100%"></p>

<p align="center"><em>Administration design concept — illustrative content and controls, not a live product.</em><br>
<a href="assets/branding/dashboard-light.svg">View light mode concept</a> · <a href="DESIGN.md">Explore the design system</a></p>

Light, Dark and System appearance modes, accessible controls, responsive layouts and one consistent component library for native extensions are part of the design baseline.

## What we are building

<table>
<tr>
<td width="50%" valign="top">
<strong>Create &amp; publish</strong><br>
Pages, posts, custom content types, revisions, media and a visual editor.
</td>
<td width="50%" valign="top">
<strong>Security by design</strong><br>
Granular permissions, secure authentication, validated uploads and signed updates.
</td>
</tr>
<tr>
<td valign="top">
<strong>Performance &amp; SEO</strong><br>
Efficient rendering, caching, search-friendly URLs and metadata. Benchmarks will verify performance claims.
</td>
<td valign="top">
<strong>Extend &amp; customize</strong><br>
Native plugins, themes, REST APIs and a shared UI system.
</td>
</tr>
<tr>
<td valign="top">
<strong>Install &amp; maintain</strong><br>
A guided ZIP installation, backups, recovery, import/export and multilingual publishing.
</td>
<td valign="top">
<strong>Move forward</strong><br>
WordPress data migration and optional, independently tested compatibility research.
</td>
</tr>
</table>

[Read the planned native capabilities →](docs/modules.md)

## The ecosystem

<p align="center"><img src="assets/branding/ecosystem.svg" alt="Planned DUSK ecosystem: CMS, DuskBuilder, DuskCommerce, DUSK Legacy, DUSK Converter and DUSK Marketplace." width="100%"></p>

DUSK CMS is the foundation. The planned ecosystem includes visual editing, native commerce, an optional WordPress compatibility layer, extension conversion and independent package distribution. All are development goals, not available releases. DUSK is not a WordPress fork; compatibility will be documented only after testing.

[Native extensions](docs/extensions.md) · [DUSK Legacy](docs/legacy.md) · [Marketplace &amp; Converter](docs/marketplace.md)

## Built to last

**PHP 8.5+ · Symfony 7.4 LTS · TypeScript · React · Twig · MariaDB / MySQL**

A modular monolith, server-rendered public pages and compiled admin assets are the accepted architecture. Ordinary PHP hosting is a deployment goal, without mandatory Node.js, Docker or cloud services at runtime. Security and accessibility targets are OWASP ASVS 5.0 Level 2 and WCAG 2.2 AA; neither is a claim of certification.

[Architecture](ARCHITECTURE.md) · [Security architecture](docs/security-architecture.md) · [Engineering standards](docs/engineering.md)

## From foundation to release

- **Foundation:** architecture, design, license and initial CI checks established.
- **Engineering scaffold:** start the Symfony kernel and verify its health endpoint using the [development guide](docs/development.md).
- **Then:** secure installation, publishing, native extensions, visual editing and distribution.
- **Later:** public beta, verified performance comparisons and expanded ecosystem research.

The [roadmap](ROADMAP.md) defines acceptance criteria rather than promised dates. The [first foundation CI run](https://github.com/Brinkhagen/dusk-cms/actions/runs/47212719455) passed documentation and PHP 8.5/8.6 platform checks; those are not CMS integration or security certification results.

## Build with us

DUSK is an open project. Star the repository, follow development, discuss ideas and help shape the future of self-hosted publishing.

[Open issues](https://github.com/Brinkhagen/dusk-cms/issues) · [Community discussions](https://github.com/Brinkhagen/dusk-cms/discussions) · [Contributing](CONTRIBUTING.md) · [Report a vulnerability](SECURITY.md)

Community funding through crowdfunding, voluntary contributions and GitHub Sponsors is planned. No funding channels have been announced. See our [funding strategy](docs/funding.md) and [documentation index](docs/README.md), including development and Codex instructions.

## License

Project-owned software and documentation are licensed under **GPL-3.0-or-later** unless explicitly stated otherwise. See [LICENSE](LICENSE). Third-party components and trademarks retain their own terms.

---

<p align="center"><strong>Free forever. Community-funded. Built for the future.</strong><br>
An independent open-source project by <a href="https://www.brinkhagen.de">BRINKHAGEN</a>.</p>
<p align="center"><sub>WordPress and other third-party names are used for identification only. DUSK is not affiliated with or endorsed by their respective owners.</sub></p>
