<script lang="ts">
	import type { Snippet } from 'svelte';
	import PageHeader from './PageHeader.svelte';
	import { t } from '#lib/i18n';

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
</script>

<PageHeader class={className} {actions}>
	{#if area}<p class="text-xs font-semibold text-accent-ink">{$t(area)}</p>{:else if eyebrow}<p class="text-xs font-semibold text-accent-ink">{$t(eyebrow)}</p>{/if}
	<h1 class="page-title">{translateTitle ? $t(title) : title}</h1>
	{#if details}{@render details()}{/if}
	{#if description}<p class="mt-2 max-w-2xl text-[0.9375rem] leading-6 text-ink-secondary">{$t(description)}</p>{/if}
</PageHeader>
