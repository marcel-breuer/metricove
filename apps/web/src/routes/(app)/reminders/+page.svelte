<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Checkbox } from '#lib/components/ui/checkbox/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import Button from '#lib/ui/Button.svelte';
	import IconActionRow from '#lib/ui/IconActionRow.svelte';
	import Disclosure from '#lib/ui/Disclosure.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { areaKeyForModule, type AreaKey } from '#lib/navigation';
	import MoreHorizontal from '@lucide/svelte/icons/more-horizontal';
	import { onMount } from 'svelte';
	import { goto } from '$app/navigation';
	import { csrfToken, type ApiResponse } from '#lib/auth';
	import { formatDate, formatDateTime, t } from '#lib/i18n';
	type Reminder = { id: number; source_module: string; title: string; due_on: string; href: string; is_read: boolean };
	type SnoozedReminder = Reminder & { snoozed_until: string };
	type ReminderAction = { action: 'read' | 'dismiss' } | { action: 'snooze'; until: string };
	type Preferences = { email_enabled: boolean; lead_days: number; sources: Record<string, boolean> };
	type Response = ApiResponse & { reminders?: Reminder[]; snoozed_reminders?: SnoozedReminder[]; preferences?: Preferences };
	const defaultSources = { vehicles: true, utilities: true, pantry: true, tasks: true };
	let reminders = $state<Reminder[]>([]);
	let snoozedReminders = $state<SnoozedReminder[]>([]);
	let emailEnabled = $state(false);
	let leadDays = $state(3);
	let sources = $state<Record<string, boolean>>({ ...defaultSources });
	let loading = $state(true);
	let saving = $state(false);
	let updatingReminder = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');

	onMount(() => { void load(); });

	async function load(): Promise<void> {
		loading = true; loadError = '';
		try {
			const [inboxResponse, preferencesResponse] = await Promise.all([
				fetch('/api/reminders?include_snoozed=1', { credentials: 'same-origin', headers: { Accept: 'application/json' } }),
				fetch('/api/reminders/preferences', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
			]);
			if (inboxResponse.status === 401 || preferencesResponse.status === 401) { await goto('/login'); return; }
			const inbox = (await inboxResponse.json()) as Response;
			const preferenceResult = (await preferencesResponse.json()) as Response;
			if (!inboxResponse.ok || !preferencesResponse.ok || !preferenceResult.preferences) throw new Error(inbox.message ?? preferenceResult.message ?? 'Reminders are unavailable.');
			reminders = inbox.reminders ?? [];
			snoozedReminders = inbox.snoozed_reminders ?? [];
			emailEnabled = preferenceResult.preferences.email_enabled;
			leadDays = preferenceResult.preferences.lead_days;
			sources = { ...defaultSources, ...preferenceResult.preferences.sources };
		} catch {
			loadError = 'Reminders are unavailable. Check your connection and try again.';
		} finally { loading = false; }
	}

	async function savePreferences(event: SubmitEvent): Promise<void> {
		event.preventDefault(); error = ''; message = '';
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		saving = true;
		try {
			const response = await fetch('/api/reminders/preferences', {
				method: 'PATCH', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify({ email_enabled: emailEnabled, lead_days: leadDays, sources })
			});
			const result = (await response.json()) as Response;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok || !result.preferences) throw new Error(result.message ?? 'Reminder preferences could not be saved.');
			emailEnabled = result.preferences.email_enabled;
			leadDays = result.preferences.lead_days;
			sources = { ...defaultSources, ...result.preferences.sources };
			message = 'Reminder preferences saved.';
			await load();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'Reminder preferences could not be saved.';
		} finally { saving = false; }
	}

	function snoozeReminder(reminder: Reminder, duration: 'hour' | 'tomorrow' | 'week'): void {
		const until = new Date();
		if (duration === 'hour') {
			until.setTime(until.getTime() + 60 * 60 * 1000);
		} else {
			until.setDate(until.getDate() + (duration === 'tomorrow' ? 1 : 7));
		}
		void updateReminder(reminder, { action: 'snooze', until: until.toISOString() });
	}

	async function updateReminder(reminder: Reminder, action: ReminderAction): Promise<void> {
		error = ''; message = '';
		const token = csrfToken();
		if (!token) { error = 'Reload this page and try again.'; return; }
		updatingReminder = true;
		try {
			const response = await fetch(`/api/reminders/${reminder.id}`, {
				method: 'PATCH', credentials: 'same-origin',
				headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
				body: JSON.stringify(action)
			});
			const result = (await response.json()) as Response;
			if (response.status === 401) { await goto('/login'); return; }
			if (!response.ok) throw new Error(result.message ?? 'The reminder could not be updated.');
			await load();
		} catch (cause) {
			error = action.action === 'snooze' ? 'The reminder could not be snoozed.' : (cause instanceof Error ? cause.message : 'The reminder could not be updated.');
		} finally { updatingReminder = false; }
	}

	function reminderIcon(reminder: Reminder): string {
		return reminder.source_module || 'reminders';
	}

	function reminderArea(reminder: Reminder): AreaKey {
		return areaKeyForModule(reminder.source_module) ?? 'household';
	}

	function reminderSource(reminder: Reminder): string {
		const labels: Record<string, string> = { vehicles: 'Vehicles', utilities: 'Utilities', pantry: 'Pantry', tasks: 'Tasks' };
		return labels[reminder.source_module] ?? 'Reminders';
	}
</script>

<svelte:head>
	<title>{$t('Reminders')} {$t('· Metricove')}</title>
	<meta name="description" content={$t('Review upcoming household reminders and manage how you receive them.')} />
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading eyebrow="Household" title="Reminders" description="Keep upcoming bills, service dates, utility alerts and task checklists in one place. Reminders only show records you can currently view." />
	{#if message}<Notice tone="success" message={message} class="mt-6" />{/if}
	{#if error}<Notice tone="error" message={error} class="mt-6" />{/if}

	<Card as="section" variant="surface" class="mt-8  p-5 sm:p-6" aria-labelledby="inbox-heading">
		<div class="flex flex-wrap items-end justify-between gap-3">
			<div><h2 id="inbox-heading" class="text-xl font-semibold text-ink">{$t('Upcoming')}</h2><p class="mt-1 text-sm text-ink-muted">{$t('{count} unread reminders', { count: reminders.filter((reminder) => !reminder.is_read).length })}</p></div>
			<Button variant="secondary" size="small" type="button" onclick={() => void load()} disabled={loading}>{$t('Refresh')}</Button>
		</div>
		{#if loading}
			<Skeleton variant="list" label={$t('Loading reminders…')} class="mt-5" />
		{:else if loadError}
			<ErrorState message={loadError} retry={() => void load()} class="mt-5" />
		{:else if reminders.length === 0}
			<EmptyState title={$t('No upcoming reminders. They appear here when enabled modules have an obligation or alert within your reminder window.')} class="mt-5" />
		{:else}
			<ul class="mt-5 divide-y divide-line border-y border-line">
				{#each reminders as reminder (reminder.id)}
					<li>
						<IconActionRow area={reminderArea(reminder)} icon={reminderIcon(reminder)} title={reminder.title} meta={`${$t('Due')} · ${formatDate(reminder.due_on)} · ${$t(reminderSource(reminder))}`} muted={reminder.is_read}>
							{#snippet children()}
								<Button href={reminder.href} variant="secondary" size="small">{$t('Open record')}</Button>
								<DropdownMenu.Root>
									<DropdownMenu.Trigger disabled={updatingReminder}>
										{#snippet child({ props })}<button {...props} type="button" class="grid size-11 place-items-center rounded-full text-ink-muted hover:bg-surface-subtle hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring" aria-label={$t('Reminder actions for {title}', { title: reminder.title })}><MoreHorizontal aria-hidden="true" class="size-5" /></button>{/snippet}
									</DropdownMenu.Trigger>
									<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
										{#if !reminder.is_read}<DropdownMenu.Item onSelect={() => void updateReminder(reminder, { action: 'read' })}>{$t('Mark read')}</DropdownMenu.Item><DropdownMenu.Separator />{/if}
										<DropdownMenu.Label>{$t('Snooze reminder')}</DropdownMenu.Label>
										<DropdownMenu.Item onSelect={() => snoozeReminder(reminder, 'hour')}>{$t('In one hour')}</DropdownMenu.Item>
										<DropdownMenu.Item onSelect={() => snoozeReminder(reminder, 'tomorrow')}>{$t('Snooze until tomorrow')}</DropdownMenu.Item>
										<DropdownMenu.Item onSelect={() => snoozeReminder(reminder, 'week')}>{$t('Next week')}</DropdownMenu.Item>
										<DropdownMenu.Separator />
										<DropdownMenu.Item variant="destructive" onSelect={() => void updateReminder(reminder, { action: 'dismiss' })}>{$t('Dismiss')}</DropdownMenu.Item>
									</DropdownMenu.Content>
								</DropdownMenu.Root>
							{/snippet}
						</IconActionRow>
					</li>
				{/each}
			</ul>
		{/if}
	</Card>

	{#if !loading && snoozedReminders.length > 0}
		<Card as="section" variant="surface" class="mt-8  p-5 sm:p-6" aria-labelledby="snoozed-heading">
			<h2 id="snoozed-heading" class="text-xl font-semibold text-ink">{$t('Snoozed reminders')}</h2>
			<ul class="mt-3 divide-y divide-line border-y border-line">
				{#each snoozedReminders as reminder (reminder.id)}
					<li>
						<IconActionRow area={reminderArea(reminder)} icon={reminderIcon(reminder)} title={reminder.title} meta={$t('Snoozed until {date}', { date: formatDateTime(reminder.snoozed_until) })} muted>
							{#snippet children()}<Button href={reminder.href} variant="secondary" size="small">{$t('Open record')}</Button>{/snippet}
						</IconActionRow>
					</li>
				{/each}
			</ul>
		</Card>
	{/if}

	<Disclosure summary="Reminder settings" defaultOpen={false} class="mt-8">
		<p class="pt-1 text-sm text-ink-muted">{$t('Email is optional and uses the SMTP settings configured for this installation.')}</p>
		<form class="mt-4 space-y-5" onsubmit={savePreferences}>
			<Label variant="field" class="flex items-start gap-3 text-sm text-ink-secondary"><Checkbox bind:checked={emailEnabled} class="mt-0.5 border-line-strong bg-page data-checked:border-accent data-checked:bg-accent data-checked:text-on-accent" /><span><span class="font-medium">{$t('Send reminder emails')}</span><span class="mt-1 block text-ink-muted">{$t('Email details are sent only while you retain permission to view the source record.')}</span></span></Label>
			<Label variant="field" for="reminder-lead-days" class="block max-w-sm gap-0 text-sm font-medium text-ink-secondary">{$t('Days in advance')}<Input id="reminder-lead-days" variant="soft" bind:value={leadDays} type="number" min="0" max="30" required class="mt-2 min-h-11 rounded-xl border-line-strong bg-page px-3 text-sm text-ink focus:border-accent-ink focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" /><span class="mt-1 block text-xs text-ink-subtle">{$t('Choose between 0 and 30 days. Utility threshold alerts are created when a new reading exceeds the meter threshold.')}</span></Label>
				<fieldset><legend class="text-sm font-medium text-ink-secondary">{$t('Reminder sources')}</legend><div class="mt-3 grid gap-3 sm:grid-cols-2">{#each Object.keys(defaultSources) as source (source)}<Label variant="field" class="flex items-center gap-3 rounded-xl border border-line bg-page px-3 py-3 text-sm text-ink-secondary"><Checkbox bind:checked={sources[source]} class="border-line-strong bg-page data-checked:border-accent data-checked:bg-accent data-checked:text-on-accent" />{$t(source === 'vehicles' ? 'Vehicle insurance and service' : source === 'utilities' ? 'Utility threshold alerts' : source === 'pantry' ? 'Pantry best-before dates' : 'Task checklist reminders')}</Label>{/each}</div></fieldset>
			<Button size="medium" variant="primary" type="submit" disabled={saving} class="disabled:opacity-50">{$t(saving ? 'Saving…' : ACTION_LABELS.save)}</Button>
		</form>
	</Disclosure>
</section>
