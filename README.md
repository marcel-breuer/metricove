# Metricove

[![Quality gates](https://github.com/marcel-breuer/metricove/actions/workflows/quality-gates.yml/badge.svg)](https://github.com/marcel-breuer/metricove/actions/workflows/quality-gates.yml)
[![Release](https://img.shields.io/github/v/release/marcel-breuer/metricove)](https://github.com/marcel-breuer/metricove/releases)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

Metricove is a self-hosted web app for running a household together. Track utility readings, vehicles, and receipts, plan meals and shopping, and share tasks and notes.

Each installation serves one household and keeps its own database. You choose which modules to use and what each member can access. The interface is available in English and German.

> [!NOTE]
> Metricove is in active development before version 1.0. Back up your data before every upgrade.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.png">
  <img src="docs/images/overview-light.png" alt="Metricove overview page with due tasks, today's meals, a shopping list, and the latest water, gas, electricity, and odometer readings">
</picture>

## Screenshots

| Utilities | Meal planning | Tasks |
| --- | --- | --- |
| [![Electricity meter page with the latest usage and a bar chart of consumption over twelve months](docs/images/utilities.png)](docs/images/utilities.png) | [![Weekly meal plan with breakfast, lunch, and dinner for each day](docs/images/meal-planning.png)](docs/images/meal-planning.png) | [![Household task list with due dates, priorities, assignees, and recurring chores](docs/images/tasks.png)](docs/images/tasks.png) |

All screenshots show demo data.

## Modules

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

Modules can be switched on and off without losing data, and each one works on its own. For example, you can plan meals without saving recipes.

## Privacy and access

- Members join by email invitation. The first account is an administrator, and a household always keeps at least one.
- Private records stay private, even from administrators, unless their owner shares them.
- The AI assistant is optional and works with local or hosted providers. It respects member permissions, and every change it proposes needs approval.

## Quick start

You need Docker Engine with the Compose v2 plugin, or Docker Desktop.

```sh
git clone https://github.com/marcel-breuer/metricove.git
cd metricove
./start.sh
```

The script creates a private `.env` file with new secrets, builds the images, starts all services, and prints the address. Open `/setup` there to create the first administrator account.

Run `./start.sh` again after a restart or update. It never replaces an existing `.env` file or deletes data.

## Configuration

Set these values in `.env`:

| Setting | Purpose |
| --- | --- |
| `APP_URL` | Public address of the installation |
| `SESSION_SECURE_COOKIE` | Set to `true` when a reverse proxy provides HTTPS |
| `TRUSTED_PROXIES` | Exact IP address or CIDR range of your reverse proxy |
| `MAIL_HOST`, `MAIL_PORT` | SMTP server for invitations and password resets |
| `COMPOSE_PROFILES` | Set to `mailpit` to catch all email locally at `http://localhost:8026` |
| `APP_IMAGE_TAG` | Release version to run when you use the published images |

Administrators can restrict API access to certain networks; see [network access](docs/operations/network-access.md).

## Updates and backups

Images for `linux/amd64` and `linux/arm64` are published to the GitHub Container Registry for each release. To use them, set `APP_IMAGE_TAG` to the version without the leading `v`, then run:

```sh
docker compose pull
docker compose up -d --wait
```

Follow the [upgrade and rollback steps](docs/releases.md#upgrade-and-rollback) and the [backup guide](docs/operations/backup-restore.md).

> [!WARNING]
> `docker compose down --volumes` deletes your data. `docker compose down` keeps it.

## Documentation

- [Documentation index](docs/README.md)
- [Architecture](docs/architecture/overview.md) and [module contract](docs/modules/README.md)
- [REST API](docs/api/README.md) and [OpenAPI contract](docs/api/openapi.yaml)
- [MCP server](docs/mcp/README.md) for AI agents

## Development

The backend is a Laravel API, and the frontend is a SvelteKit app. PostgreSQL stores the data, and Redis handles queues and caching.

The API needs PHP 8.3 or newer, Composer, PostgreSQL, and Redis:

```sh
cd apps/api
composer install
cp .env.example .env
php artisan key:generate
php artisan serve --host=0.0.0.0 --port=8000
```

The web app needs Bun 1.4 or newer:

```sh
cd apps/web
bun install --frozen-lockfile
bun run dev --host 0.0.0.0
```

More details are in the [API](apps/api/README.md) and [web app](apps/web/README.md) guides.

## Contributing

Bug reports, ideas, documentation, tests, and code are welcome. Start with [CONTRIBUTING.md](CONTRIBUTING.md) and the [open issues](https://github.com/marcel-breuer/metricove/issues). Please report vulnerabilities as described in [SECURITY.md](SECURITY.md).

## License

[MIT](LICENSE)
