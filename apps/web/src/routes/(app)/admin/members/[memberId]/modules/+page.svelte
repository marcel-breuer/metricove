<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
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
		<h2 class="text-xl font-semibold">{$t('Module rights')}</h2>
		<p class="mt-1 max-w-2xl text-sm text-ink-muted">{member ? $t('Choose the capabilities available to {name}.', { name: member.name }) : $t('Choose the capabilities available to this household member.')}{' '}{$t('Administrators need explicit module rights too; administrator status does not grant access to private records.')}</p>

		{#if message}
			<Notice class="mt-8" tone="success" message={$t(message)} />
		{/if}
		{#if error}
			<Notice class="mt-8" tone="error" message={$t(error)} />
		{/if}

		<section class="mt-10" aria-labelledby="module-rights-heading">
			<div class="flex flex-wrap items-end justify-between gap-3">
				<div>
					<h2 id="module-rights-heading" class="text-xl font-semibold">{$t("Optional module capabilities")}</h2>
					<p class="mt-1 text-sm text-ink-muted">{$t("Optional modules begin disabled. Enabling one grants every capability to all active members; you can adjust individual rights here.")}</p>
				</div>
				<Button variant="secondary" size="small" disabled={busyKey !== ''} onclick={() => void loadPermissions()}>{$t("Refresh")}</Button>
			</div>

			{#if loading}
				<Skeleton variant="list" label={$t("Loading module rights…")} class="mt-6" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadPermissions()} class="mt-6" />
			{:else if modules.length === 0}
				<EmptyState variant="compact" title={$t('No optional modules are registered.')} class="mt-6" />
			{:else}
				<ul class="mt-5 grid gap-4 md:grid-cols-2">
					{#each modules as module (module.key)}
						<li>
							<Panel class="h-full sm:p-6">
							<div class="flex flex-wrap items-start justify-between gap-3">
								<div>
									<h3 class="text-lg font-semibold">{$t(module.label)}</h3>
									<p class="mt-2 text-sm leading-6 text-ink-secondary">{$t(module.description)}</p>
								</div>
								<Badge class="px-2.5 py-1 font-medium {module.enabled ? 'border-positive/30 bg-positive/10 text-positive' : 'border-line-strong bg-page text-ink-secondary'} leading-4 whitespace-normal">{$t(module.enabled ? 'Enabled' : 'Disabled')}</Badge>
							</div>
							{#if !module.enabled}
								<p class="mt-3 text-xs text-ink-subtle">{$t("Rights stay stored while disabled. Enabling the module resets all active members to full capabilities.")}</p>
							{/if}
							<fieldset class="mt-5 grid gap-3 border-t border-line pt-4 sm:grid-cols-2">
										<legend class="sr-only">{$t('{module} capabilities', { module: module.label })}</legend>
								{#each capabilities as capability (capability.key)}
										<Label variant="field" class="flex min-w-0 items-start gap-3 rounded-xl border border-line px-3 py-3">
										<Checkbox
											checked={module.capabilities[capability.key]}
											disabled={busyKey !== ''}
											aria-label={$t('{capability} permission for {module}', { capability: $t(capability.label), module: $t(module.label) })}
											onCheckedChange={(checked) => {
												void updateCapability(module, capability.key, checked === true);
											}}
											class="mt-0.5 shrink-0"
										/>
										<span class="min-w-0">
											<span class="block text-sm font-medium text-ink">{$t(capability.label)}</span>
											<span class="mt-1 block text-xs leading-5 text-ink-muted">{$t(capability.description)}</span>
										</span>
										</Label>
								{/each}
							</fieldset>
							</Panel>
						</li>
					{/each}
				</ul>
			{/if}
		</section>

		<footer class="mt-8 border-t border-line pt-5 text-sm text-ink-subtle"><a href="/admin/members" class="hover:text-ink-secondary">{$t("Return to household members")}</a></footer>
	</div>
</section>
