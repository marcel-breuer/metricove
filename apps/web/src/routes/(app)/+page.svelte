<script lang="ts">
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Badge } from '#lib/components/ui/badge/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as Checkbox from '#lib/components/ui/checkbox/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from '#lib/ui/Button.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import ModuleIcon from '#lib/ui/ModuleIcon.svelte';
	import { apiRequest } from '#lib/api-client';
	import { formatDate, formatDateTime, t } from '#lib/i18n';
	import { formatMeasurement } from '#lib/number-format';
	import { analyticsRanges } from '#lib/analytics';
	import { getContext, onMount } from 'svelte';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import type { TodayDashboard } from '#lib/today-dashboard';
	import type { ShoppingItem } from '#lib/shopping';
	import type { DashboardTask } from '#lib/today-dashboard';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	let dashboard = $state<TodayDashboard | null>(null);
	let loading = $state(true);
	let error = $state('');
	let activeListId = $state('');
	let savingTaskId = $state<number | null>(null);
	let savingItemId = $state<number | null>(null);

	const onboardingOptions = [
		{ module: 'shopping', href: '/modules/shopping', label: 'Create a shopping list' },
		{ module: 'tasks', href: '/modules/tasks', label: 'Add a task' },
		{ module: 'meal_planning', href: '/modules/meal_planning', label: 'Plan a meal' },
		{ module: 'pantry', href: '/modules/pantry', label: 'Add a pantry item' },
		{ module: 'utilities', href: '/modules/utilities', label: 'Add a meter' },
		{ module: 'vehicles', href: '/modules/vehicles', label: 'Add a vehicle' },
		{ module: 'recipes', href: '/modules/recipes', label: 'Create a recipe' },
		{ module: 'notes', href: '/modules/notes', label: 'Write a note' }
	];
	const onboardingSteps = $derived(onboardingOptions.filter((option) => dashboard?.onboarding_modules.includes(option.module)));

	onMount(() => {
		void loadDashboard();
	});

	async function loadDashboard(listId: number | null = activeListId ? Number(activeListId) : null): Promise<void> {
		loading = true;
		error = '';
		try {
			const query = listId ? `?shopping_list_id=${listId}` : '';
			dashboard = await apiRequest<TodayDashboard>(`/api/dashboard/today${query}`, 'GET', undefined, $t('Today could not be loaded. Check your connection and try again.'));
			activeListId = dashboard.cards.shopping?.active_list?.id ? String(dashboard.cards.shopping.active_list.id) : '';
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('Today could not be loaded. Check your connection and try again.');
		} finally {
			loading = false;
		}
	}

	async function completeTask(task: DashboardTask): Promise<void> {
		if (!task.can_complete || savingTaskId !== null) return;
		savingTaskId = task.id;
		try {
			await apiRequest(`/api/tasks/${task.id}/complete`, 'POST', { expected_version: task.version }, $t('The task could not be completed. Refresh and try again.'));
			await loadDashboard();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('The task could not be completed. Refresh and try again.');
		} finally {
			savingTaskId = null;
		}
	}

	async function checkItem(item: ShoppingItem, checked: boolean | 'indeterminate'): Promise<void> {
		if (checked !== true || !item.can_edit || savingItemId !== null) return;
		savingItemId = item.id;
		try {
			await apiRequest(`/api/shopping/items/${item.id}/checked`, 'PATCH', { expected_version: item.version, checked: true }, $t('The shopping item could not be checked off. Refresh and try again.'));
			await loadDashboard();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('The shopping item could not be checked off. Refresh and try again.');
		} finally {
			savingItemId = null;
		}
	}
</script>

<svelte:head>
	<title>{$t('Today')} {$t('· Metricove')}</title>
	<meta name="description" content={$t('A short view of what needs attention across your household today.')} />
</svelte:head>

<section class="mx-auto max-w-screen-xl">
	<PageHeading area="Today" title="Today" description="A short view of what needs attention across your household today." />

	{#if error}<Alert variant="error" role="alert" class="mt-6">{error}</Alert>{/if}
	{#if loading || shell.loading}
		<Alert variant="plain" role="status" class="mt-6 min-h-40 px-4 py-8 text-center text-sm text-ink-muted">{$t('Gathering your household for today…')}</Alert>
	{:else if dashboard?.first_run}
		<Card as="section" variant="glass" class="mt-8 p-5 sm:p-7" aria-labelledby="first-steps-heading">
			<div class="max-w-2xl">
				<p class="text-sm font-medium text-accent-ink">{$t('First steps')}</p>
				<h2 id="first-steps-heading" class="mt-2 text-2xl font-semibold tracking-tight text-ink">{$t('Your household is ready for its first entries')}</h2>
				<p class="mt-2 text-sm leading-6 text-ink-muted">{$t('Choose one place to begin. Your private records remain visible only to you.')}</p>
			</div>
			{#if onboardingSteps.length > 0}
				<ol class="mt-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
					{#each onboardingSteps.slice(0, 6) as step, index (step.module)}
						<li>
							<a href={step.href} class="group flex min-h-16 items-center gap-3 rounded-xl border border-line bg-page px-4 py-3 transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
								<span class="grid size-8 shrink-0 place-items-center rounded-lg border border-line text-sm tabular-nums text-ink-muted">{index + 1}</span>
								<span class="min-w-0 flex-1 text-sm font-medium text-ink">{$t(step.label)}</span>
								<ModuleIcon name={step.module} class="size-4 shrink-0 text-ink-muted transition-colors group-hover:text-accent-ink" />
							</a>
						</li>
					{/each}
				</ol>
			{:else}
				<p class="mt-5 max-w-xl text-sm leading-6 text-ink-muted">{$t('Ask an administrator to enable a household module and grant you access.')}</p>
			{/if}
		</Card>
	{:else if dashboard}
		<div class="mt-7 grid gap-4 lg:grid-cols-2 xl:gap-5">
			{#if dashboard.cards.due}
				<Card as="section" variant="glass" class="p-4 sm:p-5" aria-labelledby="today-due-heading">
					<header class="flex items-start justify-between gap-3">
						<div><h2 id="today-due-heading" class="text-lg font-semibold text-ink">{$t('Due')}</h2><p class="mt-1 text-sm text-ink-muted">{$t('Overdue, today and the next few days')}</p></div>
						{#if dashboard.cards.due.tasks.length + dashboard.cards.due.reminders.length > 0}<span class="rounded-lg border border-line bg-page px-2.5 py-1 text-xs tabular-nums text-ink-muted">{dashboard.cards.due.tasks.length + dashboard.cards.due.reminders.length}</span>{/if}
					</header>
					{#if dashboard.cards.due.tasks.length === 0 && dashboard.cards.due.reminders.length === 0}
						<p class="mt-5 rounded-xl border border-line bg-page px-4 py-4 text-sm text-ink-muted">{$t('Nothing needs attention this week.')}</p>
					{:else}
						<ul class="mt-4 divide-y divide-line">
							{#each dashboard.cards.due.tasks as task (task.id)}
								<li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
									<span class="size-2 shrink-0 rounded-full {task.due_state === 'overdue' ? 'bg-danger' : task.due_state === 'today' ? 'bg-accent' : 'bg-line-strong'}" aria-hidden="true"></span>
									<a href="/modules/tasks" class="min-w-0 flex-1 truncate text-sm font-medium text-ink hover:text-accent-ink">{task.title}<span class="mt-1 block text-xs font-normal text-ink-muted">{$t(task.due_state === 'overdue' ? 'Overdue' : task.due_state === 'today' ? 'Due today' : 'Due this week')} · {formatDateTime(task.due_at ?? '')}</span></a>
									{#if task.can_complete}<Button size="small" variant="secondary" type="button" disabled={savingTaskId === task.id} onclick={() => void completeTask(task)}>{$t(task.recurrence_frequency ? 'Complete occurrence' : 'Complete')}</Button>{/if}
								</li>
							{/each}
							{#each dashboard.cards.due.reminders as reminder (reminder.id)}
								<li class="py-3 last:pb-0">
									<a href={reminder.href} class="flex items-center gap-3 text-sm text-ink hover:text-accent-ink"><span class="size-2 shrink-0 rounded-full {reminder.due_state === 'overdue' ? 'bg-danger' : reminder.due_state === 'today' ? 'bg-accent' : 'bg-line-strong'}" aria-hidden="true"></span><span class="min-w-0 flex-1 truncate">{reminder.title}</span><time class="shrink-0 text-xs tabular-nums text-ink-muted" datetime={reminder.due_on}>{formatDate(reminder.due_on)}</time></a>
								</li>
							{/each}
						</ul>
					{/if}
				</Card>
			{/if}

			{#if dashboard.cards.meals}
				<Card as="section" variant="glass" class="p-4 sm:p-5" aria-labelledby="today-meals-heading">
					<header class="flex items-center justify-between gap-3"><h2 id="today-meals-heading" class="text-lg font-semibold text-ink">{$t('Meals today')}</h2><Button href="/modules/meal_planning" size="small" variant="ghost">{$t('Meal plan')}</Button></header>
					{#if dashboard.cards.meals.slots.length === 0}
						<p class="mt-4 rounded-xl border border-line bg-page px-4 py-4 text-sm text-ink-muted">{$t('Nothing is planned for today.')}</p>
					{:else}
						<ul class="mt-4 divide-y divide-line">
							{#each dashboard.cards.meals.slots as meal (meal.id)}
								<li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0"><span class="w-20 shrink-0 text-xs font-medium text-ink-muted">{$t(meal.meal_type)}</span><a href="/modules/meal_planning" class="min-w-0 flex-1 truncate text-sm font-medium text-ink hover:text-accent-ink">{meal.dish_label}</a>{#if meal.can_edit}<span class="shrink-0 text-xs text-ink-subtle">{meal.servings} {$t('servings')}</span>{/if}</li>
							{/each}
						</ul>
					{/if}
				</Card>
			{/if}

			{#if dashboard.cards.shopping}
				<Card as="section" variant="glass" class="p-4 sm:p-5" aria-labelledby="today-shopping-heading">
					<header class="flex flex-wrap items-center justify-between gap-3">
						<h2 id="today-shopping-heading" class="text-lg font-semibold text-ink">{$t('Shopping')}</h2>
						{#if dashboard.cards.shopping.lists.length > 1}
							<label class="sr-only" for="today-shopping-list">{$t('Active shopping list')}</label>
							<NativeSelect.Root id="today-shopping-list" variant="glass" bind:value={activeListId} onchange={() => void loadDashboard(Number(activeListId))} class="max-w-52 text-sm">
								{#each dashboard.cards.shopping.lists as list (list.id)}<NativeSelect.Option value={String(list.id)}>{list.name}</NativeSelect.Option>{/each}
							</NativeSelect.Root>
						{:else if dashboard.cards.shopping.active_list}
							<Badge>{dashboard.cards.shopping.active_list.name}</Badge>
						{/if}
					</header>
					{#if dashboard.cards.shopping.active_list}
						{#if dashboard.cards.shopping.items.length === 0}
							<p class="mt-4 rounded-xl border border-line bg-page px-4 py-4 text-sm text-ink-muted">{$t('This list has no open items.')}</p>
						{:else}
						<ul class="mt-3 divide-y divide-line">
							{#each dashboard.cards.shopping.items.slice(0, 8) as item (item.id)}
								<li class="flex min-h-12 items-center gap-3 py-2"><Checkbox.Root checked={false} disabled={!item.can_edit || savingItemId === item.id} onCheckedChange={(checked) => void checkItem(item, checked)} aria-label={$t('Check off {item}', { item: item.name })} class="size-4 shrink-0 border-line-strong bg-page text-accent-ink data-checked:border-accent data-checked:bg-accent data-checked:text-on-accent" /><span class="min-w-0 flex-1 truncate text-sm text-ink">{item.name}</span>{#if item.quantity && item.unit}<span class="shrink-0 text-xs tabular-nums text-ink-muted">{item.quantity} {item.unit}</span>{/if}</li>
							{/each}
						</ul>
						{/if}
					{:else}
						<p class="mt-4 rounded-xl border border-line bg-page px-4 py-4 text-sm text-ink-muted">{$t('Create a shopping list to see what is next.')}</p>
					{/if}
				</Card>
			{/if}

			{#if dashboard.cards.pantry}
				<Card as="section" variant="glass" class="p-4 sm:p-5" aria-labelledby="today-pantry-heading">
					<header class="flex items-center justify-between gap-3"><h2 id="today-pantry-heading" class="text-lg font-semibold text-ink">{$t('Expiring soon')}</h2><Button href="/modules/pantry" size="small" variant="ghost">{$t('Pantry')}</Button></header>
					{#if dashboard.cards.pantry.items.length === 0}
						<p class="mt-4 rounded-xl border border-line bg-page px-4 py-4 text-sm text-ink-muted">{$t('No pantry items expire in the next seven days.')}</p>
					{:else}
						<ul class="mt-3 divide-y divide-line">
							{#each dashboard.cards.pantry.items.slice(0, 8) as item (item.id)}
								<li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0"><span class="min-w-0 flex-1 truncate text-sm font-medium text-ink">{item.name}</span><span class="text-xs tabular-nums text-ink-muted">{item.best_before_on ? formatDate(item.best_before_on) : ''}</span></li>
							{/each}
						</ul>
					{/if}
				</Card>
			{/if}

			{#if dashboard.cards.readings}
				<Card as="section" variant="glass" class="p-4 sm:p-5 lg:col-span-2" aria-labelledby="today-readings-heading">
					<header class="flex flex-wrap items-center justify-between gap-3"><h2 id="today-readings-heading" class="text-lg font-semibold text-ink">{$t('Latest readings')}</h2><div class="flex flex-wrap gap-2">{#if dashboard.cards.readings.can_add_utility}<Button href="/modules/utilities?new=reading" size="small" variant="secondary">{$t('Add meter reading')}</Button>{/if}{#if dashboard.cards.readings.can_add_vehicle}<Button href="/modules/vehicles?new=odometer" size="small" variant="secondary">{$t('Add odometer reading')}</Button>{/if}</div></header>
					{#if (dashboard.cards.readings.utilities?.length ?? 0) + (dashboard.cards.readings.vehicles?.length ?? 0) === 0}
						<p class="mt-4 rounded-xl border border-line bg-page px-4 py-4 text-sm text-ink-muted">{$t('No readings have been recorded yet.')}</p>
					{:else}
						<div class="mt-4 grid gap-4 md:grid-cols-2">
							{#if dashboard.cards.readings.utilities}
							<section aria-label={$t('Utility meters')}><h3 class="text-xs font-medium text-ink-muted">{$t('Utilities')}</h3><ul class="mt-2 divide-y divide-line">{#each dashboard.cards.readings.utilities as reading (reading.id)}<li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0"><a href={`/modules/utilities/${reading.meter_id}`} class="min-w-0 flex-1 truncate text-sm font-medium text-ink hover:text-accent-ink">{reading.meter_name}</a><span class="shrink-0 text-sm tabular-nums text-ink">{formatMeasurement(reading.value, reading.unit)} {reading.unit}</span><time class="shrink-0 text-xs tabular-nums text-ink-muted" datetime={reading.reading_date}>{formatDate(reading.reading_date)}</time></li>{/each}</ul></section>
							{/if}
							{#if dashboard.cards.readings.vehicles}
								<section aria-label={$t('Vehicles')}><h3 class="text-xs font-medium text-ink-muted">{$t('Vehicles')}</h3><ul class="mt-2 divide-y divide-line">{#each dashboard.cards.readings.vehicles as reading (reading.vehicle_id)}<li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0"><a href={`/modules/vehicles/${reading.vehicle_id}`} class="min-w-0 flex-1 truncate text-sm font-medium text-ink hover:text-accent-ink">{reading.vehicle_name}</a><span class="shrink-0 text-sm tabular-nums text-ink">{formatMeasurement(reading.value, reading.unit)} {reading.unit}</span><time class="shrink-0 text-xs tabular-nums text-ink-muted" datetime={reading.reading_date}>{formatDate(reading.reading_date)}</time></li>{/each}</ul></section>
							{/if}
						</div>
					{/if}
				</Card>
			{/if}

			{#if dashboard.cards.analytics?.widgets.length}
				<Card as="section" variant="glass" class="p-4 sm:p-5 lg:col-span-2" aria-labelledby="today-analytics-heading">
					<header class="flex items-center justify-between gap-3"><div><h2 id="today-analytics-heading" class="text-lg font-semibold text-ink">{$t('Pinned analytics')}</h2><p class="mt-1 text-sm text-ink-muted">{$t('Charts you have saved to your private dashboard.')}</p></div><Button href="/modules/analytics" size="small" variant="ghost">{$t('Open Analytics')}</Button></header>
					<div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
						{#each dashboard.cards.analytics.widgets.slice(0, 6) as widget (widget.id)}
							<a href="/modules/analytics" class="rounded-2xl border border-line bg-page p-4 transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink"><span class="block truncate text-sm font-medium text-ink">{widget.title}</span><span class="mt-1 block text-xs text-ink-muted">{$t(analyticsRanges.find((range) => range.value === widget.range_key)?.label ?? 'Last 30 days')} · {$t(widget.measure_key === 'change' ? 'Change between readings' : 'Recorded value')}</span>{#if widget.series.length === 0}<span class="mt-3 block text-sm text-ink-muted">{$t('No visible values')}</span>{:else}<span class="mt-3 block text-xs text-ink-muted">{$t('Total')}</span><ul class="mt-2 space-y-1.5">{#each widget.series.slice(0, 2) as series (series.label)}<li class="flex items-baseline justify-between gap-2 text-sm"><span class="truncate text-ink-secondary">{series.label}</span><span class="shrink-0 font-medium tabular-nums text-ink">{formatMeasurement(series.total, series.unit)} {series.unit}</span></li>{/each}</ul>{/if}</a>
						{/each}
					</div>
				</Card>
			{/if}
		</div>
	{/if}
</section>
