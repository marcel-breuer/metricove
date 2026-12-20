<script lang="ts">
	import { MCP_SCOPE_PRESETS, presetPermissionOverrides, presetScopes, type McpPresetId } from '#lib/mcp-presets';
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
	import { formatMeasurement } from '#lib/number-format';
	import { unitLabel } from '#lib/measurement-units';
	import Button from '#lib/ui/Button.svelte';
	import IconChoiceGroup from '#lib/ui/IconChoiceGroup.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import TextField from '#lib/ui/TextField.svelte';
	import ThemePicker from '#lib/ui/ThemePicker.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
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

	async function loadNotificationPreferences(): Promise<void> {
		try {
			notificationPreferences = await fetchNotificationPreferences();
		} catch (cause) {
			notificationFailed = true;
			notificationMessage = cause instanceof Error ? cause.message : 'Notification preferences could not be loaded.';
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
	let loading = $state(true);
	let busy = $state(false);
	let message = $state('');
	let error = $state('');
	let currentPassword = $state('');
	let newPassword = $state('');
	let passwordConfirmation = $state('');
	let passwordBusy = $state(false);
	let passwordMessage = $state('');
	let passwordError = $state('');
	type McpToken = { id: number; name: string; scopes: string[]; tool_profile: 'compact' | 'full'; expires_at: string | null; revoked_at: string | null; last_used_at: string | null; created_at: string | null };
	type McpModulePermission = { level: 'no_access' | 'read_only' | 'write_with_approval' | 'write_without_approval'; approvals: { create?: boolean; update?: boolean; delete?: boolean } };
	type McpAction = { id: string; action: string; state: string; details?: Record<string, unknown>; meter?: string; reading_date?: string; value?: string; unit?: string; note?: string | null; token_name: string; expires_at: string };
	let mcpEndpoint = $state('');
	let allowedScopes = $state<string[]>([]);
	const mcpModules = ['recipes', 'meal_planning', 'pantry', 'shopping', 'vehicles', 'notes', 'tasks', 'tracking', 'utilities', 'receipts', 'reminders', 'analytics'];
	let modulePermissions = $state<Record<string, McpModulePermission>>(Object.fromEntries(mcpModules.map((module) => [module, { level: 'write_with_approval', approvals: { delete: true } }])));
	let selectedScopes = $state<string[]>([]);
	let tokenPermissionOverrides = $state<Record<string, McpModulePermission>>({});
	let selectedPreset = $state<McpPresetId | ''>('');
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
	let tokenName = $state('');
	let tokenExpiry = $state(90);
	let tokenProfile = $state<'compact' | 'full'>('full');
	let tokenNeverExpires = $state(false);
	let newSecret = $state('');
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

	const scopeLabels: Record<string, string> = {
		'core:profile:view': 'View your basic profile preferences',
		'core:reminders:view': 'View your open reminders',
		'tracking:view': 'View permitted tracking summaries',
		'utilities:view': 'View permitted utility readings',
		'utilities:create': 'Prepare utility readings for your approval',
		'vehicles:view': 'View permitted vehicle odometer summaries'
	};

	const languageOptions = [
		{ value: 'en', label: 'English', icon: 'language', marker: 'EN' },
		{ value: 'de', label: 'German', icon: 'language', marker: 'DE' }
	] as const;
	const moduleScopeLabels: Record<string, string> = {
		tracking: 'Tracking', utilities: 'Utilities', vehicles: 'Vehicles', finance: 'Finance', recipes: 'Recipes',
		core: 'Core', meal_planning: 'Meal Planning', pantry: 'Pantry', shopping: 'Shopping', analytics: 'Analytics', tasks: 'Tasks', import: 'Import', notes: 'Notes', receipts: 'Receipts'
	};

	function scopeLabel(scope: string): string {
		if (scopeLabels[scope]) return $t(scopeLabels[scope]);
		const [module, capability] = scope.split(':');
		const labels: Record<string, string> = { view: 'View access', create: 'Create access', edit: 'Edit access', manage: 'Manage access' };
		return `${$t(labels[capability] || capability)} · ${$t(moduleScopeLabels[module] || module)}`;
	}

	function applyScopePreset(id: McpPresetId): void {
		selectedPreset = id;
		selectedScopes = presetScopes(id, allowedScopes);
		tokenPermissionOverrides = presetPermissionOverrides(id, selectedScopes);
	}

	const approvalFieldLabels: Record<string, string> = {
		recipe_id: 'Recipe', tracker_id: 'Tracker', schema_version: 'Tracker schema version', recorded_at: 'Recorded at',
		vehicle_id: 'Vehicle', reading_id: 'Reading', reading_date: 'Date', meter_id: 'Meter', list_id: 'Shopping list',
		item_id: 'Item', slot_id: 'Meal plan slot', task_id: 'Task', widget_id: 'Analytics widget', transaction_id: 'Transaction',
		finance_category_id: 'Finance category', expected_version: 'Record version', quantity_delta: 'Quantity change',
		category_id: 'Finance category', budget_id: 'Finance budget', entry_id: 'Recurring entry', amount: 'Amount', currency: 'Currency',
		period_start: 'Period start', period_end: 'Period end', frequency: 'Frequency', starts_on: 'Starts on', next_due_on: 'Next due date', ends_on: 'Ends on',
		is_active: 'Active', meter_type: 'Meter type', alert_threshold: 'Alert threshold', make: 'Make', model: 'Model', model_year: 'Model year',
		fuel_type: 'Fuel type', odometer_unit: 'Odometer unit', title: 'Title', service_type: 'Service type', occurred_on: 'Occurred on',
		odometer_value: 'Odometer value', provider: 'Provider', coverage_type: 'Coverage type', valid_from: 'Valid from', valid_until: 'Valid until',
		fields: 'Fields', label: 'Field name', type: 'Data type', unit: 'Unit', is_required: 'Required field', minimum: 'Minimum', maximum: 'Maximum', visibility: 'Visibility',
		best_before_on: 'Best-before date', planned_for: 'Planned for', dish_type: 'Dish type', dish_name: 'Dish',
		meal_type: 'Meal', metric_key: 'Metric', range_key: 'Time range', chart_type: 'Chart type', preparation_minutes: 'Preparation minutes',
		recurrence_frequency: 'Recurrence', recurrence_interval: 'Recurrence interval', assignee_id: 'Assignee',
		record_id: 'Record', cost_id: 'Cost entry', completed: 'Completed', due_at: 'Due', item_ids: 'Item order', week_start: 'Week starting',
		reminder_lead_minutes: 'Reminder lead time (minutes)'
	};

	function approvalFieldLabel(key: string): string {
		return $t(approvalFieldLabels[key] ?? key.replaceAll('_', ' '));
	}

	async function loadProfile(): Promise<void> {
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
			error = 'Profile is unavailable. Check your connection and try again.';
		} finally {
			loading = false;
		}
	}

	async function loadExports(): Promise<void> {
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
			modulePermissions = result.module_permissions;
			mcpTokens = result.tokens;
			mcpActions = result.actions;
			selectedScopes = selectedScopes.filter((scope) => allowedScopes.includes(scope));
		} catch {
			mcpError = 'MCP access settings are unavailable. Reload and try again.';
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
		mcpError = '';
		mcpMessage = '';
		mcpBusy = true;
		try {
			const response = await submitMcp('PATCH', '/api/profile/mcp/permissions', { module_permissions: modulePermissions });
			const result = await response.json();
			if (!response.ok) throw new Error(firstError(result) || 'MCP permissions could not be saved.');
			modulePermissions = result.module_permissions;
			mcpMessage = 'MCP permissions saved.';
			await loadMcpAccess();
		} catch (cause) {
			mcpError = cause instanceof Error ? cause.message : 'MCP permissions could not be saved.';
		} finally {
			mcpBusy = false;
		}
	}

	function setDeleteApproval(module: string, requiresApproval: boolean): void {
		modulePermissions = { ...modulePermissions, [module]: { ...modulePermissions[module], approvals: { ...modulePermissions[module].approvals, delete: requiresApproval } } };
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

	async function createMcpToken(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		mcpMessage = '';
		mcpError = '';
		newSecret = '';
		mcpBusy = true;
		try {
			const response = await submitMcp('POST', '/api/profile/mcp/tokens', {
				name: tokenName,
				scopes: selectedScopes,
				permission_overrides: tokenPermissionOverrides,
				expires_in_days: tokenNeverExpires ? null : tokenExpiry
				,tool_profile: tokenProfile
			});
			const result = await response.json();
			if (!response.ok) {
				mcpError = firstError(result) || 'The MCP token could not be created.';
				return;
			}
			newSecret = result.secret;
			tokenProfile = 'full';
			tokenName = '';
			mcpCreateOpen = false;
			mcpMessage = result.message;
			await loadMcpAccess();
		} catch {
			mcpError = 'The MCP token could not be created. Check your connection and try again.';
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
			<Tabs.List class="no-scrollbar flex gap-1 overflow-x-auto border-b border-line" aria-label={$t('Profile & account')}>
				<Tabs.Trigger value="account" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Account')}</Tabs.Trigger>
				<Tabs.Trigger value="region" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Appearance & region')}</Tabs.Trigger>
				<Tabs.Trigger value="security" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Security')}</Tabs.Trigger>
				<Tabs.Trigger value="exports" class="min-h-11 shrink-0 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Data export')}</Tabs.Trigger>
				<Tabs.Trigger value="integrations" class="flex min-h-11 shrink-0 items-center gap-2 border-b-2 px-3 py-2 text-sm data-[state=active]:border-accent-ink data-[state=active]:text-accent-ink">{$t('Integrations')}{#if pendingActionCount > 0}<Badge tone="accent">{pendingActionCount}</Badge>{/if}</Tabs.Trigger>
			</Tabs.List>
		{#if loading}
			<Panel padding="large" class="mt-5"><Alert variant="plain" role="status" class="text-sm text-ink-secondary">{$t('Loading your profile…')}</Alert></Panel>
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
				</section>
			</Panel>
			</Tabs.Content>
		{:else if profileTab === 'region'}
			<Tabs.Content value="region" tabindex={0}>
			<Panel padding="large" class="mt-5 sm:p-8">
				<h2 class="text-xl font-semibold">{$t('Appearance & region')}</h2>
				<form class="mt-6 space-y-5" onsubmit={saveProfile}>
					<div class="grid gap-5 sm:grid-cols-2"><IconChoiceGroup id="language" label="Language" value={$uiLanguage} options={languageOptions} onchange={(value) => changeLanguage(value as 'en' | 'de')} /><ThemePicker /></div>
					<div class="grid gap-5 sm:grid-cols-3">
						<div class="grid gap-2"><label class="text-sm font-[550] text-ink-secondary" for="number-locale">{$t('Number and date format')}</label><NativeSelect.Root variant="glass" id="number-locale" class="w-full" bind:value={$numberLocale}><NativeSelect.Option value="de-DE">{$t('German (Germany)')} · 1.234,56</NativeSelect.Option><NativeSelect.Option value="en-US">{$t('English (United States)')} · 1,234.56</NativeSelect.Option><NativeSelect.Option value="en-GB">{$t('English (United Kingdom)')} · 1,234.56</NativeSelect.Option></NativeSelect.Root></div>
						<div class="grid gap-2"><label class="text-sm font-[550] text-ink-secondary" for="default-currency">{$t('Currency')}</label><NativeSelect.Root variant="glass" id="default-currency" class="w-full" bind:value={$defaultCurrency}><NativeSelect.Option value="EUR">EUR</NativeSelect.Option><NativeSelect.Option value="USD">USD</NativeSelect.Option><NativeSelect.Option value="GBP">GBP</NativeSelect.Option><NativeSelect.Option value="CHF">CHF</NativeSelect.Option></NativeSelect.Root></div>
						<div class="grid gap-2"><label class="text-sm font-[550] text-ink-secondary" for="currency-display">{$t('Currency display')}</label><NativeSelect.Root variant="glass" id="currency-display" class="w-full" bind:value={$currencyDisplay}><NativeSelect.Option value="code">{$t('Currency code (EUR)')}</NativeSelect.Option><NativeSelect.Option value="symbol">{$t('Currency symbol (€)')}</NativeSelect.Option></NativeSelect.Root></div>
					</div>
					<label class="flex items-start gap-3 text-sm text-ink-secondary">
						<input type="checkbox" bind:checked={monthlyDigestEnabled} class="mt-1 size-4 accent-accent-ink" />
						<span>
							<span class="block font-medium text-ink">{$t('Monthly analytics email')}</span>
							<span class="block">{$t('Send me a monthly summary of records visible to my account.')}</span>
						</span>
					</label>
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
		<section class="mt-8 mb-12 grid gap-8 lg:grid-cols-2">
			<Card variant="glass" class="p-6 sm:p-8">
				<p class="text-sm font-medium text-ink-muted">{$t('MCP permissions')}</p>
				<h2 class="mt-2 text-2xl font-semibold">{$t('Module access and approvals')}</h2>
				<p class="mt-3 text-sm leading-6 text-ink-secondary">{$t('Choose what MCP tokens may do in each module. Your existing module grants still apply. Writes require approval by default; deletes keep approval unless you turn it off.')}</p>
				<form class="mt-5 space-y-3" onsubmit={saveMcpPermissions}>
					{#each mcpModules as module}
						<div class="grid gap-3 rounded-lg border border-line p-3 sm:grid-cols-[minmax(0,1fr)_minmax(12rem,0.8fr)] sm:items-center">
							<label for="mcp-permission-{module}" class="text-sm font-medium text-ink">{$t(moduleScopeLabels[module] ?? module)}</label>
							<NativeSelect.Root variant="glass" id="mcp-permission-{module}" class="w-full" bind:value={modulePermissions[module].level}>
								<NativeSelect.Option value="no_access">{$t('No access')}</NativeSelect.Option>
								<NativeSelect.Option value="read_only">{$t('Read only')}</NativeSelect.Option>
								<NativeSelect.Option value="write_with_approval">{$t('Write with approval')}</NativeSelect.Option>
								<NativeSelect.Option value="write_without_approval">{$t('Write without approval')}</NativeSelect.Option>
							</NativeSelect.Root>
							{#if modulePermissions[module].level === 'write_without_approval'}
								<label class="flex items-center gap-2 text-xs text-ink-secondary sm:col-span-2"><Checkbox checked={modulePermissions[module].approvals.delete !== false} onCheckedChange={(checked) => setDeleteApproval(module, checked === true)} />{$t('Require approval for deletes')}</label>
							{/if}
						</div>
					{/each}
					<Button size="medium" variant="primary" type="submit" disabled={mcpBusy}>{mcpBusy ? $t('Saving…') : $t('Save MCP permissions')}</Button>
				</form>
			</Card>
			<Card variant="glass" class="p-6 sm:p-8">
				<p class="text-sm font-medium text-ink-muted">{$t('External access')}</p>
				<h2 class="mt-2 text-2xl font-semibold">{$t('MCP access tokens')}</h2>
				<p class="mt-3 text-sm leading-6 text-ink-secondary">{$t('Use this endpoint with a Metricove bearer token. Tokens are shown once, can expire within one year or never expire, and can be revoked here. MCP uses Metricove-managed tokens; OAuth authorization-server discovery is not provided.')}</p>
				<a href="/mcp-docs" class="mt-3 inline-flex text-sm font-semibold text-accent-ink underline decoration-accent-ink/40 underline-offset-4">{$t('MCP documentation')}</a>
				{#if mcpEndpoint}
					<p class="mt-3 break-all rounded-lg bg-page px-3 py-2 font-mono text-xs text-accent-ink">{mcpEndpoint}</p>
				{/if}
				{#if allowedScopes.length > 0}
					<Button size="medium" variant="secondary" type="button" onclick={() => (mcpCreateOpen = true)} class="mt-6 w-full">{$t(ACTION_LABELS.create)}</Button>
					<Modal bind:open={mcpCreateOpen} title={$t('Create MCP token')}>
					<form class="space-y-4" onsubmit={createMcpToken}>
						<div>
							<label for="mcp-token-name" class="mb-2 block text-sm font-medium text-ink-secondary">{$t("Token name")}</label>
							<Input variant="glass" id="mcp-token-name" bind:value={tokenName} required maxlength={100} autocomplete="off" class="rounded-[10px] border-line-strong bg-page px-3 py-2.5 text-ink focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20" />
						</div>
		<div><label for="mcp-token-profile" class="mb-2 block text-sm font-medium text-ink-secondary">{$t('MCP tool profile')}</label><NativeSelect.Root variant="glass" id="mcp-token-profile" class="w-full" bind:value={tokenProfile}><NativeSelect.Option value="full">{$t('Full tool profile')}</NativeSelect.Option><NativeSelect.Option value="compact">{$t('Compact tool profile')}</NativeSelect.Option></NativeSelect.Root><p class="mt-1 text-xs text-ink-muted">{$t('Compact exposes search, get, and available write tools.')}</p></div>
						<fieldset class="space-y-2">
							<legend class="mb-2 text-sm font-medium text-ink-secondary">{$t('Scope preset')}</legend>
							<div class="grid gap-2 sm:grid-cols-2">
								{#each MCP_SCOPE_PRESETS as preset}
									<Button type="button" variant={selectedPreset === preset.id ? 'secondary' : 'ghost'} disabled={presetScopes(preset.id, allowedScopes).length === 0} title={presetScopes(preset.id, allowedScopes).length === 0 ? $t('Not available: your account holds none of the scopes in this preset.') : undefined} onclick={() => applyScopePreset(preset.id)}>{$t(preset.label)}</Button>
								{/each}
							</div>
							<p class="text-xs text-ink-muted">{$t('Presets select only scopes currently available to your account. You can adjust the selection below.')}</p>
						</fieldset>
						<fieldset class="space-y-2">
							<legend class="mb-2 text-sm font-medium text-ink-secondary">{$t("Available scopes")}</legend>
							{#each allowedScopes as scope}
								<label class="flex items-start gap-3 rounded-lg border border-line px-3 py-2.5 text-sm text-ink-secondary">
					<Checkbox checked={selectedScopes.includes(scope)} onCheckedChange={(checked) => { selectedScopes = checked ? [...selectedScopes, scope] : selectedScopes.filter((selectedScope) => selectedScope !== scope); }} class="mt-0.5" />
									<span>{scopeLabel(scope)}<span class="mt-0.5 block font-mono text-xs text-ink-subtle">{scope}</span></span>
								</label>
							{/each}
						</fieldset>
						{#if !tokenNeverExpires}
							<div>
								<label for="mcp-token-expiry" class="mb-2 block text-sm font-medium text-ink-secondary">{$t("Expires in days")}</label>
								<Input variant="glass" id="mcp-token-expiry" type="number" min={1} max={365} bind:value={tokenExpiry} required class="rounded-[10px] border-line-strong bg-page px-3 py-2.5 text-ink focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20" />
							</div>
						{/if}
						<label class="flex items-start gap-3 text-sm text-ink-secondary">
							<Checkbox bind:checked={tokenNeverExpires} class="mt-0.5" />
							<span>{$t("Never expires")}</span>
						</label>
						{#if mcpError}<Notice tone="error" message={mcpError} />{/if}
						<Button size="medium" variant="primary" type="submit" disabled={mcpBusy || selectedScopes.length === 0} class="w-full">{mcpBusy ? $t('Creating…') : $t(ACTION_LABELS.create)}</Button>
					</form>
					</Modal>
				{:else if !loading}
					<Card as="p" variant="inset" class="mt-5 rounded-lg px-3 py-3 text-sm text-ink-muted">{$t("No MCP scopes are currently available. Ask a household admin to enable a module and grant your account access.")}</Card>
				{/if}
				{#if newSecret}
					<Alert variant="warning" role="none" class="mt-5 border-warning/30 bg-warning/10 p-4">
						<p class="text-sm font-semibold text-warning">{$t('Copy this token now. It will not be shown again.')}</p>
						<code class="mt-3 block break-all rounded-lg bg-page p-3 text-xs text-ink">{newSecret}</code>
					</Alert>
				{/if}
				{#if mcpMessage}<Notice tone="success" message={mcpMessage} class="mt-4" />{/if}
				{#if mcpError}<Notice tone="error" message={mcpError} class="mt-4" />{/if}
				<div class="mt-8 space-y-3">
					<h3 class="text-base font-semibold">{$t('Your tokens')}</h3>
					{#if mcpTokens.length === 0}<p class="text-sm text-ink-muted">{$t('No tokens created yet.')}</p>{/if}
					{#each mcpTokens as token}
						<Card variant="inset" class="p-4">
							<div class="flex flex-wrap items-start justify-between gap-3">
								<div><p class="font-medium text-ink">{token.name}</p><p class="mt-1 text-xs text-ink-muted">{token.scopes.join(', ')}</p><p class="mt-1 text-xs text-ink-subtle">{token.expires_at ? `${$t('Expires')} ${formatDate(token.expires_at)}` : $t('Never expires')}{token.revoked_at ? ` · ${$t('revoked')}` : ''}</p></div>
								{#if !token.revoked_at && (!token.expires_at || new Date(token.expires_at).getTime() > Date.now())}<Button type="button" variant="ghost" onclick={() => { tokenToRevoke = token; mcpRevokeOpen = true; }} class="rounded-lg border border-danger/30 px-3 py-2 text-xs font-semibold text-danger hover:bg-danger/10">{$t('Revoke')}</Button>{/if}
							</div>
						</Card>
					{/each}
				</div>
			</Card>
			{#if tokenToRevoke}<ConfirmModal bind:open={mcpRevokeOpen} title={$t('Revoke MCP token?')} message={$t('Revoke the token {name}?', { name: tokenToRevoke.name })} confirmLabel={$t('Revoke')} busy={mcpBusy} onConfirm={async () => { if (await revokeMcpToken(tokenToRevoke!.id)) { mcpRevokeOpen = false; tokenToRevoke = null; } }} />{/if}

			<Card variant="glass" class="p-6 sm:p-8">
				<p class="text-sm font-medium text-ink-muted">{$t('Human approval')}</p>
				<h2 class="mt-2 text-2xl font-semibold">{$t('Pending MCP actions')}</h2>
				<p class="mt-3 text-sm leading-6 text-ink-secondary">{$t('A connected MCP client cannot approve its own writes. Review each change here before the client can save it.')}</p>
				<div class="mt-6 space-y-4">
					{#if mcpActions.length === 0}<Card as="p" variant="inset" class="rounded-lg px-3 py-3 text-sm text-ink-muted">{$t('No pending actions.')}</Card>{/if}
					{#each mcpActions as action}
						<Card as="article" variant="inset" class="p-4">
							<div class="flex items-start justify-between gap-3"><h3 class="font-semibold text-ink">{action.meter ?? $t(action.action)}</h3><Badge class="border-accent-ink/20 bg-accent/10 px-2.5 py-1 text-accent-ink font-normal leading-4 whitespace-normal">{action.state}</Badge></div>
							{#if action.meter}<dl class="mt-4 grid grid-cols-2 gap-3 text-sm"><div><dt class="text-ink-subtle">{$t('Date')}</dt><dd class="mt-1 text-ink-secondary">{formatDate(action.reading_date ?? '')}</dd></div><div><dt class="text-ink-subtle">{$t('Reading')}</dt><dd class="mt-1 text-ink-secondary">{formatMeasurement(action.value ?? '', action.unit ?? '')} {unitLabel(action.unit ?? '', $uiLanguage)}</dd></div>{#if action.note}<div class="col-span-2"><dt class="text-ink-subtle">{$t('Note')}</dt><dd class="mt-1 whitespace-pre-wrap text-ink-secondary">{action.note}</dd></div>{/if}</dl>{:else}<dl class="mt-4 space-y-2 text-sm">{#each Object.entries(action.details ?? {}) as [key, value]}<div class="grid grid-cols-[minmax(0,8rem)_1fr] gap-3"><dt class="break-words text-ink-subtle">{approvalFieldLabel(key)}</dt><dd class="break-words text-ink-secondary">{typeof value === 'string' ? value : JSON.stringify(value)}</dd></div>{/each}</dl>{/if}
							<dl class="mt-4 grid grid-cols-2 gap-3 text-sm"><div class="col-span-2"><dt class="text-ink-subtle">{$t('Requested by')}</dt><dd class="mt-1 text-ink-secondary">{action.token_name}</dd></div><div class="col-span-2"><dt class="text-ink-subtle">{$t('Expires')}</dt><dd class="mt-1 text-ink-secondary">{formatDateTime(action.expires_at)}</dd></div></dl>
							{#if action.state === 'pending'}<div class="mt-5 flex flex-wrap gap-3"><Button type="button" onclick={() => decideMcpAction(action.id, 'approve')} class="rounded-lg px-4 py-2.5">{$t('Approve')}</Button><Button type="button" variant="ghost" onclick={() => decideMcpAction(action.id, 'reject')} class="rounded-lg border border-line-strong px-4 py-2.5 text-ink-secondary hover:bg-surface-subtle">{$t('Reject')}</Button></div>{:else}<p class="mt-4 text-sm text-positive">{$t('Approved. The connected MCP client can complete this action until it expires.')}</p><Button type="button" variant="ghost" onclick={() => decideMcpAction(action.id, 'reject')} class="mt-3 rounded-lg border border-line-strong px-4 py-2.5 text-ink-secondary hover:bg-surface-subtle">{$t('Cancel approval')}</Button>{/if}
						</Card>
					{/each}
				</div>
			</Card>
		</section>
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
				{#if activityError}
					<Alert variant="warning" role="alert" class="mt-4">{$t(activityError)}</Alert>
				{/if}
				{#if activityLoading}
					<p class="mt-5 text-sm text-ink-muted">{$t('Loading activity…')}</p>
				{:else if activity && activity.data.length === 0}
					<p class="mt-5 text-sm text-ink-muted">{$t('No MCP activity yet.')}</p>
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
				{#if exportError}<Notice class="mt-5" tone="error" message={$t(exportError)} />{/if}
				{#if exportDatasets.length === 0}<p class="mt-5 text-sm text-ink-muted">{$t('No exportable datasets are available for your account.')}</p>{/if}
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
			<Panel padding="large" class="mt-5"><Alert variant="plain" role="alert" class="text-sm text-danger">{$t(error || 'Profile is unavailable.')}</Alert><a href="/login" class="mt-5 inline-flex text-sm font-semibold text-accent-ink">{$t('Sign in')}</a></Panel>
		{/if}
		</Tabs.Root>
	</div>
</section>
