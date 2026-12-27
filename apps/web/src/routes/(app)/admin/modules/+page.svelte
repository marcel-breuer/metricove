<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import { t } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { onMount } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import Button from '#lib/ui/Button.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import Switch from '#lib/ui/Switch.svelte';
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
		<h2 class="text-xl font-semibold">{$t('Modules')}</h2>
		<p class="mt-1 text-sm text-ink-muted">{$t('Optional modules start disabled. Enabling one gives every active member all four module capabilities; you can narrow access per member afterward. Disabling a module preserves its data.')}</p>

		{#if message}
			<Notice class="mt-8" tone="success" message={$t(message)} />
		{/if}
		{#if error}
			<Notice class="mt-8" tone="error" message={$t(error)} />
		{/if}

		<section class="mt-10" aria-labelledby="module-list-heading">
			<div class="flex flex-wrap items-end justify-between gap-3">
				<div>
					<h3 id="module-list-heading" class="text-xl font-semibold">{$t("Available modules")}</h3>
					<p class="mt-1 text-sm text-ink-muted">{$t('{count} optional module(s) enabled', { count: modules.filter((module) => module.enabled && !module.always_enabled).length })}</p>
				</div>
				<div class="flex flex-wrap gap-2">
					<Button variant="secondary" size="small" disabled={loading || busyKey !== '' || modules.every((module) => module.always_enabled || module.enabled)} onclick={() => void toggleAllModules()}>{$t('Enable all modules')}</Button>
					<Button variant="secondary" size="small" disabled={busyKey !== ''} onclick={() => void loadModules()}>{$t("Refresh")}</Button>
				</div>
			</div>

			{#if loading}
				<Skeleton variant="list" label={$t("Loading modules…")} class="mt-6" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadModules()} class="mt-6" />
			{:else if modules.length === 0}
				<EmptyState variant="compact" title={$t('No modules are registered.')} class="mt-6" />
			{:else}
				{#each moduleGroups as group (group.id)}
				<section class="mt-6" aria-labelledby={`module-group-${group.id}-heading`}>
					<h4 id={`module-group-${group.id}-heading`} class="text-sm font-semibold text-ink-secondary">{$t(group.label)}</h4>
					<Panel padding="none" class="mt-3 overflow-hidden">
					<ul class="divide-y divide-line px-4 sm:px-6">
					{#each group.modules as module (module.key)}
							<li class="grid gap-4 py-5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center sm:gap-8">
								<div class="flex min-w-0 items-start gap-3">
									<IconTile area={areaKeyForModule(module.key) ?? 'data'} icon={module.key} size="sm" class="mt-0.5" />
									<div class="min-w-0">
									<div class="flex flex-wrap items-center gap-3">
										<h3 class="text-base font-semibold text-ink">{$t(module.label)}</h3>
									</div>
									<p class="mt-1.5 text-sm leading-6 text-ink-muted">{$t(module.description)}</p>
								{#if requiredModuleLabels(module).length > 0}
									<p class="mt-2 text-xs text-ink-subtle">{$t("Requires:")} {requiredModuleLabels(module).join(', ')}</p>
								{/if}
								{#if module.missing_dependencies.length > 0}
									<p class="mt-2 text-xs text-warning">{$t("Enable first:")} {module.missing_dependencies.map((key) => modules.find((entry) => entry.key === key)?.label ?? key).join(', ')}</p>
								{/if}
								{#if module.active_dependents.length > 0}
									<p class="mt-2 text-xs text-warning">{$t("Used by enabled modules:")} {module.active_dependents.map((key) => modules.find((entry) => entry.key === key)?.label ?? key).join(', ')}</p>
								{/if}
									</div>
								</div>

								<div class="flex items-center justify-between gap-3 sm:justify-end">
								{#if module.always_enabled}
									<span class="text-sm font-medium text-accent-ink">{$t("Always on")}</span>
								{:else}
									<Switch
									checked={module.enabled}
									label={$t("{module} module", { module: $t(module.label) })}
									disabled={busyKey !== '' || (module.enabled ? !module.can_disable : !module.can_enable)}
									pending={busyKey === module.key}
									onchange={() => void setEnabled(module)}
								/>
								{/if}
							</div>
							</li>
					{/each}
				</ul>
					</Panel>
				</section>
				{/each}
			{/if}
		</section>
		<section class="mt-10" aria-labelledby="danger-zone-heading">
			<h3 id="danger-zone-heading" class="text-lg font-semibold text-danger">{$t('Danger zone')}</h3>
			<Panel padding="medium" class="mt-3 border-danger/30">
				<p class="text-sm leading-6 text-ink-muted">{$t('Disable all optional modules. Existing data and member rights will be kept.')}</p>
				{@const allEnabled = modules.filter((module) => !module.always_enabled).every((module) => module.enabled)}
				<Button class="mt-4" variant="danger" size="small" disabled={busyKey !== '' || !allEnabled} onclick={() => void toggleAllModules()}>{$t(busyKey === 'all' ? 'Updating modules…' : 'Disable all modules')}</Button>
			</Panel>
		</section>

	</div>
</section>
{#if pendingDisable}<ConfirmModal bind:open={disableOpen} title={$t('Disable module?')} message={$t('Disable {module}? Existing data and member rights will be kept.', { module: $t(pendingDisable.label) })} confirmLabel={$t('Disable')} onConfirm={() => void setEnabled(pendingDisable!, true)} />{/if}
<ConfirmModal bind:open={disableAllOpen} title={$t('Disable all optional modules?')} message={$t('Existing data and member rights will be kept. If modules are enabled again, every active member will receive all module rights.')} confirmLabel={$t('Disable all')} onConfirm={() => void toggleAllModules(true)} />
