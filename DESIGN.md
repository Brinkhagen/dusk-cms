# DUSK Design System

**Status:** Accepted design direction (v0.1); implementation pending.  
**Scope:** Installer, administration, authentication, native extensions and visual editor chrome.  
**Owner:** BRINKHAGEN / DUSK CMS.

## 1. Product principles

DUSK should feel calm, fast, approachable and coherent. Prefer clarity over decoration, familiar patterns over novelty, and progressive disclosure over crowded screens. Design for first-time site owners and experienced developers. Do not copy another CMS's interface. Branding is provisional; the behavioral and accessibility requirements below are the baseline.

## 2. Appearance and design tokens

Support **Light**, **Dark** and **System** from the first admin release. System is the default for new users. Follow OS changes while System is active; a manual choice overrides them. Persist authenticated preferences per user, with a local fallback for the initial paint and signed-out screens. Avoid a flash of the wrong theme; do not require a network request or third-party service to resolve appearance. Respect the user's reduced-motion preference. The public website theme is independent of admin appearance; the builder preview must show the site's actual styling.

Use semantic CSS custom properties with TypeScript-friendly components and Tailwind mappings, never scattered hard-coded colors in components. The following tokens are the initial palette, not a claim of full accessibility conformance.

| Token | Light | Dark |
| --- | --- | --- |
| Canvas | #F8FAFC | #0B0D14 |
| Surface | #FFFFFF | #171B29 |
| Elevated surface | #F1F5F9 | #22283A |
| Text primary | #111827 | #F8FAFC |
| Text secondary | #475569 | #A7B0C0 |
| Subtle divider | #E2E8F0 | #30384B |
| Interactive outline | #64748B | #68758E |
| Primary action / link | #6D28D9 | #A78BFA |
| Primary action hover | #5B21B6 | #C4B5FD |
| On primary action | #FFFFFF | #0B0D14 |
| Focus ring | #6D28D9 | #A78BFA |
| Success text | #166534 | #86EFAC |
| Warning text | #92400E | #FCD34D |
| Danger text | #B91C1C | #FCA5A5 |
| Information text | #1D4ED8 | #93C5FD |

Brand violet is #8B5CF6; it is not automatically suitable as a foreground or button background. Use the semantic action colors instead. Subtle dividers are decorative, not the sole visual boundary of inputs. Status colors must have text and/or a meaningful icon. Validate all actual foreground/background pairs, including hover, selected, disabled, focus and error states.

Selected initial contrast checks (sRGB WCAG relative luminance, rounded here for display only):

| Pair | Ratio |
| --- | --- |
| Light primary text | 17.74:1 |
| Light secondary text | 7.24:1 |
| Light action | 7.10:1 |
| Light action hover | 8.98:1 |
| Dark primary text | 16.38:1 |
| Dark secondary text | 7.85:1 |
| Dark action | 7.13:1 |
| Dark action hover | 10.51:1 |
| Light control outline | 4.76:1 |
| Dark control outline | 3.69:1 |
| Light success | 7.13:1 |
| Light warning | 7.09:1 |
| Light danger | 6.47:1 |
| Dark success | 12.21:1 |
| Dark warning | 11.89:1 |
| Dark danger | 9.03:1 |

### Typography, spacing and motion

- Inter (locally hosted if adopted and accompanied by its license) with a system sans-serif fallback; system monospace for code and IDs. No remote font dependency. Use a readable fallback for non-Latin scripts.
- Base body text: 16 CSS px; dense tables and UI labels: 14 px where appropriate; secondary metadata: 12–14 px; headings: 20/24/32 px. Use rem units and scalable line heights.
- Four-pixel spacing scale: 4, 8, 12, 16, 24, 32, 48, 64. Use 8 px component radius and 12 px card radius as defaults.
- Aim for 44 px touch controls; meet WCAG minimum target size requirements. Prefer solid surfaces, restrained shadows and subtle borders.
- Use one consistent outline icon family; verify licensing before adoption. Icon-only controls require accessible names.
- Use short functional transitions (roughly 120–180 ms); remove nonessential motion under prefers-reduced-motion. No ornamental animations in routine workflows.

## 3. Application shell

Desktop: collapsible left navigation (approximately 248 px expanded), compact header, flexible main content. Tablet: compact navigation or drawer. Mobile: accessible drawer, stacked cards and explicit action menus; tables must preserve meaningful content and support an accessible overflow or alternative view.

Primary navigation, subject to permissions and installed modules:

| Group | Items |
| --- | --- |
| Overview | Dashboard |
| Content | Pages, Posts, Custom content, Media |
| Appearance | Themes, Builder (when available) |
| Extensions | Plugins, Marketplace (when available) |
| Site management | SEO, Security, Performance, Backups, Users, Settings |
| Support | Documentation, system information |

Hide unavailable module links or clearly label planned functionality in prototypes; do not show fake working controls. Navigation visibility is not an authorization boundary. The server must enforce permissions.

Header: current site, global search, permission-aware quick create, notifications, view site, profile and appearance settings. Global search and keyboard shortcuts must be discoverable and must not intercept normal input unexpectedly.

Dashboard: concise welcome and quick actions, site health, security status, available updates, backup status, recent content and activity. Show only real data; unavailable or unmeasured values must be clearly marked. Prioritize actionable warnings, not vanity metrics or advertising.

## 4. Shared UI components

Implement a single reusable admin component library for core and native extensions. Include buttons, inputs, selects, checkboxes, switches, dialogs, popovers, menus, tabs, breadcrumbs, tables, pagination, badges, alerts, toasts, empty states, skeletons and accessible charts. Prefer native HTML elements where possible; use audited accessible primitives for complex controls.

Every component must define applicable default, hover, focus, active, selected, disabled, loading, empty, error and success states in both themes. Do not use color alone. Error messages must explain what happened and how to recover. Dialogs must manage keyboard focus and restore it on close. Destructive operations must be explicit and provide confirmation or recovery appropriate to their impact.

Content lists: search, filtering, sorting, pagination and permission-aware bulk actions. Forms: meaningful labels, inline validation, unsaved-change protection and accessible error summaries. Editor: drafts, clear save/publish state, undo/redo, responsive preview and keyboard alternatives for drag operations.

## 5. Native extensions and third-party UI

Provide a documented, versioned UI extension API and shared design tokens. Native modules such as Security, Performance, SEO and Backups must use the same shell and component library. Extensions must register navigation and routes through a controlled API, namespace styles and avoid altering core UI globally. Loading an extension must not load its assets on unrelated screens.

Restricted extensions should use declarative UI or other controlled rendering. Trusted code and legacy interfaces require separate security decisions. A visual component API is not a security sandbox; arbitrary scripts, HTML and PHP must not be treated as safe just because they use DUSK styling.

## 6. Accessibility, localization and privacy

Target [WCAG 2.2 AA](https://www.w3.org/TR/WCAG22/) for core admin workflows, installation and native modules. Require semantic HTML, accessible names, correct heading structure, meaningful alternative text, keyboard navigation, visible unobscured focus, contrast validation, screen reader announcements and reflow at small viewport widths. Aim for 4.5:1 normal text contrast and 3:1 for relevant non-text controls; follow the standard's applicable exceptions. Use visible focus rings with at least a 2 px outline as the internal default.

Externalize all user-visible strings. English is the initial source language. Support translation expansion, locale-aware dates/numbers, plural forms and right-to-left layouts. Do not hard-code text into decorative images.

No mandatory analytics, remote fonts, third-party trackers, promotional banners or cloud account requirement in the admin. Any future optional telemetry requires explicit opt-in and separate privacy review.

## 7. Performance and engineering

Use React and TypeScript for interactive admin screens and a shared component layer. Prefer route-based code splitting and defer the builder, marketplace and other heavy features until opened. Compile production assets into the downloadable release so ordinary hosting users need no Node.js or frontend build tools.

Use local assets, stable layouts, efficient list rendering and server-side pagination when appropriate. Measure bundle size, loading and interactions on realistic low-end hosting and devices; establish CI budgets after the first measured baseline. Do not trade accessibility or security for superficial speed.

## 8. Acceptance criteria

Before a screen or native UI component is considered complete:

- Both light and dark themes work; System follows OS changes and preferences survive reload.
- Keyboard, focus, screen reader, reduced-motion and contrast checks pass for the affected workflow.
- Responsive layout is verified at representative widths (320, 768, 1024 and 1440 CSS px).
- Loading, empty, failure, success and permissions states are verified without fabricated data.
- Automated component and browser tests cover critical behavior; accessibility automation is supplemented by manual review.
- Shared components and semantic tokens are used; no unreviewed external scripts or dependencies.
- UI text is translatable and public-facing documentation and code comments are in English.
- Security, accessibility and performance regressions are release blockers when they violate agreed acceptance criteria.

## 9. Delivery sequence

1. Establish tokens, theme preference behavior, application shell and shared component foundation.
2. Build installer, authentication, dashboard and content/media screens.
3. Extend the system to plugin/theme management and bundled modules.
4. Build the visual editor and marketplace with the same interaction and accessibility principles.

Visual mockups, exact component APIs, icon family selection, final brand identity, performance budgets and user research remain pending. Record changes to these rules as explicit design decisions. No CMS functionality is implemented by this document.
