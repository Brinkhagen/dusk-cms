# Developing DUSK CMS

## Install and start

Use PHP 8.5 or 8.6 with the repository's [CLI capabilities](../tools/platform/requirements.php), Composer 2, Node.js 24 LTS with npm, Python 3, Git and curl. Application CI uses Composer 2.11.3. Run these commands from the repository root.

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
