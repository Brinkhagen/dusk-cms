# Public post listing and framework audit, 2026-12-10

This records the first measured portion of [#125](https://github.com/Brinkhagen/dusk-cms/issues/125).
The [query extraction](https://github.com/Brinkhagen/dusk-cms/pull/126) keeps a single
public data SELECT per listing call. A fresh call also initializes the database session. Its source SQL
and its listing and cover results matched the baseline in the completed paired workloads.

## Public post listing

The public controller uses this query for the homepage and post index. The standard-theme administration
calls the same query when showing published posts. The application opens and closes its database connection
in Pages. The query accepts that connection and validated table names and binds the locale, taxonomy
filters and cursor. The write path still owns draft creation, revision changes, publication and trash.
The M6 preview and WordPress import in #119 use their own paths in Pages.

The proposed query selects the first 51 eligible revisions before projecting title, summary, category
and first image. It preserves the exclusion of trashed translations, the published revision join,
taxonomy filtering, and exclusive descending cursor in the limited select. The outer select repeats the
ordering. A real-database test covers filters independently and together, pagination, draft vs published
revision and cover, no image, trash, content type and language.

### Reproduce

Use the repository’s pinned MariaDB 11.4.14 and MySQL 8.4.13 Compose fixtures or equivalent disposable
loopback servers, PHP 8.5, and the locked Composer dependencies. The fixtures need several GB of private
disk. Provide the test database settings through the process environment. The benchmark requires
`127.0.0.1`, the `dusk_test` database and user, and an unused `bench_<label>_` table prefix. It refuses to
reseed an existing content table. Remove disposable fixtures by discarding their databases or Compose
volumes when finished.

For each engine and size `1000`, `10000` and `100000`, set a fresh `DUSK_DB_PREFIX` and run the benchmark
once in seed mode. Then keep the prefix and run measure mode from the same commit, the #126 head and the
pre-extraction baseline `d958c16`. Copy the same benchmark script into checkouts where it is absent.

```sh
php scripts/benchmarks/published-posts.php 100000 seed
php scripts/benchmarks/published-posts.php 100000 measure > candidate.jsonl
php scripts/benchmarks/published-posts.php 100000 measure german 5 1 > german-investigation.jsonl
```

The seeded content has 20% pages, 25% with German translations, three revisions per translation, two
taxonomy relationships per revision, some unpublished and trashed translations, and zero, one or two
images in each revision. It uses the repository migrations and runs the normal public query entry point
with fresh DBAL connections. Each workload takes 100 observations after 10 warmups by default. It records
p50/p95, raw timings, result and statement digests, client PHP CPU and peak memory, index definitions,
and EXPLAIN with actual loops and rows where available. Measurements were sequential within a workload
on an eight-logical-CPU Intel i7-7700 development host with a 128 MiB InnoDB buffer pool on each server.
Shared-host activity and cache state varied. The figures describe these runs.

### Results and trade-offs

| Engine and workload | Existing SQL p95 | Limited projection p95 |
| --- | ---: | ---: |
| MariaDB, 100k, German unfiltered, 100 observations | 13,811.90 ms | 140.23 ms |
| MariaDB, 100k, German unfiltered, five observations on the extracted query | 11,990.71 ms | 187.98 ms |
| MariaDB, 100k, first English page, 100 observations | 3.57 ms | 3.86 ms |
| MariaDB, 100k, English category and tag, 100 observations | 50.49 ms | 63.18 ms |
| MySQL, 100k, German unfiltered, 100 observations | 5.38 ms | 5.60 ms |
| MySQL, 100k, English category and tag, 100 observations | 62.61 ms | 58.35 ms |

The slow MariaDB plan scanned 25,000 German translations, joined 17,226 qualifying revisions before
the limit, and ran the cover subquery 40,194 times. The five-observation follow-up returned the same
51 rows in order. The MySQL optimizer chose different plans. The comparison showed a material MariaDB
case and mixed results elsewhere. A separate covering index on
`content_revision_blocks (revision_id, kind, block_order, asset_id)` produced the same MySQL results,
with mixed latency outcomes across filters. It was added and removed only in the disposable databases.
This change proposes no schema migration.

A complete repeat should alternate runs by engine and variant, isolate competing host activity, and
record database CPU and memory in addition to the client metrics. The 100-observation MariaDB German baseline and candidate completed. The extracted-query follow-up used five observations. Revision-history and
media-endpoint execution plans, write amplification, and independent review remain open under #125.

## Dependency and architecture follow-up

The checked Composer lock contains 78 packages with MIT or BSD-3-Clause license declarations.
The npm lock contains 196 package entries with declarations for 0BSD, Apache-2.0, BSD-2-Clause,
BSD-3-Clause, BlueOak-1.0.0, GPL-3.0-or-later, ISC, MIT and MPL-2.0. The installed frontend bundle’s
notices remain part of the developer ZIP. Composer reported zero advisories and zero abandoned packages,
and npm reported zero advisories for the checked locks. Repeat with
`composer show --locked --format=json`, `composer licenses --format=json`,
`composer audit --locked --abandoned=fail`, `composer outdated --locked --format=json` and
`npm audit --json`. Use `npm outdated --all --json` to check locked and current npm versions. GitHub CI
pins the action references and tests PHP 8.5/8.6 across the two database engines. Node 24 is a
build-time tool.

The [Symfony release records](https://symfony.com/releases) list 7.4.26 as the current LTS patch with
security support through November 2029, and 8.2.1 as the stable patch with support through July 2027.
An isolated feasibility trial moved the 7.4 direct component constraints to 8.2 and adjusted
the transitive component conflicts together. Composer generated the trial lock. The 8.2.0/8.2.1
packages passed PHP coding standards, PHPStan and 70 PHPUnit tests on PHP 8.5 and 8.6. The four
PHP/DB combinations also passed 18 database tests each. The unchanged browser installer initially returned HTTP 503 on both engines because Symfony 8 no
longer sets the deprecated cookie-only and URL session options. A follow-up isolated trial enforced
those two PHP settings explicitly and completed the PHP 8.5 Chromium install and administration
journey over loopback TLS on MariaDB and MySQL. The trial has no representative hosting or upgrade
evidence. ADR-001 remains the accepted decision. Review
patch updates now and revisit the major-version decision before the next release milestone with
[Symfony’s upgrade procedure](https://symfony.com/doc/current/setup/upgrade_major.html).

The next backend boundaries are the revision and mutation ownership in Pages, the transfer and preview
dispatch in AdminPagesController, and the Theme administration's dependency on public content reads.
The next frontend concerns are changes to language-scoped request ownership in the Pages screen and
shared copy, focus and reflow across live previews. The 1,317-line setup journey covers a broad path but
makes its failures expensive to localize. Extract fixture steps only where the same hosted coverage stays
explicit. Review the browser controls and review workflow as behavioral contracts. Track the remaining
module-level review, package notice checks, deprecations, shared-hosting recovery evidence and
contributor guidance in #125.
