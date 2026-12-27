<script lang="ts">
	import type { Snippet } from 'svelte';
	import { page } from '$app/state';
	import PageHeader from './PageHeader.svelte';
	import { t } from '#lib/i18n';
	import IconTile from './IconTile.svelte';
	import { areaKeyForLabel, navigationIconForPath } from '#lib/navigation';

	let {
		eyebrow,
		area,
		title,
		translateTitle = true,
		description,
		class: className = '',
		details,
		actions
	}: {
		eyebrow?: string;
		area?: string;
		title: string;
		translateTitle?: boolean;
		description?: string;
		class?: string;
		details?: Snippet;
		actions?: Snippet;
	} = $props();

	const areaKey = $derived(area ? areaKeyForLabel(area) ?? 'data' : undefined);
	const showEyebrow = $derived(Boolean(eyebrow && !areaKeyForLabel(eyebrow) && eyebrow.toLocaleLowerCase() !== title.toLocaleLowerCase()));
</script>

<PageHeader class={className} {actions}>
	{#if showEyebrow}<p class="mb-1 text-xs font-semibold text-accent-ink">{$t(eyebrow!)}</p>{/if}
	<div class="flex min-w-0 items-center gap-3">
		{#if areaKey}<IconTile area={areaKey} icon={navigationIconForPath(page.url.pathname)} size="sm" />{/if}
		<h1 class="page-title min-w-0">{translateTitle ? $t(title) : title}</h1>
	</div>
	{#if details}{@render details()}{/if}
	{#if description}<p class="mt-2 max-w-2xl text-[0.9375rem] leading-6 text-ink-secondary">{$t(description)}</p>{/if}
</PageHeader>
