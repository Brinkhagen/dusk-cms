> **Superseded:** use the [current 20-image reward collection](../rewards-20/README.md), not these earlier 16 images.

# Kickstarter reward component artwork

16 individual graphics in the exact order supplied by BRINKHAGEN. 348 × 232 pixels, 3:2, light premium editorial layout, exact DUSK logo, neutral typography, restrained violet. These are reward illustrations, not delivered certificates or guarantees of availability. Titles match the Kickstarter component names. Reward terms, delivery dates and recognition consent must be confirmed separately.

- [01 · Digital Thank You](01-digital-thank-you.svg)
- [02 · Digital Supporter Certificate](02-digital-supporter-certificate.svg)
- [03 · Official Supporter Recognition](03-official-supporter-recognition.svg)
- [04 · Digital Founder's Certificate](04-digital-founders-certificate.svg)
- [05 · Official Founder Badge](05-official-founder-badge.svg)
- [06 · Founder's Wall Recognition](06-founders-wall-recognition.svg)
- [07 · Exclusive Digital Founder's Pack](07-exclusive-digital-founders-pack.svg)
- [08 · Founder's Development Briefings](08-founders-development-briefings.svg)
- [09 · Community Roadmap Participation](09-community-roadmap-participation.svg)
- [10 · Developer Workshop](10-developer-workshop.svg)
- [11 · Personal Installation Assistance](11-personal-installation-assistance.svg)
- [12 · Private Strategy Session](12-private-strategy-session.svg)
- [13 · Agency Partner Recognition](13-agency-partner-recognition.svg)
- [14 · Corporate Sponsor Recognition](14-corporate-sponsor-recognition.svg)
- [15 · Official Website Logo Placement](15-official-website-logo-placement.svg)
- [16 · Founding Partner Recognition](16-founding-partner-recognition.svg)

## PNG export

Kickstarter accepts PNG rather than SVG. Run from this directory with Inkscape and a locally installed Inter font (or system fallback):

```sh
mkdir -p png
for f in *.svg; do
  inkscape "$f" --export-type=png --export-width=348 --export-height=232 --export-filename="png/${f%.svg}.png"
done
```

Check every export for legibility and verify the reward title before upload. Do not recolor the original logo. See [campaign design](../DESIGN.md).
