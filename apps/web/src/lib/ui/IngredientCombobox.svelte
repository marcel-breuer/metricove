<script lang="ts">
	import { onDestroy } from 'svelte';
	import { Input } from '#lib/components/ui/input/index.js';
	import { apiRequest } from '#lib/api-client';
	import { t } from '#lib/i18n';
	import EmptyState from './EmptyState.svelte';
	import Skeleton from './Skeleton.svelte';
	import { findNearDuplicate, ingredientSearchTerms, normalizeIngredientName, selectedIngredient, typedIngredient, type CatalogIngredient, type IngredientSelection } from '#lib/ingredients';

	let {
		value = $bindable(''),
		ingredientId = $bindable<number | null>(null),
		label,
		placeholder = '',
		required = false,
		maxlength = 180,
		inputRef = $bindable<HTMLInputElement | null>(null),
		class: className = '',
		id
	}: {
		value?: string;
		ingredientId?: number | null;
		label: string;
		placeholder?: string;
		required?: boolean;
		maxlength?: number;
		inputRef?: HTMLInputElement | null;
		class?: string;
		id?: string;
	} = $props();
	const generatedId = $props.id();
	const inputId = $derived(id ?? generatedId);

	let results = $state<CatalogIngredient[]>([]);
	let open = $state(false);
	let loading = $state(false);
	let activeIndex = $state(0);
	let searchTimer: ReturnType<typeof setTimeout> | undefined;
	let requestVersion = 0;
	const listboxId = $derived(`${inputId}-options`);
	const nearDuplicate = $derived(findNearDuplicate(value, results));
	const normalizedMatch = $derived(results.some((item) => normalizeIngredientName(item.name) === normalizeIngredientName(value)));
	const canCreate = $derived(value.trim().length > 0 && !normalizedMatch);
	const optionCount = $derived(results.length + (canCreate ? 1 : 0));

	onDestroy(() => {
		if (searchTimer) clearTimeout(searchTimer);
	});

	function scheduleSearch(query: string): void {
		if (searchTimer) clearTimeout(searchTimer);
		const version = ++requestVersion;
		open = query.trim().length > 0;
		activeIndex = 0;
		if (!query.trim()) {
			results = [];
			loading = false;
			return;
		}
		results = [];
		loading = true;
		searchTimer = setTimeout(() => void search(query.trim(), version), 250);
	}

	async function search(query: string, version: number): Promise<void> {
		try {
			const responses = await Promise.all(ingredientSearchTerms(query).map((term) => {
				const params = new URLSearchParams({ q: term, limit: '8' });
				return apiRequest<{ ingredients?: CatalogIngredient[] }>(`/api/ingredients?${params}`);
			}));
			if (version !== requestVersion) return;
			results = [...new Map(responses.flatMap((response) => response.ingredients ?? []).map((ingredient) => [ingredient.id, ingredient])).values()];
		} catch {
			// Free-text entry remains available when the catalog cannot be reached.
			if (version === requestVersion) results = [];
		} finally {
			if (version === requestVersion) loading = false;
		}
	}

	function applySelection(selection: IngredientSelection): void {
		if (searchTimer) clearTimeout(searchTimer);
		requestVersion++;
		value = selection.name;
		ingredientId = selection.ingredientId;
		open = false;
	}

	function selectResult(ingredient: CatalogIngredient): void {
		applySelection(selectedIngredient(ingredient));
	}

	function selectTypedValue(): void {
		applySelection(typedIngredient(value.trim()));
	}

	function onInput(event: Event): void {
		value = (event.currentTarget as HTMLInputElement).value;
		ingredientId = null;
		scheduleSearch(value);
	}

	function onKeydown(event: KeyboardEvent): void {
		if (event.key === 'ArrowDown' && optionCount > 0) {
			event.preventDefault();
			open = true;
			activeIndex = (activeIndex + 1) % optionCount;
		} else if (event.key === 'ArrowUp' && optionCount > 0) {
			event.preventDefault();
			open = true;
			activeIndex = (activeIndex + optionCount - 1) % optionCount;
		} else if (event.key === 'Enter' && open && optionCount > 0) {
			event.preventDefault();
			if (activeIndex < results.length) selectResult(results[activeIndex]);
			else selectTypedValue();
		} else if (event.key === 'Escape' && open) {
			// Close only the suggestions, not the surrounding dialog.
			event.preventDefault();
			event.stopPropagation();
			open = false;
		}
	}
</script>

<div class="relative min-w-0 {className}">
	<Input
		id={inputId}
		variant="soft"
		bind:ref={inputRef}
		{value}
		oninput={onInput}
		onfocus={() => scheduleSearch(value)}
		onkeydown={onKeydown}
		onblur={() => setTimeout(() => (open = false), 120)}
		role="combobox"
		aria-autocomplete="list"
		aria-expanded={open}
		aria-controls={open ? listboxId : undefined}
		aria-activedescendant={open && optionCount ? `${listboxId}-${activeIndex}` : undefined}
		aria-label={label}
		autocomplete="off"
		{required}
		{maxlength}
		{placeholder}
	/>
	{#if open}
		<div id={listboxId} role="listbox" aria-label={$t('Ingredient suggestions')} class="absolute z-40 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-line-strong bg-surface p-1 shadow-lg">
			{#if loading}<Skeleton variant="line" label={$t('Searching ingredients…')} class="px-3 py-2" />{/if}
			{#each results as ingredient, index (ingredient.id)}
				<button
					type="button"
					id="{listboxId}-{index}"
					role="option"
					tabindex="-1"
					aria-selected={activeIndex === index}
					onmousedown={(event) => event.preventDefault()}
					onclick={() => selectResult(ingredient)}
					class="w-full cursor-pointer rounded-lg px-3 py-2 text-left text-sm text-ink {activeIndex === index ? 'bg-accent/10' : 'hover:bg-surface-subtle'}"
				>
					{ingredient.name}
				</button>
			{/each}
			{#if canCreate}
				<button
					type="button"
					id="{listboxId}-{results.length}"
					role="option"
					tabindex="-1"
					aria-selected={activeIndex === results.length}
					onmousedown={(event) => event.preventDefault()}
					onclick={selectTypedValue}
					class="w-full cursor-pointer rounded-lg px-3 py-2 text-left text-sm font-medium text-accent-ink {activeIndex === results.length ? 'bg-accent/10' : 'hover:bg-surface-subtle'}"
				>
					{$t('Create “{name}”', { name: value.trim() })}
				</button>
			{/if}
			{#if results.length === 0 && !canCreate && !loading}<EmptyState variant="compact" title={$t('No ingredients found.')} class="px-3 py-2" />{/if}
		</div>
	{/if}
	{#if nearDuplicate && canCreate}
		<p class="mt-1 text-xs text-warning" role="status">{$t('Similar ingredient already exists: {name}.', { name: nearDuplicate.name })}</p>
	{/if}
</div>
