# DUSK design system

Original horizon mark, restrained violet, Frost and Midnight. Independent product identity, not copied templates. [Brand](design/brand/README.md). Premium means quiet hierarchy, accessible workflows, clear language, real functionality and careful details.

| Semantic token | Light | Dark |
|---|---|---|
| canvas | #F7F8FA | #111318 |
| surface | #FFFFFF | #1B1E25 |
| text | #171A21 | #F3F4F6 |
| secondary | #526071 | #B0B7C3 |
| divider | #E2E5E9 | #353B46 |
| control border | #737D89 | #737E90 |
| primary action | #20242D | #E9EDF3 |
| on primary | #FFFFFF | #171A21 |
| focus | #623DBC | #BC9CFF |
| accent | #643AC5 | #BC9CFF |
| error text | #A92129 | #FCA5A5 |

Proposed interface tokens, validate actual contrast and states before implementation acceptance. Brand violet #8B5CF6 not universal text color. Local Inter or system sans; no remote fonts. 16px base, 14px dense controls, headings 20/24/32px; 4px spacing scale 4/8/12/16/24/32/48/64; radius 8 control, 12 surface; subtle borders, no decorative gradients. Icons one licensed outline family. Light default, Dark and System live OS preference; public theme independent. Motion 120–180ms, reduced-motion alternative.

Desktop 248px collapsible navigation, compact header, flexible work area; mobile drawer, accessible table overflow, primary actions reachable. Components: buttons, inputs, select, checkbox, switch, dialog, menu, tabs, table, pagination, badges, alerts, toast, skeleton, empty/error states. Every component has focus, hover, disabled, busy, error, success as applicable; no color-only meaning. 44px touch target aim; WCAG 2.2 AA, contrast 4.5:1 normal/3:1 applicable nontext, keyboard/focus restoration, accessible names/live announcements, 200% zoom and 320px reflow. Test 320/390/768/1024/1440 widths both themes, DE/EN and RTL fixtures. Never fake data; screenshot real browser after implementation, not concept mockups. See [screen architecture](docs/concept/EXPERIENCE.md).
