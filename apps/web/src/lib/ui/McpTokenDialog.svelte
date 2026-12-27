<script lang="ts">
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import * as Table from '#lib/components/ui/table/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import Button from './Button.svelte';
	import Modal from './Modal.svelte';
	import Notice from './Notice.svelte';
	import Disclosure from './Disclosure.svelte';
	import SettingsGroup from './SettingsGroup.svelte';
	import SettingsRow from './SettingsRow.svelte';
	import { MCP_SCOPE_PRESETS, presetScopes, type McpPresetId } from '#lib/mcp-presets';
	import { MCP_MODULE_LABELS, approvalOverrides, grantableScopes, scopeModuleCapability, type McpModulePermission, type McpScopeCapability } from '#lib/mcp-permissions';
	import { t } from '#lib/i18n';

	type CreatePayload = { name: string; scopes: string[]; permission_overrides: Record<string, unknown>; expires_in_days: number | null; tool_profile: 'compact' | 'full'; complete_on_approval: boolean };
	let { open = $bindable(false), allowedScopes, savedPermissions, busy = false, onCreate }: { open?: boolean; allowedScopes: string[]; savedPermissions: Record<string, McpModulePermission>; busy?: boolean; onCreate: (payload: CreatePayload) => Promise<void> } = $props();
	let name = $state('');
	let expiryChoice = $state('90');
	let customDays = $state(90);
	let scopes = $state<string[]>([]);
	let alwaysApprove = $state(true);
	let toolProfile = $state<'compact' | 'full'>('full');
	let completeOnApproval = $state(false);
	let error = $state('');
	let hiddenCount = $state(0);
	const scopeMap = $derived(allowedScopes.map((scope) => [scope, scopeModuleCapability(scope)] as const));
	const grantable = $derived(grantableScopes(allowedScopes, savedPermissions));
	const modules = $derived([...new Set(scopeMap.filter(([scope, mapped]) => mapped && grantable.includes(scope)).map(([, mapped]) => mapped!.module))]);
	const capabilities: { id: McpScopeCapability; label: string }[] = [{ id: 'view', label: 'View' }, { id: 'create', label: 'Create' }, { id: 'edit', label: 'Edit' }, { id: 'manage', label: 'Manage' }];
	let selectedCount = $derived(scopes.length);
	let selectedPreset = $derived(MCP_SCOPE_PRESETS.find((preset) => sameScopes(scopes, presetScopes(preset.id, grantable)))?.id ?? '');
	let permissionOverrides = $derived(alwaysApprove ? approvalOverrides(scopes) : {});

	function sameScopes(left: string[], right: string[]): boolean { return left.length === right.length && right.every((scope) => left.includes(scope)); }
	function moduleScopes(module: string, capability?: McpScopeCapability): string[] { return grantable.filter((scope) => { const mapped = scopeModuleCapability(scope); return mapped?.module === module && (!capability || mapped.capability === capability); }); }
	function available(scope: string): boolean { return allowedScopes.includes(scope) && grantable.includes(scope); }
	function toggleScope(scope: string, checked: boolean): void { if (!available(scope)) return; scopes = checked ? [...new Set([...scopes, scope])] : scopes.filter((item) => item !== scope); }
	function toggleModule(module: string): void { const rows = moduleScopes(module); const all = rows.length > 0 && rows.every((scope) => scopes.includes(scope)); scopes = all ? scopes.filter((scope) => !rows.includes(scope)) : [...new Set([...scopes, ...rows])]; }
	function toggleColumn(capability: McpScopeCapability): void { const rows = grantable.filter((scope) => scopeModuleCapability(scope)?.capability === capability); const all = rows.length > 0 && rows.every((scope) => scopes.includes(scope)); scopes = all ? scopes.filter((scope) => !rows.includes(scope)) : [...new Set([...scopes, ...rows])]; }
	function preset(id: McpPresetId): void { scopes = presetScopes(id, grantable); }
	$effect(() => {
		const next = grantable;
		if (scopes.some((scope) => !next.includes(scope))) scopes = scopes.filter((scope) => next.includes(scope));
		hiddenCount = allowedScopes.filter((scope) => !next.includes(scope)).length;
	});
	async function submit(event: SubmitEvent): Promise<void> {
		event.preventDefault(); error = '';
		try { await onCreate({ name, scopes, permission_overrides: permissionOverrides, expires_in_days: expiryChoice === 'never' ? null : expiryChoice === 'custom' ? Number(customDays) : Number(expiryChoice), tool_profile: toolProfile, complete_on_approval: completeOnApproval }); }
		catch (cause) { error = cause instanceof Error ? cause.message : 'The MCP token could not be created.'; }
	}
	function reset(): void { name = ''; expiryChoice = '90'; customDays = 90; scopes = []; alwaysApprove = true; toolProfile = 'full'; completeOnApproval = false; error = ''; }
	$effect(() => { if (!open) reset(); });
</script>

<Modal bind:open title={$t('Create MCP token')} size="wide">
	<form id="mcp-token-create-form" class="space-y-5" onsubmit={submit}>
		<SettingsGroup id="token-details" title={$t('Token details')} description={$t('Give this connection a clear name and choose when its access ends.')}>
			<SettingsRow id="mcp-token-name-label" label={$t('Token name')} description={$t('Start with a letter or number. Use letters, numbers, spaces, dots, underscores or hyphens.')} controlFullWidth>
				<Input variant="soft" id="mcp-token-name" bind:value={name} required maxlength={100} pattern="[A-Za-z0-9][A-Za-z0-9 ._\-]*" autocomplete="off" aria-labelledby="mcp-token-name-label" />
			</SettingsRow>
			<SettingsRow id="mcp-token-expiry-label" label={$t('Expires')} controlFullWidth>
				<div class="space-y-2">
					<NativeSelect.Root variant="soft" id="mcp-token-expiry" class="w-full" bind:value={expiryChoice} aria-labelledby="mcp-token-expiry-label"><NativeSelect.Option value="30">{$t('30 days')}</NativeSelect.Option><NativeSelect.Option value="90">{$t('90 days')}</NativeSelect.Option><NativeSelect.Option value="365">{$t('1 year')}</NativeSelect.Option><NativeSelect.Option value="never">{$t('Never expires')}</NativeSelect.Option><NativeSelect.Option value="custom">{$t('Custom')}</NativeSelect.Option></NativeSelect.Root>
					{#if expiryChoice === 'custom'}<label for="mcp-token-custom-days" class="block text-xs text-ink-muted">{$t('Days (1–365)')}</label><Input variant="soft" id="mcp-token-custom-days" type="number" min="1" max="365" bind:value={customDays} required class="w-full" />{/if}
				</div>
			</SettingsRow>
		</SettingsGroup>
		<SettingsGroup id="token-access" title={$t('Module access')} description={$t('Choose which modules and actions this token can use. Your account permissions still apply.')}>
			<SettingsRow label={$t('Scope preset')} description={$t('Start with a common set, then review each permission below.')} controlFullWidth>
				<div class="flex flex-wrap gap-2">{#each MCP_SCOPE_PRESETS as item}<Button type="button" size="small" variant={selectedPreset === item.id ? 'secondary' : 'ghost'} aria-pressed={selectedPreset === item.id} disabled={presetScopes(item.id, grantable).length === 0} onclick={() => preset(item.id)}>{$t(item.label)}</Button>{/each}</div>
			</SettingsRow>
			<SettingsRow label={$t('Permissions')} description={$t('Select the actions this token can use for each module.')} controlFullWidth>
				{#if hiddenCount > 0}<p class="mb-3 rounded-lg bg-surface-subtle px-3 py-2 text-sm text-ink-muted">{$t('Some permissions are hidden because your saved module settings are read-only or disabled.')}</p>{/if}
				<div class="overflow-hidden rounded-xl border border-line">
			<div class="grid grid-cols-2 gap-1 border-b border-line p-2 sm:hidden">{#each capabilities as capability}{@const rows = grantable.filter((scope) => scopeModuleCapability(scope)?.capability === capability.id)}<label class="flex min-h-11 items-center gap-2 rounded-md px-2 text-xs text-ink-secondary"><Checkbox checked={rows.length > 0 && rows.every((scope) => scopes.includes(scope))} indeterminate={rows.some((scope) => scopes.includes(scope)) && rows.some((scope) => !scopes.includes(scope))} disabled={rows.length === 0} aria-label={$t('Toggle all {column}', { column: $t(capability.label) })} onCheckedChange={() => toggleColumn(capability.id)} class="size-5" />{$t('All')}: {$t(capability.label)}</label>{/each}</div>
			<Table.Root class="w-full text-sm max-sm:block" role="table">
				<Table.Header class="max-sm:hidden"><Table.Row class="border-line"><Table.Head><span class="sr-only">{$t('Module')}</span></Table.Head>{#each capabilities as capability}<Table.Head class="text-center"><label class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-2 px-2"><Checkbox checked={grantable.filter((scope) => scopeModuleCapability(scope)?.capability === capability.id).length > 0 && grantable.filter((scope) => scopeModuleCapability(scope)?.capability === capability.id).every((scope) => scopes.includes(scope))} indeterminate={grantable.some((scope) => scopeModuleCapability(scope)?.capability === capability.id && scopes.includes(scope)) && grantable.some((scope) => scopeModuleCapability(scope)?.capability === capability.id && !scopes.includes(scope))} disabled={!grantable.some((scope) => scopeModuleCapability(scope)?.capability === capability.id)} aria-label={`${$t('All')} ${$t(capability.label)}`} onCheckedChange={() => toggleColumn(capability.id)} class="size-5" /><span>{$t(capability.label)}</span></label></Table.Head>{/each}</Table.Row></Table.Header>
			<Table.Body class="max-sm:block">{#each modules as module (module)}<Table.Row class="border-line max-sm:mb-2 max-sm:block max-sm:rounded-lg max-sm:border max-sm:border-line max-sm:p-3"><Table.Cell class="font-medium max-sm:block max-sm:p-0 max-sm:pb-2"><label class="flex min-h-11 cursor-pointer items-center gap-2"><Checkbox checked={moduleScopes(module).length > 0 && moduleScopes(module).every((scope) => scopes.includes(scope))} indeterminate={moduleScopes(module).some((scope) => scopes.includes(scope)) && moduleScopes(module).some((scope) => !scopes.includes(scope))} aria-label={`${$t('All')} ${$t(MCP_MODULE_LABELS[module])} ${$t('permissions')}`} onCheckedChange={() => toggleModule(module)} class="size-5" />{$t(MCP_MODULE_LABELS[module])}</label></Table.Cell>{#each capabilities as capability}<Table.Cell class="p-0 text-center max-sm:inline-flex max-sm:w-1/2 max-sm:align-top max-sm:py-1 max-sm:text-left">{@const scope = moduleScopes(module, capability.id)[0]}{#if scope}<label class="flex min-h-11 cursor-pointer items-center justify-center gap-2 rounded-md px-2 text-sm text-ink-secondary hover:bg-surface-subtle focus-within:ring-2 focus-within:ring-ring max-sm:justify-start"><Checkbox checked={scopes.includes(scope)} aria-label={`${$t(MCP_MODULE_LABELS[module])}: ${$t(capability.label)}`} onCheckedChange={(checked) => toggleScope(scope, checked === true)} class="size-5" /><span class="sm:sr-only">{$t(capability.label)}</span></label>{:else}<span class="inline-flex min-h-11 items-center justify-center px-2 text-ink-subtle max-sm:justify-start" aria-hidden="true">—</span><span class="sr-only">{$t('Not available')}</span>{/if}</Table.Cell>{/each}</Table.Row>{/each}</Table.Body>
				</Table.Root>
				</div>
			</SettingsRow>
		</SettingsGroup>
		{#if scopes.some((scope) => scopeModuleCapability(scope)?.capability !== 'view')}
			<SettingsGroup id="token-approval" title={$t('Approval')} description={$t('Approvals add a review step before this connection can complete changes.')}>
				<SettingsRow label={$t('Always require my approval for changes')} description={!alwaysApprove ? $t('Module settings decide whether changes need approval.') : undefined}>
					<Checkbox bind:checked={alwaysApprove} aria-label={$t('Always require my approval for changes')} class="size-5" />
				</SettingsRow>
			</SettingsGroup>
		{/if}
		<Disclosure summary={$t('Advanced settings')} defaultOpen={false} openFrom="(min-width: 9999px)">
			<div class="mt-3 space-y-3">
				<SettingsGroup id="token-advanced" title={$t('Advanced settings')}>
					<SettingsRow id="mcp-token-profile-label" label={$t('MCP tool profile')} description={$t('Compact exposes search, get, and available write tools.')} controlFullWidth>
						<NativeSelect.Root variant="soft" id="mcp-token-profile" class="w-full" bind:value={toolProfile} aria-labelledby="mcp-token-profile-label"><NativeSelect.Option value="full">{$t('Full tool profile')}</NativeSelect.Option><NativeSelect.Option value="compact">{$t('Compact tool profile')}</NativeSelect.Option></NativeSelect.Root>
					</SettingsRow>
					<SettingsRow label={$t('Complete on approval')} description={$t('Metricove saves an approved change itself. The client can read the result with get_approved_mcp_change_status.')}>
						<Checkbox bind:checked={completeOnApproval} aria-label={$t('Complete on approval')} class="size-5" />
					</SettingsRow>
				</SettingsGroup>
			</div>
		</Disclosure>
		{#if error}<Notice tone="error" message={error} />{/if}
	</form>
	{#snippet footer()}<span class="mr-auto text-sm text-ink-muted">{$t('{count} permissions selected', { count: selectedCount })}</span><Button type="submit" form="mcp-token-create-form" disabled={busy || selectedCount === 0 || expiryChoice === 'custom' && (!Number.isInteger(Number(customDays)) || Number(customDays) < 1 || Number(customDays) > 365)}>{busy ? $t('Creating…') : $t('Create token')}</Button>{/snippet}
</Modal>
