<script lang="ts">
	import { t } from '#lib/i18n';
	import { cn } from '#lib/utils.js';
	let { variant = 'block', label = 'Loading content', count = 3, class: className = '' }: {
		variant?: 'line' | 'block' | 'list'; label?: string; count?: number; class?: string;
	} = $props();
</script>

<div role="status" aria-busy="true" class={cn('space-y-3', className)}>
	<span class="sr-only">{$t(label)}</span>
	{#if variant === 'line'}<div aria-hidden="true" class="h-4 w-2/3 animate-pulse rounded-md bg-surface-subtle motion-reduce:animate-none"></div>
	{:else if variant === 'list'}
		{#each Array.from({ length: Math.max(1, count) }) as _}
			<div aria-hidden="true" class="flex items-center gap-3"><div class="size-10 shrink-0 animate-pulse rounded-xl bg-surface-subtle motion-reduce:animate-none"></div><div class="flex-1 space-y-2"><div class="h-3 w-1/3 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div><div class="h-3 w-2/3 animate-pulse rounded bg-surface-subtle motion-reduce:animate-none"></div></div></div>
		{/each}
	{:else}<div aria-hidden="true" class="min-h-24 animate-pulse rounded-xl bg-surface-subtle motion-reduce:animate-none"></div>{/if}
</div>
