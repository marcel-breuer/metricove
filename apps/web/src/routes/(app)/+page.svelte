<script lang="ts">
	import { getContext, onMount, tick } from 'svelte';
	import { MediaQuery } from 'svelte/reactivity';
	import Activity from '@lucide/svelte/icons/activity';
	import ArrowRight from '@lucide/svelte/icons/arrow-right';
	import CarFront from '@lucide/svelte/icons/car-front';
	import Check from '@lucide/svelte/icons/check';
	import ChevronDown from '@lucide/svelte/icons/chevron-down';
	import ChevronUp from '@lucide/svelte/icons/chevron-up';
	import Droplets from '@lucide/svelte/icons/droplets';
	import Flame from '@lucide/svelte/icons/flame';
	import SlidersHorizontal from '@lucide/svelte/icons/sliders-horizontal';
	import X from '@lucide/svelte/icons/x';
	import Zap from '@lucide/svelte/icons/zap';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as Checkbox from '#lib/components/ui/checkbox/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { apiRequest } from '#lib/api-client';
	import {
		formatDate, formatDateTime, numberLocale, t, uiLanguage
	} from '#lib/i18n';
	import { formatMeasurement, formatNumber } from '#lib/number-format';
	import { unitLabel } from '#lib/measurement-units';
	import { analyticsRanges } from '#lib/analytics';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { showUndo } from '#lib/undo';
	import TodayLayoutEditor from '#lib/TodayLayoutEditor.svelte';
	import TodayLoading from '#lib/TodayLoading.svelte';
	import { mergeTodayLayout, todayWidgetKeys, type TodayLayoutEntry, type TodayLayoutResponse, type TodayWidgetKey } from '#lib/today-layout';
	import {
		daysUntilDate, nextMealSlotId, openShoppingItemCount, todayAttentionCounts, todayAttentionSentence
	} from '#lib/today-display';
	import type { DashboardUtilityReading, DashboardTask, TodayDashboard } from '#lib/today-dashboard';
	import type { ShoppingItem } from '#lib/shopping';
	import type { UtilityMeterType, UtilitiesResponse } from '#lib/utilities';
	import type { ChartArea } from '#lib/ui/Chart.svelte';
	import Button from '#lib/ui/Button.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Sparkline from '#lib/ui/Sparkline.svelte';
	import TaskCheck from '#lib/ui/TaskCheck.svelte';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	let dashboard = $state<TodayDashboard | null>(null);
	let loading = $state(true);
	let loadError = $state('');
	let error = $state('');
	let activeListId = $state('');
	let savingTaskId = $state<number | null>(null);
	let savingItemId = $state<number | null>(null);
	const layoutEndpoint = '/api/profile/today-layout';
	let savedLayout = $state<TodayLayoutEntry[] | null>(null);
	let draftLayout = $state<TodayLayoutEntry[] | null>(null);
	let loadingLayout = $state(false);
	let savingLayout = $state(false);
	let layoutError = $state('');
	let layoutLoadError = $state(false);
	let editLayoutButton = $state<HTMLButtonElement | null>(null);
	let utilityTypesById = $state<Record<number, UtilityMeterType>>({});
	let onboardingExpanded = $state(false);
	let availableWidgets = $derived(todayWidgetKeys.filter((key) => !!dashboard?.cards[key]));
	let layout = $derived(mergeTodayLayout(savedLayout ?? [], availableWidgets));
	let visibleWidgets = $derived(layout.filter(({ key, hidden }) =>
		!hidden && (key !== 'analytics' || !!dashboard?.cards.analytics?.widgets.length)
	));
	let todayDate = $derived(dashboard?.date ?? localDateKey());
	let greeting = $derived.by(() => {
		const hour = new Date().getHours();
		const greetingKey = hour < 12 ? 'Good morning' : hour < 17 ? 'Good afternoon' : 'Good evening';
		const firstName = shell.currentUser?.name.trim().split(/\s+/)[0] ?? '';
		return firstName ? $t(greetingKey + ', {name}', { name: firstName }) : $t(greetingKey);
	});
	let attentionSummary = $derived.by(() => dashboard
		? todayAttentionSentence(
			todayAttentionCounts(dashboard.cards),
			$t,
			(count) => formatNumber(count, { locale: $numberLocale })
		)
		: '');
	let shoppingCount = $derived(dashboard ? openShoppingItemCount(dashboard.cards.shopping) : 0);
	let nextMealId = $derived(dashboard?.cards.meals
		? nextMealSlotId(dashboard.cards.meals.slots, new Date().getHours())
		: null);

	type OnboardingStep = { key: string; label: string; href: string; done: boolean };
	let onboarding = $state<{ dismissed: boolean; steps: OnboardingStep[] } | null>(null);
	let completedSetupSteps = $derived(onboarding?.steps.filter((step) => step.done).length ?? 0);
	let nextSetupStep = $derived(onboarding?.steps.find((step) => !step.done) ?? null);
	let showSetupProgress = $derived(!!onboarding && !onboarding.dismissed && !!nextSetupStep);

	const utilityStyles: Record<UtilityMeterType, { area: ChartArea; classes: string }> = {
		electricity: { area: 'electricity', classes: 'bg-area-electricity-tint text-area-electricity' },
		gas: { area: 'gas', classes: 'bg-area-gas-tint text-area-gas' },
		water: { area: 'water', classes: 'bg-area-water-tint text-area-water' }
	};

	onMount(() => {
		void loadDashboard();
		void loadLayout();
		void loadOnboarding();
	});

	function localDateKey(): string {
		const date = new Date();
		const month = String(date.getMonth() + 1).padStart(2, '0');
		const day = String(date.getDate()).padStart(2, '0');
		return date.getFullYear() + '-' + month + '-' + day;
	}

	async function loadLayout(): Promise<void> {
		loadingLayout = true;
		layoutLoadError = false;
		try {
			const result = await apiRequest<TodayLayoutResponse>(layoutEndpoint, 'GET', undefined, $t('Today layout could not be loaded.'));
			savedLayout = result.layout;
		} catch {
			layoutLoadError = true;
		} finally {
			loadingLayout = false;
		}
	}

	async function editLayout(): Promise<void> {
		if (savedLayout === null) await loadLayout();
		if (savedLayout === null) return;

		draftLayout = layout.map((entry) => ({ ...entry }));
		await tick();
		document.getElementById('today-layout-heading')?.focus();
	}

	async function closeLayoutEditor(): Promise<void> {
		draftLayout = null;
		layoutError = '';
		await tick();
		editLayoutButton?.focus();
	}

	async function saveLayout(reset = false): Promise<void> {
		if (savingLayout || draftLayout === null) return;

		savingLayout = true;
		layoutError = '';
		const errorMessage = $t(reset ? 'Today layout could not be reset.' : 'Today layout could not be saved.');
		try {
			const result = await apiRequest<TodayLayoutResponse>(
				layoutEndpoint, reset ? 'DELETE' : 'PUT',
				reset ? undefined : { layout: mergeTodayLayout(draftLayout, availableWidgets) },
				errorMessage
			);
			savedLayout = result.layout;
			await closeLayoutEditor();
		} catch {
			layoutError = errorMessage;
		} finally {
			savingLayout = false;
		}
	}

	async function loadOnboarding(): Promise<void> {
		try {
			onboarding = await apiRequest<{ dismissed: boolean; steps: OnboardingStep[] }>(
				'/api/onboarding', 'GET', undefined, $t('Onboarding checklist could not be loaded.')
			);
		} catch {
			onboarding = null;
		}
	}

	async function setOnboardingDismissed(dismissed: boolean): Promise<void> {
		try {
			await apiRequest('/api/onboarding', 'PATCH', { dismissed }, $t('Onboarding checklist could not be updated.'));
			if (onboarding) onboarding = { ...onboarding, dismissed };
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('Onboarding checklist could not be updated.');
		}
	}

	async function loadUtilityTypes(readings: DashboardUtilityReading[]): Promise<void> {
		if (readings.length === 0) {
			utilityTypesById = {};
			return;
		}

		try {
			const result = await apiRequest<UtilitiesResponse>(
				'/api/utilities/meters', 'GET', undefined, $t('Utility meters could not be loaded.')
			);
			utilityTypesById = Object.fromEntries((result.meters ?? []).map((meter) => [meter.id, meter.meter_type]));
		} catch {
			utilityTypesById = {};
		}
	}

	async function loadDashboard(listId: number | null = activeListId ? Number(activeListId) : null): Promise<void> {
		loading = true;
		loadError = '';
		try {
			const query = listId ? '?shopping_list_id=' + listId : '';
			const result = await apiRequest<TodayDashboard>(
				'/api/dashboard/today' + query, 'GET', undefined,
				$t('Today could not be loaded. Check your connection and try again.')
			);
			dashboard = result;
			activeListId = result.cards.shopping?.active_list?.id ? String(result.cards.shopping.active_list.id) : '';
			await loadUtilityTypes(result.cards.readings?.utilities ?? []);
		} catch {
			loadError = $t('Today could not be loaded. Check your connection and try again.');
		} finally {
			loading = false;
		}
	}

	async function completeTask(task: DashboardTask): Promise<void> {
		if (!task.can_complete || savingTaskId !== null) return;
		error = '';
		savingTaskId = task.id;
		try {
			await apiRequest(
				'/api/tasks/' + task.id + '/complete', 'POST',
				{ expected_version: task.version },
				$t('The task could not be completed. Refresh and try again.')
			);
			await loadDashboard();
			showUndo({
				message: task.recurrence_frequency
					? 'Task occurrence completed. The next one is scheduled.'
					: 'Task completed.'
			});
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('The task could not be completed. Refresh and try again.');
		} finally {
			savingTaskId = null;
		}
	}

	async function checkItem(item: ShoppingItem, checked: boolean | 'indeterminate'): Promise<void> {
		if (checked !== true || !item.can_edit || savingItemId !== null) return;
		error = '';
		savingItemId = item.id;
		try {
			await apiRequest(
				'/api/shopping/items/' + item.id + '/checked', 'PATCH',
				{ expected_version: item.version, checked: true },
				$t('The shopping item could not be checked off. Refresh and try again.')
			);
			await loadDashboard();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : $t('The shopping item could not be checked off. Refresh and try again.');
		} finally {
			savingItemId = null;
		}
	}

	function widgetHasContent(key: TodayWidgetKey): boolean {
		if (!dashboard) return false;
		switch (key) {
			case 'due':
				return (dashboard.cards.due?.tasks.length ?? 0) + (dashboard.cards.due?.reminders.length ?? 0) > 0;
			case 'meals':
				return (dashboard.cards.meals?.slots.length ?? 0) > 0;
			case 'shopping':
				return (dashboard.cards.shopping?.items.length ?? 0) > 0;
			case 'pantry':
				return (dashboard.cards.pantry?.items.length ?? 0) > 0;
			case 'readings':
				return (dashboard.cards.readings?.utilities?.length ?? 0) + (dashboard.cards.readings?.vehicles?.length ?? 0) > 0;
			case 'analytics':
				return (dashboard.cards.analytics?.widgets.length ?? 0) > 0;
		}
	}

	const wideScreen = new MediaQuery('min-width: 64rem');
	/** Separate stacks on wide screens, so a short card never leaves a hole beside a tall one. */
	const widgetColumns = $derived.by(() => {
		const large = visibleWidgets.filter((widget) => widget.size === 'large');
		const small = visibleWidgets.filter((widget) => widget.size === 'small');
		return wideScreen.current && large.length > 0 && small.length > 0 ? [large, small] : null;
	});

	function widgetClass(key: TodayWidgetKey, size: 'small' | 'large'): string {
		const hasContent = widgetHasContent(key);
		const span = widgetColumns ? '' : size === 'large' && hasContent ? 'md:col-span-2 xl:col-span-2' : 'md:col-span-1';
		return `min-w-0 ${hasContent ? 'p-4 sm:p-5' : 'p-3 sm:p-4'} ${span}`;
	}

	function dueStateLabel(state: 'overdue' | 'today' | 'this_week'): string {
		return $t(state === 'overdue' ? 'Overdue' : state === 'today' ? 'Due today' : 'Due this week');
	}

	function dueStateClass(state: 'overdue' | 'today' | 'this_week'): string {
		return state === 'overdue' ? 'text-danger' : 'text-ink-muted';
	}

	function utilityType(meterId: number): UtilityMeterType | null {
		return utilityTypesById[meterId] ?? null;
	}

	function utilityArea(meterId: number): ChartArea {
		const type = utilityType(meterId);
		return type ? utilityStyles[type].area : 'data';
	}

	function utilityTileClass(meterId: number): string {
		const type = utilityType(meterId);
		return type ? utilityStyles[type].classes : 'bg-area-data-tint text-area-data';
	}

	function trendValues(reading: DashboardUtilityReading): (number | null)[] {
		return (reading.trend ?? []).map((point) => {
			const value = Number(point.consumption);
			return Number.isFinite(value) ? value : null;
		});
	}

	function expiryText(date: string): string {
		const days = daysUntilDate(todayDate, date);
		if (days === null || days < 0) return formatDate(date);
		if (days === 0) return $t('Today');
		if (days === 1) return $t('Tomorrow');
		return $t('in {count} days', { count: formatNumber(days, { locale: $numberLocale }) });
	}

	function analyticsValues(values: string[]): (number | null)[] {
		return values.map((value) => {
			const parsed = Number(value);
			return Number.isFinite(parsed) ? parsed : null;
		});
	}
</script>

<svelte:head>
	<title>{$t('Today')} {$t('· Metricove')}</title>
	<meta name="description" content={$t('A short view of what needs attention across your household today.')} />
</svelte:head>

{#snippet widgetCard(widget: TodayLayoutEntry)}
	{#if widget.key === 'due' && dashboard?.cards.due}
		<Card as="section" variant="surface" class={widgetClass(widget.key, widget.size)} aria-labelledby="today-due-heading">
			<header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
				<h2 id="today-due-heading" class="text-lg font-semibold text-ink">{$t('Due')}</h2>
			</header>
			{#if dashboard.cards.due.tasks.length === 0 && dashboard?.cards.due.reminders.length === 0}
				<a href="/modules/tasks" class="mt-1 inline-flex min-h-8 items-center gap-2 text-sm text-ink-muted transition-colors hover:text-accent-ink">
					{$t('Nothing is due this week')}<ArrowRight aria-hidden="true" class="size-4 shrink-0" />
				</a>
			{:else}
				<ul class="mt-3 divide-y divide-line">
					{#each dashboard.cards.due.tasks as task (task.id)}
						<li class="flex items-start gap-2 py-2 first:pt-0 last:pb-0 sm:gap-3">
							{#if task.can_complete}
								<TaskCheck
									title={task.title}
									disabled={savingTaskId === task.id}
									onclick={() => void completeTask(task)}
								/>
							{:else}
								<span aria-hidden="true" class="size-11 shrink-0"></span>
							{/if}
							<a href="/modules/tasks" class="min-w-0 flex-1 break-words rounded-md py-2 text-sm font-medium leading-5 text-ink hover:text-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
								{task.title}
								<span class="mt-1 flex flex-wrap items-baseline gap-x-2 gap-y-1 text-xs font-normal tabular-nums">
									<span class={dueStateClass(task.due_state)}>{dueStateLabel(task.due_state)}</span>
									{#if task.due_at}<time datetime={task.due_at} class="text-ink-muted">{formatDateTime(task.due_at)}</time>{/if}
								</span>
							</a>
						</li>
					{/each}
					{#each dashboard.cards.due.reminders as reminder (reminder.id)}
						<li class="border-t border-line py-2 first:border-0">
							<a href={reminder.href} class="flex min-h-11 items-start gap-3 rounded-md py-2 text-sm text-ink hover:text-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
								<span aria-hidden="true" class="mt-1.5 size-2 shrink-0 rounded-full {reminder.due_state === 'overdue' ? 'bg-danger' : reminder.due_state === 'today' ? 'bg-accent' : 'bg-line-strong'}"></span>
								<span class="min-w-0 flex-1 break-words">{reminder.title}<span class="mt-1 block text-xs text-ink-muted"><span class={dueStateClass(reminder.due_state)}>{dueStateLabel(reminder.due_state)}</span> · <time datetime={reminder.due_on}>{formatDate(reminder.due_on)}</time></span></span>
							</a>
						</li>
					{/each}
				</ul>
			{/if}
		</Card>
	{:else if widget.key === 'meals' && dashboard?.cards.meals}
		<Card as="section" variant="surface" class={widgetClass(widget.key, widget.size)} aria-labelledby="today-meals-heading">
			<header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
				<h2 id="today-meals-heading" class="text-lg font-semibold text-ink">{$t('Meals today')}</h2>
				<Button href="/modules/meal_planning" size="small" variant="ghost">{$t('Meal plan')}</Button>
			</header>
			{#if dashboard.cards.meals.slots.length === 0}
				<a href="/modules/meal_planning" class="mt-1 inline-flex min-h-8 items-center gap-2 text-sm text-ink-muted transition-colors hover:text-accent-ink">
					{$t('No meals are planned today')}<ArrowRight aria-hidden="true" class="size-4 shrink-0" />
				</a>
			{:else}
				<ul class="mt-3 divide-y divide-line">
					{#each dashboard.cards.meals.slots as meal (meal.id)}
						<li class="flex flex-wrap items-start gap-x-3 gap-y-1 py-3 first:pt-0 last:pb-0">
							<span class="w-16 shrink-0 pt-0.5 text-xs text-ink-muted">{$t(meal.meal_type)}</span>
							<a href="/modules/meal_planning" class="min-w-24 flex-1 break-words rounded-md text-sm font-medium leading-5 text-ink hover:text-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
								{#if nextMealId === meal.id}<span class="mb-1 block text-xs font-medium text-accent-ink">{$t('Next meal')}</span>{/if}
								{meal.dish_label}
							</a>
							{#if meal.can_edit}<span class="shrink-0 text-right text-xs tabular-nums text-ink-muted">{formatNumber(meal.servings, { locale: $numberLocale })} {$t('servings')}</span>{/if}
						</li>
					{/each}
				</ul>
			{/if}
		</Card>
	{:else if widget.key === 'shopping' && dashboard?.cards.shopping}
		<Card as="section" variant="surface" class={widgetClass(widget.key, widget.size)} aria-labelledby="today-shopping-heading">
			<header class="flex flex-wrap items-center justify-between gap-3">
				<h2 id="today-shopping-heading" class="text-lg font-semibold text-ink">{$t('Shopping')}</h2>
				{#if dashboard.cards.shopping.lists.length > 1}
					<label class="sr-only" for="today-shopping-list">{$t('Active shopping list')}</label>
					<NativeSelect.Root
						id="today-shopping-list"
						variant="soft"
						bind:value={activeListId}
						onchange={() => void loadDashboard(Number(activeListId))}
						class="min-h-11 max-w-52 text-sm"
					>
						{#each dashboard.cards.shopping.lists as list (list.id)}<NativeSelect.Option value={String(list.id)}>{list.name}</NativeSelect.Option>{/each}
					</NativeSelect.Root>
				{:else if dashboard.cards.shopping.active_list}
					<span class="min-w-0 break-words text-sm text-ink-muted">{dashboard.cards.shopping.active_list.name}</span>
				{/if}
			</header>
			{#if dashboard.cards.shopping.active_list}
				{#if shoppingCount > 0}
					<div class="mt-3 flex items-baseline gap-2">
						<span class="text-3xl font-semibold tabular-nums leading-none text-ink">{formatNumber(shoppingCount, { locale: $numberLocale })}</span>
						<span class="text-sm text-ink-muted">{$t(shoppingCount === 1 ? 'open item' : 'open items')}</span>
					</div>
					<ul class="mt-3 divide-y divide-line">
						{#each dashboard.cards.shopping.items.slice(0, 8) as item (item.id)}
							<li class="flex min-h-12 items-center gap-2 py-1.5 sm:gap-3">
								<label class="grid size-11 shrink-0 cursor-pointer place-items-center">
									<Checkbox.Root
										checked={false}
										disabled={!item.can_edit || savingItemId === item.id}
										onCheckedChange={(checked) => void checkItem(item, checked)}
										aria-label={$t('Check off {item}', { item: item.name })}
										class="size-5 shrink-0 border-line-strong bg-page text-accent-ink data-checked:border-accent data-checked:bg-accent data-checked:text-on-accent"
									/>
								</label>
								<span class="min-w-0 flex-1 break-words text-sm text-ink">{item.name}</span>
								{#if item.quantity && item.unit}<span class="shrink-0 text-right text-xs tabular-nums text-ink-muted">{formatMeasurement(item.quantity, item.unit)} {unitLabel(item.unit, $uiLanguage)}</span>{/if}
							</li>
						{/each}
					</ul>
				{:else}
					<a href="/modules/shopping" class="mt-1 inline-flex min-h-8 items-center gap-2 text-sm text-ink-muted transition-colors hover:text-accent-ink">
						{$t('Nothing to buy')}<ArrowRight aria-hidden="true" class="size-4 shrink-0" />
					</a>
				{/if}
			{:else}
				<a href="/modules/shopping" class="mt-1 inline-flex min-h-8 items-center gap-2 text-sm text-ink-muted transition-colors hover:text-accent-ink">
					{$t('Create a shopping list')}<ArrowRight aria-hidden="true" class="size-4 shrink-0" />
				</a>
			{/if}
		</Card>
	{:else if widget.key === 'pantry' && dashboard?.cards.pantry}
		<Card as="section" variant="surface" class={widgetClass(widget.key, widget.size)} aria-labelledby="today-pantry-heading">
			<header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
				<h2 id="today-pantry-heading" class="text-lg font-semibold text-ink">{$t('Expiring soon')}</h2>
				<Button href="/modules/pantry" size="small" variant="ghost">{$t('Pantry')}</Button>
			</header>
			{#if dashboard.cards.pantry.items.length === 0}
				<a href="/modules/pantry" class="mt-1 inline-flex min-h-8 items-center gap-2 text-sm text-ink-muted transition-colors hover:text-accent-ink">
					{$t('No pantry items expire soon')}<ArrowRight aria-hidden="true" class="size-4 shrink-0" />
				</a>
			{:else}
				<ul class="mt-3 divide-y divide-line">
					{#each dashboard.cards.pantry.items.slice(0, 8) as item (item.id)}
						<li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
							<span class="min-w-0 flex-1 break-words text-sm font-medium text-ink">{item.name}</span>
							{#if item.best_before_on}
								<time
									datetime={item.best_before_on}
									aria-label={$t('Expires on {date}', { date: formatDate(item.best_before_on) })}
									class="shrink-0 text-xs tabular-nums text-ink-muted"
								>{expiryText(item.best_before_on)}</time>
							{/if}
						</li>
					{/each}
				</ul>
			{/if}
		</Card>
	{:else if widget.key === 'readings' && dashboard?.cards.readings}
		<Card as="section" variant="surface" class={widgetClass(widget.key, widget.size)} aria-labelledby="today-readings-heading">
			<header class="flex flex-wrap items-center justify-between gap-3">
				<h2 id="today-readings-heading" class="text-lg font-semibold text-ink">{$t('Latest readings')}</h2>
				<div class="flex flex-wrap gap-2">
					{#if dashboard.cards.readings.can_add_utility}<Button href="/modules/utilities?new=reading" size="small" variant="secondary">{$t('Add meter reading')}</Button>{/if}
					{#if dashboard.cards.readings.can_add_vehicle}<Button href="/modules/vehicles?new=odometer" size="small" variant="secondary">{$t('Add odometer reading')}</Button>{/if}
				</div>
			</header>
			{#if (dashboard.cards.readings.utilities?.length ?? 0) + (dashboard.cards.readings.vehicles?.length ?? 0) === 0}
				<a href={dashboard.cards.readings.can_add_utility ? '/modules/utilities' : '/modules/vehicles'} class="mt-1 inline-flex min-h-8 items-center gap-2 text-sm text-ink-muted transition-colors hover:text-accent-ink">
					{$t('No readings have been recorded yet.')}<ArrowRight aria-hidden="true" class="size-4 shrink-0" />
				</a>
			{:else}
				<ul class="mt-3 grid gap-x-4 sm:grid-cols-2">
					{#each dashboard.cards.readings.utilities ?? [] as reading (reading.id)}
						<li class="min-w-0 border-t border-line py-3 first:border-0 sm:border-0">
							<a href={'/modules/utilities/' + reading.meter_id} class="group block min-w-0 rounded-lg p-2 transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
								<div class="flex min-w-0 flex-wrap items-start gap-3">
									<span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-xl {utilityTileClass(reading.meter_id)}">
										{#if utilityType(reading.meter_id) === 'electricity'}<Zap class="size-5" />{:else if utilityType(reading.meter_id) === 'gas'}<Flame class="size-5" />{:else if utilityType(reading.meter_id) === 'water'}<Droplets class="size-5" />{:else}<Activity class="size-5" />{/if}
									</span>
									<div class="min-w-24 flex-1">
										<span class="block break-words text-sm font-medium text-ink">{reading.meter_name}</span>
										<span class="mt-1 block text-2xl font-semibold leading-tight tabular-nums text-ink">{formatMeasurement(reading.value, reading.unit)} <span class="text-sm font-normal text-ink-muted">{reading.unit}</span></span>
										{#if (reading.trend?.length ?? 0) > 1}
											<Sparkline values={trendValues(reading)} area={utilityArea(reading.meter_id)} label={$t('Trend for {name}', { name: reading.meter_name })} class="mt-2 h-7 max-w-40" />
										{/if}
										<time datetime={reading.reading_date} class="mt-1 block text-xs tabular-nums text-ink-muted">{formatDate(reading.reading_date)}</time>
									</div>
								</div>
							</a>
						</li>
					{/each}
					{#each dashboard.cards.readings.vehicles ?? [] as reading (reading.vehicle_id)}
						<li class="min-w-0 border-t border-line py-3 first:border-0 sm:border-0">
							<a href={'/modules/vehicles/' + reading.vehicle_id} class="group block min-w-0 rounded-lg p-2 transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
								<div class="flex min-w-0 flex-wrap items-start gap-3">
									<span aria-hidden="true" class="grid size-10 shrink-0 place-items-center rounded-xl bg-area-home-mobility-tint text-area-home-mobility">
										<CarFront class="size-5" />
									</span>
									<div class="min-w-24 flex-1">
										<span class="block break-words text-sm font-medium text-ink">{reading.vehicle_name}</span>
										<span class="mt-1 block text-2xl font-semibold leading-tight tabular-nums text-ink">{formatMeasurement(reading.value, reading.unit)} <span class="text-sm font-normal text-ink-muted">{reading.unit}</span></span>
										<time datetime={reading.reading_date} class="mt-1 block text-xs tabular-nums text-ink-muted">{formatDate(reading.reading_date)}</time>
									</div>
								</div>
							</a>
						</li>
					{/each}
				</ul>
			{/if}
		</Card>
	{:else if widget.key === 'analytics' && dashboard?.cards.analytics?.widgets.length}
		<Card as="section" variant="surface" class={widgetClass(widget.key, widget.size)} aria-labelledby="today-analytics-heading">
			<header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
				<div class="min-w-0">
					<h2 id="today-analytics-heading" class="text-lg font-semibold text-ink">{$t('Pinned analytics')}</h2>
					<p class="mt-1 text-sm text-ink-muted">{$t('Charts you have saved to your private dashboard.')}</p>
				</div>
				<Button href="/modules/analytics" size="small" variant="ghost">{$t('Open Analytics')}</Button>
			</header>
			<div class="mt-3 grid gap-3 sm:grid-cols-2 {widget.size === 'large' && (dashboard.cards.analytics.widgets.length % 3 === 0) ? 'xl:grid-cols-3' : ''}">
				{#each dashboard.cards.analytics.widgets.slice(0, 6) as analytic (analytic.id)}
					<a href="/modules/analytics" class="min-w-0 rounded-xl border border-line bg-page p-3 transition-colors hover:bg-surface-subtle focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">
						<span class="block break-words text-sm font-medium text-ink">{analytic.title}</span>
						<span class="mt-1 block text-xs text-ink-muted">{$t(analyticsRanges.find((range) => range.value === analytic.range_key)?.label ?? 'Last 30 days')} · {$t(analytic.measure_key === 'change' ? 'Change between readings' : 'Recorded value')}</span>
						{#if analytic.series.length === 0}
							<EmptyState variant="compact" title={$t('No visible values')} class="mt-3" />
						{:else}
							<ul class="mt-3 divide-y divide-line">
								{#each analytic.series.slice(0, 2) as series (series.label)}
									<li class="min-w-0 py-2 first:pt-0 last:pb-0">
										<div class="flex min-w-0 flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
											{#if series.label !== series.unit}<span class="min-w-0 break-words text-xs text-ink-secondary">{series.label}</span>{/if}
											<span class="shrink-0 text-sm font-medium tabular-nums text-ink">{formatMeasurement(series.total, series.unit)} {series.unit}</span>
										</div>
										{#if series.values.length > 1}
											<Sparkline values={analyticsValues(series.values)} area="data" label={$t('Trend for {name}', { name: series.label })} class="mt-2 h-7 w-full" />
										{/if}
									</li>
								{/each}
							</ul>
						{/if}
					</a>
				{/each}
			</div>
		</Card>
	{/if}
{/snippet}

<section class="mx-auto max-w-screen-xl">
	<header class="flex items-start justify-between gap-4">
		<div class="min-w-0">
			<h1 class="text-3xl font-semibold leading-tight text-ink sm:text-4xl">{greeting}</h1>
			<time datetime={todayDate} class="mt-1 block text-sm text-ink-muted">{formatDate(todayDate, { weekday: 'long', day: 'numeric', month: 'long' })}</time>
			{#if dashboard}
				<p class="mt-4 max-w-3xl text-base leading-7 text-ink-secondary">{attentionSummary}</p>
			{:else if loading}
				<div aria-hidden="true" class="mt-4 h-4 w-4/5 max-w-xl animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div>
			{/if}
		</div>
		{#if dashboard && draftLayout === null}
			<Button
				bind:element={editLayoutButton}
				type="button"
				variant="ghost"
				disabled={loading || loadingLayout}
				aria-label={$t('Customize Today')}
				title={$t('Customize Today')}
				class="size-11 min-h-11 min-w-11 p-0"
				onclick={() => void editLayout()}
			><SlidersHorizontal aria-hidden="true" class="size-5" /></Button>
		{/if}
	</header>

	{#if showSetupProgress && onboarding && nextSetupStep}
		<section class="mt-5 rounded-xl border border-line bg-surface-card px-3 py-2 sm:px-4" aria-label={$t('Getting started')}>
			<div class="flex items-center justify-between gap-2">
				<button
					type="button"
					aria-expanded={onboardingExpanded}
					aria-controls="today-setup-steps"
					class="flex min-h-11 min-w-0 flex-1 items-center gap-2 rounded-lg text-left text-sm text-ink-secondary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink"
					onclick={() => onboardingExpanded = !onboardingExpanded}
				>
					{#if onboardingExpanded}<ChevronUp aria-hidden="true" class="size-4 shrink-0 text-ink-muted" />{:else}<ChevronDown aria-hidden="true" class="size-4 shrink-0 text-ink-muted" />{/if}
					<span class="min-w-0 break-words">{$t('{done} of {total} steps done, next: {next}', {
						done: formatNumber(completedSetupSteps, { locale: $numberLocale }),
						total: formatNumber(onboarding.steps.length, { locale: $numberLocale }),
						next: $t(nextSetupStep.label)
					})}</span>
				</button>
				<Button
					size="small"
					variant="ghost"
					type="button"
					aria-label={$t('Dismiss')}
					title={$t('Dismiss')}
					class="size-11 min-h-11 min-w-11 shrink-0 p-0 sm:size-auto sm:min-w-0 sm:px-2"
					onclick={() => void setOnboardingDismissed(true)}
				><X aria-hidden="true" class="size-4" /><span class="sr-only sm:not-sr-only sm:ml-1">{$t('Dismiss')}</span></Button>
			</div>
			{#if onboardingExpanded}
				<ul id="today-setup-steps" class="divide-y divide-line border-t border-line">
					{#each onboarding.steps as step (step.key)}
						<li>
							<a href={step.href} class="flex min-h-11 items-center gap-3 px-2 py-2 text-sm transition-colors hover:bg-surface-subtle">
								<span aria-hidden="true" class="grid size-6 shrink-0 place-items-center rounded-full border border-line-strong {step.done ? 'text-accent-ink' : 'text-ink-subtle'}">
									{#if step.done}<Check class="size-4" />{:else}<span class="size-1.5 rounded-full bg-current"></span>{/if}
								</span>
								<span class="min-w-0 flex-1 break-words {step.done ? 'text-ink-secondary' : 'font-medium text-ink'}">{$t(step.label)}</span>
								<span class="sr-only">{$t(step.done ? 'Completed' : 'Not completed')}</span>
							</a>
						</li>
					{/each}
				</ul>
			{/if}
		</section>
	{/if}

	{#if error}<Alert variant="error" role="alert" class="mt-5">{error}</Alert>{/if}
	{#if layoutLoadError}<ErrorState message={$t('Today layout could not be loaded.')} retry={() => void loadLayout()} class="mt-5" />{/if}
	{#if layoutError}<Alert variant="error" role="alert" class="mt-5">{layoutError}</Alert>{/if}
	{#if draftLayout !== null}
		<TodayLayoutEditor
			bind:layout={draftLayout}
			busy={savingLayout}
			onCancel={() => void closeLayoutEditor()}
			onSave={() => void saveLayout()}
			onReset={() => void saveLayout(true)}
		/>
	{:else if loading || loadingLayout || shell.loading}
		<TodayLoading />
	{:else if loadError}
		<ErrorState message={loadError} retry={() => void loadDashboard()} class="mt-6" />
	{:else if dashboard}
		{#if visibleWidgets.length === 0 && layout.some((entry) => entry.hidden)}
			<EmptyState variant="compact" title={$t('No widgets are visible.')} class="mt-6" />
		{/if}
		{#if widgetColumns}
			<div class="mt-6 grid grid-cols-[minmax(0,3fr)_minmax(0,2fr)] items-start xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] gap-4">
				{#each widgetColumns as column, index (index)}
					<div class="grid min-w-0 gap-4">
						{#each column as widget (widget.key)}{@render widgetCard(widget)}{/each}
					</div>
				{/each}
			</div>
		{:else}
			<div class="mt-6 grid grid-cols-1 items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
				{#each visibleWidgets as widget (widget.key)}{@render widgetCard(widget)}{/each}
			</div>
		{/if}
	{/if}
</section>
