<script lang="ts">
	import type { Snippet } from 'svelte';

	let {
		id,
		label,
		description,
		controlFullWidth = false,
		controlBelow = false,
		class: className = '',
		leading,
		details,
		children
	}: {
		id?: string;
		label: string;
		description?: string;
		controlFullWidth?: boolean;
		controlBelow?: boolean;
		class?: string;
		leading?: Snippet;
		details?: Snippet;
		children: Snippet;
	} = $props();
</script>

<div class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-4 py-4 sm:px-5 sm:gap-x-8 {className}">
	<div class="flex min-w-0 items-center gap-3">
		{#if leading}<div class="shrink-0">{@render leading()}</div>{/if}
		<div class="min-w-0">
			<p id={id} class="text-sm font-medium text-ink">{label}</p>
			{#if description}<p class="mt-1 hyphens-auto break-words text-sm leading-5 text-ink-muted">{description}</p>{/if}
			{#if details}<div class="mt-2 space-y-1 text-xs leading-5 text-ink-muted">{@render details()}</div>{/if}
		</div>
	</div>
	<div class={controlBelow ? 'col-span-2 row-start-2 w-full min-w-0' : controlFullWidth ? 'col-span-2 row-start-2 w-full min-w-0 sm:col-span-1 sm:row-start-auto sm:w-64 sm:justify-self-end' : 'min-w-0 justify-self-end'}>
		{@render children()}
	</div>
</div>
