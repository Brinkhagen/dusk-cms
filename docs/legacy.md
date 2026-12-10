# DUSK Legacy and WordPress migration

The native Pages administration can assess a WordPress export and create native drafts from supported records. Legacy code compatibility remains research. See the [WordPress source](https://github.com/WordPress/WordPress) and [developer documentation](https://developer.wordpress.org/). DUSK core has no runtime dependency on WordPress.

## Plan a migration with WXR

Open **Pages → Check a WordPress export**, select a UTF-8 WXR 1.0, 1.1 or 1.2 XML file, then choose **Check export**. The assessment accepts up to 4 MiB and 5,000 records. It rejects document type declarations and ambiguous migration fields. The assessment creates no drafts, fetches no referenced files and executes no embedded code.

The report counts candidate pages and posts, attachment references and candidates with known page-builder metadata. An attachment count means you need the original media files. Review each flagged page-builder layout. DUSK is still assessing support for those builders. Records outside the migration scope have one reason each. Content type takes precedence, followed by password protection and publication status. The three reason counts sum to the skipped total.

Choose **Download assessment (JSON)** to save the count-only report. Schema version 1 includes the WXR version and aggregate counts. Source filenames, document text, identifiers, URLs, credentials and metadata values stay out of the report.

## Import reviewed drafts

After assessment, choose **Import WordPress drafts** for a batch of up to 100 supported records. DUSK requires the same XML in the same authenticated session and content language within 15 minutes. It stores a short-lived review digest and processes the XML again for the import.

The importer maps supported pages and posts with valid titles and URL slugs to native drafts with plain-text blocks. It preserves readable link text and paragraph breaks, and converts table captions and cells to separate plain-text blocks. WordPress source status never publishes the new draft. Layouts with known builder metadata, shortcodes and records that cannot map to the native model are counted for manual conversion. Style, scripts, account records and external links are outside this mapping.

When a supported draft references a featured image present in its WXR, upload the original image with
the Media library and choose it for that draft before submitting the import. DUSK associates the
selected image with the new native draft in the same transaction. An unknown Media library ID rejects the whole batch. The completion report records the number of attached covers. Embedded images and other
attachment relationships still need manual conversion.

Each import creates the batch in one transaction. Duplicate or already reserved slugs cause the whole batch to roll back. After a successful import, download the JSON import report to record the selected language and committed page and post counts alongside the assessment counts. The report contains no draft text, identifiers, URLs or credentials. Review the new drafts in the selected DUSK language before publishing.

## Strategy

Separate data migration (import into native DUSK entities) from code compatibility (optional adapter). Import first: WXR and supported database exports, media, taxonomy, authors, URLs, metadata and redirects; preview, dry-run, mapping report, idempotent checkpoints, sanitization and explicit error reporting. Never activate imported PHP or credentials. Preserve original source IDs and report unsupported shortcodes/blocks and custom fields. Migrate users via secure reset or reviewed hash migration; never import plaintext passwords.

Compatibility experiments live behind a versioned bridge, initially in this repository only if that boundary stays clean; later move to dusk-legacy. Native code must not call WP functions or rely on wp_* tables. Use separate namespace/storage projections where necessary; arbitrary raw SQL cannot be safely translated or authorized by a thin wrapper. Direct WP database access and global-state assumptions are explicit incompatibility/risk cases.

## Compatibility milestones

| Stage | Scope and evidence |
| --- | --- |
| L0 | Map public WordPress APIs and inventory license provenance; define reference fixtures |
| L1 | Actions, filters, ordering, shortcodes, options and metadata behavior |
| L2 | Content/query, taxonomy, users, settings and media adapters with parity tests |
| L3 | Plugin headers, lifecycle, enqueue and template resolution; scoped REST endpoints |
| L4 | WPDB and selected SQL/schema compatibility; characterize unsafe or unsupported patterns |
| L5 | Version-specific real extension tests: simple plugins first, then complex commerce/builders if feasible |

Test return values, error semantics, hook priority, mutable state, query pagination, capability checks and failure modes against pinned upstream versions. Use differential and integration tests with reproducible fixtures. Keep a public matrix: extension/version, WordPress baseline, DUSK/Legacy version, hosting mode, tested flows, result and limitations. Statuses: not tested, partial, pass for tested flows, incompatible. Never claim universal support. Elementor, WooCommerce, WPBakery and premium themes are research targets only; do not redistribute their packages without rights.

## Security isolation

Legacy stays disabled by default and is not required for native DUSK. Arbitrary legacy PHP cannot be sandboxed by hooks, a separate namespace or open_basedir. Prefer a separate OS user/process or container with private filesystem, narrowly scoped database/bridge credentials, resource limits, denied outbound network by default and sanitized response boundary. Do not expose core secrets or share writable executable directories. If isolation is unavailable on shared hosting, do not offer an untrusted Legacy mode. Any experimental trusted compatibility mode requires a documented threat model, explicit warning and opt-in; it is not equivalent to safe native mode. Do not ship it until controls are verified.

## License and provenance

WordPress core is GPL-2.0-or-later. DUSK is GPL-3.0-or-later; compatible upstream material can be considered under GPLv3 with required notices, but GPL-2.0-only code is not automatically compatible for combined distribution. Prefer independent implementation from documented behavior; track upstream path/version, license and modifications for any reused code. Assess each plugin/theme and its bundled assets separately; a compatibility API does not determine legal rights. Review before redistribution or converter output.

References: [WordPress license](https://wordpress.org/about/license/), [GNU GPL FAQ](https://www.gnu.org/licenses/gpl-faq.html).

## Future converter

Separate service and release cycle. Uploaded packages are untrusted; enforce authentication/quotas, safe extraction, ephemeral isolated workers without production credentials, restricted network, dependency controls, explicit consent for any AI processing, license checks and time-limited deletion of originals/results. Avoid executing unknown code except in verified isolation. Output native package, migration notes, test report and limitations; no automatic publication or claim of guaranteed security. Marketplace and converter must not be required for core use.
