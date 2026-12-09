# Developing DUSK CMS

## Install and start

Use PHP 8.5 or 8.6 with the repository's [CLI capabilities](../src/Shared/Infrastructure/Platform/RuntimeRequirements.php), Composer 2, Node.js 24 LTS with npm, Python 3, Git and curl. Application CI uses Composer 2.11.3. Run these commands from the repository root.

```sh
bash scripts/setup-dev.sh
bash scripts/start-dev.sh
```

Request the endpoint from a second terminal on the same machine, including in Codex Cloud.

```sh
curl -i http://127.0.0.1:3000/health
```

The expected response is HTTP 200 with `Content-Type: application/json`, a `no-store` cache directive and the body `{"status":"ok"}`. `HEAD /health` returns the same status with an empty body. The endpoint checks that the kernel can serve a request. It performs no database or network calls and exposes no environment details. Use `PORT=3002 bash scripts/start-dev.sh` if port 3000 is occupied.

See the [development database guide](development-database.md) for Compose setup, migrations and compatibility checks.

## Runtime modes and composition

The front controller reads `APP_ENV` from the PHP process environment. The default `prod` disables Symfony debug output. `dev` enables Symfony diagnostics for loopback development, and `test` enables Symfony's test services with debug disabled. The front controller rejects other values with a generic HTTP 500. `APP_DEBUG` does not control debug output.

`src/Kernel/Kernel.php` boots FrameworkBundle. `config/services.php` registers the HTTP services explicitly, and `config/routes.php` composes their routes. The health controller lives in the Maintenance module. Keep module wiring explicit as new slices are added. Composer plugins are disabled and Symfony framework components already in the dependency graph are constrained to the 7.4 LTS series. Symfony contracts and polyfills follow their own release series.

Configure the web server's document root as `public/` and route application requests to `public/index.php`. Keep dependencies, configuration, logs and cache outside the document root. For a production-like deployment, use `composer install --no-dev --optimize-autoloader`, disable PHP startup and runtime error display in the web SAPI configuration, keep logs private and use a fresh writable `var/cache/` for each deployed version. Only `public/` should be served. The PHP development server is for local checks. See the [deployment requirements](deployment.md) for the broader hosting scope.

## Verification

```sh
bash scripts/setup-dev.sh
composer check-platform-reqs
composer check
composer audit --locked --abandoned=fail
bash scripts/check-http.sh
```

`composer check` runs PSR-12, PHPStan at its maximum level and PHPUnit. The HTTP script starts a disposable production-mode server on loopback port 3001 and checks GET, HEAD, method rejection, security headers and private-path isolation. Set `PORT` to an available port if needed. CI repeats the HTTP check after a production-only installation from the lock file.

## Administration shell

Use Node.js 24.22.3 and npm 11.19.1 from the toolchain pinned in `.nvmrc` and `package.json`.

```sh
npm ci
npm run dev -- --host 127.0.0.1
```

Open the loopback URL printed by Vite. Verify the production build and serve it with a static-capable PHP web server:

```sh
npm audit --audit-level=moderate
npm run lint
npm test
npm run build
npx playwright install chromium
npm run test:browser
php -S 127.0.0.1:4173 -t public
```

Open `http://127.0.0.1:4173/build/admin/index.html`. The built HTML, JavaScript and CSS live in `public/build/admin/` and require no Node.js runtime. Playwright starts its own PHP process, so stop any manually started server on that port before testing. In Cloud, set `CHROMIUM_PATH=/usr/bin/chromium` to use the installed Chromium.

The static entry point previews the shell without an installation. The installed administration loads site data and enables authenticated workflows through `/admin`. Appearance uses local storage for the current origin and defaults to System on this developer-preview revision. See the [design system](../DESIGN.md) for the controls and the [administration workflow](../.github/workflows/admin.yml) for installed browser verification.


## Page publishing prototype

Sign in to the installed administration and open **Manage pages**. Enter a title, an unused lowercase URL slug and plain-text content. Saving creates a private draft. Publish it explicitly to serve its saved revision at `/pages/<slug>`. The public response renders HTML with escaped content and does not require an administration session. The prototype uses an English locale and a fixed pages URL scope.

`GET /admin/pages` lists drafts and publications with a cursor and a mutation token. An authenticated administrator can create a draft with `POST /admin/pages`, load and edit it at `/admin/pages/<id>`, and publish its revision with `POST /admin/pages/<id>/publish`. Editing appends a revision and requires the last-read draft revision. A stale edit or duplicate slug returns 409. A published page keeps its previous title and body until the new draft is explicitly published. Each mutation uses the existing HTTPS origin boundary and a single-use token scoped to publishing. A revision outside the requested page cannot be published through its identifier.

Open **Revision history** to see saved titles, timestamps, and which versions are the current draft and publication. Restoring an earlier revision copies it to a new draft and preserves both the revision history and the current publication. The restoration endpoint verifies the last-read draft and that the source revision belongs to the selected page.

Move a page to the trash to suspend its public URL. The slug stays reserved, and both draft and published revisions are retained. The trash view restores the prior publication at the same URL with any unpublished edits still pending. The trash action takes the last-read draft revision and the intended trash state. Editing, publishing and revision restoration are blocked while a page is in the trash.

The **Posts** collection uses parallel administration routes under `/admin/posts` and the same draft,
publication, revision and trash rules. Only published posts appear at `/posts` and `/posts/<slug>`.
The prototype reserves each English slug across both collections. A page URL never resolves to a post and
the administrative routes reject item IDs from the other collection.

A post revision can carry one category and up to eight tags. Enter lowercase slugs in the post editor.
Readers can follow the category and tag links or filter the index with `category` and `tag`. Filters use
the published revision only. Saving a new draft leaves the old classification visible until publication,
and restoring a revision copies its classification along with its other fields.

Open **Manage media** to upload and preview JPEG, PNG and WebP files up to 2 MiB.
The library validates server-detected format and dimensions and writes the file to private storage under
the application data directory. Previews require an administration session. No executable image format,
uploaded filename, or client-provided MIME type is trusted. The library provisions its directory with the
normal PHP worker permissions and does not require shell access.

The page and post editor supports ordered heading, paragraph and image blocks in addition to the plain-text
body used by earlier revisions. Images are selected from the private media library. The reader route serves
an image only while at least one current, non-trashed publication references it. A draft can be edited or
restored without making its images public. Text in blocks is escaped and the public template needs no JavaScript.

Open **Manage navigation** to add and order up to sixteen published destinations in the default theme.
The links use stable page and post permalinks. Moving an entry to the trash hides its menu link until restoration.
The editor guards saved menus with a revision check. The default Twig layout includes primary navigation,
a home view and a responsive local stylesheet shared by pages and posts. This is the built-in publishing
theme. Third-party theme installation belongs to the extension milestone.

The database workflow covers the draft boundary, publication, duplicate slugs, stale edits and restores, and HTML escaping on both engines. The loopback Chromium workflow creates, edits, restores, and publishes through the administration and verifies access in an independent browser context. Upgrade existing development installations with the registered migrations before starting the new application.

## Roadmap workflow

Use a dedicated branch based on the latest origin/main for each verified increment. Record the commands, actual results and outstanding checks in the pull request. When autonomous merging is authorized, review the diff and wait for every required and relevant check on its current head before a protected squash merge. Continue from the updated main branch. See [AGENTS.md](../AGENTS.md) for boundaries and release approvals.
