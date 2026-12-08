# M5 verification matrix

Use these checks for the native M5 release candidate. The fixture databases and media are synthetic.
The matrix does not authorize public installer or demo access.

| Area | Verification |
| --- | --- |
| Identity and security | Owner and delegated boundaries, login throttling, session expiry and revocation, per-operation origin and CSRF controls, and observed account and backup audit events. The database workflow exercises both engines. The browser fixture checks the owner flows over TLS. |
| SEO | Validate a published page's canonical URL, index setting, search title and description. Check the sitemap before and after publication and trashing, alternate language URLs, published cover Open Graph metadata and localized HTTP 404 responses. |
| Performance | With public rendering cache on, require a hit after a cold response and a fresh representation after publication, navigation or theme changes. Cookie and Authorization-bearing requests bypass the cache. Record actual response timing and cached behavior without comparing production throughput to fixture measurements. |
| Backup | Use the dashboard to create and download an encrypted snapshot, verify it, cancel an attempted restore, and recover published content, media and appearance. HTTP checks cover an unavailable referenced file, archive integrity failure, wrong recovery key, malformed publication references, database rollback on an audit write failure, scheduling token checks and retention. The scope and size limits are in [Native site backups](backups.md). |
| Language | Check both administration languages and sign-in, localized public routing and document language, published-only cross-language links and independent revisions. Confirm long German titles wrap at narrow widths and 200% CSS zoom. |
| Transfer | Roundtrip text and images with fresh native media IDs, exact bytes and alt text. Reject modified, malformed or unsupported inputs. Verify rollback on a duplicate slug and reconciliation of an abandoned media import. Preview appearance values and save with the normal settings authorization and revision checks. |
| Standard themes | Require all four profiles in the packaged installation. Exercise separate home, archive and document layouts, native content lenses, visual fallback, per-theme switches, mobile disclosure, keyboard and touch, system appearance and light/dark styling. Run scoped axe checks on the home and covered post. Keep theme screenshots and fixture timing in the **dusk-standard-theme-evidence** workflow artifact. |

For local MariaDB verification, run `bash scripts/check-admin-http.sh mariadb` and
`DUSK_WIZARD_BROWSER=1 bash scripts/check-setup-wizard.sh mariadb` against the disposable database profile.
The corresponding MySQL profile uses `mysql`. The application workflow builds and verifies the prebuilt
package and tests its Apache and PHP-FPM boundary. An ordinary provider installation and provider-specific
scheduler configuration remain environment-specific checks.

The four representative bilingual demo sites, licensed imagery, public account flow and isolated
24-hour reset are M5.5 acceptance in [#72](https://github.com/Brinkhagen/dusk-cms/issues/72).
