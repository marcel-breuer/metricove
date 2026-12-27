<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { t } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Switch from '#lib/ui/Switch.svelte';
	import SettingsGroup from '#lib/ui/SettingsGroup.svelte';
	import SettingsRow from '#lib/ui/SettingsRow.svelte';
	import { getContext } from 'svelte';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { groupModulesByNavigationArea } from '#lib/navigation';
	import { areaKeyForModule } from '#lib/navigation';
	import IconTile from '#lib/ui/IconTile.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);

	type ModuleEntry = {
		key: string;
		label: string;
		description: string;
		version: string;
		dependencies: string[];
		always_enabled: boolean;
		enabled: boolean;
		can_enable: boolean;
		can_disable: boolean;
		missing_dependencies: string[];
		active_dependents: string[];
	};

	type ModuleResponse = ApiResponse & {
		modules?: ModuleEntry[];
		module?: ModuleEntry;
		module_keys?: string[];
	};

	let modules = $state<ModuleEntry[]>([]);
	const moduleGroups = $derived(groupModulesByNavigationArea(modules));
	const allOptionalEnabled = $derived(modules.filter((module) => !module.always_enabled).every((module) => module.enabled));
	let loading = $state(true);
	let busyKey = $state('');
	let message = $state('');
	let loadError = $state('');
	let error = $state('');
	let pendingDisable = $state<ModuleEntry | null>(null);
	let disableOpen = $state(false);
	let disableAllOpen = $state(false);

	function requiredModuleLabels(module: ModuleEntry): string[] {
		return module.dependencies
			.filter((key) => !modules.find((entry) => entry.key === key)?.always_enabled)
			.map((key) => modules.find((entry) => entry.key === key)?.label ?? key);
	}

	onMount(() => {
		void loadModules();
	});

	async function loadModules(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const response = await fetch('/api/admin/modules', {
				credentials: 'same-origin',
				headers: { Accept: 'application/json' }
			});
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (response.status === 403) throw new Error('Only an active household administrator can manage modules.');
			if (!response.ok) throw new Error('Module settings are unavailable. Check your connection and try again.');

			modules = ((await response.json()) as ModuleResponse).modules ?? [];
			loadError = '';
		} catch (cause) {
			loadError = cause instanceof Error ? cause.message : 'Module settings are unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function setEnabled(module: ModuleEntry, confirmed = false): Promise<void> {
		const enabled = !module.enabled;
		if (!enabled && !confirmed) { pendingDisable = module; disableOpen = true; return; }

		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busyKey = module.key;
		try {
			const response = await fetch(`/api/admin/modules/${module.key}`, {
				method: 'PATCH',
				credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ enabled })
			});
			const result = (await response.json()) as ModuleResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) {
				const labels = (result.module_keys ?? []).map((key) => modules.find((entry) => entry.key === key)?.label ?? key);
				error = [firstError(result) || result.message || 'Module state could not be changed.', ...labels].join(' ');
				return;
			}

			message = result.message ?? 'Module settings updated.';
			await loadModules();
			await shell.refresh();
		} catch {
			error = 'Module state could not be changed. Check your connection and try again.';
		} finally {
			busyKey = '';
		}
	}

	function modulesInDependencyOrder(entries: ModuleEntry[]): ModuleEntry[] {
		const ordered: ModuleEntry[] = [];
		const visited = new Set<string>();
		const byKey = new Map(entries.map((module) => [module.key, module]));

		function visit(module: ModuleEntry): void {
			if (visited.has(module.key)) return;
			visited.add(module.key);
			for (const dependency of module.dependencies) {
				const required = byKey.get(dependency);
				if (required && !required.always_enabled) visit(required);
			}
			ordered.push(module);
		}

		for (const module of entries) {
			if (!module.always_enabled) visit(module);
		}
		return ordered;
	}

	async function toggleAllModules(confirmed = false): Promise<void> {
		const optionalModules = modules.filter((module) => !module.always_enabled);
		if (optionalModules.length === 0) return;

		const enabled = optionalModules.some((module) => !module.enabled);
		if (!enabled && !confirmed) { disableAllOpen = true; return; }

		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busyKey = 'all';
		let failure = '';
		try {
			const orderedModules = modulesInDependencyOrder(optionalModules);
			const pendingModules = orderedModules.filter((module) => module.enabled !== enabled);
			if (!enabled) pendingModules.reverse();

			for (const module of pendingModules) {
				const response = await fetch(`/api/admin/modules/${module.key}`, {
					method: 'PATCH',
					credentials: 'same-origin',
					headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
					body: JSON.stringify({ enabled })
				});
				const result = (await response.json()) as ModuleResponse;
				if (response.status === 401) {
					await goto('/login');
					return;
				}
				if (!response.ok) {
					const labels = (result.module_keys ?? []).map((key) => modules.find((entry) => entry.key === key)?.label ?? key);
					failure = [firstError(result) || result.message || `${$t(module.label)} could not be ${enabled ? 'enabled' : 'disabled'}.`, ...labels].join(' ');
					break;
				}
			}

			await loadModules();
			await shell.refresh();
			if (failure) error = failure;
			else message = enabled ? 'All optional modules are enabled.' : 'All optional modules are disabled.';
		} catch {
			failure = 'Module settings could not be changed. Check your connection and try again.';
			await loadModules();
			await shell.refresh();
			error = failure;
		} finally {
			busyKey = '';
		}
	}
</script>

<svelte:head>
	<title>{$t("Modules")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Enable optional Metricove modules for this household.")} />
</svelte:head>

<section class="mx-auto w-full max-w-screen-xl">
	<div class="mx-auto max-w-5xl">
		{#if message}
			<Notice class="mt-8" tone="success" message={$t(message)} />
		{/if}
		{#if error}
			<Notice class="mt-8" tone="error" message={$t(error)} />
		{/if}

		<div class="mt-8 flex flex-wrap items-center justify-between gap-3">
			<p class="text-sm text-ink-muted">{#if !loading && !loadError}{$t('{count} optional module(s) enabled', { count: modules.filter((module) => module.enabled && !module.always_enabled).length })}{/if}</p>
			<div class="flex flex-wrap items-center gap-1">
				<Button variant="ghost" size="small" disabled={loading || busyKey !== '' || allOptionalEnabled} onclick={() => void toggleAllModules()}>{$t('Enable all')}</Button>
				<Button variant="ghost" size="small" disabled={busyKey !== ''} onclick={() => void loadModules()}>{$t('Refresh')}</Button>
			</div>
		</div>
		<p class="mt-2 max-w-3xl text-sm leading-5 text-ink-muted">{$t('Enabling grants all capabilities to every active member. Disabling keeps the module data.')}</p>

		{#if loading}
			<Skeleton variant="list" label={$t('Loading modules…')} class="mt-6" />
		{:else if loadError}
			<ErrorState message={loadError} retry={() => void loadModules()} class="mt-6" />
		{:else if modules.length === 0}
			<EmptyState variant="compact" title={$t('No modules are registered.')} class="mt-6" />
		{:else}
			<div class="mt-8 space-y-7">
				{#each moduleGroups as group (group.id)}
					<SettingsGroup id={'module-group-' + group.id} title={$t(group.label)}>
						{#each group.modules as module (module.key)}
							<SettingsRow
								id={'module-' + module.key + '-label'}
								label={$t(module.label)}
								description={$t(module.description)}
							>
								{#snippet leading()}
									<IconTile area={areaKeyForModule(module.key) ?? 'data'} icon={module.key} size="sm" />
								{/snippet}
								{#snippet details()}
									{#if requiredModuleLabels(module).length > 0}
										<p>{$t('Requires:')} {requiredModuleLabels(module).map((label) => $t(label)).join(', ')}</p>
									{/if}
									{#if module.missing_dependencies.length > 0}
										<p class="text-warning">{$t('Enable first:')} {module.missing_dependencies.map((key) => $t(modules.find((entry) => entry.key === key)?.label ?? key)).join(', ')}</p>
									{/if}
									{#if module.active_dependents.length > 0}
										<p class="text-warning">{$t('Used by enabled modules:')} {module.active_dependents.map((key) => $t(modules.find((entry) => entry.key === key)?.label ?? key)).join(', ')}</p>
									{/if}
								{/snippet}
								{#if module.always_enabled}
									<span class="text-sm font-medium text-ink-muted">{$t('Always on')}</span>
								{:else}
									<Switch
										checked={module.enabled}
										label={$t('{module} module', { module: $t(module.label) })}
										disabled={busyKey !== '' || (module.enabled ? !module.can_disable : !module.can_enable)}
										pending={busyKey === module.key}
										onchange={() => void setEnabled(module)}
									/>
								{/if}
							</SettingsRow>
						{/each}
					</SettingsGroup>
				{/each}
			</div>
			<SettingsGroup
				id="module-danger-zone"
				title={$t('Danger zone')}
				description={$t('Existing data and member rights will be kept when you disable optional modules.')}
				tone="danger"
				class="mt-8"
			>
				<SettingsRow label={$t('Disable all optional modules')} controlFullWidth>
					<Button variant="danger" size="small" disabled={busyKey !== '' || !allOptionalEnabled} onclick={() => void toggleAllModules()}>
						{$t(busyKey === 'all' ? 'Updating modules…' : 'Disable all modules')}
					</Button>
				</SettingsRow>
			</SettingsGroup>
		{/if}
	</div>
</section>
{#if pendingDisable}<ConfirmModal bind:open={disableOpen} title={$t('Disable module?')} message={$t('Disable {module}? Existing data and member rights will be kept.', { module: $t(pendingDisable.label) })} confirmLabel={$t('Disable')} onConfirm={() => void setEnabled(pendingDisable!, true)} />{/if}
<ConfirmModal bind:open={disableAllOpen} title={$t('Disable all optional modules?')} message={$t('Existing data and member rights will be kept. If modules are enabled again, every active member will receive all module rights.')} confirmLabel={$t('Disable all')} onConfirm={() => void toggleAllModules(true)} />
