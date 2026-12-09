# Kickstarter reward components — current 20-image collection

Current component list in the exact order of the Kickstarter editor provided on 2026-12-09. Supersedes the previous 16-image collection. All individual images are 348 × 232 px (3:2) with the original DUSK logo from assets/branding/logo.svg. Reward names and durations are preserved. No additional reward promises are made by these illustrations.

- [01 · Agency Partner Recognition](01-agency-partner-recognition.svg)
- [02 · Community Roadmap Participation](02-community-roadmap-participation.svg)
- [03 · Company Website Listing (12 months)](03-company-website-listing-12-months.svg)
- [04 · Corporate Sponsor Recognition](04-corporate-sponsor-recognition.svg)
- [05 · Developer Workshop](05-developer-workshop.svg)
- [06 · Digital Founder's Certificate](06-digital-founders-certificate.svg)
- [07 · Digital Supporter Certificate](07-digital-supporter-certificate.svg)
- [08 · Digital Thank You](08-digital-thank-you.svg)
- [09 · Exclusive Digital Founder's Pack](09-exclusive-digital-founders-pack.svg)
- [10 · Featured Partner Profile (24 months)](10-featured-partner-profile-24-months.svg)
- [11 · Founder's Development Briefings](11-founders-development-briefings.svg)
- [12 · Founder's Wall Recognition](12-founders-wall-recognition.svg)
- [13 · Founding Partner Recognition](13-founding-partner-recognition.svg)
- [14 · Official Founder Badge](14-official-founder-badge.svg)
- [15 · Official Supporter Recognition](15-official-supporter-recognition.svg)
- [16 · Official Website Logo Placement (12 months)](16-official-website-logo-placement-12-months.svg)
- [17 · Personal Installation Assistance](17-personal-installation-assistance.svg)
- [18 · Personalized Founder's Certificate](18-personalized-founders-certificate.svg)
- [19 · Private Strategy Session](19-private-strategy-session.svg)
- [20 · Public Launch Acknowledgment](20-public-launch-acknowledgment.svg)

## PNG export

From this directory, using Inkscape:

```sh
mkdir -p png
for f in *.svg; do
  inkscape "$f" --export-type=png --export-width=348 --export-height=232 --export-filename="png/${f%.svg}.png"
done
```

Upload only PNG exports to Kickstarter. Verify names and durations; the old 16-image series is archived for reference only. See [campaign design](../DESIGN.md).
