<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import * as DropdownMenu from '#lib/components/ui/dropdown-menu/index.js';
	import { CalendarDays, Ellipsis, Plus } from '@lucide/svelte';
	import { Input } from '#lib/components/ui/input/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import Badge from '#lib/ui/Badge.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Button from '#lib/ui/Button.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { t, uiLanguage } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import { formatDate as formatLocaleDate, formatDateRange } from '#lib/i18n';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { getContext } from 'svelte';
	import { csrfToken, firstError, type ApiResponse } from '#lib/auth';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import Modal from '#lib/ui/Modal.svelte';
	import RecipePicker from './RecipePicker.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import { parseMealPlanDate, type MealDishType, type MealPlanSlot, type MealPlanVisibility, type MealPlanWeek, type MealType } from '#lib/meal-planning';
	import type { Recipe, RecipeResponse } from '#lib/recipes';
	import { defaultVisibility } from '#lib/visibility-default';
import { cookQuantityLabel, newCookIdempotencyKey, type CookResult } from '#lib/cook-recipe';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'meal_planning'));
	const recipeAccess = $derived(shell.modules.find((module) => module.key === 'recipes'));
	const shoppingAccess = $derived(shell.modules.find((module) => module.key === 'shopping'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const canManageShared = $derived(shell.currentUser?.is_admin === true && (access?.capabilities.manage ?? false));
	const canAdd = $derived(canCreate || canManageShared);
	const canAddShoppingItems = $derived(shoppingAccess?.capabilities.create ?? false);
	const canViewRecipes = $derived(recipeAccess?.capabilities.view ?? false);
	const defaultMealVisibility: MealPlanVisibility = 'household';
	const cookingIngredientsClass = 'mt-3 divide-y divide-line text-sm';
	const mealTypes: { key: MealType; label: string }[] = [
		{ key: 'breakfast', label: 'Breakfast' },
		{ key: 'lunch', label: 'Lunch' },
		{ key: 'dinner', label: 'Dinner' }
	];

	let weekStart = $state(mondayOf(new Date()));
	let week = $state<MealPlanWeek | null>(null);
	let recipes = $state<Recipe[]>([]);
	let recipesLoading = $state(false);
	let loading = $state(true);
	let saving = $state(false);
	let copyingWeek = $state(false);
	let copyPreviousWeekOpen = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let messageParams = $state<Record<string, string | number>>({});
	let draggedSlotId = $state<number | null>(null);
	let movingSlotId = $state<number | null>(null);
	let removingSlot = $state(false);
	let editorOpen = $state(false);
	let slotToRemove = $state<MealPlanSlot | null>(null);
	let removeOpen = $state(false);
	let editingSlotId = $state<number | null>(null);
	let plannedFor = $state('');
	let mealType = $state<MealType>('dinner');
	let dishType = $state<MealDishType>('free_text');
	let dishSourceChosen = $state(false);
	let originalDishType = $state<MealDishType>('free_text');
	let dishName = $state('');
	let originalDishName = $state('');
	let recipeId = $state('');
	let originalRecipeId = $state('');
	let servings = $state('2');
	let notes = $state('');
	let visibility = $state<MealPlanVisibility>('private');
	let visibilityChosen = $state(false);
	$effect(() => {
		if (editorOpen && editingSlotId === null && !dishSourceChosen) dishType = canViewRecipes ? 'recipe' : 'free_text';
		if (editorOpen && editingSlotId === null && !visibilityChosen) visibility = defaultVisibility(canManageShared);
	});
	let cookingSlot = $state<MealPlanSlot | null>(null);
	let cookOpen = $state(false);
	let cookBusy = $state(false);
	let cookPreviewError = $state('');
	let cookError = $state('');
	let cookResult = $state<CookResult | null>(null);
	let cookPreview = $state<CookResult | null>(null);
	let cookPreviewLoading = $state(false);
	let cookKey = $state('');

	const days = $derived(Array.from({ length: 7 }, (_, index) => addDays(weekStart, index)));
	const recipeChoices = $derived(recipes);
	const isCurrentWeek = $derived(weekStart === mondayOf(new Date()));

	$effect(() => {
		if (!shell.loading && canView) void loadWeek();
	});

	$effect(() => {
		if (!shell.loading && canViewRecipes) void loadRecipes();
		else if (!canViewRecipes) recipes = [];
	});

	$effect(() => {
		const requested = page.state.recipeToPlan;
		if (!requested || shell.loading || loading || !canCreate || !canViewRecipes || !recipes.some((recipe) => recipe.id === requested.id)) return;
		openNewSlot(mondayOf(new Date()), 'dinner');
		dishType = 'recipe';
		dishSourceChosen = true;
		recipeId = String(requested.id);
		servings = String(requested.servings ?? 2);
		void goto(page.url.pathname + page.url.search, { replaceState: true, state: {} });
	});

	async function api<T>(path: string, method = 'GET', body?: object): Promise<T> {
		const headers: Record<string, string> = { Accept: 'application/json' };
		if (method !== 'GET') {
			const token = csrfToken();
			if (!token) throw new Error('Reload this page and try again.');
			headers['X-XSRF-TOKEN'] = token;
			headers['Content-Type'] = 'application/json';
		}
		const response = await fetch(path, {
			method,
			credentials: 'same-origin',
			headers,
			...(body ? { body: JSON.stringify(body) } : {})
		});
		if (response.status === 401) {
			await goto('/login');
			throw new Error('Your session has expired.');
		}
		const result = (await response.json()) as T & ApiResponse;
		if (!response.ok) throw new Error(firstError(result) || result.message || 'Meal planning could not complete that request.');
		return result as T;
	}

	async function loadWeek(): Promise<void> {
		loading = true;
		loadError = '';
		try {
			week = await api<MealPlanWeek>(`/api/meal-planning?week_start=${weekStart}`);
		} catch {
			loadError = 'The meal plan could not be loaded.';
		} finally {
			loading = false;
		}
	}

	async function loadRecipes(): Promise<void> {
		recipesLoading = true;
		try {
			const result = await api<RecipeResponse>('/api/recipes');
			recipes = result.recipes ?? [];
		} catch {
			// Recipe details remain optional; the API will still hide inaccessible linked titles.
			recipes = [];
		} finally {
			recipesLoading = false;
		}
	}

	async function copyPreviousWeek(): Promise<void> {
		if (!canCreate || !isCurrentWeek || copyingWeek) return;
		error = ''; message = ''; messageParams = {};
		copyingWeek = true;
		try {
			const result = await api<{ copied_count: number; skipped_count: number }>('/api/meal-planning/copy-previous-week', 'POST', { week_start: weekStart, visibility: canManageShared ? 'household' : 'private' });
			copyPreviousWeekOpen = false;
			if (result.copied_count === 0 && result.skipped_count === 0) {
				message = 'There are no meals in the previous week to copy.';
			} else if (result.copied_count === 0) {
				message = 'All meals from the previous week already have a plan this week.';
			} else if (result.skipped_count > 0) {
				message = 'Copied {count} meals. Existing meals were left unchanged ({skipped}).';
				messageParams = { count: result.copied_count, skipped: result.skipped_count };
			} else {
				message = 'Copied {count} meals from the previous week.';
				messageParams = { count: result.copied_count };
			}
			await loadWeek();
		} catch (cause) {
			copyPreviousWeekOpen = false;
			error = cause instanceof Error ? cause.message : 'The previous week could not be copied.';
		} finally { copyingWeek = false; }
	}

	function openNewSlot(day: string, type: MealType): void {
		resetEditor();
		plannedFor = day;
		mealType = type;
		visibility = defaultVisibility(canManageShared);
		visibilityChosen = false;
		editorOpen = true;
		message = '';
	}

	function openEdit(slot: MealPlanSlot): void {
		editingSlotId = slot.id;
		plannedFor = slot.planned_for;
		mealType = slot.meal_type;
		dishType = slot.dish_type;
		originalDishType = slot.dish_type;
		dishName = slot.dish_name ?? '';
		originalDishName = slot.dish_name ?? '';
		recipeId = slot.recipe ? String(slot.recipe.id) : '';
		originalRecipeId = slot.recipe ? String(slot.recipe.id) : '';
		servings = String(slot.servings);
		notes = slot.notes ?? '';
		visibility = slot.visibility;
		error = '';
		message = '';
		editorOpen = true;
	}

	function resetEditor(): void {
		editingSlotId = null;
		dishType = canViewRecipes ? 'recipe' : 'free_text';
		dishSourceChosen = false;
		originalDishType = 'free_text';
		dishName = '';
		originalDishName = '';
		recipeId = '';
		originalRecipeId = '';
		servings = '2';
		notes = '';
		error = '';
	}

	function closeEditor(): void {
		editorOpen = false;
		resetEditor();
	}

	async function saveSlot(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		error = '';
		message = '';
		if (dishType === 'recipe' && !recipeId) {
			error = 'Choose a recipe before saving this meal.';
			return;
		}
		const payload: Record<string, string | number> = {
			planned_for: plannedFor,
			meal_type: mealType,
			servings: Number(servings),
			notes
		};
		const dishChanged = editingSlotId === null || dishType !== originalDishType
			|| (dishType === 'recipe' && recipeId !== originalRecipeId)
			|| (dishType === 'free_text' && dishName !== originalDishName);
		if (dishChanged) {
			payload.dish_type = dishType;
			if (dishType === 'recipe') payload.recipe_id = Number(recipeId);
			else payload.dish_name = dishName;
		}
		if (editingSlotId === null) payload.visibility = visibility;

		saving = true;
		try {
			await api(editingSlotId === null ? '/api/meal-planning/slots' : `/api/meal-planning/slots/${editingSlotId}`, editingSlotId === null ? 'POST' : 'PATCH', payload);
			message = editingSlotId === null ? 'Meal added to the week.' : 'Meal plan updated.';
			closeEditor();
			await loadWeek();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The meal could not be saved.';
		} finally {
			saving = false;
		}
	}

	async function removeSlot(slot: MealPlanSlot): Promise<void> {
		if (removingSlot) return;
		error = '';
		message = '';
		removingSlot = true;
		try {
			await api(`/api/meal-planning/slots/${slot.id}`, 'DELETE');
			message = 'Meal removed from the plan.';
			slotToRemove = null;
			removeOpen = false;
			if (editingSlotId === slot.id) closeEditor();
			await loadWeek();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The meal could not be removed.';
			slotToRemove = null;
			removeOpen = false;
		} finally {
			removingSlot = false;
		}
	}

	function canDropSlot(day: string, type: MealType): boolean {
		if (draggedSlotId === null || movingSlotId !== null || slotFor(day, type)) return false;
		const source = week?.slots.find((slot) => slot.id === draggedSlotId);
		return source?.can_edit === true && (source.planned_for !== day || source.meal_type !== type);
	}

	function startSlotDrag(event: DragEvent, slot: MealPlanSlot): void {
		if (!slot.can_edit || movingSlotId !== null) {
			event.preventDefault();
			return;
		}
		draggedSlotId = slot.id;
		if (event.dataTransfer) {
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', String(slot.id));
		}
	}

	function allowSlotDrop(event: DragEvent, day: string, type: MealType): void {
		if (!canDropSlot(day, type)) return;
		event.preventDefault();
		if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
	}

	async function dropSlot(event: DragEvent, day: string, type: MealType): Promise<void> {
		if (!canDropSlot(day, type)) return;
		event.preventDefault();
		const slot = week?.slots.find((candidate) => candidate.id === draggedSlotId);
		if (!slot) return;

		error = '';
		message = '';
		movingSlotId = slot.id;
		try {
			await api(`/api/meal-planning/slots/${slot.id}`, 'PATCH', { planned_for: day, meal_type: type });
			message = 'Meal moved.';
			await loadWeek();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The meal could not be moved.';
		} finally {
			movingSlotId = null;
			draggedSlotId = null;
		}
	}

	function endSlotDrag(): void {
		draggedSlotId = null;
	}

	async function openCookSlot(slot: MealPlanSlot): Promise<void> {
		cookingSlot = slot;
		cookError = '';
		cookResult = null;
		cookPreview = null;
		cookPreviewError = '';
		cookKey = newCookIdempotencyKey();
		cookOpen = true;
		cookPreviewLoading = true;
		try {
			const response = await api<{ preview: CookResult }>(`/api/recipes/${slot.recipe!.id}/cook/preview`, 'POST', { servings: slot.servings, meal_plan_slot_id: slot.id });
			cookPreview = response.preview;
		} catch {
			cookPreviewError = 'The meal could not be previewed.';
		} finally {
			cookPreviewLoading = false;
		}
	}

	async function confirmCookSlot(): Promise<void> {
		if (!cookingSlot?.recipe) return;
		cookBusy = true;
		cookError = '';
		try {
			const response = await api<{ result: CookResult }>(`/api/recipes/${cookingSlot.recipe.id}/cook`, 'POST', { servings: cookingSlot.servings, meal_plan_slot_id: cookingSlot.id, idempotency_key: cookKey });
			cookResult = response.result;
			await loadWeek();
		} catch (cause) {
			cookError = cause instanceof Error ? cause.message : 'The meal could not be marked as cooked.';
		} finally {
			cookBusy = false;
		}
	}

	function addCookedSlotShortfalls(): void {
		if (!cookingSlot || !cookResult) return;
		const missing = cookResult.ingredients.filter((item) => item.shortfall !== '0.000');
		void goto('/modules/shopping?new=item', { state: { recipeShoppingDraft: { recipeTitle: cookingSlot.dish_label, servings: cookResult.servings, items: missing.map((item) => ({ name: item.name, ingredientId: null, quantity: item.shortfall, unit: item.unit })) } } });
		cookOpen = false;
	}

	function slotsFor(day: string): MealPlanSlot[] {
		return (week?.slots ?? []).filter((slot) => slot.planned_for === day);
	}

	function slotFor(day: string, type: MealType): MealPlanSlot | undefined {
		return slotsFor(day).find((slot) => slot.meal_type === type);
	}

	function changeWeek(amount: number): void {
		weekStart = addDays(weekStart, amount * 7);
		closeEditor();
		message = '';
	}

	function formatDay(day: string, options: Intl.DateTimeFormatOptions): string {
		const date = parseMealPlanDate(day);
		return date ? formatLocaleDate(date, options) : '';
	}

	const weekLabel = $derived.by(() => {
		const start = parseMealPlanDate(weekStart);
		const end = parseMealPlanDate(addDays(weekStart, 6));
		return start && end ? formatDateRange(start, end, { month: 'short', day: 'numeric' }) : '';
	});

	function mondayOf(date: Date): string {
		const local = new Date(date.getFullYear(), date.getMonth(), date.getDate());
		const offset = (local.getDay() + 6) % 7;
		local.setDate(local.getDate() - offset);
		return localDateKey(local);
	}

	function addDays(day: string, amount: number): string {
		const date = new Date(`${day}T00:00:00`);
		date.setDate(date.getDate() + amount);
		return localDateKey(date);
	}

	function localDateKey(date: Date): string {
		return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
	}
</script>

<svelte:head>
	<title>{$t("Meal Planning")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Plan the week with free-text dishes or recipes you can access.")} />
</svelte:head>

{#snippet mealCell(day: string, type: MealType)}
	{@const slot = slotFor(day, type)}
	<section
		aria-label={$t(mealTypes.find((entry) => entry.key === type)?.label ?? type)}
		class="min-w-0 rounded-xl border border-transparent bg-page/35 p-2 {canDropSlot(day, type) ? 'border-dashed border-accent-ink/60 bg-accent-ink/5' : ''}"
		draggable={slot?.can_edit === true && movingSlotId !== slot?.id}
		ondragstart={(event) => slot && startSlotDrag(event, slot)}
		ondragend={endSlotDrag}
		ondragover={(event) => allowSlotDrop(event, day, type)}
		ondrop={(event) => void dropSlot(event, day, type)}
	>
		{#if slot}
			<div class="flex min-w-0 items-start gap-1">
				<p class="min-w-0 flex-1 break-words text-sm font-medium leading-5 text-ink">{slot.dish_label}</p>
				{#if slot.can_edit}
				<DropdownMenu.Root>
					<DropdownMenu.Trigger
						class="inline-flex size-7 shrink-0 items-center justify-center rounded-md text-ink-muted transition-colors hover:bg-hover hover:text-ink focus-visible:ring-2 focus-visible:ring-accent-ink/40 focus-visible:outline-none"
						aria-label={$t('Actions for {meal}', { meal: slot.dish_label })}
					>
						<Ellipsis class="size-4" aria-hidden="true" />
					</DropdownMenu.Trigger>
					<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
						{#if slot.recipe && !slot.cooked_at && canViewRecipes}<DropdownMenu.Item onSelect={() => void openCookSlot(slot)}>{$t('Mark as cooked')}</DropdownMenu.Item>{/if}
						<DropdownMenu.Item onSelect={() => openEdit(slot)}>{$t('Move')}</DropdownMenu.Item>
						<DropdownMenu.Item onSelect={() => openEdit(slot)}>{$t(ACTION_LABELS.edit)}</DropdownMenu.Item>
						<DropdownMenu.Item variant="destructive" onSelect={() => { slotToRemove = slot; removeOpen = true; }}>
							{$t(ACTION_LABELS.remove)}
						</DropdownMenu.Item>
					</DropdownMenu.Content>
				</DropdownMenu.Root>
				{/if}
			</div>
			<div class="mt-1 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
				<p class="min-w-0 break-words text-xs text-ink-subtle">{$t(slot.servings === 1 ? '{count} person' : '{count} people', { count: slot.servings })}{#if slot.notes}<span> · {slot.notes}</span>{/if}</p>
				{#if slot.visibility !== defaultMealVisibility}<Badge class="px-2 py-0.5 text-[0.65rem] font-normal leading-4">{$t(slot.visibility === 'household' ? 'Household' : 'Private')}</Badge>{/if}
			</div>
			{#if slot.cooked_at}<Badge class="mt-2">{$t('Cooked')}</Badge>{/if}
		{:else if canAdd}
			<Button variant="ghost" type="button" onclick={() => openNewSlot(day, type)} class="min-h-11 w-full min-w-0 justify-start gap-2 rounded-lg border border-dashed border-line-strong bg-surface/[0.02] px-2 text-sm font-medium text-accent-ink transition-colors hover:border-accent-ink/50 hover:bg-accent/5 focus-visible:ring-2 focus-visible:ring-accent-ink/40"><span aria-hidden="true" class="text-lg leading-none">+</span>{$t(ACTION_LABELS.add)}</Button>
		{:else}
			<EmptyState variant="compact" title={$t('Not planned')} class="mt-1" />
		{/if}
	</section>
{/snippet}

<div class="mx-auto max-w-[90rem] space-y-8">
	<PageHeading area="Kitchen" title="Meal planning">
		{#snippet actions()}
			<div class="flex w-full min-w-0 flex-wrap items-center gap-1" role="group" aria-label={$t('Week controls')}>
				<div class="flex h-9 shrink-0 items-center rounded-full border border-line bg-page">
					<Button variant="ghost" type="button" onclick={() => changeWeek(-1)} aria-label={$t('Previous week')} class="size-9 min-w-9 rounded-full p-0 text-lg">‹</Button>
					<div class="min-w-0 px-1 text-center text-xs font-medium tabular-nums text-ink" aria-live="polite">
						{weekLabel}
					</div>
					<Button variant="ghost" type="button" onclick={() => changeWeek(1)} aria-label={$t('Next week')} class="size-9 min-w-9 rounded-full p-0 text-lg">›</Button>
				</div>
				<Button variant="secondary" size="small" disabled={isCurrentWeek} aria-label={$t('This week')} onclick={() => (weekStart = mondayOf(new Date()))} class="min-h-11 min-w-11 shrink-0 gap-1.5 px-2 text-xs">
					<CalendarDays aria-hidden="true" class="size-4" /><span class="hidden min-[480px]:inline">{$t('This week')}</span>
				</Button>
				{#if canCreate}
					<DropdownMenu.Root>
						<DropdownMenu.Trigger class="inline-flex size-11 shrink-0 items-center justify-center rounded-full border border-line bg-page text-ink-secondary hover:bg-surface-subtle focus-visible:ring-2 focus-visible:ring-accent-ink/40 focus-visible:outline-none" aria-label={$t('More meal planning actions')}>
							<Ellipsis aria-hidden="true" class="size-4" />
						</DropdownMenu.Trigger>
						<DropdownMenu.Content variant="chrome" align="end" sideOffset={4}>
							<DropdownMenu.Item disabled={!isCurrentWeek || copyingWeek} onSelect={() => (copyPreviousWeekOpen = true)}>{$t('Copy previous week')}</DropdownMenu.Item>
						</DropdownMenu.Content>
					</DropdownMenu.Root>
				{/if}
				{#if canAddShoppingItems}
						<Button variant="primary" onclick={() => void goto(`/modules/shopping?week_start=${weekStart}#meal-suggestions-title`)} aria-label={$t('Add ingredients to shopping list')} class="min-h-11 shrink-0 gap-1.5 px-2.5 text-xs">
						<Plus aria-hidden="true" class="size-4" /><span class="hidden min-[380px]:inline">{$t('Ingredients')}</span>
					</Button>
				{/if}
			</div>
		{/snippet}
	</PageHeading>

	{#if message}<Alert variant="success" role="status" class="bg-positive/10">{$t(message, messageParams)}</Alert>{/if}
	{#if error}<Notice tone="error" message={error} />{/if}

	<Modal bind:open={editorOpen} size="wide" title={$t(editingSlotId === null ? 'Add to the plan' : 'Edit planned meal')} description={plannedFor ? formatDay(plannedFor, { weekday: 'long', month: 'long', day: 'numeric' }) + ' · ' + $t(mealTypes.find((entry) => entry.key === mealType)?.label ?? '') : ''}>
		{#if error}<Notice tone="error" message={error} class="mb-5" />{/if}
		<form id="meal-slot-form" onsubmit={saveSlot} class="grid gap-x-6 gap-y-5 sm:grid-cols-2 lg:grid-cols-4">
			<label class="text-xs font-medium text-ink-muted">{$t("Day")}
				<Input variant="soft" bind:value={plannedFor} type="date" required class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
			</label>
			<label class="text-xs font-medium text-ink-muted">{$t("Meal")}
				<NativeSelect.Root variant="soft" bind:value={mealType} class="mt-1.5 w-full [&>select]:text-sm max-sm:[&>select]:text-base">
					{#each mealTypes as entry}<NativeSelect.Option value={entry.key}>{$t(entry.label)}</NativeSelect.Option>{/each}
				</NativeSelect.Root>
			</label>
			{#if editingSlotId !== null && dishType === 'recipe' && recipeId === ''}
				<Alert variant="info" role="none" class="block border-line bg-page leading-6 text-ink-muted sm:col-span-2">
					{$t("The linked recipe is not available to your account right now. You can update the number of people or notes, or convert this slot to a dish name.")}
					<Button variant="ghost" type="button" onclick={() => { dishType = 'free_text'; dishName = ''; }} class="mt-2 block min-h-9 text-xs font-semibold text-accent-ink hover:text-accent-ink">{$t("Convert to a dish name")}</Button>
				</Alert>
			{:else}<label class="text-xs font-medium text-ink-muted">{$t("Dish source")}
				<NativeSelect.Root variant="soft" bind:value={dishType} onchange={() => (dishSourceChosen = true)} class="mt-1.5 w-full [&>select]:text-sm max-sm:[&>select]:text-base">
					<NativeSelect.Option value="free_text">{$t("Write a dish name")}</NativeSelect.Option>
					{#if canViewRecipes}<NativeSelect.Option value="recipe">{$t("Choose a recipe")}</NativeSelect.Option>{/if}
				</NativeSelect.Root>
			</label>{/if}
			<label class="text-xs font-medium text-ink-muted">{$t("People")}
				<Input variant="soft" bind:value={servings} type="number" min="1" max="1000" required class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
			</label>
			{#if dishType === 'recipe' && (canViewRecipes || editingSlotId === null)}
				<div role="group" aria-label={$t("Recipe")} class="min-w-0 text-xs font-medium text-ink-muted sm:col-span-2">{$t("Recipe")}
					<RecipePicker bind:selectedId={recipeId} recipes={recipeChoices} loading={recipesLoading} />
				</div>
			{:else if dishType === 'free_text'}
				<label class="text-xs font-medium text-ink-muted sm:col-span-2">{$t("Dish name")}
					<Input variant="soft" bind:value={dishName} maxlength={180} required placeholder={$t("For example, tomato soup")} class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink placeholder:text-ink-subtle focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
				</label>
			{/if}
			<label class="text-xs font-medium text-ink-muted sm:col-span-2">{$t("Note")} <span class="font-normal text-ink-subtle">{$t("(optional)")}</span>
				<Input variant="soft" bind:value={notes} maxlength={2000} placeholder={$t("Anything to remember?")} class="mt-1.5 min-h-11 w-full rounded-xl border border-line-strong bg-page px-3 text-sm text-ink placeholder:text-ink-subtle focus:border-accent-ink focus:outline-none focus:ring-2 focus:ring-accent-ink/20 max-sm:text-base" />
			</label>
			{#if editingSlotId === null && canManageShared && canCreate}
				<label class="text-xs font-medium text-ink-muted">{$t("Who can see it?")}
					<NativeSelect.Root variant="soft" bind:value={visibility} onchange={() => (visibilityChosen = true)} class="mt-1.5 w-full [&>select]:text-sm max-sm:[&>select]:text-base">
						<NativeSelect.Option value="private">{$t("Only me")}</NativeSelect.Option>
						<NativeSelect.Option value="household">{$t("Household plan")}</NativeSelect.Option>
					</NativeSelect.Root>
				</label>
			{/if}
		</form>
		{#snippet footer()}
			<Button size="medium" variant="ghost" type="button" disabled={saving} onclick={closeEditor}>{$t(ACTION_LABELS.cancel)}</Button>
			<Button size="medium" variant="primary" type="submit" form="meal-slot-form" disabled={saving}>{$t(saving ? 'Saving…' : editingSlotId === null ? ACTION_LABELS.add : ACTION_LABELS.save)}</Button>
		{/snippet}
	</Modal>

	{#if shell.loading || loading}
		<Skeleton variant="list" label={$t("Loading your week…")} />
	{:else if loadError}
		<ErrorState message={loadError} retry={() => void loadWeek()} />
	{:else if !canView}
		<Card variant="surface" class="p-7 text-sm leading-6 text-ink-muted">{$t("Meal Planning is enabled, but your account does not have read-only permission. Ask a household administrator to grant it.")}</Card>
	{:else}
		{#if week?.slots.length === 0}<EmptyState variant="compact" title={$t('No meals are planned for this week.')} />{/if}
		{#if canCreate && week?.slots.length}<p class="text-xs text-ink-muted">{$t('Drag a meal to another day or choose Move in its menu.')}</p>{/if}
		<div class="hidden overflow-x-auto md:block">
			<table class="w-full table-fixed border-separate border-spacing-1 text-left">
				<caption class="sr-only">{$t('Weekly meal plan by day and meal')}</caption>
				<thead>
					<tr>
						<th scope="col" class="w-20 p-2 text-xs font-medium text-ink-subtle">{$t('Meal')}</th>
						{#each days as day (day)}
							<th scope="col" class="rounded-lg p-2 text-center {day === localDateKey(new Date()) ? 'bg-accent-ink/10 text-accent-ink' : 'text-ink'}">
								<span class="block text-xs font-medium">{formatDay(day, { weekday: 'short' })}</span>
								<span class="mt-0.5 block text-xs font-normal text-ink-subtle">{formatDay(day, { month: 'short', day: 'numeric' })}</span>
							</th>
						{/each}
					</tr>
				</thead>
				<tbody>
					{#each mealTypes as entry (entry.key)}
						<tr>
							<th scope="row" class="align-top p-2 pt-4 text-xs font-medium text-ink-subtle">{$t(entry.label)}</th>
							{#each days as day (day)}
								<td class="align-top rounded-xl {day === localDateKey(new Date()) ? 'bg-accent-ink/5' : ''}">{@render mealCell(day, entry.key)}</td>
							{/each}
						</tr>
					{/each}
				</tbody>
			</table>
		</div>
		<div class="space-y-3 md:hidden">
			{#each days as day (day)}
				<section class="rounded-xl border border-line {day === localDateKey(new Date()) ? 'bg-accent-ink/5' : 'bg-page/35'}">
					<header class="flex min-h-12 items-center justify-between gap-3 border-b border-line px-4 py-3">
						<h3 class="flex min-w-0 items-center gap-2 text-sm font-semibold text-ink">
							{#if day === localDateKey(new Date())}<span class="size-2 shrink-0 rounded-full bg-accent-ink" aria-hidden="true"></span>{/if}
							{formatDay(day, { weekday: 'long', month: 'short', day: 'numeric' })}
						</h3>
						<span class="shrink-0 text-xs tabular-nums text-ink-subtle">{formatNumber(slotsFor(day).length)} {slotsFor(day).length === 1 ? $t('meal') : $t('meals')}</span>
					</header>
					<div class="space-y-2 p-2">
						{#each mealTypes as entry (entry.key)}
							<div class="grid grid-cols-[5.5rem_minmax(0,1fr)] items-start gap-2">
								<h3 class="pt-3 text-xs font-medium text-ink-subtle">{$t(entry.label)}</h3>
								{@render mealCell(day, entry.key)}
							</div>
						{/each}
					</div>
				</section>
			{/each}
		</div>
	{/if}
	{#if slotToRemove}<ConfirmModal bind:open={removeOpen} title={$t('Remove meal from the plan?')} message={$t('This removes the meal from your plan. The linked recipe stays unchanged.')} confirmLabel={$t(ACTION_LABELS.remove)} busy={removingSlot} onConfirm={() => removeSlot(slotToRemove!)} />{/if}
	{#if copyPreviousWeekOpen}<ConfirmModal bind:open={copyPreviousWeekOpen} title={$t('Copy previous week?')} message={$t(canManageShared ? 'Copy visible meals from last week into empty household slots this week? Existing meals will stay unchanged. Copied meals will be saved to the household plan.' : 'Copy visible meals from last week into empty slots this week? Existing meals will stay unchanged. Copied meals will be saved to your private plan.')} confirmLabel={$t('Copy previous week')} busy={copyingWeek} onConfirm={() => copyPreviousWeek()} />{/if}
	{#if cookingSlot}<Modal bind:open={cookOpen} title={$t('Mark as cooked')} description={cookingSlot.dish_label}>
		{#if !cookResult}{#if cookPreviewLoading}<Skeleton variant="line" label={$t('Loading pantry preview…')} />{:else if cookPreviewError}<ErrorState message={cookPreviewError} retry={() => { if (cookingSlot) void openCookSlot(cookingSlot); }} class="mt-3" />{:else if cookPreview}{#if cookPreview.pantry_skipped}<Notice tone="info" message={$t("Pantry was skipped because it is disabled or not available to your account.")} />{/if}<ul class={cookingIngredientsClass}>{#each cookPreview.ingredients as item, index (index)}<li class="py-2">{item.name}: {$t('Deducted')} {cookQuantityLabel(item.deducted, item.unit, $uiLanguage)}; {$t('Missing')} {cookQuantityLabel(item.shortfall, item.unit, $uiLanguage)}{#if item.reason && !cookPreview.pantry_skipped}<span class="block text-xs text-ink-muted">{$t(item.reason === 'no_match' ? 'No matching pantry item' : item.reason === 'unit_mismatch' ? 'Pantry unit is incompatible' : 'You cannot edit this pantry item')}</span>{/if}</li>{/each}</ul>{/if}{#if cookError}<Notice tone="error" message={cookError} class="mt-3" />{/if}<Button class="mt-4" fullWidth data-primary disabled={cookBusy || cookPreviewLoading || !cookPreview} onclick={() => void confirmCookSlot()}>{$t(cookBusy ? 'Saving…' : 'Confirm cooked')}</Button>
		{:else}{#if cookResult.pantry_skipped}<Notice tone="info" message={$t("Pantry was skipped because it is disabled or not available to your account.")} />{/if}<ul class={cookingIngredientsClass}>{#each cookResult.ingredients as item, index (index)}<li class="py-2">{item.name}: {$t('Deducted')} {cookQuantityLabel(item.deducted, item.unit, $uiLanguage)}; {$t('Missing')} {cookQuantityLabel(item.shortfall, item.unit, $uiLanguage)}{#if item.reason && !cookResult.pantry_skipped}<span class="block text-xs text-ink-muted">{$t(item.reason === 'no_match' ? 'No matching pantry item' : item.reason === 'unit_mismatch' ? 'Pantry unit is incompatible' : 'You cannot edit this pantry item')}</span>{/if}</li>{/each}</ul>{#if canAddShoppingItems && cookResult.ingredients.some((item) => item.shortfall !== '0.000')}<Button class="mt-4" fullWidth data-primary onclick={addCookedSlotShortfalls}>{$t('Add missing to shopping list')}</Button>{/if}{/if}
	</Modal>{/if}
</div>
