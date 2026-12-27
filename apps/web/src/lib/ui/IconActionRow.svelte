<script lang="ts">
	import type { Snippet } from 'svelte';
	import type { AreaKey } from '#lib/navigation';
	import IconTile from '#lib/ui/IconTile.svelte';

	let {
		area,
		icon,
		title,
		meta,
		muted = false,
		children
	}: {
		area: AreaKey;
		icon: string;
		title: string;
		meta: string;
		muted?: boolean;
		children?: Snippet;
	} = $props();
</script>

<div class="flex min-w-0 flex-col gap-3 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
	<div class="flex min-w-0 items-center gap-3">
		<IconTile {area} {icon} size="sm" />
		<div class="min-w-0 flex-1">
			<p class="truncate font-medium {muted ? 'text-ink-muted' : 'text-ink'}">{title}</p>
			<p class="mt-0.5 truncate text-xs text-ink-muted">{meta}</p>
		</div>
	</div>
	{#if children}<div class="flex shrink-0 items-center gap-2 pl-12 sm:pl-0">{@render children()}</div>{/if}
</div>
