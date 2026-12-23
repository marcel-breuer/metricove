<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { MCP_MODULES, MCP_MODULE_LABELS, scopeModuleCapability, type McpModulePermission } from '#lib/mcp-permissions';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { onMount } from 'svelte';
	import {
		NOTIFICATION_CHANNELS,
		NOTIFICATION_SOURCES,
		fetchNotificationPreferences,
		notificationChannelLabels,
		notificationSourceLabels,
		saveNotificationPreferences,
		type NotificationPreferences
	} from '#lib/notifications';
	import { csrfToken, firstError, type ApiResponse, type AuthUser } from '#lib/auth';
	import { apiRequest } from '#lib/api-client';
	import { formatMeasurement, formatNumber } from '#lib/number-format';
	import { unitLabel } from '#lib/measurement-units';
	import Button from '#lib/ui/Button.svelte';
	import IconChoiceGroup from '#lib/ui/IconChoiceGroup.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import TextField from '#lib/ui/TextField.svelte';
	import ThemePicker from '#lib/ui/ThemePicker.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import McpPermissionTable from '#lib/ui/McpPermissionTable.svelte';
	import McpTokenDialog from '#lib/ui/McpTokenDialog.svelte';
	import Disclosure from '#lib/ui/Disclosure.svelte';
	import { approvalFieldLabels } from '#lib/approvals';
	import { currencyDisplay, defaultCurrency, formatDate, formatDateTime, numberLocale, setUserPreferences, t, uiLanguage } from '#lib/i18n';
	import { getContext } from 'svelte';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { Tabs } from 'bits-ui';
	import { PROFILE_TABS, profileTabUrl, selectedProfileTab, type ProfileTab } from './profile-tabs';
	import { exportDownloadUrl, type ExportFormat } from './export-utils';
	import { getMcpActivity, type McpActivityPage, type McpActivityResult, type McpActivityType } from '#lib/mcp-activity';
	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);

	let user: AuthUser | null = $state(null);
	let name = $state('');
	let monthlyDigestEnabled = $state(false);
	let email = $state('');
	let profileTab = $state<ProfileTab>('account');
	let notificationPreferences = $state<NotificationPreferences>({ reminder: 'in_app', task_due: 'in_app', task_assigned: 'in_app', mcp_approval: 'in_app' });
	let notificationMessage = $state('');
	let notificationFailed = $state(false);
	let notificationBusy = $state(false);
	let notificationLoading = $state(true);
	let notificationLoadError = $state(false);

	async function loadNotificationPreferences(): Promise<void> {
		notificationLoading = true;
		notificationLoadError = false;
		try {
			notificationPreferences = await fetchNotificationPreferences();
		} catch {
			notificationLoadError = true;
		} finally {
			notificationLoading = false;
		}
	}

	async function savePreferences(): Promise<void> {
		notificationBusy = true;
		notificationMessage = '';
		notificationFailed = false;
		try {
			notificationPreferences = await saveNotificationPreferences(notificationPreferences);
			notificationMessage = 'Notification preferences saved.';
		} catch (cause) {
			notificationFailed = true;
			notificationMessage = cause instanceof Error ? cause.message : 'Notification preferences could not be saved.';
		} finally {
			notificationBusy = false;
		}
	}
	let onboardingError = $state('');
	async function reopenChecklist(): Promise<void> {
		try {
			await apiRequest('/api/onboarding', 'PATCH', { dismissed: false }, $t('Onboarding checklist could not be updated.'));
			await goto('/');
		} catch (cause) {
			onboardingError = cause instanceof Error ? cause.message : $t('Onboarding checklist could not be updated.');
		}
	}
	type ExportDataset = { id: string; label: string; module: string };
	let exportDatasets = $state<ExportDataset[]>([]);
	let exportError = $state('');
	let exportsLoading = $state(true);
	let loading = $state(true);
	let busy = $state(false);
	let message = $state('');
	let loadError = $state('');
	let mcpLoading = $state(true);
	let mcpReady = $state(false);
	let mcpLoadError = $state('');
	let error = $state('');
	let currentPassword = $state('');
	let newPassword = $state('');
	let passwordConfirmation = $state('');
	let passwordBusy = $state(false);
	let passwordMessage = $state('');
	let passwordError = $state('');
	type McpToken = { id: number; name: string; scopes: string[]; permission_overrides?: Record<string, Partial<McpModulePermission>> | null; tool_profile: 'compact' | 'full'; expires_at: string | null; revoked_at: string | null; last_used_at: string | null; created_at: string | null };
	type McpAction = { id: string; action: string; state: string; details?: Record<string, unknown>; meter?: string; reading_date?: string; value?: string; unit?: string; note?: string | null; token_name: string; expires_at: string };
	let mcpEndpoint = $state('');
	let allowedScopes = $state<string[]>([]);
	const mcpModules = MCP_MODULES;
	let modulePermissions = $state<Record<string, McpModulePermission>>(Object.fromEntries(mcpModules.map((module) => [module, { level: 'write_with_approval', approvals: { delete: true } }])));
	let savedModulePermissions = $state<Record<string, McpModulePermission>>({});
	let permissionMessage = $state('');
	let permissionError = $state('');
	let mcpTokens = $state<McpToken[]>([]);
	let activity = $state<McpActivityPage | null>(null);
	let activityLoading = $state(false);
	let activityError = $state('');
	let activityType = $state<McpActivityType | ''>('');
	let activityModule = $state('');
	let activityToken = $state<number | undefined>(undefined);
	let activityPage = $state(1);
	const activityTypeLabels: Record<McpActivityType, string> = { read: 'Read', write: 'Write' };
	const activityResultLabels: Record<McpActivityResult, string> = { success: 'Success', denied: 'Denied', error: 'Error' };
	let mcpActions = $state<McpAction[]>([]);
	let newSecret = $state('');
	let copyMessage = $state('');
	let mcpMessage = $state('');
	let mcpError = $state('');
	let mcpBusy = $state(false);
	let mcpCreateOpen = $state(false);
	let mcpRevokeOpen = $state(false);
	let tokenToRevoke = $state<McpToken | null>(null);
	let pendingActionCount = $derived(mcpActions.filter((action) => action.state === 'pending').length);

	onMount(() => {
			void loadNotificationPreferences();
		profileTab = selectedProfileTab(page.url);
		void loadProfile();
		void loadMcpAccess();
		if (profileTab === 'integrations') void loadActivity();
		if (profileTab === 'exports') void loadExports();
	});

	const languageOptions = [
		{ value: 'en', label: 'English', icon: 'language', marker: 'EN' },
		{ value: 'de', label: 'German', icon: 'language', marker: 'DE' }
	] as const;
	const moduleScopeLabels: Record<string, string> = {
		tracking: 'Tracking', utilities: 'Utilities', vehicles: 'Vehicles', finance: 'Finance', recipes: 'Recipes',
		core: 'Core', profile: 'Profile', reminders: 'Reminders', meal_planning: 'Meal Planning', pantry: 'Pantry', shopping: 'Shopping', analytics: 'Analytics', tasks: 'Tasks', import: 'Import', notes: 'Notes', receipts: 'Receipts'
	};

	function approvalFieldLabel(key: string): string {
		return $t(approvalFieldLabels[key] ?? key.replaceAll('_', ' '));
	}

	async function loadProfile(): Promise<void> {
		loadError = '';
		loading = true;
		try {
			const response = await fetch('/api/profile', { headers: { Accept: 'application/json' } });
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) throw new Error('Profile is unavailable.');

			const result = (await response.json()) as ApiResponse;
			if (!result.user) {
				await goto('/login');
				return;
			}

			user = result.user;
			monthlyDigestEnabled = result.user.monthly_digest_enabled;
			name = result.user.name;
			email = result.user.email;
			setUserPreferences(result.user);
		} catch {
			loadError = 'Profile is unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function loadExports(): Promise<void> {
		exportsLoading = true;
		exportError = '';
		try {
			const response = await fetch('/api/exports', { headers: { Accept: 'application/json' } });
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) throw new Error('Data export is unavailable.');
			exportDatasets = ((await response.json()) as { datasets: ExportDataset[] }).datasets;
		} catch {
			exportError = 'Data export is unavailable. Check your connection and try again.';
		} finally {
			exportsLoading = false;
		}
	}

	function changeLanguage(language: 'en' | 'de'): void {
		$uiLanguage = language;
		$numberLocale = language === 'de' ? 'de-DE' : 'en-US';
	}

	async function saveProfile(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		message = '';
		error = '';
		const token = csrfToken();
		if (!token) {
			error = 'Reload this page and try again.';
			return;
		}

		busy = true;
		try {
			const response = await fetch('/api/profile', {
				method: 'PATCH',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-XSRF-TOKEN': token
				},
				body: JSON.stringify({
					name, email, language: $uiLanguage, number_locale: $numberLocale,
					default_currency: $defaultCurrency, currency_display: $currencyDisplay,
					monthly_digest_enabled: monthlyDigestEnabled
				})
			});
			const result = (await response.json()) as ApiResponse;

			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok || !result.user) {
				error = firstError(result) || 'Profile could not be saved.';
				return;
			}

			user = result.user;
			monthlyDigestEnabled = result.user.monthly_digest_enabled;
			name = result.user.name;
			email = result.user.email;
			setUserPreferences(result.user);
			await shell.refresh();
			message = 'Your profile has been updated.';
		} catch {
			error = 'Profile could not be saved. Check your connection and try again.';
		} finally {
			busy = false;
		}
	}

	function selectProfileTab(value: string): void {
		if (!PROFILE_TABS.includes(value as ProfileTab)) return;
		profileTab = value as ProfileTab;
		void goto(profileTabUrl(page.url, profileTab), { replace: true, reset: false });
		if (profileTab === 'exports') void loadExports();
		if (profileTab === 'integrations') void loadActivity();
	}

	async function changePassword(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		passwordMessage = '';
		passwordError = '';
		const token = csrfToken();
		if (!token) {
			passwordError = 'Reload this page and try again.';
			return;
		}

		passwordBusy = true;
		try {
			const response = await fetch('/api/profile/password', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					Accept: 'application/json',
					'Content-Type': 'application/json',
					'X-XSRF-TOKEN': token
				},
				body: JSON.stringify({
					current_password: currentPassword,
					password: newPassword,
					password_confirmation: passwordConfirmation
				})
			});
			const result = (await response.json()) as ApiResponse;
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			if (!response.ok) {
				passwordError = firstError(result) || result.message || 'Password could not be changed.';
				return;
			}

			currentPassword = '';
			newPassword = '';
			passwordConfirmation = '';
			passwordMessage = result.message ?? 'Your password has been changed.';
		} catch {
			passwordError = 'Password could not be changed. Check your connection and try again.';
		} finally {
			passwordBusy = false;
		}
	}

	async function loadMcpAccess(): Promise<void> {
		mcpLoading = true;
		mcpLoadError = '';
		try {
			const response = await fetch('/api/profile/mcp', { headers: { Accept: 'application/json' } });
			if (response.status === 401) {
				await goto('/login');
				return;
			}
			const result = await response.json();
			if (!response.ok) throw new Error('MCP access settings are unavailable.');
			mcpEndpoint = result.endpoint;
			allowedScopes = result.allowed_scopes;
			const hadUnsavedPermissions = Object.keys(savedModulePermissions).length > 0 && JSON.stringify(modulePermissions) !== JSON.stringify(savedModulePermissions);
			savedModulePermissions = structuredClone(result.module_permissions);
			if (!hadUnsavedPermissions) modulePermissions = structuredClone(result.module_permissions);
			mcpTokens = result.tokens;
			mcpActions = result.actions;
			mcpReady = true;
		} catch {
			mcpLoadError = 'MCP access settings are unavailable. Reload and try again.';
		} finally {
			mcpLoading = false;
		}
	}

	async function loadActivity(pageNumber = 1): Promise<void> {
		activityLoading = true;
		activityError = '';
		try {
			activityPage = pageNumber;
			activity = await getMcpActivity({ token: activityToken, module: activityModule, type: activityType || undefined, page: pageNumber });
		} catch (cause) { activityError = cause instanceof Error ? cause.message : 'Activity could not be loaded.'; }
		finally { activityLoading = false; }
	}

	async function saveMcpPermissions(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		permissionError = '';
		permissionMessage = '';
		mcpBusy = true;
		try {
			const response = await submitMcp('PATCH', '/api/profile/mcp/permissions', { module_permissions: modulePermissions });
			const result = await response.json();
			if (!response.ok) throw new Error(firstError(result) || 'MCP permissions could not be saved.');
			modulePermissions = structuredClone(result.module_permissions);
			savedModulePermissions = structuredClone(result.module_permissions);
			permissionMessage = 'MCP permissions saved.';
			await loadMcpAccess();
		} catch (cause) {
			permissionError = cause instanceof Error ? cause.message : 'MCP permissions could not be saved.';
		} finally {
			mcpBusy = false;
		}
	}

	function updateModulePermissions(next: Record<string, McpModulePermission>): void { modulePermissions = next; permissionMessage = ''; permissionError = ''; }
	function tokenScopeSummary(scopes: string[]): { modules: number; capabilities: string[]; rows: { module: string; capabilities: string[] }[] } {
		const labels: Record<string, string> = { view: 'View', create: 'Create', edit: 'Edit', manage: 'Manage' };
		const groups = new Map<string, Set<string>>();
		for (const scope of scopes) {
			const mapped = scopeModuleCapability(scope);
			if (!mapped) continue;
			const set = groups.get(mapped.module) ?? new Set<string>(); set.add(labels[mapped.capability]); groups.set(mapped.module, set);
		}
		const rows = [...groups].map(([module, capabilities]) => ({ module: MCP_MODULE_LABELS[module] ?? module, capabilities: ['View', 'Create', 'Edit', 'Manage'].filter((label) => capabilities.has(label)) }));
		return { modules: groups.size, capabilities: ['View', 'Create', 'Edit', 'Manage'].filter((label) => rows.some((row) => row.capabilities.includes(label))), rows };
	}
	function tokenRequiresApprovalForAllWrites(token: McpToken): boolean {
		const writeModules = new Set(token.scopes.map(scopeModuleCapability).filter((mapped) => mapped && mapped.capability !== 'view').map((mapped) => mapped!.module));
		return writeModules.size > 0 && [...writeModules].every((module) => {
			const override = token.permission_overrides?.[module];
			return override?.level === 'write_with_approval' || (['create', 'update', 'delete'] as const).every((action) => override?.approvals?.[action] === true);
		});
	}

	async function submitMcp(method: string, path: string, body?: Record<string, unknown>): Promise<Response> {
		const token = csrfToken();
		if (!token) throw new Error('Reload this page and try again.');
		return fetch(path, {
			method,
			credentials: 'same-origin',
			headers: {
				Accept: 'application/json',
				'Content-Type': 'application/json',
				'X-XSRF-TOKEN': token
			},
			...(body ? { body: JSON.stringify(body) } : {})
		});
	}
	async function copyMcpValue(value: string): Promise<void> {
		copyMessage = '';
		try {
			if (!navigator.clipboard?.writeText) { copyMessage = 'Copy unavailable. Select and copy the text manually.'; return; }
			await navigator.clipboard.writeText(value);
			copyMessage = 'Copied';
		} catch {
			copyMessage = 'Copy unavailable. Select and copy the text manually.';
		}
	}

	async function createMcpToken(payload: { name: string; scopes: string[]; permission_overrides: Record<string, unknown>; expires_in_days: number | null; tool_profile: 'compact' | 'full'; complete_on_approval: boolean }): Promise<void> {
		mcpMessage = '';
		mcpError = '';
		newSecret = '';
		mcpBusy = true;
		try {
			const response = await submitMcp('POST', '/api/profile/mcp/tokens', {
				name: payload.name,
				scopes: payload.scopes,
				permission_overrides: payload.permission_overrides,
				expires_in_days: payload.expires_in_days,
				tool_profile: payload.tool_profile,
				complete_on_approval: payload.complete_on_approval
			});
			const result = await response.json();
			if (!response.ok) {
				throw new Error(firstError(result) || 'The MCP token could not be created.');
			}
			newSecret = result.secret;
			mcpCreateOpen = false;
			await loadMcpAccess();
		} catch (cause) {
			if (cause instanceof TypeError || cause instanceof SyntaxError) throw new Error('The MCP token could not be created. Check your connection and try again.');
			throw cause;
		} finally {
			mcpBusy = false;
		}
	}

	async function revokeMcpToken(id: number): Promise<boolean> {
		mcpError = '';
		try {
			const response = await submitMcp('DELETE', `/api/profile/mcp/tokens/${id}`);
			const result = await response.json();
			if (!response.ok) throw new Error(firstError(result) || 'The token could not be revoked.');
			newSecret = '';
			mcpMessage = 'The MCP token has been revoked.';
			await loadMcpAccess();
			return true;
		} catch (cause) {
			mcpError = cause instanceof Error ? cause.message : 'The token could not be revoked.';
			return false;
		}
	}

	async function decideMcpAction(id: string, decision: 'approve' | 'reject'): Promise<void> {
		mcpError = '';
		try {
			const response = await submitMcp('POST', `/api/profile/mcp/actions/${id}/${decision}`);
			const result = await response.json();
			if (!response.ok) throw new Error(firstError(result) || 'The action could not be updated.');
			mcpMessage = decision === 'approve' ? 'The action is approved. The MCP client can now complete it.' : 'The action was rejected.';
			await loadMcpAccess();
		} catch (cause) {
			mcpError = cause instanceof Error ? cause.message : 'The action could not be updated.';
		}
	}

</script>

<svelte:head>
	<title>{$t('Your profile')} {$t("· Metricove")}</title>
	<meta name="description" content={$t('Update the name and email address used for this household account.')} />
</svelte:head>

<section class="mx-auto w-full max-w-screen-xl">
	<div class="mx-auto max-w-5xl">
		<div class="flex flex-wrap items-center gap-3"><h1 class="text-2xl font-semibold tracking-tight">{$t('Profile & account')}</h1>{#if user?.is_admin}<Badge tone="accent">{$t('Administrator')}</Badge>{/if}<Button type="button" variant="ghost" onclick={() => void reopenChecklist()}>{$t('Show setup checklist')}</Button></div>
		{#if onboardingError}<Notice tone="error" message={$t(onboardingError)} />{/if}
		<Tabs.Root value={profileTab} onValueChange={selectProfileTab} class="mt-6">
			<Tabs.List class="flex flex-wrap gap-1 border-b border-line p-1" aria-label={$t('Profile & account')}>
				<Tabs.Trigger value="account" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Account')}</Tabs.Trigger>
				<Tabs.Trigger value="region" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Appearance & region')}</Tabs.Trigger>
				<Tabs.Trigger value="security" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Security')}</Tabs.Trigger>
				<Tabs.Trigger value="exports" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Data export')}</Tabs.Trigger>
				<Tabs.Trigger value="integrations" class="flex min-h-11 shrink-0 items-center gap-2 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Integrations')}{#if pendingActionCount > 0}<Badge tone="accent">{formatNumber(pendingActionCount)}</Badge>{/if}</Tabs.Trigger>
			</Tabs.List>
		{#if loading}
			<Panel padding="large" class="mt-5"><Skeleton variant="list" label={$t('Loading your profile…')} /></Panel>
		{:else if loadError}
			<ErrorState message={loadError} retry={() => void loadProfile()} class="mt-5" />
		{:else if user}
		{#if profileTab === 'account'}
			<Tabs.Content value="account" tabindex={0}>
			<Panel padding="large" class="mt-5 sm:p-8">
				<h2 class="text-xl font-semibold">{$t('Account')}</h2>
				<form class="mt-6 space-y-5" onsubmit={saveProfile}>
					<div class="grid gap-5 sm:grid-cols-2"><TextField id="name" name="name" label={$t('Your name')} autocomplete="name" bind:value={name} required maxlength={255} /><TextField id="email" name="email" label={$t('Email address')} type="email" autocomplete="email" bind:value={email} required maxlength={255} /></div>
					{#if user.is_admin}<p class="text-sm text-ink-muted">{$t('Manage household preferences in')} <a href="/admin/settings" class="font-medium text-accent-ink underline underline-offset-4">{$t('Household settings')}</a>.</p>{/if}
					{#if message}<Notice tone="success" message={$t(message)} />{/if}{#if error}<Notice tone="error" message={$t(error)} />{/if}
					<Button size="medium" variant="primary" type="submit" disabled={busy}>{busy ? $t('Saving…') : $t(ACTION_LABELS.save)}</Button>
				</form>
				<section class="mt-8 border-t border-line pt-6">
					<h3 class="text-lg font-semibold">{$t('Notification preferences')}</h3>
					<p class="mt-1 text-sm text-ink-muted">{$t('Choose how each notification source reaches you.')}</p>
					{#if notificationLoading}
						<Skeleton variant="list" count={2} label={$t('Loading notification preferences…')} class="mt-4" />
					{:else if notificationLoadError}
						<ErrorState message={$t('Notification preferences could not be loaded.')} retry={() => void loadNotificationPreferences()} class="mt-4" />
					{:else}
					<div class="mt-4 grid gap-3 sm:grid-cols-2">
						{#each NOTIFICATION_SOURCES as source (source)}
							<Label variant="field" class="text-sm">
								{$t(notificationSourceLabels[source])}
								<NativeSelect.Root bind:value={notificationPreferences[source]} class="mt-1">
									{#each NOTIFICATION_CHANNELS as channel (channel)}
										<NativeSelect.Option value={channel}>{$t(notificationChannelLabels[channel])}</NativeSelect.Option>
									{/each}
								</NativeSelect.Root>
							</Label>
						{/each}
					</div>
					{#if notificationMessage}
						<Notice tone={notificationFailed ? 'error' : 'success'} class="mt-3" message={$t(notificationMessage)} />
					{/if}
					<Button class="mt-4" variant="secondary" size="small" onclick={() => void savePreferences()} disabled={notificationBusy}>{$t('Save notification preferences')}</Button>
					{/if}
				</section>
			</Panel>
			</Tabs.Content>
		{:else if profileTab === 'region'}
			<Tabs.Content value="region" tabindex={0}>
			<Panel padding="large" class="mt-5 sm:p-8">
				<h2 class="text-xl font-semibold">{$t('Appearance & region')}</h2>
				<form class="mt-6 space-y-5" onsubmit={saveProfile}>
					<div class="grid gap-5 sm:grid-cols-2"><IconChoiceGroup id="language" label={$t('Language')} value={$uiLanguage} options={languageOptions} onchange={(value) => changeLanguage(value as 'en' | 'de')} /><ThemePicker /></div>
					<div class="grid gap-5 sm:grid-cols-3">
						<div class="grid gap-2"><label class="text-sm font-[550] text-ink-secondary" for="number-locale">{$t('Number and date format')}</label><NativeSelect.Root variant="glass" id="number-locale" class="w-full" bind:value={$numberLocale}><NativeSelect.Option value="de-DE">{$t('German (Germany)')} · 1.234,56</NativeSelect.Option><NativeSelect.Option value="en-US">{$t('English (United States)')} · 1,234.56</NativeSelect.Option><NativeSelect.Option value="en-GB">{$t('English (United Kingdom)')} · 1,234.56</NativeSelect.Option></NativeSelect.Root></div>
						<div class="grid gap-2"><label class="text-sm font-[550] text-ink-secondary" for="default-currency">{$t('Currency')}</label><NativeSelect.Root variant="glass" id="default-currency" class="w-full" bind:value={$defaultCurrency}><NativeSelect.Option value="EUR">EUR</NativeSelect.Option><NativeSelect.Option value="USD">USD</NativeSelect.Option><NativeSelect.Option value="GBP">GBP</NativeSelect.Option><NativeSelect.Option value="CHF">CHF</NativeSelect.Option></NativeSelect.Root></div>
						<div class="grid gap-2"><label class="text-sm font-[550] text-ink-secondary" for="currency-display">{$t('Currency display')}</label><NativeSelect.Root variant="glass" id="currency-display" class="w-full" bind:value={$currencyDisplay}><NativeSelect.Option value="code">{$t('Currency code (EUR)')}</NativeSelect.Option><NativeSelect.Option value="symbol">{$t('Currency symbol (€)')}</NativeSelect.Option></NativeSelect.Root></div>
					</div>
					<div class="flex items-start gap-3 text-sm text-ink-secondary">
						<Checkbox id="monthly-digest" bind:checked={monthlyDigestEnabled} class="mt-1" />
						<label for="monthly-digest">
							<span class="block font-medium text-ink">{$t('Monthly analytics email')}</span>
							<span class="block">{$t('Send me a monthly summary of records visible to my account.')}</span>
						</label>
					</div>
					{#if message}<Notice tone="success" message={$t(message)} />{/if}{#if error}<Notice tone="error" message={$t(error)} />{/if}
					<Button size="medium" variant="primary" type="submit" disabled={busy}>{busy ? $t('Saving…') : $t(ACTION_LABELS.save)}</Button>
				</form>
			</Panel>
			</Tabs.Content>
		{:else if profileTab === 'security'}
			<Tabs.Content value="security" tabindex={0}>
			<Panel padding="large" class="mt-5 sm:p-8">
				<h2 class="text-xl font-semibold">{$t('Change password')}</h2>
				<p class="mt-2 text-sm leading-6 text-ink-muted">{$t('Confirm your current password and choose a new password with at least 12 characters.')}</p>
				{#if passwordMessage}<Notice class="mt-5" tone="success" message={passwordMessage} />{/if}
				{#if passwordError}<Notice class="mt-5" tone="error" message={passwordError} />{/if}
				<form class="mt-6 space-y-5" onsubmit={changePassword} aria-busy={passwordBusy}>
					<div>
						<label for="current-password" class="mb-2 block text-sm font-medium text-ink-secondary">{$t('Current password')}</label>
						<Input variant="glass" id="current-password" name="current_password" type="password" autocomplete="current-password" bind:value={currentPassword} required class="rounded-[10px] border-line-strong bg-page px-3 py-3 text-ink focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20" />
					</div>
					<div>
						<label for="new-password" class="mb-2 block text-sm font-medium text-ink-secondary">{$t('New password')}</label>
						<Input variant="glass" id="new-password" name="password" type="password" autocomplete="new-password" bind:value={newPassword} required minlength={12} class="rounded-[10px] border-line-strong bg-page px-3 py-3 text-ink focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20" />
					</div>
					<div>
						<label for="confirm-password" class="mb-2 block text-sm font-medium text-ink-secondary">{$t('Confirm new password')}</label>
						<Input variant="glass" id="confirm-password" name="password_confirmation" type="password" autocomplete="new-password" bind:value={passwordConfirmation} required minlength={12} class="rounded-[10px] border-line-strong bg-page px-3 py-3 text-ink focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20" />
					</div>
					<Button type="submit" disabled={passwordBusy}>{passwordBusy ? $t('Changing…') : $t('Change password')}</Button>
				</form>
			</Panel>
			</Tabs.Content>
		{:else if profileTab === 'integrations'}
			<Tabs.Content value="integrations" tabindex={0}>
		{#if mcpLoading}
			<Skeleton variant="list" label={$t('Loading MCP access…')} class="my-8" />
		{:else if mcpLoadError}
			<ErrorState message={mcpLoadError} retry={() => void loadMcpAccess()} class="my-8" />
		{/if}
		{#if mcpReady}
		<div class="mt-6 mb-12 space-y-6">
			{#if mcpActions.length > 0}<Card variant="glass" class="p-6 sm:p-8">
				<h2 class="text-2xl font-semibold">{$t('Pending MCP actions')}</h2>
				<p class="mt-3 text-sm leading-6 text-ink-secondary">{$t('A connected MCP client cannot approve its own writes. Review each change here before the client can save it.')}</p>
				<div class="mt-6 space-y-4">{#each mcpActions as action (action.id)}<Card as="article" variant="inset" class="p-4"><div class="flex items-start justify-between gap-3"><h3 class="font-semibold text-ink">{action.meter ?? $t(action.action)}</h3><Badge>{$t(action.state === 'pending' ? 'Pending' : 'Approved')}</Badge></div>{#if action.meter}<dl class="mt-4 grid grid-cols-2 gap-3 text-sm"><div><dt class="text-ink-subtle">{$t('Date')}</dt><dd class="mt-1 text-ink-secondary">{formatDate(action.reading_date ?? '')}</dd></div><div><dt class="text-ink-subtle">{$t('Reading')}</dt><dd class="mt-1 text-ink-secondary">{formatMeasurement(action.value ?? '', action.unit ?? '')} {unitLabel(action.unit ?? '', $uiLanguage)}</dd></div>{#if action.note}<div class="col-span-2"><dt class="text-ink-subtle">{$t('Note')}</dt><dd class="mt-1 whitespace-pre-wrap text-ink-secondary">{action.note}</dd></div>{/if}</dl>{:else}<dl class="mt-4 space-y-2 text-sm">{#each Object.entries(action.details ?? {}) as [key, value]}<div class="grid grid-cols-[minmax(0,8rem)_1fr] gap-3"><dt class="break-words text-ink-subtle">{approvalFieldLabel(key)}</dt><dd class="break-words text-ink-secondary">{typeof value === 'string' ? value : JSON.stringify(value)}</dd></div>{/each}</dl>{/if}<dl class="mt-4 grid grid-cols-2 gap-3 text-sm"><div class="col-span-2"><dt class="text-ink-subtle">{$t('Requested by')}</dt><dd class="mt-1 text-ink-secondary">{action.token_name}</dd></div><div class="col-span-2"><dt class="text-ink-subtle">{$t('Expires')}</dt><dd class="mt-1 text-ink-secondary">{formatDateTime(action.expires_at)}</dd></div></dl>
					{#if action.state === 'pending'}
						<div class="mt-5 flex flex-wrap gap-3"><Button type="button" onclick={() => decideMcpAction(action.id, 'approve')}>{$t('Approve')}</Button><Button type="button" variant="secondary" onclick={() => decideMcpAction(action.id, 'reject')}>{$t('Reject')}</Button></div>
					{:else}
						<p class="mt-4 text-sm text-positive">{$t('Approved. The connected MCP client can complete this action until it expires.')}</p>
						<Button type="button" variant="secondary" class="mt-3" onclick={() => decideMcpAction(action.id, 'reject')}>{$t('Cancel approval')}</Button>
					{/if}
				</Card>{/each}</div>
			</Card>{/if}
			<Card variant="glass" class="p-6 sm:p-8">
				<h2 class="text-2xl font-semibold">{$t('MCP access tokens')}</h2><p class="mt-3 max-w-3xl text-sm leading-6 text-ink-secondary">{$t('Connect an MCP client with this endpoint and a token. A token is shown once and can be revoked here.')}</p><a href="/mcp-docs" class="mt-3 inline-flex min-h-11 items-center text-sm font-semibold text-accent-ink underline decoration-accent-ink/40 underline-offset-4">{$t('MCP documentation')}</a>
				{#if mcpEndpoint}<div class="mt-4 flex flex-wrap items-center gap-3 rounded-lg bg-page px-3 py-2"><code class="min-w-0 flex-1 basis-full sm:basis-0 break-all font-mono text-xs text-accent-ink">{mcpEndpoint}</code><Button type="button" size="small" variant="secondary" onclick={() => void copyMcpValue(mcpEndpoint)}>{$t('Copy endpoint')}</Button></div>{/if}
				{#if newSecret}<Alert variant="warning" role="none" class="mt-4 p-4"><p class="text-sm font-semibold">{$t('Copy this token now. It will not be shown again.')}</p><div class="mt-3 flex flex-wrap items-center gap-3"><code class="min-w-0 flex-1 basis-full sm:basis-0 break-all rounded-lg bg-page p-3 text-xs text-ink">{newSecret}</code><Button type="button" size="small" variant="secondary" onclick={() => void copyMcpValue(newSecret)}>{$t('Copy token')}</Button></div></Alert>{/if}
				{#if copyMessage}<p role="status" aria-live="polite" class="mt-3 text-sm text-ink-muted">{$t(copyMessage)}</p>{/if}{#if mcpMessage}<Notice tone="success" message={mcpMessage} class="mt-3" />{/if}{#if mcpError}<Notice tone="error" message={mcpError} class="mt-3" />{/if}
				<div class="mt-4 flex flex-wrap items-center justify-between gap-3"><h3 class="text-base font-semibold">{$t('Your tokens')}</h3><Button type="button" onclick={() => { mcpError = ''; mcpCreateOpen = true; }} disabled={allowedScopes.length === 0}>{$t('Create token')}</Button></div>
				{#if mcpTokens.length === 0}<EmptyState title={$t('No tokens created yet.')} class="mt-4" />{/if}
				<div class="mt-3 space-y-3">{#each mcpTokens.filter((token) => !token.revoked_at && (!token.expires_at || new Date(token.expires_at).getTime() > Date.now())) as token (token.id)}{@render tokenCard(token, true)}{/each}</div>
				{@const inactiveTokens = mcpTokens.filter((token) => token.revoked_at || token.expires_at && new Date(token.expires_at).getTime() <= Date.now())}
				{#if inactiveTokens.length > 0}<Disclosure summary={$t('Inactive tokens ({count})', { count: inactiveTokens.length })} defaultOpen={false} openFrom="(min-width: 9999px)" class="mt-4">{#each inactiveTokens as token (token.id)}{@render tokenCard(token, false)}{/each}</Disclosure>{/if}
			</Card>
			<Card variant="glass" class="p-6 sm:p-8"><h2 class="text-2xl font-semibold">{$t('Module access and approvals')}</h2><p class="mt-3 text-sm leading-6 text-ink-secondary">{$t('These settings apply to every token without its own rules. Your own module access still applies.')}</p><McpPermissionTable permissions={modulePermissions} savedPermissions={savedModulePermissions} busy={mcpBusy} message={permissionMessage} error={permissionError} onChange={updateModulePermissions} onSave={saveMcpPermissions} onDiscard={() => { modulePermissions = $state.snapshot(savedModulePermissions); permissionMessage = ''; permissionError = ''; }} /></Card>
			{#if tokenToRevoke}<ConfirmModal bind:open={mcpRevokeOpen} title={$t('Revoke MCP token?')} message={$t('Revoke the token {name}?', { name: tokenToRevoke.name })} confirmLabel={$t('Revoke')} busy={mcpBusy} onConfirm={async () => { if (await revokeMcpToken(tokenToRevoke!.id)) { mcpRevokeOpen = false; tokenToRevoke = null; } }} />{/if}
			<McpTokenDialog bind:open={mcpCreateOpen} allowedScopes={allowedScopes} savedPermissions={savedModulePermissions} busy={mcpBusy} onCreate={createMcpToken} />
		</div>
		{#snippet tokenCard(token: McpToken, active: boolean)}
			{@const summary = tokenScopeSummary(token.scopes)}
			<Card variant="inset" class="p-4"><div class="flex flex-wrap items-start justify-between gap-3"><div class="min-w-0"><p class="font-medium text-ink">{token.name}</p><p class="mt-1 text-sm text-ink-secondary">{$t('Modules: {count}', { count: summary.modules })} · {summary.capabilities.map((cap) => $t(cap)).join(', ') || $t('No permissions')}</p><p class="mt-1 text-xs text-ink-muted">{token.expires_at ? `${$t('Expires')} ${formatDate(token.expires_at)}` : $t('Never expires')} · {token.last_used_at ? `${$t('Last used')} ${formatDate(token.last_used_at)}` : $t('Never used')}</p>{#if active && tokenRequiresApprovalForAllWrites(token)}<p class="mt-2 text-xs text-ink-muted">{$t('Changes need approval')}</p>{/if}</div>{#if active}<Button type="button" variant="secondary" onclick={() => { tokenToRevoke = token; mcpRevokeOpen = true; }}>{$t('Revoke')}</Button>{/if}</div><Disclosure summary="Show permissions" defaultOpen={false} openFrom="(min-width: 9999px)" class="mt-3"><ul class="space-y-1 pt-2 text-sm text-ink-secondary">{#each summary.rows as row}<li>{$t(row.module)}: {row.capabilities.map((cap) => $t(cap)).join(', ')}</li>{/each}</ul></Disclosure></Card>
		{/snippet}
		{/if}
		<section class="mb-12">
			<Card variant="glass" class="p-6 sm:p-8">
				<h2 class="text-xl font-semibold">{$t('Activity')}</h2>
				<p class="mt-2 text-sm text-ink-secondary">{$t('MCP tool activity contains metadata only. Arguments and field values are never stored.')}</p>
				<div class="mt-5 grid gap-3 sm:grid-cols-3">
					<NativeSelect.Root variant="glass" bind:value={activityToken} onchange={() => void loadActivity(1)} aria-label={$t('Token')}>
						<NativeSelect.Option value={undefined}>{$t('All tokens')}</NativeSelect.Option>
						{#each mcpTokens as token}<NativeSelect.Option value={token.id}>{token.name}</NativeSelect.Option>{/each}
					</NativeSelect.Root>
					<NativeSelect.Root variant="glass" bind:value={activityModule} onchange={() => void loadActivity(1)} aria-label={$t('Module')}>
						<NativeSelect.Option value="">{$t('All modules')}</NativeSelect.Option>
						{#each mcpModules as module}<NativeSelect.Option value={module}>{$t(moduleScopeLabels[module] ?? module)}</NativeSelect.Option>{/each}
					</NativeSelect.Root>
					<NativeSelect.Root variant="glass" bind:value={activityType} onchange={() => void loadActivity(1)} aria-label={$t('Type')}>
						<NativeSelect.Option value="">{$t('All types')}</NativeSelect.Option><NativeSelect.Option value="read">{$t('Read')}</NativeSelect.Option><NativeSelect.Option value="write">{$t('Write')}</NativeSelect.Option>
					</NativeSelect.Root>
				</div>
				{#if activityLoading}
					<Skeleton variant="list" label={$t('Loading activity…')} class="mt-5" />
				{:else if activityError}
					<ErrorState message={activityError} retry={() => void loadActivity(activityPage)} class="mt-5" />
				{:else if activity && activity.data.length === 0}
					<EmptyState title={$t('No MCP activity yet.')} class="mt-5" />
				{:else if activity}
					<div class="mt-5 overflow-x-auto">
						<table class="w-full min-w-[42rem] text-left text-sm">
							<thead>
								<tr class="border-b border-line text-ink-muted">
									<th class="p-2">{$t('Time')}</th>
									<th class="p-2">{$t('Token')}</th>
									<th class="p-2">{$t('Tool')}</th>
									<th class="p-2">{$t('Module')}</th>
									<th class="p-2">{$t('Type')}</th>
									<th class="p-2">{$t('Result')}</th>
								</tr>
							</thead>
							<tbody>
								{#each activity.data as row (row.id)}
									<tr class="border-b border-line">
										<td class="p-2">{formatDateTime(row.created_at)}</td>
										<td class="p-2">{mcpTokens.find((token) => token.id === row.mcp_access_token_id)?.name ?? '—'}</td>
										<td class="p-2">{row.tool_name}</td>
										<td class="p-2">{$t(moduleScopeLabels[row.module] ?? row.module)}</td>
										<td class="p-2">{$t(activityTypeLabels[row.type])}</td>
										<td class="p-2">{$t(activityResultLabels[row.result])}</td>
									</tr>
								{/each}
							</tbody>
						</table>
					</div>
					<div class="mt-4 flex items-center justify-between">
						<span class="text-sm text-ink-muted">{$t('Page {page} of {pages}', { page: activity.current_page, pages: activity.last_page })}</span>
						<div class="flex gap-2">
							<Button variant="secondary" size="small" disabled={activityPage <= 1} onclick={() => void loadActivity(activityPage - 1)}>{$t('Previous')}</Button>
							<Button variant="secondary" size="small" disabled={activityPage >= activity.last_page} onclick={() => void loadActivity(activityPage + 1)}>{$t('Next')}</Button>
						</div>
					</div>
				{/if}
			</Card>
		</section>
			</Tabs.Content>
		{:else if profileTab === 'exports'}
			<Tabs.Content value="exports" tabindex={0}>
			<Panel padding="large" class="mt-5 sm:p-8">
				<h2 class="text-xl font-semibold">{$t('Data export')}</h2>
				<p class="mt-2 text-sm leading-6 text-ink-secondary">{$t('Export the records you can view. Private records stay private, including for administrators.')}</p>
				{#if exportsLoading}
					<Skeleton variant="list" label={$t('Loading export datasets…')} class="mt-5" />
				{:else if exportError}
					<ErrorState message={exportError} retry={() => void loadExports()} class="mt-5" />
				{:else if exportDatasets.length === 0}
					<EmptyState variant="compact" title={$t('No exportable datasets are available for your account.')} class="mt-5" />
				{/if}
				<div class="mt-5 divide-y divide-line">
					{#each exportDatasets as dataset}
						<div class="flex flex-wrap items-center justify-between gap-3 py-4">
							<div><h3 class="font-medium text-ink">{$t(dataset.label)}</h3><p class="mt-1 text-xs text-ink-muted">{$t(moduleScopeLabels[dataset.module] ?? dataset.module)}</p></div>
							<div class="flex gap-2">
								{#each ['csv', 'json'] as format}
									<Button href={exportDownloadUrl(dataset.id, format as ExportFormat)} variant="secondary" size="small">{$t('Download {format}', { format: format.toUpperCase() })}</Button>
								{/each}
							</div>
						</div>
					{/each}
				</div>
			</Panel>
			</Tabs.Content>
		{/if}
		{:else}
			<Panel padding="large" class="mt-5"><EmptyState variant="compact" title={$t('Profile is unavailable.')} /><a href="/login" class="mt-5 inline-flex text-sm font-semibold text-accent-ink">{$t('Sign in')}</a></Panel>
		{/if}
		</Tabs.Root>
	</div>
</section>
