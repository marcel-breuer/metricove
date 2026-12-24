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

> UI is built with the latest shadcn. Use shadcn components for all new and changed UI, add them via the shadcn CLI, apply the glass look through the theme and variants, and keep the existing design tokens and colors. Do not introduce another component library or hand-rolled replacements for components shadcn provides.

Metricove uses shadcn-svelte in its SvelteKit UI. For new UI views, redesigns, and targeted UI reviews, use the repository skill `$ui-polish` (vendored from unslop) at [.agents/skills/ui-polish/SKILL.md](.agents/skills/ui-polish/SKILL.md). Audit the rendered interface before proposing or making visual changes, then follow the skill's direction and review steps. Preserve Metricove's branding, design tokens, shared component APIs, responsive behavior, accessibility, and localization rules in [Frontend components and i18n](.agents/skills/frontend-components-i18n/SKILL.md). Keep existing product behavior and agent rules; make only changes supported by the audit, and do not introduce a full redesign without the user's request.

## CI/CD-Pipeline

PR- und Main-CI führt Backend- und Frontend-Tests aus. Formatierung, PHPStan, Frontend-Typecheck und die PostgreSQL-spezifischen Backend-Tests laufen ebenfalls in GitHub Actions. Abhängigkeitsaudits laufen nur wöchentlich/manuell und blockieren keine Pull Requests.

**Behaltene Workflows**
- `quality-gates.yml` (PR und push auf `main`): Backend-Unit-/Feature-Tests (`composer test`, PHP 8.4, SQLite), Pint (`composer pint:check`), PHPStan (`composer analyse`), Frontend-Unit-Tests (`bun test`), Svelte-Typecheck (`bun run check`) und die vollständige Backend-Test-Suite auf PostgreSQL. Die PostgreSQL-Umgebung führt auch die drei PostgreSQL-spezifischen Concurrency-Regressionstests mit `pcntl`/`posix` aus; dieser Job läuft nur bei Änderungen unter `apps/api`. Required für Release-Automation.
- `quality-gates.yml`, Job `Frontend accessibility` (PR und push auf `main`, nur bei Änderungen unter `apps/web`): Playwright Chromium führt die gerenderten axe-Prüfungen und 320px-Reflow-Checks aus. Für Branch Protection muss der Maintainer den neuen Check `Frontend accessibility` als required status check ergänzen.
- `dependency-audit.yml` (wöchentlich und manuell): Composer- und Bun-Abhängigkeitsaudits.
- `dependabot-auto-merge.yml` (Dependabot-PRs): wartet auf alle Checks des PR und merged dann automatisch.
- `compose-build.yml` (nur push auf `main`): Compose-Konfiguration prüfen, Release-Images für AMD64/ARM64 validieren (ohne Veröffentlichung), Upgrade-/Rollback- und Backup-/Restore-Smoke-Tests. Die Smoke-Tests laufen bei Release-Commits, manuellen Läufen und Änderungen an Deployment-relevanten Dateien. Release-Gate, keine PR-Läufe.
- `release-please.yml` (nach erfolgreichem `compose-build.yml`-Lauf auf `main`, manuell): Release-PR erstellen/aktualisieren, Tags und GitHub-Releases erzeugen. Wartet auf erfolgreiche `quality-gates.yml`- und `compose-build.yml`-Läufe für denselben Commit.
- `publish-images.yml` (Release `published`): Container-Images für API, Web und Gateway veröffentlichen. Prüft Tag-Format, CHANGELOG-Eintrag und erfolgreiche Main-CI für den Release-Commit.

**Regel: Vor jedem PR lokal alle Pipeline-Schritte ausführen**
Vor dem PR die Befehle der PR-relevanten Jobs lokal ausführen und die Ergebnisse in die PR-Beschreibung schreiben:
- `cd apps/api && composer install && composer test` (falls `composer test` lokal wegen Composer-Version oder `memory_limit` scheitert: `php -d memory_limit=-1 artisan test`)
- `cd apps/api && composer pint:check && composer analyse`
- `cd apps/web && bun install --frozen-lockfile && bun test`
- `cd apps/web && bun run check`
- `cd apps/web && bun run test:e2e` (Playwright Chromium muss installiert sein)
- PostgreSQL-spezifische Backend-Regressionen laufen im PostgreSQL-Job; lokal müssen sie mit `DB_CONNECTION=pgsql` und installierten `pcntl`-/`posix`-Extensions ausgeführt werden.
- Bei Änderungen an `compose.yaml` oder Dockerfiles: `docker compose --env-file .env.example config --quiet` und die Smoke-Skripte aus `compose-build.yml`
- Release-Workflows nur syntaktisch prüfen. Keine echten Releases, Tags oder Images veröffentlichen.
