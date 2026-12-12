# Screen and interaction specification
Planned, not implemented. Every screen inherits server authorization, locale, appearance, responsive keyboard navigation, loading/empty/error/success states and recovery.
| Step | Screens (relative routes) | Primary actions |
|---|---|---|
| 01 | /, readiness | real branded entry and dependency status |
| 02 | /setup/preflight, /setup/database, /setup/owner, /setup/finish | check, retry, resume, prove ownership |
| 03 | /admin/login, /admin/recovery, /admin/account, /admin/users, /admin/roles | MFA, invite/revoke, role grants |
| 04 | /admin, /admin/content/pages, /admin/content/posts, /admin/content/{id}, /admin/trash, /preview/{id} | filter, draft, save, preview, publish, restore, conflict recovery |
| 05 | /admin/media, /admin/media/{id}, picker | upload, alt text, variants, usages |
| 06 | /admin/collections, /admin/collections/{id}/fields, /admin/taxonomy | schema draft, impact preview, typed item edit |
| 07 | /admin/review, /admin/review/{id}, revision comparison, scheduling | submit, approve exact revision, cancel |
| 08 | /admin/design/themes, /admin/design/templates, /admin/design/navigation, /admin/design/styles | preview, activate, order, version, restore |
| 09 | /admin/design/builder/{id} | structure, canvas, inspector, insert, reorder, undo, preview, publish |
| 10 | /admin/languages, translation panel | locale, translation, independent publication |
| 11 | /admin/seo, /admin/seo/business, /admin/redirects, /admin/seo/crawlers | public facts, metadata, actual robots/sitemap |
| 12 | /search, /admin/performance, /admin/search | results, cache, rebuild progress |
| 13 | /admin/api, /admin/api/tokens, reference | scoped token once, revoke, last use |
| 14 | /admin/forms, /admin/forms/{id}/submissions, /admin/transfer | fields, publish, export/delete, dry run |
| 15 | /admin/migration, /admin/migration/{id}/review, /admin/migration/{id}/report | assess, map, approve, resume, rollback |
| 16 | /admin/backups, /admin/backups/{id}, restore wizard | create, verify, download, restore |
| 17 | /admin/updates, /admin/updates/review, recovery | signature, compatibility, backup, activation |
| 18 | /admin/extensions, /admin/extensions/{id}, install review | trust, grant, activate, uninstall |
| 19 | docs, installer, isolated demo | real journeys and verified release |
| 20–26 | agency diff, catalog, export, client grants, commerce, isolation, locale/hosting | later separate scopes |

Editor: 65–80-character writing column, collapsible inspector, sticky save/publish status; mobile full-width and sheet. Builder: left structure/insert, center responsive canvas, right contextual properties; keyboard alternative to drag, mobile content editing. Preview never changes live state. Autosave only with tested conflicts/recovery. Tables accessible sorting, bounded pagination, bulk action preview. Forms labels, inline validation/error summary and preserve input. Dialog focus restore and explicit destructive impact. Persistent errors not toast-only. No raw technical IDs or fake statistics. Actual browser evidence for shipped screens both themes, mobile/desktop, keyboard, 200% zoom and RTL fixtures.
