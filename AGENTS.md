# Metricove — Repository Agent Rules

These instructions apply to humans and AI assistants (Codex, Copilot, Claude Code, etc.). This file is the **canonical repository-wide source of agent rules**. Tool-specific adapters reference it rather than duplicating rules. Read the closest local `AGENTS.md` if present, plus only the relevant [.agents/skills](.agents/skills/README.md).

## Product boundaries — do not violate
1. **Exactly one household per installation.** No multi-tenant accounts or multiple households per deployment.
2. **First registered user becomes an admin**, once, atomically. After setup, only invited users may register.
3. **At least one active admin always exists.** Multiple admins are permitted. Prevent removing, suspending, deactivating, or demoting the final active admin with a database-backed concurrency-safe invariant.
4. **Invitation identity is the email address only.** Admin supplies only email; an expiring, single-use invite is bound to recipient email; recipient chooses display name and password. Mail delivery uses per-installation SMTP configuration.
5. **Admin-controlled modules.** Core cannot be disabled. Optional modules are enabled household-wide and individually granted to members. Backend, frontend, jobs, REST and AI/MCP must enforce the same policy. Disabled modules preserve existing data.
6. **Private data stays private**, including against admins, unless explicit resource-level permission allows access. No sensitive values in logs, docs, tests or AI-provider prompts by default.
7. **AI is strictly permission-bound.** Only typed, registered server-side actions; no model-provided raw SQL or arbitrary command execution. User approval and audit required for writes.
8. **Food functionality is modular**: Recipes, MealPlanning and Shopping are independently enabled. Shopping works alone; meal plans can use free-text dishes without Recipes.
9. **No private deployments in git.** Never commit actual internal hostnames, credentials, server paths or unrelated repository references. Use placeholders and runtime environment variables.

## Architecture
- Modular Laravel/PHP backend, REST API, Laravel Policies, PostgreSQL, Redis queues, versioned migrations.
- SvelteKit + TypeScript + Tailwind CSS 4 + shadcn-svelte responsive web frontend; accessible and mobile-first.
- Self-hostable with Docker Compose; current topology: Laravel API, Bun web, Nginx gateway, worker/scheduler, PostgreSQL, Redis. Only the gateway publishes a host port.
- Code-shipped domain modules: Core, Tracking, Utilities, Vehicles, Finance, Receipts, Recipes, MealPlanning, Shopping, Analytics and Import; Health considered later. The permission-aware AI assistant is a Core app feature, not a separately enabled module.
- See [architecture](docs/architecture/overview.md) and [module contracts](docs/modules/README.md). The API, web scaffold and Compose runtime are implemented; household setup and product modules are still being delivered incrementally. Do not claim unimplemented product behavior exists.

## Contribution workflow
1. Read the assigned GitHub Issue, acceptance criteria, current repository layout, applicable agent rules and 1–2 relevant skills.
2. Implement the smallest complete feature. Keep controller/API layers thin; put logic in services, policies and typed domain operations. Preserve module boundaries and maintainability.
3. Use Laravel/Pest, Pint, static analysis and SvelteKit typechecking/tests/build when those toolchains exist. Add authorization and negative tests; verify admin race conditions and disabled module behavior.
4. Use transaction-safe migrations and explicit units/decimal money. Preserve backup/upgrade compatibility.
5. Update contract docs for new module surfaces and user-visible setup changes.
6. Open **one issue-linked pull request**, assign the issue to the maintainer, report exact validation commands/results and known limitations. Merge only when branch protection and required checks pass.
7. Use Conventional Commits and Semantic Versioning. A separate GitHub Issue documents each release or testing change.

**Security review always wins over convenience.** No shortcuts by hiding navigation instead of enforcing server-side checks. Never assert unexecuted tests passed. For work on dependencies, containers, permissions, AI or modules, load the corresponding [skill](.agents/skills/README.md).

## UI analysis and design changes

Metricove uses shadcn-svelte. Reuse its shared components and theme variants. Content cards stay opaque and neutral with a 20px radius, hairline, and soft neutral light shadow; dark depth comes from surface steps and hairlines. Blur belongs to shell chrome, menus, popovers, sheets, and the command palette. Dialogs stay opaque. Teal is the only action color; area colors are reserved for icon tiles and chart marks. Draw charts with `Chart` and `Sparkline` from `src/lib/ui`. Keep behavior, responsive access, and localization intact; add no component library.

For UI changes, use the repository skill `$ui-polish` at [.agents/skills/ui-polish/SKILL.md](.agents/skills/ui-polish/SKILL.md) and follow [Frontend components and i18n](.agents/skills/frontend-components-i18n/SKILL.md). Review rendered pages in both themes and supported languages before finishing.

## CI/CD pipeline

Pull requests and pushes to `main` run the backend and frontend tests, formatting, PHPStan, the frontend type check, and the PostgreSQL-specific backend tests in GitHub Actions. Dependency audits run weekly or manually and do not block pull requests.

**Workflows**
- `quality-gates.yml` (pull requests and pushes to `main`): backend unit and feature tests (`composer test`, PHP 8.4, SQLite), Pint (`composer pint:check`), PHPStan (`composer analyse`), frontend unit tests (`bun test`), the Svelte type check (`bun run check`), and the full backend suite on PostgreSQL. The PostgreSQL job also runs the three PostgreSQL-specific concurrency regression tests with `pcntl`/`posix`; it runs only when `apps/api` changes. Required for release automation.
- `quality-gates.yml`, job `Frontend accessibility` (pull requests and pushes to `main`, only for changes in `apps/web`): Playwright Chromium runs the rendered axe checks and the 320px reflow checks. For branch protection, the maintainer must add the `Frontend accessibility` check as a required status check.
- `dependency-audit.yml` (weekly and manual): Composer and Bun dependency audits.
- `dependabot-auto-merge.yml` (after a successful same-repository pull request run of `quality-gates.yml`): merges only an open Dependabot pull request against `main` at the tested revision, then starts the `main` workflows.
- `compose-build.yml` (pushes to `main` only): checks the Compose configuration, validates the release images for AMD64 and ARM64 without publishing them, and runs the upgrade/rollback and backup/restore smoke tests. The smoke tests run for release commits, manual runs, and changes to deployment-relevant files. This is a release gate and does not run for pull requests.
- `release-please.yml` (after a successful `compose-build.yml` run on `main`, or manual): creates or updates the release pull request, tags, and GitHub releases. It waits for successful `quality-gates.yml` and `compose-build.yml` runs for the same commit.
- `publish-images.yml` (release `published`): publishes the API, web, and gateway container images. It checks the tag format, the CHANGELOG entry, and successful `main` CI for the release commit.

**Rule: run all pipeline steps locally before every pull request**

Run the commands of the relevant jobs locally and record the results in the pull request description:
- `cd apps/api && composer install && composer test` (if `composer test` fails locally because of the Composer version or `memory_limit`: `php -d memory_limit=-1 artisan test`)
- `cd apps/api && composer pint:check && composer analyse`
- `cd apps/web && bun install --frozen-lockfile && bun test`
- `cd apps/web && bun run check`
- `cd apps/web && bun run test:e2e` (requires Playwright Chromium)
- PostgreSQL-specific backend regressions run in the PostgreSQL job. To run them locally, use `DB_CONNECTION=pgsql` and install the `pcntl` and `posix` extensions.
- For changes to `compose.yaml` or Dockerfiles: `docker compose --env-file .env.example config --quiet` and the smoke scripts from `compose-build.yml`
- Check release workflows for syntax only. Do not publish real releases, tags, or images.
