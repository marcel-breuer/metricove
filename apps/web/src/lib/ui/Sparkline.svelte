<script lang="ts">
	import { createSparklinePoints, splitLineSegments, type ChartValue } from './chart-geometry';
	import type { ChartArea } from './Chart.svelte';

	let { values, area = 'data', label, class: className = '' }: {
		values: readonly ChartValue[];
		area?: ChartArea;
		label?: string;
		class?: string;
	} = $props();

	const points = $derived(createSparklinePoints(values));
	const segments = $derived(splitLineSegments(points));
	const areaColor = $derived(`var(--color-area-${area})`);

	function linePath(segment: ReturnType<typeof splitLineSegments>[number]): string {
		return segment.map((point, index) => `${index === 0 ? 'M' : 'L'}${point.x},${point.y}`).join(' ');
	}
</script>

<svg
	class="block h-7 w-full {className}"
	viewBox="0 0 120 28"
	preserveAspectRatio="none"
	style={`--chart-color: ${areaColor}`}
	role={label ? 'img' : undefined}
	aria-label={label}
	aria-hidden={label ? undefined : 'true'}
>
	{#each segments as segment, index (index)}
		{#if segment.length > 1}<path d={linePath(segment)} class="sparkline-path" />{/if}
		{#if segment.length === 1}<circle cx={segment[0].x} cy={segment[0].y ?? 14} r="2" class="sparkline-dot" />{/if}
	{/each}
</svg>

<style>
	.sparkline-path {
		fill: none;
		stroke: var(--chart-color);
		stroke-width: 2;
		vector-effect: non-scaling-stroke;
		stroke-linecap: round;
		stroke-linejoin: round;
	}

	.sparkline-dot {
		fill: var(--chart-color);
	}

	@media (forced-colors: active) {
		.sparkline-path {
			stroke: CanvasText;
		}

		.sparkline-dot {
			fill: CanvasText;
		}
	}
</style>
