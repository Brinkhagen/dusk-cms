# Kickstarter artwork production evidence

The campaign SVG story series is the editorial source. A separate local PNG export set has been composed using actual DUSK test-fixture screenshots for the screenshot-dependent banners. The PNG binaries are not yet checked into this repository; do not treat the SVG placeholders as actual screenshots. Use the screenshot evidence below to reproduce or replace those exports. Do not commit credentials, private environment data or personal information.

## Verified artifact sources

- [Application workflow 48078258377](https://github.com/Brinkhagen/dusk-cms/actions/runs/48078258377), artifact `dusk-standard-theme-evidence` (ID 16176097623), commit `76ad9063dee916c9e64fec3273cbbd1c0ff6f949`, captured 2026-12-08. Actual owner theme gallery light/dark and public theme fixture layouts.
- [Demo sample workflow 48081307859](https://github.com/Brinkhagen/dusk-cms/actions/runs/48081307859), artifact `dusk-native-demo-samples-evidence` (ID 16177143249), commit `e04132238eec0d0ee26ed5ecc6992f7c9cd04cbb`, captured 2026-12-08. Actual bilingual public sample sites.

Download before artifact expiry using authenticated GitHub Actions access. Examples:

```sh
gh run download 48078258377 -R Brinkhagen/dusk-cms -n dusk-standard-theme-evidence -D evidence/themes
gh run download 48081307859 -R Brinkhagen/dusk-cms -n dusk-native-demo-samples-evidence -D evidence/samples
```

## Screenshot placement

- 01 Hero: samples/horizon-home-en-1440-light.png
- 04 Admin: themes/owner-gallery-light.png (label accurately as theme gallery, not dashboard)
- 05 Publishing: samples/default-home-en-1440-light.png (published example, not editor)
- 06 Responsive: samples/horizon-home-en-1440-light.png; themes/horizon-archive-768-light.png; samples/horizon-page-en-390.png
- 07 Appearance: themes/owner-gallery-light.png; themes/owner-gallery-dark.png
- 08 Official themes: samples/{default,horizon,studio,journal}-home-en-1440-light.png
- 09 Global: samples/default-home-en-1440-light.png; samples/default-home-de-1440-light.png

Use the real screenshot bytes, maintain aspect ratio, crop only to fit the layout, and label test fixtures and developer-preview captures accurately. The rest can use the editorial graphics. Keep the 1600 × 800 story and 348 × 232 reward PNG sets separate. The live-demo graphic may be published only after the actual public launch gate is approved. No production readiness is implied. Export and inspect all images before Kickstarter upload.
