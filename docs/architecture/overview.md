# Metricove architecture — proposed

> The API, web application, Docker Compose runtime, one-time household setup, session authentication, member profiles and password recovery are implemented. Invitations and domain modules are being delivered incrementally; see GitHub Issues and PRs for current status.

## Deployment and tenancy
A self-hosted installation represents **exactly one household**, with one independent PostgreSQL database and persistent file store. Multiple installations are supported but there is no multi-household tenancy in one deployment. The first sign-up is a one-time, atomic setup and creates an active administrator. Public registration stops after setup.

The backend is a Laravel modular monolith; the frontend is SvelteKit with Tailwind CSS 4 and shadcn-svelte. Registry components live in `apps/web/src/lib/components/ui`, Metricove wrappers live in `apps/web/src/lib/ui`, and `apps/web/src/app.css` maps the active Metricove palette to the shadcn theme and defines the shared neutral surface utilities. Content cards and dialogs are opaque; blur is reserved for shell chrome and transient menus. Docker Compose runs a gateway, API, web, queue worker, scheduler, PostgreSQL and Redis, with Mailpit available as an optional profile. The Nginx gateway publishes the application port; Mailpit's UI is bound to localhost for local email inspection. Database, Redis, SMTP, PHP-FPM and Bun stay on private Compose networks. Operators choose domains and credentials in private configuration. When the Mailpit profile is enabled, email is captured locally; installations that deliver real email must set their SMTP configuration.

## Administration and invitations
The household may have multiple active admins but **never fewer than one**. All role changes and user deactivations/removals must share a database transaction/lock so simultaneous requests cannot remove the last admin. Admin invitations require **only the email address**, normalized and unique, with a single-use expiring token bound to a verified recipient email. SMTP settings are per installation. The invited user selects their password and display name.

## Module capability model
`Core` (auth, members, settings, module permissions, audit and the permission-aware read-only AI assistant) is always available. Optional modules are disabled by default and declare a stable key, capabilities, migrations, API routes, frontend navigation and opt-in cross-module contracts. Enabling a module grants all four existing capabilities (`view`, `create`, `edit`, `manage`) to each active member in the same transaction; an administrator can then narrow access per member. New invitees receive those capabilities for modules already enabled when they accept. There is no distinct `delete` capability; delete operations use the relevant existing `edit` or `manage` check. Every operation must validate enabled state + user capability + record visibility at the backend. Disabled modules retain existing data; they cannot be accessed by UI, REST, queues or AI/MCP tools.

The web application supports Light, Dark and System appearance preferences. System is the default and tracks the browser preference; explicit choices are stored in the browser. Shared Svelte UI components provide consistent page headings, panels, buttons, fields, notices and switches.

Module list: Tracking, Utilities, Vehicles, Receipts, Recipes, Meal Planning, Pantry, Shopping, Tasks, Analytics and AI; future Health. Health and other private records cannot be disclosed merely because a requester is an administrator.

## Food modules
- **Recipes:** ingredient quantities, servings, steps, tags/categories and optional pictures.
- **MealPlanning:** week/day/meal slots; optional recipe reference OR free-text dish.
- **Shopping:** shared lists, items, check-off and optional imported ingredient suggestions.
Each module must operate independently where sensible. Cross-module interactions must check both modules' enabled states and caller permissions. Shopping and Meal Planning do not change recipe data or create side effects in other modules.

## AI architecture
An optional local or remote AI provider adapter supports narrow, typed domain tools. Supported remote choices include Claude, Gemini and OpenRouter alongside OpenAI-compatible endpoints. Laravel applies the same authorization logic regardless of UI, REST or MCP caller. No direct LLM-supplied SQL. Writes require preview, explicit human approval, idempotency and audit. Core operations do not require an AI provider.

## Household automation execution

The scheduler runs `automations:scan` every 15 minutes. Each rule executes in a database transaction that serializes changes to household access and locks the rule before checking its current configuration. The runner resolves the active owner, rechecks module and resource access through the shared policy service, and calls the existing Shopping, Tasks or Notifications service. The action, run record and trigger state commit together. The catalogue writes only local application data and defines no user-authored code or callable commands. See the [household automation contract](../modules/README.md#household-automations) for trigger and privacy semantics.

## Data integrity and operations
Money and physical quantities are decimal with explicit currency/units. Schema changes are versioned Laravel migrations; background jobs are idempotent and verify active module state at execution time. Persistent database/media backups and restore drills, secure secrets, healthchecks and tested upgrades are release requirements.

## Decision log
- ADR-001: one installation / one household.
- ADR-002: admin-activated modules + separate user permissions.
- ADR-003: modules ship as reviewed code, not arbitrary runtime-installed PHP.
- ADR-004: first user admin; >=1 active admin protected under concurrent changes.
- ADR-005: reproducible multi-stage container packaging.
- ADR-006: open-source contribution and issue/PR standards.
- ADR-007: canonical AGENTS.md with shared skills.
- ADR-008: operator-specific deployment details stay out of version control.
