<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Textarea } from '#lib/components/ui/textarea/index.js';
	import { numberLocale, t, uiLanguage } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import { onMount } from 'svelte';
	import { csrfToken, firstError } from '#lib/auth';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Badge from '#lib/ui/Badge.svelte';
	import { getContext } from 'svelte';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { canonicalMeasurementUnit, unitLabel } from '#lib/measurement-units';
	import SettingsGroup from '#lib/ui/SettingsGroup.svelte';
	import SettingsRow from '#lib/ui/SettingsRow.svelte';
	import { saveMcpActivityRetention } from '#lib/mcp-activity';

	type Provider = 'disabled' | 'openai-compatible' | 'claude' | 'gemini' | 'openrouter';
	type Settings = { provider: Provider; base_url: string | null; model: string | null; api_key_configured: boolean; external_provider: boolean };
	type NetworkAccessSettings = { enabled: boolean; allowed_ip_ranges: string[]; client_ip: string | null };
	type MeasurementUnits = { units: string[]; in_use_counts: Record<string, number>; is_default: boolean };
	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);

	let settings = $state<Settings | null>(null);
	let networkAccess = $state<NetworkAccessSettings | null>(null);
	let measurementUnits = $state<MeasurementUnits | null>(null);
	let units = $state<string[]>([]);
	let newUnit = $state('');
	let unitsBusy = $state(false);
	let unitsMessage = $state('');
	let unitsError = $state('');
	let activityRetention = $state(90);
	let retentionBusy = $state(false);
	let retentionMessage = $state('');
	let provider = $state<Provider>('disabled');
	let baseUrl = $state('');
	let model = $state('');
	let apiKey = $state('');
	let allowedIpRanges = $state('');
	let externalProvider = $state(false);
	let clearApiKey = $state(false);
	let loading = $state(true);
	let busy = $state(false);
	let networkBusy = $state(false);
	let message = $state('');
	let loadError = $state('');
	let error = $state('');
	let networkMessage = $state('');
	let networkError = $state('');
	let usesManagedEndpoint = $derived(provider === 'claude' || provider === 'gemini' || provider === 'openrouter');
	let providerEnabled = $derived(provider !== 'disabled');
	let providerRequiresKey = $derived(usesManagedEndpoint);
	let requiresConsent = $derived(usesManagedEndpoint || (provider === 'openai-compatible' && externalProvider));

	onMount(() => { void loadSettings(); });

	async function loadSettings(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const response = await fetch('/api/admin/settings', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
			if (response.status === 401) { window.location.assign('/login'); return; }
			if (response.status === 403) throw new Error('Only an active household administrator can change general settings.');
			const result = await response.json();
			if (!response.ok || !result.ai || !result.network_access || !result.measurement_units) throw new Error(result.message ?? 'General settings are unavailable.');
			settings = result.ai;
			networkAccess = result.network_access;
			measurementUnits = result.measurement_units;
			activityRetention = result.mcp_activity_retention_days ?? 90;
			units = [...result.measurement_units.units];
			allowedIpRanges = result.network_access.allowed_ip_ranges.join('\n');
			provider = result.ai.provider;
			baseUrl = result.ai.base_url ?? '';
			model = result.ai.model ?? '';
			externalProvider = result.ai.external_provider;
			loadError = '';
		} catch (cause) {
			loadError = cause instanceof Error ? cause.message : 'General settings are unavailable.';
		} finally { loading = false; }
	}

	function addUnit(): void {
		const value = canonicalMeasurementUnit(newUnit) ?? newUnit.trim();
		if (!value || value.length > 40 || units.length >= 80 || units.some((unit) => unit.toLocaleLowerCase() === value.toLocaleLowerCase())) return;
			units = [...units, value];
		newUnit = '';
	}

	async function saveUnits(reset = false): Promise<void> {
		unitsMessage = '';
		unitsError = '';
		const token = csrfToken();
		if (!token) { unitsError = 'Reload this page and try again.'; return; }
		unitsBusy = true;
		try {
			const response = await fetch('/api/admin/settings/measurement-units', {
				method: 'PATCH', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ units: reset ? null : units })
			});
			const result = await response.json();
			if (!response.ok || !result.measurement_units) throw new Error(firstError(result) || result.message || 'Measurement units could not be saved.');
			measurementUnits = result.measurement_units;
			units = [...result.measurement_units.units];
			unitsMessage = result.message;
			await shell.refresh();
		} catch (cause) { unitsError = cause instanceof Error ? cause.message : 'Measurement units could not be saved.'; }
		finally { unitsBusy = false; }
	}

	function localizedUnitsError(error: string): string {
		const inUse = error.match(/^Unit (.+) is used by (\d+) recipe ingredients\.$/);
		return inUse
			? $t('Unit {unit} is used by {count} recipe ingredients.', { unit: unitLabel(inUse[1], $uiLanguage), count: Number(inUse[2]) })
			: $t(error);
	}

	async function saveSettings(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = '';
		error = '';
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		busy = true;
		try {
			const selectedProviderChanged = settings !== null && provider !== settings.provider;
			const payload: Record<string, unknown> = {
				provider,
				base_url: provider === 'openai-compatible' ? (baseUrl.trim() || null) : null,
				model: model.trim() || null,
				external_provider: requiresConsent,
				clear_api_key: clearApiKey || (selectedProviderChanged && !apiKey.trim())
			};
			if (apiKey.trim() && !clearApiKey) payload.api_key = apiKey;
			const response = await fetch('/api/admin/settings', {
				method: 'PATCH',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify(payload)
			});
			const result = await response.json();
			if (response.status === 401) { window.location.assign('/login'); return; }
			if (!response.ok || !result.ai) throw new Error(firstError(result) || result.message || 'General settings could not be saved.');
			settings = result.ai;
			provider = result.ai.provider;
			baseUrl = result.ai.base_url ?? '';
			model = result.ai.model ?? '';
			externalProvider = result.ai.external_provider;
			apiKey = '';
			clearApiKey = false;
			message = result.message ?? 'General settings saved.';
		} catch (cause) { error = cause instanceof Error ? cause.message : 'General settings could not be saved.'; }
		finally { busy = false; }
	}

	async function saveRetention(): Promise<void> {
		retentionBusy = true;
		retentionMessage = '';
		try {
			await saveMcpActivityRetention(activityRetention);
			retentionMessage = 'Retention period saved.';
		} catch {
			retentionMessage = 'Retention period could not be saved.';
		} finally {
			retentionBusy = false;
		}
	}

	async function saveNetworkAccess(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		networkMessage = '';
		networkError = '';
		const entries = [...new Set(allowedIpRanges.split(/[\n,]+/).map((entry) => entry.trim()).filter(Boolean))];

		const token = csrfToken();
		if (!token) { networkError = 'Reload this page and try again.'; return; }
		networkBusy = true;
		try {
			const sendUpdate = (confirmLockout: boolean): Promise<Response> => fetch('/api/admin/settings/network-access', {
				method: 'PATCH',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ allowed_ip_ranges: entries, confirm_lockout: confirmLockout })
			});
			let response = await sendUpdate(false);
			let result = await response.json();
			if (response.status === 409 && result.reason === 'network_access_lockout') {
				if (!window.confirm($t('Your current IP address is not included in this list. Saving it may lock you out until you connect from an allowed network. Continue?'))) return;
				response = await sendUpdate(true);
				result = await response.json();
			}
			if (response.status === 401) { window.location.assign('/login'); return; }
			if (!response.ok || !result.network_access) throw new Error(firstError(result) || result.message || 'Network access settings could not be saved.');
			networkAccess = result.network_access;
			allowedIpRanges = result.network_access.allowed_ip_ranges.join('\n');
			networkMessage = result.message ?? 'Network access settings saved.';
		} catch (cause) {
			networkError = cause instanceof Error ? cause.message : 'Network access settings could not be saved.';
		} finally { networkBusy = false; }
	}
</script>

<svelte:head>
	<title>{$t("General settings")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Configure household-wide Metricove settings.")} />
</svelte:head>

<section class="mx-auto w-full max-w-screen-xl">
	<div class="mx-auto max-w-5xl">
		<h2 class="text-xl font-semibold">{$t('General')}</h2>
		<p class="mt-1 text-sm text-ink-muted">{$t('Configure household-wide preferences and access.')}</p>
		{#if message}<Notice class="mt-6" tone="success" message={$t(message)} />{/if}
		{#if error}<Notice class="mt-6" tone="error" message={$t(error)} />{/if}
		<div class="mt-7 space-y-8">
		<SettingsGroup id="measurement-units-heading" title={$t('Measurement units')} description={$t('Units offered for ingredients in recipes, shopping lists and pantry for everyone in the household.')}>
			<SettingsRow label={$t('Available units')} description={$t('Units in use cannot be removed until their records no longer depend on them.')} controlFullWidth>
				<div class="space-y-4">
					<ul class="flex flex-wrap gap-2">{#each units as unit (unit)}<li><Badge class="inline-flex min-h-9 items-center gap-2 rounded-lg border-line-strong bg-page px-3 text-sm text-ink">{unitLabel(unit, $uiLanguage)}{#if measurementUnits?.in_use_counts[unit]}<span class="text-xs text-ink-muted" aria-label={$t('In use by {count} recipe ingredients', { count: measurementUnits.in_use_counts[unit] })}>{formatNumber(measurementUnits.in_use_counts[unit], { locale: $numberLocale })}</span>{/if}<Button variant="ghost" size="small" type="button" aria-label={$t('Remove measurement unit {unit}', { unit: unitLabel(unit, $uiLanguage) })} onclick={() => units = units.filter((entry) => entry !== unit)} disabled={units.length <= 1 || (measurementUnits?.in_use_counts[unit] ?? 0) > 0} class="h-auto min-h-0 px-0 py-0 text-ink-muted hover:text-danger">×</Button></Badge></li>{/each}</ul>
					<div class="flex min-w-0 flex-col gap-2 sm:flex-row"><label class="sr-only" for="new-measurement-unit">{$t('Add a measurement unit')}</label><Input variant="soft" id="new-measurement-unit" bind:value={newUnit} maxlength={40} disabled={units.length >= 80} onkeydown={(event) => { if (event.key === 'Enter') { event.preventDefault(); addUnit(); } }} class="min-h-11 min-w-0 flex-1" /><Button type="button" variant="secondary" disabled={!newUnit.trim() || units.length >= 80} onclick={addUnit}>{$t('Add')}</Button></div>
				</div>
			</SettingsRow>
			{#if unitsMessage}<Notice tone="success" message={$t(unitsMessage)} class="m-4" />{/if}{#if unitsError}<Notice tone="error" message={localizedUnitsError(unitsError)} class="m-4" />{/if}
			<SettingsRow label={$t('Save measurement units')} controlFullWidth>
				<div class="flex flex-wrap gap-2"><Button variant="ghost" type="button" disabled={loading || !measurementUnits || unitsBusy || measurementUnits.is_default} onclick={() => void saveUnits(true)}>{$t('Reset to defaults')}</Button><Button type="button" disabled={loading || unitsBusy || units.length < 1} onclick={() => void saveUnits()}>{unitsBusy ? $t('Saving…') : $t('Save')}</Button></div>
			</SettingsRow>
		</SettingsGroup>

		<SettingsGroup id="assistant-heading" title={$t('Assistant')} description={$t('Choose the provider and model available to members of this household.')}>
			{#if loading}
				<Skeleton variant="list" label={$t("Loading settings…")} class="m-4" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadSettings()} class="m-4" />
			{:else if settings}
				<form onsubmit={saveSettings} aria-busy={busy}>
					<SettingsRow id="ai-provider-label" label={$t('AI provider')} controlFullWidth>
						<NativeSelect.Root id="ai-provider" variant="soft" bind:value={provider} class="w-full" aria-labelledby="ai-provider-label">
							<NativeSelect.Option value="disabled">{$t("Disabled")}</NativeSelect.Option>
							<NativeSelect.Option value="openai-compatible">{$t("OpenAI-compatible")}</NativeSelect.Option>
							<NativeSelect.Option value="claude">{$t("Claude")}</NativeSelect.Option>
							<NativeSelect.Option value="gemini">{$t("Gemini")}</NativeSelect.Option>
							<NativeSelect.Option value="openrouter">{$t("OpenRouter")}</NativeSelect.Option>
						</NativeSelect.Root>
					</SettingsRow>
					{#if provider === 'openai-compatible'}
						<SettingsRow id="ai-base-url-label" label={$t('Provider base URL')} controlFullWidth>
							<Input id="ai-base-url" type="url" variant="soft" bind:value={baseUrl} maxlength={2048} placeholder={$t("https://provider.example/v1")} required aria-labelledby="ai-base-url-label" />
						</SettingsRow>
					{/if}
					<SettingsRow id="ai-model-label" label={$t('Model')} description={$t('Enter the model identifier supported by the selected provider.')} controlFullWidth>
						<Input id="ai-model" variant="soft" bind:value={model} maxlength={120} placeholder={provider === 'openrouter' ? 'provider/model' : provider === 'gemini' ? 'gemini-2.5-flash' : provider === 'claude' ? 'claude-sonnet-4-5' : ''} disabled={!providerEnabled} required={providerEnabled} aria-labelledby="ai-model-label" />
					</SettingsRow>
					<SettingsRow id="ai-api-key-label" label={$t('API key')} description={$t(providerRequiresKey ? 'required' : 'optional for compatible endpoints')} controlFullWidth>
						<div class="space-y-3">
							<Input id="ai-api-key" type="password" variant="soft" autocomplete="new-password" bind:value={apiKey} maxlength={4096} placeholder={settings.api_key_configured && provider === settings.provider ? $t('Key stored; leave blank to keep it') : $t('Enter a key for the selected provider')} required={providerRequiresKey && (!settings.api_key_configured || provider !== settings.provider)} disabled={!providerEnabled} aria-labelledby="ai-api-key-label" />
							{#if settings.api_key_configured}<label class="flex min-h-11 cursor-pointer items-center gap-2 text-sm text-ink-secondary"><Checkbox bind:checked={clearApiKey} disabled={busy || providerEnabled} />{$t('Remove stored API key (disable the provider first)')}</label>{/if}
						</div>
					</SettingsRow>
					{#if usesManagedEndpoint}
						<SettingsRow label={$t('Provider data sharing')} description={$t('Metricove uses the official')}>
							<p class="max-w-xs text-sm leading-5 text-ink-muted">{provider === 'claude' ? 'Claude' : provider === 'gemini' ? 'Gemini' : 'OpenRouter'} {$t("endpoint. Each request sends your question and authorized tool data to this provider after you confirm.")}</p>
						</SettingsRow>
					{/if}
					{#if provider === 'openai-compatible'}
						<SettingsRow label={$t('External provider')} description={$t('External providers must use HTTPS. Every request requires the member to confirm sending the question and requested data.')}>
							<Checkbox bind:checked={externalProvider} aria-label={$t('External provider')} class="size-5" />
						</SettingsRow>
					{/if}
					<SettingsRow label={$t('Save assistant settings')} controlFullWidth>
						<div class="flex flex-wrap gap-2"><Button size="medium" variant="primary" type="submit" disabled={busy}>{$t(busy ? 'Saving…' : ACTION_LABELS.save)}</Button><Button type="button" variant="secondary" disabled={busy} onclick={() => void loadSettings()}>{$t("Reload")}</Button></div>
					</SettingsRow>
				</form>
			{/if}
		</SettingsGroup>

		<SettingsGroup id="mcp-retention-heading" title={$t('MCP activity retention')} description={$t('Choose how long MCP activity metadata stays available.')}>
			<SettingsRow id="mcp-retention-label" label={$t('Retention period in days')} description={$t('Choose how long MCP activity metadata stays available.')} controlFullWidth>
				<Input id="mcp-retention" type="number" min="7" max="365" variant="soft" bind:value={activityRetention} aria-labelledby="mcp-retention-label" />
			</SettingsRow>
			{#if retentionMessage}<Notice class="m-4" tone={retentionMessage.endsWith('saved.') ? 'success' : 'error'} message={$t(retentionMessage)} role="status" />{/if}
			<SettingsRow label={$t('Save retention period')} controlFullWidth><Button type="button" disabled={retentionBusy} onclick={saveRetention}>{$t('Save retention period')}</Button></SettingsRow>
		</SettingsGroup>

		<SettingsGroup id="network-access-heading" title={$t('Network access')} description={$t('Leave the list empty to allow access from any IP address. When entries are saved, only matching addresses and networks can use the platform API, including sign-in and MCP.')}>
			{#if networkMessage}<Notice class="m-4" tone="success" message={$t(networkMessage)} />{/if}
			{#if networkError}<Notice class="m-4" tone="error" message={$t(networkError)} />{/if}
			{#if networkAccess}
				<form onsubmit={saveNetworkAccess} aria-busy={networkBusy}>
					<SettingsRow label={$t('Observed client IP')} description={$t('This is the address the server sees for your current connection.')}>
						{#if networkAccess.client_ip}
							<code class="inline-flex rounded-lg border border-line-strong bg-page px-3 py-2 font-mono text-sm text-ink">{networkAccess.client_ip}</code>
						{:else}
							<p class="max-w-xs text-sm text-warning">{$t('The client IP could not be determined. Check the trusted proxy configuration before enabling this restriction.')}</p>
						{/if}
					</SettingsRow>
					<SettingsRow id="allowed-ip-ranges-label" label={$t('Allowed IP addresses and networks')} description={$t('Enter one IPv4 or IPv6 address or CIDR network per line. Commas are also accepted. Up to 100 entries are supported.')} controlFullWidth>
						<Textarea id="allowed-ip-ranges" variant="soft" bind:value={allowedIpRanges} rows={6} maxlength={8192} spellcheck="false" autocomplete="off" placeholder={'192.0.2.25\n192.0.2.0/24\n2001:db8::/32'} class="font-mono" aria-labelledby="allowed-ip-ranges-label" />
					</SettingsRow>
					<Alert variant="warning" role="none" class="m-4 border-warning/20 bg-warning/5 p-4 leading-6">{$t('Include the observed address above or a network containing it. Otherwise, connect from an allowed network before managing these settings again.')}</Alert>
					<SettingsRow label={$t('Save network access settings')} controlFullWidth><Button size="medium" variant="secondary" type="submit" disabled={networkBusy}>{$t(networkBusy ? 'Saving…' : ACTION_LABELS.save)}</Button></SettingsRow>
				</form>
			{/if}
		</SettingsGroup>
		</div>
	</div>
</section>
