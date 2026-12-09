# DUSK CMS — Kickstarter-only art direction

Status: proposed campaign standard for review. Scope: Kickstarter graphics, campaign copy, video title cards and promotional derivatives only. This does not change application UI, public themes, the canonical design system or trademark status.

## Non-negotiable identity
- Source of truth: [original logo](../../assets/branding/logo.svg), [branding README](../../assets/branding/README.md), [DESIGN.md](../../DESIGN.md).
- Use the exact SVG geometry, original fill #171B29, white #F8FAFC, and violet stroke #8B5CF6. Do not redraw, recolor, add gradient, extend the stroke or invent a new wordmark. Embed the original mark as vector; do not generate it with AI. Logo remains provisional as documented upstream.
- Campaign canvas: white #FFFFFF or Frost #F8FAFC. Primary text #111827, Graphite #171B29, muted text #475569, dividers #E2E8F0. Violet appears principally in the original mark, or sparingly in a tiny functional accent. No new blue branding, large violet blocks, purple backgrounds, luminous gradients, glossy effects or stock props.
- Modern, calm, premium editorial style. Use Inter if installed with appropriate licensing, otherwise system sans-serif; consistent hierarchy, generous whitespace, clean alignment and restrained borders. Use solid dark CTA backgrounds with white text.
- Master artwork 1600 × 800, 2:1, consistent series grid, 88 px content inset; render legible at 640 px width. Single message per image. Keep contrast strong and copy concise.
- Hero: no clickable-looking buttons for multiple destinations; demo CTA is a separate graphic with exactly one link destination, https://demo.duskcms.org. Do not pretend separate regions in a single image are independently clickable. Set the image link in Kickstarter if supported, otherwise put a clickable text URL immediately below it. Publish only after demo approval.
- Never generate invented UI, metrics, screenshots, browser controls, performance comparisons, certifications or unsupported functionality. Product images must use actual verified screenshots (with build/commit, date, viewport, theme, and provenance noted). Remove secrets and real personal data. Concept art must be labelled as such. Theme previews use actual rendered themes, not speculative layouts. Editorial graphics can be simple text, diagrams or clearly symbolic device outlines.
- English campaign copy. Avoid redundant claims, hype, fake badges and misleading maturity. Distinguish developer preview, work in progress and roadmap.
- Budget graphics must match approved story/goal. Do not publish before confirming taxes, costs, fees and reward delivery.
- Keep source SVGs editable, no embedded external requests, fonts or scripts. Export PNG for Kickstarter; do not rasterize the logo separately. Review at mobile width and confirm accessibility and readable text.
- AI-assisted work is disclosed accurately; do not conceal AI-generated campaign imagery or code assistance.

## Release checklist
Original mark verified; copy checked against ROADMAP.md and evidence; screenshot provenance recorded; demo public acceptance approved; funding feasibility and rewards approved; PNGs visually checked on desktop/mobile; image links tested; no app files touched.

See [campaign story](STORY.md), [launch checklist](LAUNCH.md), [image index](README.md).

## Reward component graphics

Use a separate 3:2 series at exactly 348 × 232 px. Match the 20 current Kickstarter component names and their numeric order; use a different clear outline icon for each component, a neutral white/frost card and the unchanged original mark. Do not depict a fictional delivered certificate or a named sponsor as real. Do not add a price, delivery date or tier unless approved. Export each image separately to PNG; the overview is only for internal review. See [current reward artwork](rewards-20/README.md).
