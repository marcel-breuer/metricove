<script lang="ts">
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import RowActions from '#lib/ui/RowActions.svelte';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Button as PrimitiveButton } from '#lib/components/ui/button/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import Markdown from '#lib/ui/Markdown.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { iconButton } from '#lib/ui/styles';
	import { getContext } from 'svelte';
	import { goto } from '$app/navigation';
	import { page } from '$app/state';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { t, uiLanguage } from '#lib/i18n';
	import { unitLabel } from '#lib/measurement-units';
	import { formatMeasurement } from '#lib/number-format';
	import { scaleRecipeShoppingQuantity } from '#lib/recipe-shopping-quantity';
	import type { Recipe, RecipeResponse } from '#lib/recipes';
	import Badge from '#lib/ui/Badge.svelte';
	import BackLink from '#lib/ui/BackLink.svelte';
	import Button from '#lib/ui/Button.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import Panel from '#lib/ui/Panel.svelte';
	import RecipeEditor from '../RecipeEditor.svelte';
	import { recipeRequest } from '#lib/api-client';
	import Modal from '#lib/ui/Modal.svelte';
	import { cookQuantityLabel, cookRecipe, newCookIdempotencyKey, previewCookRecipe, type CookResult } from '#lib/cook-recipe';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const recipeId = $derived(Number(page.params.recipeId));
	const access = $derived(shell.modules.find((module) => module.key === 'recipes'));
	const canView = $derived(access?.capabilities.view ?? false);
	const mealPlanningAccess = $derived(shell.modules.find((module) => module.key === 'meal_planning'));
	const shoppingAccess = $derived(shell.modules.find((module) => module.key === 'shopping'));
	const canPlanRecipe = $derived((mealPlanningAccess?.capabilities.create ?? false) && (shell.modules.find((module) => module.key === 'recipes')?.capabilities.view ?? false));
	const canShopRecipe = $derived((shoppingAccess?.capabilities.create ?? false) && (shell.modules.find((module) => module.key === 'recipes')?.capabilities.view ?? false));
	const recipeIngredientsClass = 'mt-3 divide-y divide-line text-sm';
	const cookPreviewIngredientsClass = 'mt-4 divide-y divide-line text-sm';

	let recipe = $state<Recipe | null>(null);
	let loading = $state(true);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let editorOpen = $state(false);
	let deleteOpen = $state(false);
	let deleting = $state(false);
	let cookOpen = $state(false);
	let cooking = $state(false);
	let cookPreviewError = $state('');
	let cookError = $state('');
	let cookResult = $state<CookResult | null>(null);
	let cookPreview = $state<CookResult | null>(null);
	let cookPreviewLoading = $state(false);
	let cookKey = $state('');
	let cookServings = $state(1);
	let recipeServings = $state('2');

	function addRecipeToPlan(current: Recipe): void {
		void goto('/modules/meal_planning', { state: { recipeToPlan: { id: current.id, servings: current.servings } } });
	}

	function addRecipeToShopping(current: Recipe): void {
		void goto('/modules/shopping?new=item', {
			state: {
				recipeShoppingDraft: {
					recipeTitle: current.title,
					servings: current.servings,
					items: current.ingredients.map((ingredient) => ({
						name: ingredient.name,
						ingredientId: ingredient.ingredient_id ?? null,
						quantity: ingredient.quantity ?? '',
						unit: ingredient.unit ?? ''
					}))
				}
			}
		});
	}

	$effect(() => {
		if (!shell.loading) void loadRecipe(recipeId);
	});

	async function loadRecipe(id: number): Promise<void> {
		loading = true;
		loadError = '';
		if (!canView) {
			recipe = null;
			loading = false;
			return;
		}
		try {
			if (!Number.isInteger(id) || id <= 0) throw new Error('This recipe is unavailable to your account.');
			const result = await recipeRequest<RecipeResponse>(`/api/recipes/${id}`);
			recipe = result.recipe ?? null;
			recipeServings = String(recipe?.servings ?? 2);
			if (!recipe) throw new Error('This recipe is unavailable to your account.');
		} catch (cause) {
			recipe = null;
			loadError = cause instanceof Error ? cause.message : 'The recipe could not be loaded.';
		} finally {
			loading = false;
		}
	}

	async function toggleFavorite(current: Recipe): Promise<void> {
		message = '';
		error = '';
		try {
			const result = await recipeRequest<RecipeResponse>(`/api/recipes/${current.id}/favorite`, current.is_favorite ? 'DELETE' : 'PUT');
			if (result.recipe) recipe = result.recipe;
			else await loadRecipe(current.id);
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The favorite could not be updated.';
		}
	}

	async function deleteRecipe(current: Recipe): Promise<void> {
		deleting = true;
		error = '';
		try {
			await recipeRequest<RecipeResponse>(`/api/recipes/${current.id}`, 'DELETE');
			deleteOpen = false;
			await goto('/modules/recipes');
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The recipe could not be deleted.';
		} finally {
			deleting = false;
		}
	}

	async function recipeSaved(saved: Recipe | null): Promise<void> {
		message = 'Recipe updated.';
		if (saved) {
			recipe = saved;
			recipeServings = String(saved.servings ?? 2);
		}
		else await loadRecipe(recipeId);
	}

	function scaledAmount(ingredient: Recipe['ingredients'][number]): string | null {
		if (!ingredient.quantity || !ingredient.unit || !recipe?.servings) return ingredient.quantity;
		const targetServings = Number(recipeServings);
		if (!Number.isInteger(targetServings) || targetServings < 1 || targetServings > 1000) return ingredient.quantity;
		const scaled = scaleRecipeShoppingQuantity(ingredient.quantity, ingredient.unit, ingredient.unit, recipe.servings, targetServings);
		return scaled.supported ? scaled.quantity : ingredient.quantity;
	}

	async function openCook(current: Recipe): Promise<void> {
		cookServings = Number(recipeServings) || current.servings || 1;
		cookKey = newCookIdempotencyKey();
		cookResult = null;
		cookPreview = null;
		cookError = '';
		cookOpen = true;
		cookPreviewLoading = true;
		try {
			cookPreview = await previewCookRecipe(recipeRequest, current.id, { servings: cookServings });
		} catch (cause) {
			cookError = cause instanceof Error ? cause.message : $t('The recipe could not be previewed.');
		} finally {
			cookPreviewLoading = false;
		}
	}

	async function confirmCook(): Promise<void> {
		if (!recipe) return;
		cooking = true;
		cookError = '';
		try {
			cookResult = await cookRecipe(recipeRequest, recipe.id, cookServings, cookKey);
			message = 'Recipe marked as cooked.';
		} catch (cause) {
			cookError = cause instanceof Error ? cause.message : 'The recipe could not be marked as cooked.';
		} finally {
			cooking = false;
		}
	}

	async function refreshCookPreview(): Promise<void> {
		if (!recipe || !Number.isInteger(Number(cookServings)) || Number(cookServings) < 1 || Number(cookServings) > 1000) return;
		cookPreviewLoading = true;
		cookPreviewError = '';
		cookError = '';
		cookPreview = null;
		try {
			cookPreview = await previewCookRecipe(recipeRequest, recipe.id, { servings: Number(cookServings) });
		} catch {
			cookPreviewError = $t('The recipe could not be previewed.');
		} finally {
			cookPreviewLoading = false;
		}
	}

	function addCookShortfalls(): void {
		if (!recipe || !cookResult) return;
		const missing = cookResult.ingredients.filter((item) => item.shortfall !== '0.000');
		void goto('/modules/shopping?new=item', { state: { recipeShoppingDraft: { recipeTitle: recipe.title, servings: cookResult.servings, items: missing.map((item) => ({ name: item.name, ingredientId: null, quantity: item.shortfall, unit: item.unit })) } } });
		cookOpen = false;
	}
</script>

<svelte:head>
	<title>{recipe ? recipe.title : $t('Recipes')} {$t('· Metricove')}</title>
	<meta name="description" content={$t('Keep household recipes, measured ingredients and preparation notes together.')} />
</svelte:head>

{#snippet star(filled: boolean)}
	<svg aria-hidden="true" viewBox="0 0 24 24" class="size-4" fill={filled ? 'currentColor' : 'none'}><path d="m12 3.5 2.6 5.3 5.9.9-4.25 4.1 1 5.8L12 16.9l-5.25 2.7 1-5.8L3.5 9.7l5.9-.9L12 3.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" /></svg>
{/snippet}

<div class="mx-auto max-w-6xl space-y-6">
	<BackLink href="/modules/recipes" label={$t('All recipes')} />

	{#if message}<Notice tone="success" message={message} />{/if}
	{#if error && recipe}<Notice tone="error" message={error} />{/if}

	{#if shell.loading || loading}
		<Skeleton variant="list" label={$t('Loading recipe…')} />
	{:else if !canView}
		<Notice tone="info" message="Recipes is enabled, but your account does not have read-only permission. Ask a household administrator to grant it." />
	{:else if loadError || !recipe}
		<Panel>
			<h1 class="text-xl font-semibold">{$t('Recipe unavailable')}</h1>
			<ErrorState class="mt-3" message={loadError || 'This recipe is unavailable to your account.'} retry={() => void loadRecipe(recipeId)} />
			<Button href="/modules/recipes" variant="secondary" class="mt-5">{$t('All recipes')}</Button>
		</Panel>
	{:else}
		<PageHeading area="Kitchen" title={recipe?.title ?? ''} translateTitle={false}>
			{#snippet details()}{#if recipe}
				<p class="text-[0.8125rem] font-semibold tracking-[0.01em] text-ink-muted">{recipe.category ?? $t('Uncategorized')} · {$t(recipe.visibility === 'household' ? 'Household' : 'Private')}</p>
				<p class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-sm tabular-nums text-ink-muted">
					{#if recipe.servings}<span>{$t(recipe.servings === 1 ? '{count} person' : '{count} people', { count: recipe.servings })}</span>{:else}<span class="text-warning">{$t('People count missing')}</span>{/if}
					{#if recipe.preparation_minutes}<span>{$t('{count} min', { count: recipe.preparation_minutes })}</span>{/if}
					<span>{$t(recipe.ingredients.length === 1 ? '{count} ingredient' : '{count} ingredients', { count: recipe.ingredients.length })}</span>
					{#if recipe.needs_review}<Badge tone="warning">{$t('Needs review')}</Badge>{/if}
				</p>
				<label for="recipe-display-servings" class="mt-4 inline-flex min-h-11 items-center gap-3 rounded-xl border border-line bg-surface-subtle px-3 text-sm font-medium text-ink-secondary">
					{$t('Servings')}
					<Input id="recipe-display-servings" type="number" min="1" max="1000" step="1" bind:value={recipeServings} aria-label={$t('Servings')} class="min-h-9 w-20 border-0 bg-transparent px-1 text-center text-base font-semibold tabular-nums text-ink focus:ring-2 focus:ring-accent-ink/40" />
				</label>
				<p class="mt-2 text-xs text-ink-muted" aria-live="polite">{$t('Ingredient amounts scale with the serving count.')}</p>
			{/if}{/snippet}
			{#snippet actions()}
				{#if recipe}
					<Button variant="primary" type="button" onclick={() => void openCook(recipe!)}>{$t('Mark as cooked')}</Button>
					{#if canPlanRecipe}<Button size="small" variant="secondary" type="button" onclick={() => addRecipeToPlan(recipe!)} class="min-h-10">{$t('Add to meal plan')}</Button>{/if}
					{#if canShopRecipe}<Button size="small" variant="secondary" type="button" onclick={() => addRecipeToShopping(recipe!)} class="min-h-10">{$t('Add ingredients to shopping list')}</Button>{/if}
					<PrimitiveButton type="button" variant="ghost" size="icon-lg" aria-label={$t(recipe.is_favorite ? 'Remove {title} from favorites' : 'Add {title} to favorites', { title: recipe.title })} aria-pressed={recipe.is_favorite} onclick={() => void toggleFavorite(recipe!)} class="{iconButton} aria-pressed:text-warning">{@render star(recipe.is_favorite)}</PrimitiveButton>
					{#if recipe.can_edit}
						<RowActions onEdit={() => { message = ''; editorOpen = true; }} onDelete={() => (deleteOpen = true)} />
					{/if}
				{/if}
			{/snippet}
		</PageHeading>

		{#if recipe.photo_url}
			{#if recipe.photo_is_pdf}<a href={recipe.photo_url} target="_blank" rel="noreferrer" class="inline-flex min-h-12 items-center gap-3 rounded-xl border border-line bg-surface-subtle px-4 text-sm font-medium text-ink-secondary hover:border-accent-ink">{$t('Open recipe PDF')}<Badge class="rounded border-line-strong px-2 py-1 text-xs text-ink-muted">PDF</Badge></a>{:else}<img src={recipe.photo_url} alt={$t('Photo of {title}', { title: recipe.title })} class="aspect-[21/9] w-full rounded-2xl border border-line object-cover" />{/if}
		{/if}

		<div class="grid gap-6 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
			<Panel>
				<h2 class="text-base font-semibold">{$t('Ingredients')}</h2>
				<ul class={recipeIngredientsClass}>
					{#each recipe.ingredients as ingredient (ingredient.id)}
						<li class="grid grid-cols-[6.5rem_minmax(0,1fr)] gap-3 py-2.5">
							{#if ingredient.quantity}<span class="tabular-nums text-accent-ink">{formatMeasurement(scaledAmount(ingredient), ingredient.unit ?? '')}{ingredient.unit ? ` ${unitLabel(ingredient.unit, $uiLanguage)}` : ''}</span>{/if}{#if !ingredient.quantity}<span class="text-xs leading-5 text-warning">{$t('Amount missing')}</span>{:else if !ingredient.unit}<span class="text-xs leading-5 text-warning">{$t('Unit missing')}</span>{/if}
							<span class="text-ink">
								{ingredient.name}{#if ingredient.note}<span class="text-ink-muted"> · {ingredient.note}</span>{/if}
							</span>
						</li>
					{/each}
					{#if recipe.ingredients.length === 0}<li class="py-2.5"><EmptyState variant="compact" title={$t('No ingredients recorded.')} /></li>{/if}
				</ul>
			</Panel>
			<Panel>
				<h2 class="text-base font-semibold">{$t('Preparation')}</h2>
				<Markdown class="mt-3 text-sm leading-7 text-ink-secondary" value={recipe.instructions || $t('No preparation steps recorded.')} />
			</Panel>
		</div>

		{#if recipe.can_edit}
			<RecipeEditor bind:open={editorOpen} {recipe} unitOptions={shell.measurementUnits} visibilityOptions={[recipe.visibility]} onSaved={(saved) => recipeSaved(saved)} />
			<ConfirmModal bind:open={deleteOpen} title={$t('Delete recipe?')} message={$t('Delete this recipe?')} busy={deleting} onConfirm={() => void deleteRecipe(recipe!)} />
		{/if}
		<Modal bind:open={cookOpen} title={$t('Mark as cooked')} description={$t('Review the ingredient amounts before updating pantry stock.')}>
			{#if !cookResult}
				<Label variant="field" class="block">{$t('Servings')}<Input variant="soft" type="number" min="1" max="1000" bind:value={cookServings} onchange={() => void refreshCookPreview()} /></Label>
				{#if cookPreviewLoading}<Skeleton variant="line" label={$t('Loading pantry preview…')} class="mt-4" />{:else if cookPreviewError}<ErrorState message={cookPreviewError} retry={() => void refreshCookPreview()} class="mt-3" />{:else if cookPreview}{#if cookPreview.pantry_skipped}<Notice tone="info" message={$t("Pantry was skipped because it is disabled or not available to your account.")} class="mt-3" />{/if}<ul class={cookPreviewIngredientsClass}>{#each cookPreview.ingredients as item, index (index)}<li class="py-2">{item.name}: {$t('Deducted')} {cookQuantityLabel(item.deducted, item.unit, $uiLanguage)}; {$t('Missing')} {cookQuantityLabel(item.shortfall, item.unit, $uiLanguage)}{#if item.reason && !cookPreview.pantry_skipped}<span class="block text-xs text-ink-muted">{$t(item.reason === 'no_match' ? 'No matching pantry item' : item.reason === 'unit_mismatch' ? 'Pantry unit is incompatible' : 'You cannot edit this pantry item')}</span>{/if}</li>{/each}</ul>{/if}
				{#if cookError}<Notice tone="error" message={cookError} class="mt-3" />{/if}
				<Button class="mt-4" fullWidth disabled={cooking || cookPreviewLoading || !cookPreview || !Number.isInteger(Number(cookServings)) || Number(cookServings) < 1} onclick={() => void confirmCook()}>{$t(cooking ? 'Saving…' : 'Confirm cooked')}</Button>
			{:else}
				{#if cookResult.pantry_skipped}<Notice tone="info" message={$t("Pantry was skipped because it is disabled or not available to your account.")} />{/if}
				<ul class={recipeIngredientsClass}>{#each cookResult.ingredients as item, index (index)}<li class="py-2">{item.name}: {$t('Deducted')} {cookQuantityLabel(item.deducted, item.unit, $uiLanguage)}; {$t('Missing')} {cookQuantityLabel(item.shortfall, item.unit, $uiLanguage)}{#if item.reason && !cookResult.pantry_skipped}<span class="block text-xs text-ink-muted">{$t(item.reason === 'no_match' ? 'No matching pantry item' : item.reason === 'unit_mismatch' ? 'Pantry unit is incompatible' : 'You cannot edit this pantry item')}</span>{/if}</li>{/each}</ul>
				{#if canShopRecipe && cookResult.ingredients.some((item) => item.shortfall !== '0.000')}<Button class="mt-4" fullWidth onclick={addCookShortfalls}>{$t('Add missing to shopping list')}</Button>{/if}
			{/if}
		</Modal>
	{/if}
</div>
