<script lang="ts">
	import { t } from '#lib/i18n';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import SettingsGroup from '#lib/ui/SettingsGroup.svelte';
	import SettingsRow from '#lib/ui/SettingsRow.svelte';
</script>

<svelte:head>
	<title>{$t('MCP documentation')} {$t('· Metricove')}</title>
	<meta name="description" content={$t('Authenticated documentation for connecting MCP clients to Metricove.')} />
</svelte:head>

<div class="mx-auto max-w-5xl space-y-7">
	<PageHeading title={$t('MCP integrations')} description={$t('Connect an MCP-compatible client to the tools your account is currently allowed to use.')} />

	<SettingsGroup id="mcp-connection" title={$t('Connection')} description={$t('Create a token in Profile → Integrations. It is shown only once.')}>
		<SettingsRow label={$t('Transport')} description={$t('The connection carries MCP requests over HTTP without keeping server-side session state.')} controlFullWidth>
			<span class="font-mono text-sm text-ink">{$t('Streamable HTTP · stateless')}</span>
		</SettingsRow>
		<SettingsRow label={$t('Endpoint')} controlFullWidth>
			<code class="block break-all rounded-lg bg-page px-3 py-2 font-mono text-sm text-ink">/api/mcp</code>
		</SettingsRow>
		<SettingsRow label={$t('Authorization')} description={$t('Send the token as a bearer token. Metricove does not currently provide OAuth discovery or an OAuth authorization flow.')} controlBelow>
			<pre class="overflow-x-auto rounded-xl border border-line bg-page p-4 text-xs leading-6 text-ink-secondary"><code>Authorization: Bearer &lt;your-metricove-token&gt;
POST /api/mcp
Content-Type: application/json
Accept: application/json, text/event-stream</code></pre>
		</SettingsRow>
	</SettingsGroup>

	<SettingsGroup id="mcp-discovery" title={$t('Discover current tools')} description={$t('The live tool list reflects the token scopes and current module permissions. Metricove checks access again when a tool runs.')}>
		<SettingsRow label="tools/list" description={$t('Get the current tool names, descriptions and JSON input schemas.')} controlBelow>
			<pre class="overflow-x-auto rounded-xl border border-line bg-page p-4 text-xs leading-6 text-ink-secondary"><code>{`{"jsonrpc":"2.0","id":1,"method":"tools/list","params":{}}`}</code></pre>
		</SettingsRow>
		<SettingsRow label="tools/call" description={$t('Use the exact tool name and arguments from tools/list. Refresh the list when reconnecting or when access changes.')} controlBelow>
			<pre class="overflow-x-auto rounded-xl border border-line bg-page p-4 text-xs leading-6 text-ink-secondary"><code>{`{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"summarize_finance_month","arguments":{"month":"2026-10"}}}`}</code></pre>
		</SettingsRow>
	</SettingsGroup>

	<SettingsGroup id="mcp-approved-writes" title={$t('Approved MCP writes')} description={$t('A preview prepares an encrypted, expiring change. A member must approve it in Metricove before the MCP client can call the matching completion tool.')}>
		<SettingsRow label={$t('Access checks')} description={$t('Access is checked at preview, approval and completion. Revoked tokens, suspended accounts, disabled modules, inaccessible private records or changed permissions stop the operation.')}>
			<span aria-hidden="true" class="size-2 rounded-full bg-positive"></span>
		</SettingsRow>
		<SettingsRow label={$t('Exact tool names and fields')} description={$t('Read the current input schemas and tool descriptions for exact fields and requirements.')}>
			<code class="font-mono text-xs text-ink-muted">tools/list</code>
		</SettingsRow>
	</SettingsGroup>

	<SettingsGroup id="http-api-reference" title={$t('HTTP API reference')} description={$t('The OpenAPI reference documents the session-authenticated HTTP API. MCP tools/list remains the live source for MCP tool names, permissions and input schemas.')}>
		<SettingsRow label={$t('OpenAPI contract')} description={$t('MCP clients can read the generated contract at metricove://api/http/openapi.json. The MCP bearer token authorizes only registered tools returned by tools/list.')} controlFullWidth>
			<div class="flex flex-wrap gap-2">
				<a href="/docs/api" class="inline-flex min-h-11 items-center rounded-lg border border-line-strong px-4 py-2 text-sm font-medium text-ink hover:bg-surface-subtle">{$t('Open API reference')}</a>
				<a href="/docs/api.json" class="inline-flex min-h-11 items-center rounded-lg border border-line-strong px-4 py-2 text-sm font-medium text-ink hover:bg-surface-subtle">{$t('OpenAPI JSON')}</a>
			</div>
		</SettingsRow>
	</SettingsGroup>
</div>
