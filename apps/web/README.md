# Metricove web app

The web app uses SvelteKit, TypeScript, Tailwind CSS 4, shadcn-svelte and the Bun server adapter. Use Bun 1.4 or newer.

```sh
bun install --frozen-lockfile
bun run dev --host 0.0.0.0
```

The app is served at `http://localhost:5173`; its JSON health check is at `/health`.

Add registry components from `apps/web` with `bunx shadcn-svelte@latest add <component>`. The CLI installs them in `src/lib/components/ui`. Use existing wrappers in `src/lib/ui` where they provide the app's shared behavior. Neutral surface, area color and shared surface utilities live in `src/app.css` and follow the app's light and dark theme preference. Content surfaces are opaque; blur is reserved for shell chrome and transient menus.

Run the frontend checks with

```sh
bun run check
bun run --bun build
```

## Standard action labels

Use `ACTION_LABELS` from `src/lib/action-labels.ts` for standard action buttons: Create/Erstellen for new top-level records, Add/Hinzufügen for items added to an existing collection, Edit/Bearbeiten, Delete/Löschen for permanent deletion, Remove/Entfernen for unlinking, Save/Speichern, and Cancel/Abbrechen. Use the shared `Button` variants consistently: primary for create/save, secondary for edit, ghost for cancel, and destructive ghost for row deletion. Prefer `RowActions` for paired row actions; it keeps Edit before Delete or Remove.
