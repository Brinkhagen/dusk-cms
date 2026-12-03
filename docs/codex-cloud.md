# Codex Cloud development environment

Configure the development tools in the reusable Cloud environment. The repository setup and start commands are the same in Cloud and on a local workstation.

## Environment configuration

- Name: DUSK CMS Development
- Repository: Brinkhagen/dusk-cms; default branch main
- Runtime target: PHP 8.5 latest supported patch, required extensions and Argon2id; Composer 2; Node.js 24 LTS with npm; Python 3; Git. Test PHP 8.6 separately. With Docker available, use the pinned MariaDB 11.4 and MySQL 8.4 Compose services.
- Use the existing repository checkout; no extra worktree by default.
- Environment visibility: private to authorized maintainers. No production secrets, SSH keys, hosting credentials or customer data. Use package-manager network access during setup; allow required domains only when needed. Do not grant unrestricted network access just to avoid prompts.
- Install script (from the repository root): bash scripts/setup-dev.sh
- Verification command: `bash scripts/setup-dev.sh && composer check && composer audit --locked --abandoned=fail && bash scripts/check-http.sh`.
- Start command: `bash scripts/start-dev.sh`. Request `http://127.0.0.1:3000/health` from the Cloud terminal. The loopback server is intended for development.

The setup script verifies prerequisite runtimes and installs locked dependencies. Configure the required runtimes through the Codex setup conversation or trusted package sources. If a restored checkout starts at an older revision, compare it with `origin/main` before running checks and preserve any existing edits. Check `php -v`, `composer --version` and `node --version` in the active shell. The PHP probe covers the CLI environment. Verify PHP-FPM, web root configuration, database access and HTTPS on their target hosts.

See the [local development guide](development.md) for runtime modes, startup and the HTTP contract.

Use the [development database guide](development-database.md) when the Cloud machine provides Docker Compose. With a native or forwarded disposable database, run the same checks from the Cloud terminal without Docker.

## Create and publish

In Codex, open Work in > Cloud, select/create an environment (or Settings > Codex Cloud > Environments). Select the repository, request the runtimes above, run the repository script and inspect the setup report. Save/publish only after commands actually pass. For the legacy Cloud environment, use the same commands in its setup/maintenance fields. Re-publish after dependency/runtime changes.

Official guide: [Codex Cloud environments](https://learn.chatgpt.com/docs/environments/cloud-environments).

## Application scope

Issue [#2](https://github.com/Brinkhagen/dusk-cms/issues/2) is the Symfony kernel slice. Docker and database integration are tracked in [#3](https://github.com/Brinkhagen/dusk-cms/issues/3). Follow [AGENTS.md](../AGENTS.md) for scope and verification.
