# Development databases

Use PHP on the host with the repository's [development toolchain](development.md). The PHP development server serves the application on loopback. Compose supplies the database engines; the application runs the same way with a native test database. Docker, Node.js and Redis are optional at runtime.

## Start a database

Install the locked dependencies with `bash scripts/setup-dev.sh`. With Docker Compose v2, run one or both of these commands from the repository root.

```sh
docker compose -p dusk-m12 --profile mariadb up -d --wait --wait-timeout 120
docker compose -p dusk-m12 --profile mysql up -d --wait --wait-timeout 120
```

MariaDB 11.4.14 is published on `127.0.0.1:3307`. MySQL 8.4.13 is published on `127.0.0.1:3308`. The images are pinned by tag and digest. The health checks authenticate as the fixture user and execute a query. Override `DUSK_MARIADB_PORT` or `DUSK_MYSQL_PORT` if a port is occupied, using the same port for Compose and the tests.

Each service initializes its own `dusk_test` database and an unprivileged database-scoped account named `dusk_test`. The credentials in the Compose file are public test values. Keep the ports on loopback and use disposable data.

## Connect and migrate

Example for the MariaDB fixture. Use port 3308 for the MySQL fixture.

```sh
export DUSK_DB_HOST=127.0.0.1 DUSK_DB_PORT=3307
export DUSK_DB_NAME=dusk_test DUSK_DB_USER=dusk_test
export DUSK_DB_PASSWORD=dusk-local-test-only DUSK_DB_PREFIX=dusk_
php bin/migrate
php bin/migrate
```

The same environment settings configure the Symfony connection service and the migration runner. Host defaults to `localhost`, port to 3306, and the prefix to `dusk_`. Database name, user and password are required. On Unix, `localhost` uses the PDO driver's configured local socket. Use `127.0.0.1` for TCP. Remote TCP connections require `DUSK_DB_TLS_CA` pointing to a readable CA bundle and use server certificate verification. Set credentials in private process configuration. On PHP-FPM, ensure the pool passes those variables to PHP. Keep CA files and configuration outside `public/`.

Use a separate, database-scoped migration account whenever the host permits it. The application account should have only the permissions required for runtime queries. Configure databases with `utf8mb4`, `utf8mb4_unicode_ci`, and InnoDB. The connection initializes the session to UTC and sets the compatible connection collation. Prefixes use 2 to 32 lowercase ASCII characters, starting with a letter, permitting digits and underscores, and ending with an underscore. Keep the prefix stable for an installation. The name helper enforces the 64-byte identifier limit.

The command initializes the Doctrine version ledger and applies the registered initial owner schema migration. The operator setup command runs the migrations itself on an unused prefix. Running migration ahead of operator setup will cause the unused-prefix check to fail. See the [migration recovery rules](database.md#migrations-and-recovery) for locks, artifact checksums and incident handling. The HTTP liveness check is independent of database connectivity.

## Run tests without Docker

Provision a disposable MariaDB 11.4 or MySQL 8.4 instance on loopback with an InnoDB database named `dusk_test`, a database-scoped `dusk_test` account, and the charset and collation above. It can be a locally installed server or an isolated development server forwarded to loopback. Give the fixture account DDL and DML permissions within that database. Set `DUSK_TEST_DB_PASSWORD` if the fixture password differs and set the matching engine port override.

```sh
bash scripts/check-database.sh mariadb
bash scripts/check-database.sh mysql
```

The tests verify the selected server version and recreate only `dusk_test_fixture` and `dusk_test_schema_migrations` in the disposable database. Each engine test covers session settings, migration idempotency, interruption after DDL, lock contention, unknown history, Unicode and transaction commit and rollback. `composer check` also runs the database configuration and connection failure tests without a live DB.

## Stop or reset development services

Stop or remove the containers while keeping both databases on disk.

```sh
docker compose -p dusk-m12 --profile mariadb --profile mysql stop
docker compose -p dusk-m12 --profile mariadb --profile mysql down
```

To intentionally erase only the MariaDB fixture volume, verify the project and volume name first, then run:

```sh
docker compose -p dusk-m12 --profile mariadb rm --stop --force mariadb
docker volume rm dusk-m12_mariadb-data
docker compose -p dusk-m12 --profile mariadb up -d --wait --wait-timeout 120
```

For MySQL, use the `mysql` profile and service and the `dusk-m12_mysql-data` volume. Use these reset commands only for the disposable development project.


## Installer database preflight

With the development database settings exported, run `php bin/check-install-database` against an unused prefix. This read-only command verifies connectivity, the MariaDB 11.4/MySQL 8.4 server line, schema collation and that no visible table or view uses the selected prefix. It refuses to pass after the fixture migration creates that prefix. CI exercises both outcomes on both database engines.

The command does not establish DDL privileges or reserve the prefix. A future installer needs explicit permission verification, a dedicated schema and serialization before migrations.

Verify installer failure with a read-only database account by running `bash scripts/check-setup-database-denial.sh mariadb dusk-ci` against the disposable Compose project. Use `mysql` for the other profile. The test creates and removes a unique fixture account. It verifies that the read-only preflight succeeds, schema creation fails with a generic message, no tables are created, and the consumed attempt stays disabled. Use only a development or CI Compose project.
