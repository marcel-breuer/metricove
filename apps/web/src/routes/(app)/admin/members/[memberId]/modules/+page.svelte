<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import { t } from '#lib/i18n';
	import { page } from '$app/state';
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import IconTile from '#lib/ui/IconTile.svelte';
	import SettingsGroup from '#lib/ui/SettingsGroup.svelte';
	import SettingsRow from '#lib/ui/SettingsRow.svelte';
	import { areaKeyForModule } from '#lib/navigation';
	import { getContext } from 'svelte';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);

	type Capability = 'view' | 'create' | 'edit' | 'manage';
	type MemberModule = {
		key: string;
		label: string;
		description: string;
		enabled: boolean;
		capabilities: Record<Capability, boolean>;
	};
	type PermissionResponse = ApiResponse & {
		member?: { id: number; name: string };
		modules?: MemberModule[];
		module?: MemberModule;
	};

	const capabilities: { key: Capability; label: string; description: string }[] = [
		{ key: 'view', label: 'View', description: 'Read module records the member may access.' },
		{ key: 'create', label: 'Create', description: 'Add new module records.' },
		{ key: 'edit', label: 'Edit', description: 'Change permitted module records.' },
		{ key: 'manage', label: 'Manage', description: 'Manage module-level settings and explicit record shares.' }
	];

	const memberId = $derived(page.params.memberId);
	let member = $state<{ id: number; name: string } | null>(null);
	let modules = $state<MemberModule[]>([]);
	let loading = $state(true);
	let busyKey = $state('');
	let message = $state('');
	let loadError = $state('');
	let error = $state('');

	onMount(() => {
		void loadPermissions();
	});

	async function loadPermissions(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const response = await fetch(`/api/admin/members/${memberId}/module-permissions`, {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (response.status === 403) throw new Error('Only an active household administrator can manage module rights.');
			if (!response.ok) throw new Error('Module rights are unavailable. Check your connection and try again.');

			const result = (await response.json()) as PermissionResponse;
			member = result.member ?? null;
			modules = result.modules ?? [];
			loadError = '';
		} catch (cause) {
			loadError = cause instanceof Error ? cause.message : 'Module rights are unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function updateCapability(module: MemberModule, capability: Capability, checked: boolean): Promise<void> {
		if (member === null) return;

		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		const previousValue = module.capabilities[capability];
		const nextCapabilities = { ...module.capabilities, [capability]: checked };
		module.capabilities[capability] = checked;
		busyKey = module.key;
		try {
			const response = await fetch(`/api/admin/members/${member.id}/module-permissions/${module.key}`, {
				method: 'PUT',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ capabilities: nextCapabilities })
			});
			const result = (await response.json()) as PermissionResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok || !result.module) {
				error = firstError(result) || result.message || 'Module rights could not be updated.';
				module.capabilities[capability] = previousValue;
				return;
			}

			modules = modules.map((entry) => entry.key === module.key ? result.module! : entry);
			message = result.message ?? 'Module rights updated.';
			await shell.refresh();
		} catch {
			module.capabilities[capability] = previousValue;
			error = 'Module rights could not be updated. Check your connection and try again.';
		} finally {
			busyKey = '';
		}
	}
</script>

<svelte:head>
	<title>{$t("Module rights")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Manage module capabilities for a household member.")} />
</svelte:head>

<section class="mx-auto w-full max-w-screen-xl">
	<div class="mx-auto max-w-5xl">
		<h2 class="text-xl font-semibold">{$t('Module rights')}{member ? ' · ' + member.name : ''}</h2>
		<p class="mt-1 max-w-2xl text-sm leading-5 text-ink-muted">{$t('Administrators need explicit module rights too; administrator status does not grant access to private records.')}</p>

		{#if message}
			<Notice class="mt-8" tone="success" message={$t(message)} />
		{/if}
		{#if error}
			<Notice class="mt-8" tone="error" message={$t(error)} />
		{/if}

		<div class="mt-6 flex justify-end">
			<Button variant="ghost" size="small" disabled={busyKey !== ''} onclick={() => void loadPermissions()}>{$t('Refresh')}</Button>
		</div>
		<SettingsGroup
			id="module-permissions"
			title={$t('Optional module capabilities')}
			description={$t('Optional modules begin disabled. Enabling one grants every capability to all active members; you can adjust individual rights here.')}
			class="mt-2"
		>
			{#if loading}
				<Skeleton variant="list" label={$t('Loading module rights…')} class="m-4" />
			{:else if loadError}
				<ErrorState class="m-4 w-auto" message={loadError} retry={() => void loadPermissions()} />
			{:else if modules.length === 0}
				<EmptyState class="m-4 w-auto" variant="compact" title={$t('No optional modules are registered.')} />
			{:else}
				<div class="overflow-x-auto">
					<table class="w-full min-w-[42rem] table-fixed text-sm max-sm:hidden">
						<thead>
							<tr class="border-b border-line text-left text-ink-muted">
								<th scope="col" class="w-[36%] px-5 py-3 font-medium">{$t('Module')}</th>
								{#each capabilities as capability}
									<th scope="col" class="px-2 py-3 text-center font-medium">{$t(capability.label)}</th>
								{/each}
							</tr>
						</thead>
						<tbody class="divide-y divide-line">
							{#each modules as module (module.key)}
								<tr>
									<th scope="row" class="px-5 py-4 text-left font-normal">
										<div class="flex min-w-0 items-start gap-3">
											<IconTile area={areaKeyForModule(module.key) ?? 'data'} icon={module.key} size="sm" />
											<div class="min-w-0">
												<p class="font-medium text-ink">{$t(module.label)}</p>
												<p class="mt-1 text-xs leading-5 text-ink-muted">{$t(module.description)}</p>
												{#if !module.enabled}<p class="mt-1 text-xs text-ink-muted">{$t('Rights stay stored while disabled. Enabling the module resets all active members to full capabilities.')}</p>{/if}
											</div>
										</div>
									</th>
									{#each capabilities as capability (capability.key)}
										<td class="px-2 py-4 text-center">
											<Checkbox
												checked={module.capabilities[capability.key]}
												disabled={busyKey !== ''}
												aria-label={$t('{capability} permission for {module}', { capability: $t(capability.label), module: $t(module.label) })}
												onCheckedChange={(checked) => void updateCapability(module, capability.key, checked === true)}
											/>
										</td>
									{/each}
								</tr>
							{/each}
						</tbody>
					</table>
					<ul class="divide-y divide-line sm:hidden">
						{#each modules as module (module.key)}
							<li class="px-4 py-4">
								<div class="flex items-start gap-3">
									<IconTile area={areaKeyForModule(module.key) ?? 'data'} icon={module.key} size="sm" />
									<div class="min-w-0">
										<h3 class="text-sm font-medium text-ink">{$t(module.label)}</h3>
										<p class="mt-1 text-xs leading-5 text-ink-muted">{$t(module.description)}</p>
										{#if !module.enabled}<p class="mt-1 text-xs text-ink-muted">{$t('Rights stay stored while disabled. Enabling the module resets all active members to full capabilities.')}</p>{/if}
									</div>
								</div>
								<fieldset class="mt-3 grid grid-cols-2 gap-x-3 border-t border-line pt-2">
									<legend class="sr-only">{$t('{module} capabilities', { module: $t(module.label) })}</legend>
									{#each capabilities as capability (capability.key)}
										<Label variant="field" class="flex min-w-0 items-center gap-2 py-1 text-sm text-ink-secondary">
											<Checkbox
												checked={module.capabilities[capability.key]}
												disabled={busyKey !== ''}
												aria-label={$t('{capability} permission for {module}', { capability: $t(capability.label), module: $t(module.label) })}
												onCheckedChange={(checked) => void updateCapability(module, capability.key, checked === true)}
											/>
											<span>{$t(capability.label)}</span>
										</Label>
									{/each}
								</fieldset>
							</li>
						{/each}
					</ul>
				</div>
			{/if}
		</SettingsGroup>
		<footer class="mt-8 text-sm"><a href="/admin/members" class="text-accent-ink underline underline-offset-4">{$t('Return to household members')}</a></footer>
	</div>
</section>
