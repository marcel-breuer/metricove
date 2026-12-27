<script lang="ts">
	import type { Snippet } from 'svelte';
	import { cn } from '#lib/utils.js';
	import type { AreaKey } from '#lib/navigation';
	import ModuleIcon from './ModuleIcon.svelte';

	const areaClasses: Record<AreaKey, string> = {
		today: 'bg-area-today-tint text-area-today',
		household: 'bg-area-household-tint text-area-household',
		kitchen: 'bg-area-kitchen-tint text-area-kitchen',
		'home-mobility': 'bg-area-home-mobility-tint text-area-home-mobility',
		data: 'bg-area-data-tint text-area-data'
	};
	const sizes = {
		sm: { tile: 'size-9 rounded-xl', icon: 'size-4' },
		md: { tile: 'size-11 rounded-[14px]', icon: 'size-5' },
		lg: { tile: 'size-14 rounded-2xl', icon: 'size-6' }
	};

	let {
		area,
		icon,
		size = 'md',
		class: className = '',
		children
	}: { area: AreaKey; icon?: string; size?: keyof typeof sizes; class?: string; children?: Snippet } = $props();
</script>

<span aria-hidden="true" class={cn('grid shrink-0 place-items-center', sizes[size].tile, areaClasses[area], className)}>
	{#if icon}
		<ModuleIcon name={icon} class={sizes[size].icon} />
	{:else if children}
		{@render children()}
	{/if}
</span>
