<script lang="ts">
	import ErrorState from '#lib/ui/ErrorState.svelte';
	import Skeleton from '#lib/ui/Skeleton.svelte';
	import EmptyState from '#lib/ui/EmptyState.svelte';
	import { page } from '$app/state';
	import { onDestroy, getContext } from 'svelte';
	import { ACTION_LABELS } from '#lib/action-labels';
	import { apiRequest } from '#lib/api-client';
	import type { AppShellContext } from '#lib/app-shell';
	import { APP_SHELL_CONTEXT } from '#lib/app-shell';
	import { Input } from '#lib/components/ui/input/index.js';
	import { Card } from '#lib/components/ui/card/index.js';
	import * as NativeSelect from '#lib/components/ui/native-select/index.js';
	import Button from '#lib/ui/Button.svelte';
	import ConfirmModal from '#lib/ui/ConfirmModal.svelte';
	import Modal from '#lib/ui/Modal.svelte';
	import Notice from '#lib/ui/Notice.svelte';
	import PageHeading from '#lib/ui/PageHeading.svelte';
	import { t, uiLanguage } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import type { CatalogIngredient } from '#lib/ingredients';

	type IngredientResponse = {
		ingredients?: CatalogIngredient[];
		ingredient?: CatalogIngredient;
		message?: string;
		pagination?: { current_page: number; last_page: number; per_page: number; total: number };
	};
	const shell = getContext<AppShellContext>(APP_SHELL_CONTEXT);
	const foodModules = $derived(shell.modules.filter((module) => ['recipes', 'shopping', 'pantry'].includes(module.key)));
	const canView = $derived(foodModules.some((module) => module.capabilities.view));
	const canEdit = $derived(foodModules.some((module) => module.capabilities.edit || module.capabilities.manage));
	const canManage = $derived(foodModules.some((module) => module.capabilities.manage));

	let ingredients = $state<CatalogIngredient[]>([]);
	let search = $state('');
	let usage = $state('all');
	let sort = $state('asc');
	let catalogPage = $state(1);
	let pageSize = $state('100');
	let pagination = $state({ current_page: 1, last_page: 1, per_page: 100, total: 0 });
	let loading = $state(true);
	let saving = $state(false);
	let loadError = $state('');
	let error = $state('');
	let message = $state('');
	let searchTimer: ReturnType<typeof setTimeout> | undefined;
	let requestVersion = 0;
	let editing = $state<CatalogIngredient | null>(null);
	let editOpen = $state(false);
	let editName = $state('');
	let editCategory = $state('');
	let collisionTarget = $state<CatalogIngredient | null>(null);
	let mergeSource = $state<CatalogIngredient | null>(null);
	let mergeCandidates = $state<CatalogIngredient[]>([]);
	let mergeSearch = $state('');
	let mergeSearchTimer: ReturnType<typeof setTimeout> | undefined;
	let mergeTargetId = $state<number | null>(null);
	let mergeOpen = $state(false);
	let confirmMergeOpen = $state(false);
	let deleting = $state<CatalogIngredient | null>(null);
	let confirmDeleteOpen = $state(false);
	let handledEditId: number | null = null;

	$effect(() => {
		if (!shell.loading && canView) void loadIngredients();
		else if (!shell.loading) loading = false;
	});

	$effect(() => {
		const requestedId = Number(page.url.searchParams.get('ingredient'));
		const ingredient = ingredients.find((item) => item.id === requestedId);
		if (!loading && canEdit && requestedId > 0 && requestedId !== handledEditId && ingredient) {
			handledEditId = requestedId;
			openEdit(ingredient);
		}
	});

	onDestroy(() => {
		if (searchTimer) clearTimeout(searchTimer);
		if (mergeSearchTimer) clearTimeout(mergeSearchTimer);
	});

	function searchChanged(): void {
		if (searchTimer) clearTimeout(searchTimer);
		searchTimer = setTimeout(() => {
			catalogPage = 1;
			void loadIngredients(search.trim());
		}, 250);
	}

	function resetCatalogPage(): void {
		catalogPage = 1;
		void loadIngredients();
	}

	async function loadIngredients(query = search.trim()): Promise<CatalogIngredient[]> {
		const version = ++requestVersion;
		loading = true;
		loadError = '';
		try {
			const params = new URLSearchParams({ limit: pageSize, page: String(catalogPage) });
			if (query) params.set('q', query);
			if (usage !== 'all') params.set('usage', usage);
			params.set('sort', sort);
			const result = await apiRequest<IngredientResponse>(`/api/ingredients?${params}`);
			if (version !== requestVersion) return [];
			pagination = result.pagination ?? { current_page: catalogPage, last_page: 1, per_page: Number(pageSize), total: result.ingredients?.length ?? 0 };
			if (catalogPage > pagination.last_page) {
				catalogPage = pagination.last_page;
				return await loadIngredients(query);
			}
			ingredients = result.ingredients ?? [];
			return ingredients;
		} catch {
			if (version === requestVersion) loadError = $t('The ingredient catalog could not be loaded.');
			return [];
		} finally {
			if (version === requestVersion) loading = false;
		}
	}

	function openEdit(ingredient: CatalogIngredient): void {
		editing = ingredient;
		editName = ingredient.name;
		editCategory = ingredient.category ?? '';
		collisionTarget = null;
		error = '';
		editOpen = true;
	}

	async function saveEdit(event: SubmitEvent): Promise<void> {
		event.preventDefault();
		if (!editing) return;
		error = '';
		message = '';
		collisionTarget = null;
		saving = true;
		try {
			await apiRequest<IngredientResponse>(`/api/ingredients/${editing.id}`, 'PATCH', {
				name: editName,
				category: editCategory.trim() || null
			});
			editOpen = false;
			message = 'Ingredient updated.';
			await loadIngredients();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The ingredient could not be updated.';
			const collisionId = error.match(/ID (\d+)/u)?.[1];
			if (collisionId) {
				const candidates = await apiRequest<IngredientResponse>(`/api/ingredients?q=${encodeURIComponent(editName)}&limit=100`).catch(() => ({ ingredients: [] }));
				collisionTarget = candidates.ingredients?.find((ingredient) => ingredient.id === Number(collisionId)) ?? null;
			}
		} finally {
			saving = false;
		}
	}

	async function openMerge(source: CatalogIngredient, target: CatalogIngredient | null = null): Promise<void> {
		error = '';
		mergeSource = source;
		mergeSearch = '';
		mergeCandidates = ingredients;
		mergeTargetId = target?.id ?? ingredients.find((ingredient) => ingredient.id !== source.id)?.id ?? null;
		mergeOpen = true;
		confirmMergeOpen = false;
		try {
			const result = await apiRequest<IngredientResponse>('/api/ingredients?limit=100');
			mergeCandidates = result.ingredients ?? [];
			if (target && !mergeCandidates.some((ingredient) => ingredient.id === target.id)) mergeCandidates = [...mergeCandidates, target];
			if (mergeTargetId === null || !mergeCandidates.some((ingredient) => ingredient.id === mergeTargetId)) {
				mergeTargetId = mergeCandidates.find((ingredient) => ingredient.id !== source.id)?.id ?? null;
			}
		} catch {
			// The current search results still provide a usable target list if the refresh fails.
		}
	}

	function searchMergeTargets(): void {
		if (mergeSearchTimer) clearTimeout(mergeSearchTimer);
		mergeSearchTimer = setTimeout(async () => {
			try {
				const query = mergeSearch.trim();
				const result = await apiRequest<IngredientResponse>(`/api/ingredients?${new URLSearchParams({ q: query, limit: '100' })}`);
				mergeCandidates = result.ingredients ?? [];
				if (mergeTargetId === null || !mergeCandidates.some((ingredient) => ingredient.id === mergeTargetId)) {
					mergeTargetId = mergeCandidates.find((ingredient) => ingredient.id !== mergeSource?.id)?.id ?? null;
				}
			} catch {
				error = $t('Ingredient search is unavailable. Try again.');
			}
		}, 250);
	}

	async function mergeIngredients(): Promise<void> {
		if (!mergeSource || mergeTargetId === null) return;
		saving = true;
		error = '';
		message = '';
		try {
			await apiRequest<IngredientResponse>(`/api/ingredients/${mergeSource.id}/merge`, 'POST', { target_id: mergeTargetId });
			message = 'Ingredients merged.';
			confirmMergeOpen = false;
			mergeOpen = false;
			editOpen = false;
			await loadIngredients();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The ingredients could not be merged.';
		} finally {
			saving = false;
		}
	}

	async function deleteIngredient(): Promise<void> {
		if (!deleting) return;
		saving = true;
		error = '';
		message = '';
		try {
			await apiRequest<IngredientResponse>(`/api/ingredients/${deleting.id}`, 'DELETE');
			message = 'Ingredient deleted.';
			confirmDeleteOpen = false;
			deleting = null;
			await loadIngredients();
		} catch (cause) {
			error = cause instanceof Error ? cause.message : 'The ingredient could not be deleted.';
			confirmDeleteOpen = false;
		} finally {
			saving = false;
		}
	}

	function usageTotal(ingredient: CatalogIngredient): number | null {
		if (!ingredient.usage_counts) return null;
		const counts = Object.values(ingredient.usage_counts ?? {});
		if (counts.some((count) => count === null || count === undefined)) return null;
		return counts.reduce<number>((total, count) => total + (count ?? 0), 0);
	}

	function usageText(ingredient: CatalogIngredient): string {
		const parts = [
			['Recipes', ingredient.usage_counts?.recipes],
			['Shopping', ingredient.usage_counts?.shopping],
			['Pantry', ingredient.usage_counts?.pantry]
		] as const;
		return parts.filter(([, count]) => count !== null && count !== undefined).map(([label, count]) => `${$t(label)}: ${formatNumber(count)}`).join(' · ');
	}

	function recipeImpact(ingredient: CatalogIngredient): string {
		const count = ingredient.usage_counts?.recipes;
		return count === null || count === undefined
			? $t('This change may affect recipes you cannot view.')
			: $t('This change affects {count} recipes.', { count });
	}
</script>

<svelte:head>
	<title>{$t('Ingredient catalog')} {$t('· Metricove')}</title>
	<meta name="description" content={$t('Manage shared ingredient names used by recipes, shopping and pantry.')} />
</svelte:head>

{#snippet ingredientActions(ingredient: CatalogIngredient)}
	<div class="flex flex-wrap items-center gap-1.5 sm:justify-end">
		{#if canEdit}<Button size="small" variant="secondary" type="button" onclick={() => openEdit(ingredient)}>{$t(ACTION_LABELS.edit)}</Button>{/if}
		{#if canManage}<Button size="small" variant="ghost" type="button" onclick={() => void openMerge(ingredient)}>{$t(ACTION_LABELS.merge)}</Button>{/if}
		{#if canEdit}<Button size="small" variant="danger" type="button" disabled={usageTotal(ingredient) !== 0} title={$t(usageTotal(ingredient) === null ? 'Usage counts must be visible before deletion.' : usageTotal(ingredient)! > 0 ? 'Ingredients with references cannot be deleted.' : 'Delete ingredient')} onclick={() => { deleting = ingredient; confirmDeleteOpen = true; }}>{$t(ACTION_LABELS.delete)}</Button>{/if}
	</div>
{/snippet}

<div class="mx-auto max-w-5xl space-y-6">
	<PageHeading area="Kitchen" title={$uiLanguage === 'de' ? $t('Ingredient catalog page title') : $t('Ingredient catalog')} translateTitle={false} description="Manage shared ingredient names used by recipes, shopping and pantry." />
	{#if message}<Notice tone="success" message={message} />{/if}
	{#if error}<Notice tone="error" message={error} />{/if}
	{#if !shell.loading && !canView}
		<Card variant="surface" class="p-6 text-sm text-ink-secondary">{$t('Ingredient catalog access is not enabled for your account.')}</Card>
	{:else}
		<label class="grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-catalog-search">
			{$t('Search ingredients')}
			<Input id="ingredient-catalog-search" variant="soft" bind:value={search} oninput={searchChanged} maxlength={180} placeholder={$t('Search ingredients')} />
		</label>
		<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
			<label class="grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-catalog-usage">
				{$t('Usage')}
				<NativeSelect.Root id="ingredient-catalog-usage" variant="soft" bind:value={usage} onchange={resetCatalogPage}>
					<NativeSelect.Option value="all">{$t('All ingredients')}</NativeSelect.Option>
					<NativeSelect.Option value="used">{$t('With visible references')}</NativeSelect.Option>
					<NativeSelect.Option value="unused">{$t('Without visible references')}</NativeSelect.Option>
				</NativeSelect.Root>
			</label>
			<label class="grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-catalog-sort">
				{$t('Sort by name')}
				<NativeSelect.Root id="ingredient-catalog-sort" variant="soft" bind:value={sort} onchange={resetCatalogPage}>
					<NativeSelect.Option value="asc">{$t('Name A–Z')}</NativeSelect.Option>
					<NativeSelect.Option value="desc">{$t('Name Z–A')}</NativeSelect.Option>
				</NativeSelect.Root>
			</label>
			<label class="grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-catalog-page-size">
				{$t('Items per page')}
				<NativeSelect.Root id="ingredient-catalog-page-size" variant="soft" bind:value={pageSize} onchange={resetCatalogPage}>
					<NativeSelect.Option value="25">25</NativeSelect.Option>
					<NativeSelect.Option value="50">50</NativeSelect.Option>
					<NativeSelect.Option value="100">100</NativeSelect.Option>
				</NativeSelect.Root>
			</label>
		</div>
		{#if pagination.total > 0}<p class="text-sm text-ink-muted" aria-live="polite">{$t('Showing {start}–{end} of {total} ingredients', { start: formatNumber((catalogPage - 1) * Number(pageSize) + 1), end: formatNumber(Math.min(catalogPage * Number(pageSize), pagination.total)), total: formatNumber(pagination.total) })}</p>{/if}
		<Card variant="surface" class="overflow-hidden">
			{#if loading}
				<Skeleton variant="list" label={$t('Loading ingredients…')} class="p-6" />
			{:else if loadError}
				<ErrorState message={loadError} retry={() => void loadIngredients()} class="m-6" />
			{:else if ingredients.length === 0}
				<EmptyState title={$t('No ingredients found.')} class="m-6" />
			{:else}
				<div class="hidden overflow-x-auto md:block">
					<table class="w-full table-fixed text-left text-sm">
						<caption class="sr-only">{$t('Ingredient catalog')}</caption>
						<thead class="border-b border-line bg-surface/[0.03] text-xs font-medium text-ink-muted">
							<tr><th scope="col" class="w-[27%] px-4 py-3">{$t('Ingredient name')}</th><th scope="col" class="px-4 py-3">{$t('Usage')}</th><th scope="col" class="w-[34%] px-4 py-3 text-right">{$t('Actions')}</th></tr>
						</thead>
						<tbody class="divide-y divide-line">
							{#each ingredients as ingredient (ingredient.id)}
								<tr class="align-top">
									<td class="px-4 py-3">
										<p class="break-words font-semibold text-ink">{ingredient.name}</p>
										{#if ingredient.category}<p class="mt-0.5 text-xs text-ink-muted">{ingredient.category}</p>{/if}
									</td>
									<td class="px-4 py-3 text-xs text-ink-subtle">
										<p>{#if usageText(ingredient)}{usageText(ingredient)}{:else}{$t('No visible references')}{/if}</p>
										{#if canEdit && usageTotal(ingredient) !== 0}<p class="mt-1">{$t(usageTotal(ingredient) === null ? 'Usage counts must be visible before deletion.' : 'Ingredients with references cannot be deleted.')}</p>{/if}
									</td>
									<td class="px-4 py-2">{@render ingredientActions(ingredient)}</td>
								</tr>
							{/each}
						</tbody>
					</table>
				</div>
				<ul class="divide-y divide-line md:hidden" aria-label={$t('Ingredient catalog')}>
					{#each ingredients as ingredient (ingredient.id)}
						<li class="space-y-3 px-4 py-4">
							<div class="min-w-0">
								<p class="break-words text-sm font-semibold text-ink">{ingredient.name}</p>
								{#if ingredient.category}<p class="mt-1 text-xs text-ink-muted">{ingredient.category}</p>{/if}
							</div>
							<div class="text-xs text-ink-subtle">
								{#if usageText(ingredient)}{usageText(ingredient)}{:else}{$t('No visible references')}{/if}
							</div>
							{@render ingredientActions(ingredient)}
							{#if canEdit && usageTotal(ingredient) !== 0}<p class="text-xs text-ink-subtle">{$t(usageTotal(ingredient) === null ? 'Usage counts must be visible before deletion.' : 'Ingredients with references cannot be deleted.')}</p>{/if}
						</li>
					{/each}
				</ul>
			{/if}
		</Card>
		{#if pagination.last_page > 1}
			<nav class="flex items-center justify-between gap-3" aria-label={$t('Ingredient catalog pages')}>
				<Button size="small" variant="secondary" type="button" disabled={loading || catalogPage <= 1} onclick={() => { catalogPage -= 1; void loadIngredients(); }} aria-label={$t('Previous page')}>{$t('Previous')}</Button>
				<span class="text-sm text-ink-muted">{$t('Page {current} of {total}', { current: formatNumber(catalogPage), total: formatNumber(pagination.last_page) })}</span>
				<Button size="small" variant="secondary" type="button" disabled={loading || catalogPage >= pagination.last_page} onclick={() => { catalogPage += 1; void loadIngredients(); }} aria-label={$t('Next page')}>{$t('Next')}</Button>
			</nav>
		{/if}
	{/if}
</div>

{#if editing}
	<Modal bind:open={editOpen} title={$t('Rename ingredient')} description={editing.name}>
		<Notice tone="warning" message={recipeImpact(editing)} class="mb-4" />
		<form id="ingredient-rename-form" onsubmit={saveEdit} class="grid gap-4 sm:grid-cols-2">
			<label class="grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-name">{$t('Ingredient name')}<Input id="ingredient-name" variant="soft" bind:value={editName} required maxlength={180} /></label>
			<label class="grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-category">{$t('Category')} <span class="font-normal text-ink-muted">{$t('optional')}</span><Input id="ingredient-category" variant="soft" bind:value={editCategory} maxlength={80} /></label>
		</form>
		{#if collisionTarget}
			<Notice tone="warning" message={$t('This name matches an existing ingredient: {name}.', { name: collisionTarget.name })} class="mt-4" />
			<Button size="small" variant="secondary" type="button" onclick={() => void openMerge(editing!, collisionTarget)} class="mt-3">{$t(ACTION_LABELS.merge)}</Button>
		{/if}
		{#if error}<Notice tone="error" message={error} class="mt-4" />{/if}
		{#snippet footer()}
			<Button variant="ghost" type="button" disabled={saving} onclick={() => (editOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
			<Button variant="primary" type="submit" form="ingredient-rename-form" disabled={saving}>{$t(saving ? 'Saving…' : ACTION_LABELS.save)}</Button>
		{/snippet}
	</Modal>
{/if}

{#if mergeSource}
	<Modal bind:open={mergeOpen} title={$t('Merge ingredients')} description={$t('Move all references from {source} into the selected ingredient.', { source: mergeSource.name })}>
		{#if error}<Notice tone="error" message={error} class="mb-4" />{/if}
		<label class="mb-4 grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-merge-search">
			{$t('Find target ingredient')}
			<Input id="ingredient-merge-search" variant="soft" bind:value={mergeSearch} oninput={searchMergeTargets} maxlength={180} placeholder={$t('Search ingredients')} />
		</label>
		<label class="grid gap-2 text-sm font-medium text-ink-secondary" for="ingredient-merge-target">
			{$t('Merge into')}
			<select id="ingredient-merge-target" class="min-h-11 rounded-xl border border-control-line bg-control px-3 py-2 text-base text-ink focus:border-accent-ink focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent-ink" bind:value={mergeTargetId}>
				{#each mergeCandidates.filter((item) => item.id !== mergeSource?.id) as ingredient (ingredient.id)}<option value={ingredient.id}>{ingredient.name}</option>{/each}
			</select>
		</label>
		{#snippet footer()}
			<Button variant="ghost" type="button" disabled={saving} onclick={() => (mergeOpen = false)}>{$t(ACTION_LABELS.cancel)}</Button>
			<Button variant="danger" type="button" disabled={saving || mergeTargetId === null} onclick={() => (confirmMergeOpen = true)}>{$t('Review merge')}</Button>
		{/snippet}
	</Modal>
	<ConfirmModal bind:open={confirmMergeOpen} title={$t('Merge ingredients?')} message={`${recipeImpact(mergeSource)} ${$t('All recipe, shopping and pantry references will use the selected ingredient name. This cannot be undone.')}`} confirmLabel={ACTION_LABELS.merge} busy={saving} onConfirm={mergeIngredients} />
{/if}

{#if deleting}
	<ConfirmModal bind:open={confirmDeleteOpen} title={$t('Delete ingredient?')} message={`${recipeImpact(deleting)} ${$t('Delete {name} from the catalog?', { name: deleting.name })}`} confirmLabel={ACTION_LABELS.delete} busy={saving} onConfirm={deleteIngredient} />
{/if}
