# DUSK CMS / Kickstarter campaign

Proposed editorial package (not launched). Read [art direction](DESIGN.md), [full English story with artwork](STORY.md), [launch and disclosure checklist](LAUNCH.md).

The series contains 18 editable 1600 × 800 SVG campaign graphics with the canonical mark. They are editorial diagrams and typographic assets, not software screenshots. Screenshot-dependent sections require verified actual captures before final launch. The demo graphic is conditional on public approval.

- [01-hero — Your website. Your data. Your freedom.](images/01-hero.svg)
- [02-live-demo — Try the Live Demo](images/02-live-demo.svg)
- [03-why-dusk — Independence by design.](images/03-why-dusk.svg)
- [04-admin — A better CMS experience.](images/04-admin.svg)
- [05-publishing — Create. Manage. Publish.](images/05-publishing.svg)
- [06-responsive — Designed for every device.](images/06-responsive.svg)
- [07-appearance — Light. Dark. Your choice.](images/07-appearance.svg)
- [08-themes — Four themes. One foundation.](images/08-themes.svg)
- [09-global — Built for a global community.](images/09-global.svg)
- [10-essentials — Everything essential.](images/10-essentials.svg)
- [11-ecosystem — One CMS. An open ecosystem.](images/11-ecosystem.svg)
- [12-free — Free. Forever.](images/12-free.svg)
- [13-development — Real software. Real progress.](images/13-development.svg)
- [14-roadmap — From foundation to public beta.](images/14-roadmap.svg)
- [15-funding — Building an open future.](images/15-funding.svg)
- [16-supporters — Be part of the beginning.](images/16-supporters.svg)
- [17-brinkhagen — Independent by design.](images/17-brinkhagen.svg)
- [18-closing — Your website. Your data. Your freedom.](images/18-closing.svg)

## Export
From repository root, with Inkscape installed: `mkdir -p campaigns/kickstarter/export; for f in campaigns/kickstarter/images/*.svg; do inkscape "$f" --export-type=png --export-filename="campaigns/kickstarter/export/$(basename "$f" .svg).png"; done`. Verify every PNG at mobile width before upload. Do not commit generated binaries unless requested. Keep artwork source under this directory.

## Evidence
[Roadmap](../../ROADMAP.md) · [M5 acceptance #94](https://github.com/Brinkhagen/dusk-cms/pull/94) · [Themes #91](https://github.com/Brinkhagen/dusk-cms/pull/91) · [Backups #86](https://github.com/Brinkhagen/dusk-cms/pull/86) · [Bilingual sample sites #92](https://github.com/Brinkhagen/dusk-cms/pull/92) · [Interactive demo #93 (pending)](https://github.com/Brinkhagen/dusk-cms/pull/93).

No application code, release configuration or existing brand assets are modified.

## Reward components

[All 20 current component graphics and PNG export instructions](rewards-20/README.md), at 348 × 232 pixels. Separate from 1600 × 800 story artwork.

[Production screenshot evidence and export notes](PRODUCTION.md).
