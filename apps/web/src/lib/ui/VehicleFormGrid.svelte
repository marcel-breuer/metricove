<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from '#lib/utils.js';

	type Props = {
		children: Snippet;
		class?: string;
	};

	let { children, class: className = '' }: Props = $props();
</script>

<div class={cn('grid min-w-0 grid-cols-1 gap-x-4 gap-y-4 sm:grid-cols-2', className)}>
	{@render children()}
</div>
