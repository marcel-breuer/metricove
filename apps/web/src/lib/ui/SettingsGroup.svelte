<script lang="ts">
	import type { Snippet } from 'svelte';
	import Panel from './Panel.svelte';

	let {
		id,
		title,
		description,
		tone = 'default',
		class: className = '',
		children
	}: {
		id: string;
		title: string;
		description?: string;
		tone?: 'default' | 'danger';
		class?: string;
		children: Snippet;
	} = $props();
</script>

<section class="min-w-0 {className}" aria-labelledby={id}>
	<h2 id={id} class="text-sm font-semibold {tone === 'danger' ? 'text-danger' : 'text-ink-secondary'}">{title}</h2>
	{#if description}<p class="mt-1 text-sm leading-5 text-ink-muted">{description}</p>{/if}
	<Panel padding="none" class="mt-3 overflow-hidden">
		<div class="divide-y divide-line">{@render children()}</div>
	</Panel>
</section>
