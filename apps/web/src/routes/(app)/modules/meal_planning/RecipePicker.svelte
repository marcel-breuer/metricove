<script lang="ts">
	import * as Command from '#lib/components/ui/command/index.js';
	import Button from '#lib/ui/Button.svelte';
	import Star from '@lucide/svelte/icons/star';
	import { t } from '#lib/i18n';
	import type { Recipe } from '#lib/recipes';
	import { filterRecipes } from './recipe-filter';

	let {
		recipes,
		selectedId = $bindable(''),
		loading = false
	}: { recipes: Recipe[]; selectedId?: string; loading?: boolean } = $props();
	let query = $state('');
	const filtered = $derived(filterRecipes(recipes, query));
	const selected = $derived(recipes.find((recipe) => String(recipe.id) === selectedId));
</script>

<div class="recipe-picker min-w-0 overflow-hidden rounded-xl border border-line bg-page">
	{#if selected}
		<div class="flex min-h-14 items-center gap-3 border-b border-line px-3 py-2">
			<span class="min-w-0 flex-1 truncate text-sm font-medium text-ink">{selected.title}</span>
			<Button type="button" variant="ghost" size="small" class="min-h-11 shrink-0" onclick={() => (selectedId = '')}>{$t('Clear selection')}</Button>
		</div>
	{/if}
	<Command.Root shouldFilter={false} class="min-w-0 rounded-none! p-0">
		<Command.Input bind:value={query} aria-label={$t('Search recipes')} placeholder={$t('Search recipes')} onkeydown={(event) => { if (event.key === 'Enter') event.preventDefault(); }} class="box-border! h-full! min-h-0! w-0! rounded-none! border-0! bg-transparent! px-0! py-0! shadow-none! focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-accent-ink" />
		<Command.List aria-label={$t('Recipe choices')} class="max-h-64 overflow-y-auto p-1">
			{#if loading}
				<Command.Loading class="px-3 py-4 text-sm text-ink-muted">{$t('Loading recipes')}</Command.Loading>
			{:else if recipes.length === 0}
				<Command.Empty class="px-3 py-4 text-sm text-ink-muted">{$t('No recipes available')}</Command.Empty>
			{:else if filtered.length === 0}
				<Command.Empty class="px-3 py-4 text-sm text-ink-muted">{$t('No recipes match your search')}</Command.Empty>
			{:else}
				<Command.Group>
					{#each filtered as recipe (recipe.id)}
						<Command.Item value={String(recipe.id)} data-checked={String(recipe.id) === selectedId ? 'true' : undefined} onSelect={() => (selectedId = String(recipe.id))} class="min-h-14 gap-3 px-2 py-2 data-selected:bg-surface-subtle">
							{#if recipe.photo_url && !recipe.photo_is_pdf}
								<img src={recipe.photo_url} alt="" loading="lazy" class="size-10 shrink-0 rounded-lg object-cover" />
							{:else}
								<span aria-hidden="true" class="size-10 shrink-0 rounded-lg bg-surface-subtle"></span>
							{/if}
							<span class="min-w-0 flex-1">
								<span class="flex min-w-0 items-center gap-1.5">
									<span class="truncate font-medium">{recipe.title}</span>
									{#if recipe.is_favorite}<span aria-hidden="true" class="shrink-0 text-warning"><Star class="size-4" fill="currentColor" /></span><span class="sr-only">{$t('Favorite')}</span>{/if}
								</span>
								<span class="block truncate text-xs text-ink-muted">{recipe.category ?? $t('Uncategorized')}{#if recipe.preparation_minutes !== null}{' · '}{$t('{count} min', { count: recipe.preparation_minutes })}{/if}</span>
							</span>
						</Command.Item>
					{/each}
				</Command.Group>
			{/if}
		</Command.List>
	</Command.Root>
</div>

<style>
	.recipe-picker :global([data-slot="command-input-wrapper"]) {
		height: 44px;
		padding-block: 0;
	}
</style>
