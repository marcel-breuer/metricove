# Metricove

**An open-source, self-hosted web app for household records and shared everyday tasks.**

> **Status:** First-run setup, sign-in, email invitations, household administration and the API services for the modules below are implemented. The SvelteKit app and Docker Compose runtime are in place; module development continues.

Each installation serves one household. Members can record utility readings, vehicle details, expenses, custom measurements, recipes, meals, shopping lists and household tasks. Administrators enable modules and manage member access.

## Interface

The web app opens on the sign-in screen. The first administrator uses `/setup`; invited members create accounts from their invitation links. After sign-in, navigation and available actions follow the enabled modules and each member's permissions. The interface supports light, dark and device-selected appearance.

## Product principles

- **One installation, one household.** Independent installations have independent databases and accounts.
- **Multiple household members.** The first registered account is an administrator; admins invite users **by email address only**. A household always has **at least one active administrator**.
- **Modular features.** Admins enable modules installation-wide and grant module permissions per user. Disabled modules keep their existing data but expose no functionality via UI, API, jobs, or AI tools.
- **Respect privacy.** Private user records remain private from other household members, including administrators, unless explicitly shared.
- **AI without lock-in.** A permission-aware assistant and MCP tools support configured local or hosted providers. AI writes require user approval.
- **Self-host first.** A reproducible Docker Compose deployment and documented backup/restore procedures are release requirements.
- **Open contributions.** Both humans and coding agents follow the same documented conventions.

## Implemented modules

| Module | Current capabilities |
| --- | --- |
| **Core (always enabled)** | First-run setup, sign-in, email-only invitations, member/admin management, module permissions, reminders, AI assistant and MCP access |
| Tracking | Private and household trackers, typed measurements, attachments and history |
| Utilities | Electricity, water and gas meters, readings and usage history |
| Vehicles | Odometer readings, maintenance, insurance and costs |
| Receipts | Private receipt archive, reviewed local OCR and linked expense or vehicle-cost records |
| Recipes | Recipes, ingredients, servings, instructions, categories and favorites |
| Meal Planning | Weekly meals using saved recipes or free-text dishes |
| Pantry | Inventory, quantities, storage, expiry dates and stock events |
| Shopping | Private and shared lists, items, quantities and check-off history |
| Tasks | Private and shared tasks, assignments, due dates, recurring chores and completion history |
| Notes | Private Markdown notes, folders, tags and optional household sharing |
| Analytics | Charts for data the member can access across enabled modules |

Modules should integrate with each other **without unnecessary hard dependencies**. For example, Shopping must work without Recipes, and Meal Planning must support meals entered without a saved recipe.

## Roadmap

- **Health (future):** Opt-in, strictly private personal health and fitness metrics.

## Technology in use

- **Backend:** Laravel / PHP, API-first modular monolith
- **Frontend:** SvelteKit, TypeScript, Tailwind CSS 4 and shadcn-svelte for an accessible, responsive UI
- **Storage:** PostgreSQL, persistent media files; Redis for queues/cache as needed
- **Runtime:** Docker Compose runs the API, web, Nginx gateway, PostgreSQL, Redis, Mailpit, queue worker and scheduler. The gateway publishes the app port; Mailpit's UI is bound to localhost for local email inspection.
- **Deployment:** Docker Compose and optional Coolify integration. Each installation defines its own private deployment address.

See [architecture](docs/architecture/overview.md) and [module contract](docs/modules/README.md) for design decisions. Release versions and image operations are documented in [the release guide](docs/releases.md). Automation and AI agents: [REST API guide](docs/api/README.md) with the [OpenAPI contract](docs/api/openapi.yaml), and the [MCP server guide](docs/mcp/README.md) with its [tool catalogue](docs/mcp/tools.md). The full list is in the [documentation index](docs/README.md).

## Docker Compose

Install Docker Engine and the Docker Compose v2 plugin for your operating system. On Linux, your account must be allowed to access Docker; starting its service may ask for `sudo`. On macOS, install Docker Desktop. `start.sh` starts an installed Docker service or Docker Desktop when it is stopped, but it does not install Docker itself.

```sh
./start.sh
```

On first start, the script creates a private `.env` with fresh application and database secrets, validates the Compose configuration, builds the application images, starts all services, and waits for their health checks. It never replaces an existing `.env` or removes Docker volumes. Open the web app at the URL printed by the script; the first-run administrator form is available at `/setup`. The API health endpoint is `/api/health` and the web health endpoint is `/health`.

Run `./start.sh` again after restarting the machine or pulling code updates. It rebuilds the local images and starts or updates the services. The generated `.env` is excluded from Git. Set `APP_URL` to the public URL and set `SESSION_SECURE_COOKIE=true` when TLS is terminated by a reverse proxy. Mailpit is an optional Compose profile; enable it with `COMPOSE_PROFILES=mailpit` in `.env`. With that profile enabled, application email is captured by Mailpit; open `http://localhost:8026` to inspect password reset and invitation emails. The UI is bound to `127.0.0.1` and is not exposed to the LAN. Set `MAIL_HOST`, `MAIL_PORT`, and related SMTP variables in `.env` for real delivery.

Administrators can optionally restrict platform API access to specific IP addresses or CIDR networks under **General settings → Network access**. Leave the list empty to allow all addresses. If the installation is behind a reverse proxy, configure its exact IP address or CIDR in `TRUSTED_PROXIES`; see [network access restrictions](docs/operations/network-access.md).

PostgreSQL data, Redis queue data and Laravel application files use named Docker volumes. `docker compose down` preserves them; `docker compose down --volumes` deletes them. Back up the PostgreSQL and application-storage volumes before upgrades or destructive maintenance.

After a Conventional Commit change reaches `main`, GitHub Actions opens or updates a reviewable release pull request once the required checks pass. Merging that release pull request creates a GitHub Release and triggers publication of the API, web and gateway images to GHCR for `linux/amd64` and `linux/arm64`. Tags omit the leading `v` (for example, `0.1.0`); version tags are published once, and each release records its immutable image digests. New GHCR packages default to private; make each package public in its GitHub package settings if installations should pull without registry credentials. Set the `RELEASE_PLEASE_TOKEN_METRICOVE` repository secret as described in the [release guide](docs/releases.md#github-actions-setup). Set `APP_IMAGE_TAG` in `.env` to the release version, then run `docker compose pull` and `docker compose up -d --wait`. Back up persistent data before upgrades and follow the [upgrade and rollback steps](docs/releases.md#upgrade-and-rollback). A local Compose build targets the current host architecture.

## Development

Run the API and web app independently from their directories. The API needs PHP 8.3+ and Composer; the web app needs Bun 1.4+.

```sh
cd apps/api
composer install
cp .env.example .env
php artisan key:generate
php artisan serve --host=0.0.0.0 --port=8000
```

In another terminal:

```sh
cd apps/web
bun install --frozen-lockfile
bun run dev --host 0.0.0.0
```

The API health checks are `/up` and `/api/health`; the web health check is `/health`. Run `composer test` in `apps/api`, then `bun run check` and `bun run --bun build` in `apps/web` to validate the scaffold. Data-backed API features require reachable PostgreSQL and Redis services configured through environment variables.

## Contributing

We welcome bug reports, feature proposals, documentation, tests and code contributions. Start with [CONTRIBUTING.md](CONTRIBUTING.md). Development tasks, automated testing and release work are managed in [GitHub Issues](https://github.com/marcel-breuer/metricove/issues).

**AI coding agents:** Read the canonical [AGENTS.md](AGENTS.md) first, then load only relevant [shared skills](.agents/skills/README.md). Every change must respect access controls, modularity and test requirements.

## Project status and licensing

Metricove is published under the [MIT License](LICENSE). Community contributions are welcome under the policies in [CONTRIBUTING.md](CONTRIBUTING.md).

Release conventions use pre-1.0 SemVer, a maintained changelog, successful CI and reproducible multi-architecture images. Track release work in GitHub Issues.
