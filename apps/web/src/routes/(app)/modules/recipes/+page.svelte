<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { Alert } from '#lib/components/ui/alert/index.js';
	import { Button as PrimitiveButton } from '#lib/components/ui/button/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Label } from '#lib/components/ui/label/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import { fieldLabel, iconButton } from '#lib/ui/styles';
	import Notice from '#lib/ui/Notice.svelte';
	import Badge from '#lib/ui/Badge.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import Button from '#lib/ui/Button.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { tick } from 'svelte';
	import { page } from '$app/state';
	import { goto } from '$app/navigation';
	import { t, uiLanguage } from '#lib/i18n';
import { formatNumber } from '#lib/number-format';
	import { CookingPot } from '@lucide/svelte';
	import { getContext } from 'svelte';
	import { APP_SHELL_CONTEXT, type AppShellContext } from '#lib/app-shell';
	import { clearQuickCreateFromUrl } from '#lib/navigation';
	import Modal from '#lib/ui/Modal.svelte';
	import { emptyRecipeIngredient, parseImportedIngredient, type Recipe, type RecipeDraft, type RecipeResponse, type RecipeVisibility } from '#lib/recipes';
	import RecipeEditor from './RecipeEditor.svelte';
	import { recipeRequest as api } from '#lib/api-client';

	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const access = $derived(shell.modules.find((module) => module.key === 'recipes'));
	const canView = $derived(access?.capabilities.view ?? false);
	const canCreate = $derived(access?.capabilities.create ?? false);
	const canManageShared = $derived(shell.currentUser?.is_admin === true && (access?.capabilities.manage ?? false));
	const recipeUnitOptions = $derived(shell.measurementUnits);
	const canAddRecipe = $derived(canCreate || canManageShared);
	const createRequested = $derived(page.url.searchParams.get('new') === 'recipe');

	let recipes = $state<Recipe[]>([]);
	let loading = $state(true);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let search = $state('');
	let categoryFilter = $state('all');
	let favoriteOnly = $state(false);
	let editorOpen = $state(false);
	let editorDraft = $state<RecipeDraft | null>(null);
	let importNotices = $state<string[]>([]);
	let importOpen = $state(false);
	let importType = $state<'url' | 'pdf'>('url');
	let importUrl = $state('');
	let importFile = $state<File | null>(null);
	let importVisibility = $state<RecipeVisibility>('private');
	let importBusy = $state(false);
	let importError = $state('');
	const categories = $derived([...new Set(recipes.map((recipe) => recipe.category).filter((value): value is string => Boolean(value)))].sort());
	const visibleRecipes = $derived(recipes.filter((recipe) => {
		const matchesSearch = `${recipe.title} ${recipe.category ?? ''} ${recipe.ingredients.map((item) => item.name).join(' ')}`
			.toLowerCase().includes(search.trim().toLowerCase());
		return matchesSearch && (categoryFilter === 'all' || recipe.category === categoryFilter) && (!favoriteOnly || recipe.is_favorite);
	}));
	const formVisibilityOptions = $derived<RecipeVisibility[]>(canCreate && canManageShared ? ['private', 'household'] : canManageShared ? ['household'] : ['private']);
	const visibilityHint = $derived(canManageShared && !canCreate ? 'Shared recipes are managed by household admins.' : 'New recipes are private to you.');

	$effect(() => {
		if (!createRequested || !canAddRecipe) return;
		createRecipe();
		void goto(clearQuickCreateFromUrl(page.url), { replaceState: true });
	});

	$effect(() => {
		if (!shell.loading) void loadRecipes();
	});

	async function loadRecipes(): Promise<void> {
		loading = true;
		loadError = '';
		if (!canView) {
			recipes = [];
			loading = false;
			return;
		}
		try {
			const result = await api<RecipeResponse>('/api/recipes');
			recipes = result.recipes ?? [];
		} catch {
			loadError = 'Recipes could not be loaded.';
		} finally {
			loading = false;
		}
	}

	async function importRecipe(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		importBusy = true;
		importError = '';
		const body = new FormData();
		body.set('visibility', importVisibility);
		if (importType === 'url') body.set('source_url', importUrl.trim());
		else if (importFile) body.set('file', importFile);
		try {
			const preview = await api<{ recipe: { title: string; category: string; servings: number; preparation_minutes: number | null; ingredients: string[]; instructions: string[] }; warnings: string[] }>('/api/recipes/import-preview', 'POST', body);
			const parsedIngredients = preview.recipe.ingredients.slice(0, 100).map((ingredient) => parseImportedIngredient(ingredient, $uiLanguage, shell.measurementUnits));
			editorDraft = {
				title: preview.recipe.title,
				category: preview.recipe.category,
				servings: String(preview.recipe.servings || 2),
				preparationMinutes: preview.recipe.preparation_minutes === null ? '' : String(preview.recipe.preparation_minutes),
				instructions: preview.recipe.instructions.join('\n'),
				visibility: importVisibility,
				ingredients: parsedIngredients.length > 0 ? parsedIngredients : [emptyRecipeIngredient()]
			};
			importNotices = [
				...preview.warnings,
				...(parsedIngredients.some((item) => !item.quantity || !item.unit) ? ['Check imported ingredient quantities and units before saving.'] : [])
			];
			importUrl = '';
			importFile = null;
			importOpen = false;
			await tick();
			editorOpen = true;
		} catch (cause) {
			importError = cause instanceof Error ? cause.message : 'The recipe could not be imported.';
		} finally {
			importBusy = false;
		}
	}

	function chooseImportFile(event: Event): void {
		importFile = (event.currentTarget as HTMLInputElement).files?.[0] ?? null;
	}

	function openImport(): void {
		importError = '';
		if (!formVisibilityOptions.includes(importVisibility)) importVisibility = formVisibilityOptions[0];
		importOpen = true;
	}

	function createRecipe(): void {
		message = '';
		editorDraft = null;
		importNotices = [];
		editorOpen = true;
	}

	async function recipeSaved(saved: Recipe | null, created: boolean): Promise<void> {
		message = created ? 'Recipe created.' : 'Recipe updated.';
		await loadRecipes();
	}

	async function toggleFavorite(recipe: Recipe): Promise<void> {
		message = '';
		error = '';
		try {
			if (recipe.is_favorite) await api<RecipeResponse>(`/api/recipes/${recipe.id}/favorite`, 'DELETE');
			else await api<RecipeResponse>(`/api/recipes/${recipe.id}/favorite`, 'PUT');
			await loadRecipes();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The favorite could not be updated.';
		}
	}

</script>

<svelte:head>
	<title>{$t("Recipes")} {$t("· Metricove")}</title>
	<meta name="description" content={$t("Keep household recipes, measured ingredients and preparation notes together.")} />
</svelte:head>

{#snippet star(filled: boolean)}
	<svg aria-hidden="true" viewBox="0 0 24 24" class="size-4" fill={filled ? 'currentColor' : 'none'}><path d="m12 3.5 2.6 5.3 5.9.9-4.25 4.1 1 5.8L12 16.9l-5.25 2.7 1-5.8L3.5 9.7l5.9-.9L12 3.5Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" /></svg>
{/snippet}

{#snippet favoriteButton(recipe: Recipe)}
	<PrimitiveButton type="button" variant="ghost" size="icon-lg" aria-label={$t(recipe.is_favorite ? 'Remove {title} from favorites' : 'Add {title} to favorites', { title: recipe.title })} aria-pressed={recipe.is_favorite} onclick={() => void toggleFavorite(recipe)} class="{iconButton} aria-pressed:text-warning">{@render star(recipe.is_favorite)}</PrimitiveButton>
{/snippet}

<div class="mx-auto max-w-7xl space-y-8">
	<PageHeading area="Kitchen" title="Recipes" description="A private collection for your household: clear quantities, useful notes and the way you like to make it.">
		{#snippet actions()}
			<Badge>{formatNumber(recipes.length)} {$t(recipes.length === 1 ? 'recipe' : 'recipes')}</Badge>
			{#if canAddRecipe}<Button variant="secondary" onclick={openImport}>{$t("Import recipe")}</Button><Button size="medium" variant="primary" onclick={createRecipe}>{$t(ACTION_LABELS.create)}</Button>{/if}
		{/snippet}
	</PageHeading>

	{#if message}<Notice tone="success" message={message} />{/if}
	{#if error}<Notice tone="error" message={error} />{/if}

	<section aria-labelledby="recipe-list-title" class="space-y-6">
		<div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_12rem_auto] sm:items-end">
			<Label variant="field" class="block gap-0">{$t("Search recipes and ingredients")}
				<Input variant="soft" bind:value={search} type="search" placeholder={$t("Try tomato, soup or breakfast")} class="mt-1.5" />
			</Label>
			<Label variant="field" class="block gap-0">{$t("Category")}
				<NativeSelect.Root variant="soft" bind:value={categoryFilter} class="mt-1.5">
					<NativeSelect.Option value="all">{$t("All categories")}</NativeSelect.Option>
					{#each categories as recipeCategory}<NativeSelect.Option value={recipeCategory}>{recipeCategory}</NativeSelect.Option>{/each}
				</NativeSelect.Root>
			</Label>
			<Button type="button" variant="secondary" aria-pressed={favoriteOnly} onclick={() => (favoriteOnly = !favoriteOnly)} class="aria-pressed:border-warning aria-pressed:text-warning">
				{@render star(favoriteOnly)}{$t("Favorites")}
			</Button>
		</div>

		<h2 id="recipe-list-title" class="sr-only">{$t("Your recipes")}</h2>
		{#if loading}
			<Skeleton variant="list" label={$t("Loading recipes…")} />
		{:else if loadError}
			<ErrorState message={loadError} retry={() => void loadRecipes()} />
		{:else if !canView}
			<Notice tone="info" message="Recipes is enabled, but your account does not have read-only permission. Ask a household administrator to grant it." />
		{:else if visibleRecipes.length === 0}
			<EmptyState
				title={recipes.length === 0 ? 'Your recipe book is ready.' : 'No recipes match these filters.'}
				description={recipes.length === 0 ? 'Start with a dish you make often. Recipes stay independent from meal planning and shopping.' : 'Clear the search or favorite filter to see the rest of your collection.'}
			>
				{#snippet actions()}
					{#if recipes.length === 0 && canAddRecipe}<Button size="medium" variant="secondary" onclick={createRecipe}>{$t(ACTION_LABELS.create)}</Button>{/if}
				{/snippet}
			</EmptyState>
		{:else}
			<ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
				{#each visibleRecipes as recipe (recipe.id)}
					<Card as="li" variant="surface" class="flex min-w-0 flex-col overflow-hidden">
						<a href="/modules/recipes/{recipe.id}" class="group flex flex-1 flex-col rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-[-3px] focus-visible:outline-accent-ink">
							{#if recipe.photo_url && !recipe.photo_is_pdf}
								<img src={recipe.photo_url} alt={$t('Photo of {title}', { title: recipe.title })} loading="lazy" class="aspect-[16/9] w-full border-b border-line object-cover" />
							{:else}
								<div class="grid aspect-[16/9] place-items-center border-b border-line bg-surface-inset" aria-hidden="true">
									<div class="grid size-16 place-items-center rounded-2xl bg-area-kitchen-tint text-area-kitchen">
										<CookingPot class="size-8" />
									</div>
								</div>
							{/if}
							<div class="flex flex-1 flex-col gap-2.5 p-5">
								<h3 class="break-words text-lg font-semibold leading-snug text-ink group-hover:text-accent-ink">{recipe.title}</h3>
								<p class="text-xs text-ink-muted">{recipe.category ?? $t('Uncategorized')} · {$t(recipe.visibility === 'household' ? 'Household' : 'Private')}</p>
								<p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs tabular-nums text-ink-secondary">
									{#if recipe.preparation_minutes}<span>{$t('{count} min', { count: recipe.preparation_minutes })}</span>{/if}
									{#if recipe.servings}<span>{$t(recipe.servings === 1 ? '{count} person' : '{count} people', { count: recipe.servings })}</span>{:else}<span class="text-warning">{$t('People count missing')}</span>{/if}
									<span>{$t(recipe.ingredients.length === 1 ? '{count} ingredient' : '{count} ingredients', { count: recipe.ingredients.length })}</span>
									{#if recipe.needs_review}<Badge tone="warning">{$t('Needs review')}</Badge>{/if}
								</p>
								<p class="line-clamp-2 text-sm leading-6 text-ink-muted">
									{recipe.ingredients.length > 0 ? recipe.ingredients.map((item) => item.name).join(', ') : $t('No ingredients recorded.')}
								</p>
							</div>
						</a>
						<div class="flex min-h-14 items-center justify-between gap-3 border-t border-line px-4">
							{#if recipe.photo_url && recipe.photo_is_pdf}<a href={recipe.photo_url} target="_blank" rel="noreferrer" class="inline-flex min-h-11 items-center gap-2 rounded-lg px-2 text-xs font-medium text-ink-muted hover:text-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink">{$t('Open recipe PDF')}<Badge class="rounded border-line-strong px-2 py-1 text-[10px]">PDF</Badge></a>{:else}<span aria-hidden="true"></span>{/if}
							{@render favoriteButton(recipe)}
						</div>
					</Card>
				{/each}
			</ul>
		{/if}
	</section>

		{#if canAddRecipe}
			<Modal bind:open={importOpen} title={$t('Import a recipe')} description={$t('Paste a recipe page link or upload a text PDF. You can review and edit everything before saving.')}>
				<div class="mb-4 grid grid-cols-2 gap-2" role="group" aria-label={$t('Import a recipe')}>
					<Button type="button" variant="secondary" aria-pressed={importType === 'url'} onclick={() => (importType = 'url')} class="aria-pressed:border-accent-ink aria-pressed:text-accent-ink">{$t('Web link')}</Button>
					<Button type="button" variant="secondary" aria-pressed={importType === 'pdf'} onclick={() => (importType = 'pdf')} class="aria-pressed:border-accent-ink aria-pressed:text-accent-ink">{$t('PDF file')}</Button>
				</div>
				<form onsubmit={importRecipe} class="space-y-4">
					{#if importType === 'url'}
						<Label variant="field"><span class="{fieldLabel}">{$t('Recipe page URL')}</span><Input variant="soft" bind:value={importUrl} type="url" required maxlength={2048} placeholder="https://example.com/recipe" /></Label>
					{:else}
						<Label variant="field"><span class="{fieldLabel}">{$t('Recipe PDF')}</span><Input variant="file" type="file" accept="application/pdf,.pdf" required onchange={chooseImportFile} /><span class="text-xs text-ink-muted">{$t('PDF up to 10 MB; scanned PDFs are not supported yet.')}</span></Label>
					{/if}
					<div class="grid gap-2"><Label variant="field" for="recipe-import-visibility"><span class="{fieldLabel}">{$t('Save as')}</span></Label><NativeSelect.Root variant="soft" id="recipe-import-visibility" bind:value={importVisibility}>{#each formVisibilityOptions as option}<NativeSelect.Option value={option}>{$t(option === 'private' ? 'Private' : 'Household')}</NativeSelect.Option>{/each}</NativeSelect.Root></div>
					{#if importError}<Notice tone="error" message={importError} />{/if}
					<Button type="submit" fullWidth disabled={importBusy || (importType === 'pdf' && !importFile)}>{$t(importBusy ? 'Reading recipe…' : 'Parse recipe')}</Button>
				</form>
			</Modal>
		{/if}
		{#if canAddRecipe}
			<RecipeEditor bind:open={editorOpen} draft={editorDraft} notices={importNotices} visibilityOptions={formVisibilityOptions} unitOptions={recipeUnitOptions} {visibilityHint} onSaved={recipeSaved} />
		{/if}
		{#if canView && !canAddRecipe}
			<Notice tone="info" message="Your account can view recipes. Ask an administrator for Recipes Create to add private recipes or Recipes Manage to create household recipes." />
		{/if}
</div>
