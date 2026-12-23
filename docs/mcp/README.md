# MCP server guide

Metricove ships a [Model Context Protocol](https://modelcontextprotocol.io) server so MCP clients can read and change household data under the member's module settings. It is a thin layer over the same domain services, policies and module gates as the web UI and the [REST API](../api/README.md). There is no parallel business logic and no privilege shortcut.

- Endpoint: `POST /api/mcp` (Streamable HTTP without sessions, JSON-RPC). It supports protocol revision `2026-07-28` and older clients that start with `initialize`. `OPTIONS` answers CORS preflight.
- Authentication: a user-managed bearer token (`mtv_...`). OAuth discovery is not provided.
- Catalogue: see the [tool catalogue](tools.md). Use `tools/list` for what your token can currently do.

## Create a token

1. Sign in, open **Profile → Integrations**, and set the module access and approval policy in the permissions table. These settings apply to every token without its own `permission_overrides`, and your own module access still applies.
2. Choose a scope preset (Read only, Kitchen assistant, Household assistant or Full access), then adjust the selected scopes and expiry (30 or 90 days, one year, a custom 1–365 days, or none). The table hides scopes excluded by saved module settings. Presets include only scopes currently available to your account. **Always require my approval for changes** is on by default; turn it off to let the module settings decide. The server validates every submitted scope against current owner access when creating the token.
3. Copy the secret immediately. It is shown once and only its SHA-256 hash is stored.

Each module defaults to **Write with approval**. **No access** removes its tools and **Read only** rejects write tools. **Write without approval** runs writes immediately and records the token, module, action and the names of the submitted fields in the audit log. Deletes still require approval unless explicitly disabled in the member or token settings. Member capabilities and enabled modules always remain required. Token creation accepts an optional `permission_overrides` map; omitted modules inherit the member's settings. Select the `compact` MCP tool profile when creating a token to expose cross-module `search`, generic `get`, and authorized write tools; `full` remains the default and preserves the existing catalogue.

Scopes are `{module}:{view|create|edit|manage}` plus `core:profile:view`, `core:reminders:view` and `core:reminders:edit`. Reminder edits require both reminder visibility and the reminders module's write permission. `preview_snooze_reminder` takes an owned `reminder_id` and an `until` timestamp with a timezone. The timestamp must be in the future and at most 90 days away. Snoozing follows the usual preview and approval flow and hides the reminder from active lists, notifications and pending email delivery until that time. `preview_dismiss_reminder` permanently removes an owned reminder from the inbox; `preview_mark_reminder_done` marks it read, clearing its unread status while leaving it in the inbox. Offer the minimum: read-only scopes for reporting agents, `create` or `edit` only where the agent should propose changes. Revoke a token at any time in the same place.

## Client setup

Use your installation's address in place of `https://metricove.example`. Store the token in an environment variable or secret manager, not in a file that is committed.

Claude Code:

```sh
claude mcp add --transport http metricove https://metricove.example/api/mcp \
  --header "Authorization: Bearer $METRICOVE_MCP_TOKEN"
```

Claude Desktop, Cursor, VS Code and other clients that read an `mcpServers` JSON file:

```json
{
  "mcpServers": {
    "metricove": {
      "type": "http",
      "url": "https://metricove.example/api/mcp",
      "headers": { "Authorization": "Bearer ${METRICOVE_MCP_TOKEN}" }
    }
  }
}
```

Clients that only speak stdio can use a bridge such as `mcp-remote`:

```sh
npx mcp-remote https://metricove.example/api/mcp --header "Authorization: Bearer ${METRICOVE_MCP_TOKEN}"
```

Check the connection with any client's tool listing, or by hand:

```sh
curl -s https://metricove.example/api/mcp \
  -H "Authorization: Bearer $METRICOVE_MCP_TOKEN" \
  -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}'
```

The exact protocol headers depend on the MCP revision your client negotiates; the bundled PHP SDK defines what the server accepts. Browser-based clients on another origin need the origin listed in `MCP_ALLOWED_ORIGINS` (comma-separated). Host validation follows `APP_URL`.

## Permission model

- A token never grants access on its own. Every call recomputes the owner's active state, enabled modules, member capabilities and per-record visibility.
- Tools appear in `tools/list` only when the token holds the required scopes and the owner still has the matching grants. Disabling a module or revoking a grant removes the tools immediately.
- Private records stay private, including from administrators, unless a resource-level grant allows access. Tools return only what the token owner may see.
- `show_visible_receipt` returns reviewed receipt fields and visible linked records only; original files and file URLs remain unavailable through MCP.
- Network access restrictions (allowed IP ranges) apply to MCP like any other API request.

## Activity history

Profile → Integrations shows the signed-in member's MCP tool activity, including time, token, tool, module, operation type and outcome. Filters and pagination are available. The list is private to the token owner; administrators do not receive another member's activity. Activity records contain metadata only. Tool arguments, field values and results are never stored. Module and operation type come from the registered tool, never from arguments. Preview and completion tools count as `write`; all other tools count as `read`. The outcome is `success`, `denied` (the token may not call the tool) or `error` (the tool ran and failed, or the name is unknown). Active administrators configure retention in Admin → Settings from 7 to 365 days (default: 90); the daily `mcp:prune-activity` command removes older records.

## Write approval flow

Writes use member approval by default. A module or token configured for direct writes executes within the same authorization transaction and returns the operation result immediately.

1. **Preview.** The agent calls a `preview_*` tool. The server validates the typed arguments, rechecks access and visibility, and stores an encrypted preview that expires after 10 minutes.
2. **Approval.** For approval-required writes, the token owner reviews the complete proposed change in Metricove (Profile → Integrations) and approves or rejects it. The agent cannot approve.
3. **Completion.** The agent calls `complete_approved_mcp_change` (or `complete_approved_utility_reading`) with the `preview_id` and a fresh UUID `idempotency_key`. Retrying with the same key returns the original result; a different key cannot replay it.
4. **Audit.** Preview executions are written to the household audit log with token id and module. Direct executions additionally record the action type and the names of the submitted fields; field values are not stored.

Records that members can edit concurrently use `expected_version`; a stale version fails at completion. Access is re-verified at preview, approval and completion.

### Approval inbox and bulk decisions

Pending previews appear in the approval inbox (`/approvals`), which opens from the notification bell and the notifications page. Each entry shows the full proposed change, the requesting token and its expiry. Select several entries to approve or reject them in one step (`POST /api/profile/mcp/actions/bulk` with `decision` and up to 50 `preview_ids`). The response lists a status per preview: `approved`, `rejected`, `not_found` (unknown or another member's preview), `disabled`, `unavailable` (expired or no longer awaiting approval), `forbidden` or `invalid`. Every preview is authorized on its own; one failure does not stop the others.

### Batch previews

`preview_batch` takes 1 to 10 `operations`, each `{ "workflow": "preview_<name>", "arguments": { ... } }` with the arguments of that preview tool (including `expected_version` where required). Only workflows the token may use are accepted; nested batches are not possible. The server validates every operation, rechecks token scopes, module access and resource visibility for each one, and rejects the whole batch if any operation fails. The owner sees all operations as one entry in the approval inbox and approves or rejects them together. Completion (`complete_approved_mcp_change` with the batch `preview_id`, or completion on approval) runs all operations in one database transaction: a stale `expected_version` or a lost permission in any operation undoes all of them. Operations run in order, so two operations on the same record need the version that the earlier one produces; prepare those as separate previews. If every touched module allows direct writes, the batch runs immediately in the same transaction and returns the results.

### Complete on approval

A token created with `complete_on_approval` saves an approved change itself. Approval then runs the same checks as `complete_approved_mcp_change` (expiry, `expected_version`, token scopes and module access) and executes the change once with a server-generated idempotency key. If execution fails, for example because the record changed, the approval stays and the audit log records `mcp.action.completion_failed`. The agent reads the outcome with `get_approved_mcp_change_status` (`pending`, `approved`, `rejected`, `expired` or `completed`, plus the result once completed); the tool only returns previews created with the same token. Audit entries for approvals and executions carry the approving member in `approved_by`. The option applies to `preview_*` workflows; utility readings still use `complete_approved_utility_reading`.

## Safety

- No raw SQL, no arbitrary commands: only typed, registered operations with strict schemas.
- Rate limit: 60 requests per minute per client IP.
- Responses never include credentials. Receipt and invoice files, meter photos and attachments are not retrievable. Tool descriptions contain no secrets or household data.
- Token secrets are never logged. Audit events for writes without approval store field names only, never field values.
- Treat everything an agent reads as untrusted input for that agent: stored notes or descriptions can contain text that tries to steer it. The approval step exists so a human sees every change.

## Troubleshooting

| Symptom | Likely cause |
| --- | --- |
| `401` with `WWW-Authenticate: Bearer` | Missing, revoked, expired or malformed token, or the owner is inactive |
| A tool is missing from `tools/list` | Token lacks the scope, module disabled, or the owner lost the capability |
| Completion says the change could not be completed | Not approved yet, expired (10 minutes), stale `expected_version`, or access changed |
| `429` | Rate limit reached; back off |
| CORS or host errors in a browser client | Add the origin to `MCP_ALLOWED_ORIGINS` and check `APP_URL` |

More detail on module gating and the coverage matrix is in the [module contract](../modules/README.md#mcp-external-access).
