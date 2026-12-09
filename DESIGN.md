# DUSK Design System

**Status:** Accepted DUSK administration direction. Premium refinement tracked in #95.
**Scope:** Installer, administration, authentication, native extensions and visual editor chrome.  
**Owner:** BRINKHAGEN / DUSK CMS.

## 1. Product principles

DUSK should feel calm, fast, approachable and coherent. Prefer clarity over decoration, familiar patterns over novelty, and progressive disclosure over crowded screens. Design for first-time site owners and experienced developers. Do not copy another CMS's interface. Branding is provisional; the behavioral and accessibility requirements below are the baseline.

## 2. Appearance and design tokens

Support **Light**, **Dark** and **System** from the first admin release. System is the default for new users. Follow OS changes while System is active; a manual choice overrides them. Persist authenticated preferences per user, with a local fallback for the initial paint and signed-out screens. Avoid a flash of the wrong theme; do not require a network request or third-party service to resolve appearance. Respect the user's reduced-motion preference. The public website theme is independent of admin appearance; the builder preview must show the site's actual styling.

Use semantic CSS custom properties shared by the installer, administration and sign-in. The public
themes use their own palettes. The private references in #95 guide hierarchy and spacing. Use the
native DUSK mark, native components and actual application data.

| Token | Light | Dark |
| --- | --- | --- |
| Canvas | #F7F8FA | #111318 |
| Surface | #FFFFFF | #1B1E25 |
| Elevated surface | #EFF1F4 | #262A33 |
| Text primary | #171A21 | #F3F4F6 |
| Text secondary | #526071 | #B0B7C3 |
| Subtle divider | #E2E5E9 | #353B46 |
| Interactive outline | #737D89 | #737E90 |
| Primary action | #20242D | #E9EDF3 |
| Primary action hover | #343B47 | #CDD5E1 |
| On primary action | #FFFFFF | #171A21 |
| Focus ring | #623DBC | #BC9CFF |
| Brand accent | #643AC5 | #BC9CFF |
| Error text | #A92129 | #FCA5A5 |

Calculated using the WCAG sRGB luminance formula. Text on canvas measured 16.38:1 in Light and
16.88:1 in Dark. Secondary text on surface measured 6.42:1 and 8.27:1. The primary button text and
fill measured 15.54:1 and 14.82:1. The control outline on surface measured 4.18:1 and 4.06:1. The
focus ring on surface measured 7.21:1 and 7.42:1. Browser verification covers the actual shell.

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
| Content | Pages, Posts, Media, Menus |
| Appearance | Themes, Website appearance |
| Extensions | Apps |
| Site management | SEO, Security, Performance, Backups, Users, Settings |

Workspace destinations use stable links under `/admin#/`. Native JSON routes retain their existing
contracts and server authorization. The current view is identifiable by name and active navigation.
Visited views preserve working form state while switching between destinations, and the shell warns
before leaving with edited forms. The public-theme control links to the published counterpart and
the administration stores its own language locally.

The header exposes the live site, available content actions, security notifications, language,
appearance and account controls. The dashboard reads installed content counts, core health, real
security checks and events, backups, native performance configuration and the selected theme.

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

The Kickstarter showcase uses DUSK Default 2027 with FORMA Studio, a fictional bilingual design practice. The portal presents a current browser capture with distinct links to the read-only preview and the private demo. A fresh installation is a separate choice. The site's photography, typography and color system are independent of the DUSK administration styling.

Ohio's [Digital Agency](https://ohio.clbthemes.com/demo31/), [Design Studio](https://ohio.clbthemes.com/demo32/) and [Corporate](https://ohio.clbthemes.com/demo23/) previews informed the typography hierarchy, scale of the commissioned imagery, and direct navigation to work and services. FORMA has its own modern sans-serif identity, warm neutrals, a cobalt accent, an edge-to-edge image across the content column and a staggered sequence of case studies. The work, services and journal sections use native published content. The [sample provenance](tools/demo/content/PROVENANCE.md) documents the imagery.

Portal visual review covers light, dark and system preferences. Review the portal, example home, archive, article, confirmation, native sign-in and dashboard at 1440, 768 and 390 CSS pixels. Use actual browser screenshots from a disposable instance and keep credentials hidden. The owner reviews the captures before the Kickstarter presentation is finalized.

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
