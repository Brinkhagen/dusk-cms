# Codex Cloud development environment

Status: repository-side setup prepared; the reusable Codex environment itself must be created/published and validated in the owner's ChatGPT/Codex account.

## Environment configuration

- Name: DUSK CMS Development
- Repository: Brinkhagen/dusk-cms; default branch main
- Runtime target: PHP 8.5 latest supported patch, required extensions and Argon2id; Composer 2; Node.js 24 LTS with npm; Python 3; Git. Test PHP 8.6 separately. Docker/Compose and MariaDB 11.4/MySQL 8.4 services are M1 work; if Docker is unavailable, use supported local disposable services and document differences.
- Use the existing repository checkout; no extra worktree by default.
- Environment visibility: private to authorized maintainers. No production secrets, SSH keys, hosting credentials or customer data. Use package-manager network access during setup; allow required domains only when needed. Do not grant unrestricted network access just to avoid prompts.
- Install script (from the repository root): bash scripts/setup-dev.sh
- Start/verification command for the current phase: python3 scripts/check-foundation.py && php tests/platform-requirements.php && php scripts/check-platform.php
- No web server exists yet. Do not report a rendered homepage until the M1 kernel and actual start script exist.

The setup script verifies prerequisite runtimes and installs locked dependencies if manifests exist. It deliberately does not install OS packages or execute remote installer scripts. Configure the required runtimes using the Codex setup conversation or trusted OS/package sources first. The PHP probe checks the CLI environment only; production PHP-FPM, web root, database and HTTPS still require separate verification.

## Create and publish

In Codex, open Work in > Cloud, select/create an environment (or Settings > Codex Cloud > Environments). Select the repository, request the runtimes above, run the repository script and inspect the setup report. Save/publish only after commands actually pass. For the legacy Cloud environment, use the same commands in its setup/maintenance fields. Re-publish after dependency/runtime changes.

Official guide: [Codex Cloud environments](https://learn.chatgpt.com/docs/environments/cloud-environments).

## First development task

Read AGENTS.md and the accepted architecture/roadmap. Implement M1 as a narrow PR: a minimal Symfony 7.4 LTS kernel with Composer lock, secure public/ front controller, health endpoint with no sensitive diagnostics, development config, PHPUnit smoke tests and PHPStan; add reproducible local/Codex start and validation commands. Add Docker and database integration in follow-up PRs. Pin runtime/dependency versions, validate requirements, do not implement installer authentication or extension execution in this task, do not create fake dashboard features, and do not deploy. Report exact tests, failures, changed files and risks. Update roadmap only when acceptance evidence exists.

Use the repository's [AGENTS.md](../AGENTS.md) as the source of agent rules. No hidden approvals bypass or production access.
