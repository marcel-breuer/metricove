# Offline web use

Metricove is an installable progressive web app (manifest with PNG and maskable icons, service worker). Offline support is deliberately narrow: **shopping lists and household tasks**. Everything else needs a connection.

## What works offline

- The app shell loads from the service worker cache. The home page, `/modules/shopping` and `/modules/tasks` are cached; other pages need a connection.
- The last shopping lists (with their items) and the last unfiltered task list this browser loaded stay readable.
- Checking or unchecking a shopping item and completing a task are queued on the device and replayed when the connection returns.
- Reading works the same on a poor connection: a failed request (not only a missing network flag) falls back to the saved copy and queues the change.

## What does not work offline

Creating, editing or deleting records, changing permissions, searching, MCP, assistant and every other module. Buttons that need the server fail with the normal error message.

## How syncing works

1. A change is stored with the record version the device last saw (`expected_version`). Several taps on one record collapse into the final intent.
2. When the browser is online again, queued changes are replayed oldest first.
3. After each success the next queued change to the same record continues from the version the server returned, so a chain of offline changes does not conflict with itself.
4. The server stays authoritative. A `409` (someone else changed it), `403` (you lost access), `404` (record is gone) or `422` is never retried or force-applied. The change is kept as a **conflict** and shown in a banner with **Apply again** (re-queues it on the current server version) and **Discard**. Later changes to the same record wait until the conflict is resolved.
5. A `401`, a `429`, a server error or a network failure pauses the replay and keeps every queued change.

## Privacy

Offline data is stored in the browser (IndexedDB) and is scoped to the signed-in member. It is deleted on sign-out and when a different member signs in on the same browser. API responses are never cached by the service worker; the cached page HTML contains no household data. Browser storage can be cleared by the operating system at any time, so offline copies are a convenience, not a backup.

## Implementation

- `apps/web/src/lib/offline-queue.ts`: storage-independent queue, replay and conflict rules (unit tested).
- `apps/web/src/lib/offline.ts`: IndexedDB adapter, snapshots, account scoping, sync and conflict resolution.
- `apps/web/src/service-worker.ts`: app shell caching.

## Shared interface states

Use `EmptyState` for missing records, `Skeleton` while content is loading, and `ErrorState` when a view can be retried. Use the compact `EmptyState` variant inside cards and tabs and a line or short list `Skeleton` for secondary panels. Show load errors before empty results and wire retry to the same loader with the current filters, page, or record. Keep mutation and validation messages near the controls that raised them. Keep state copy in the shared English and German translation catalog. Only pass an empty-state action when the current member has the matching create capability; the component does not infer permissions.
