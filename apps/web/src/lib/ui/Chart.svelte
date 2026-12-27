<script lang="ts">
	import { onMount, tick } from 'svelte';
	import { numberLocale, t } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import Disclosure from './Disclosure.svelte';
	import * as Table from '#lib/components/ui/table/index.js';
	import { createChartGeometry, splitLineSegments, thinLabelIndexes, type ChartValue } from './chart-geometry';

	export type ChartArea = 'today' | 'household' | 'kitchen' | 'home-mobility' | 'data' | 'electricity' | 'gas' | 'water';
	export type ChartKind = 'bar' | 'line';
	export type ChartPoint = { label: string; value: ChartValue };
	export type ChartSecondarySeries = { label: string; values: readonly ChartValue[] };

	let {
		title,
		points,
		unit = '',
		area = 'data',
		kind = 'line',
		seriesLabel,
		secondary,
		formatValue = formatNumber,
		summary,
		class: className = ''
	}: {
		title: string;
		points: readonly ChartPoint[];
		unit?: string;
		area?: ChartArea;
		kind?: ChartKind;
		seriesLabel?: string;
		secondary?: ChartSecondarySeries;
		formatValue?: (value: number) => string;
		summary?: string;
		class?: string;
	} = $props();

	let width = $state(720);
	let chartRegion: HTMLDivElement;
	let tooltipElement: HTMLDivElement;
	let tooltipVisible = $state(false);
	let tooltipIndex = $state<number | null>(null);
	let tooltipAnchor: SVGElement | null = null;
	let focusedIndex = $state<number | null>(null);
	const componentId = $props.id();
	const tooltipId = `${componentId}-tooltip`;
	const areaColor = $derived(`var(--color-area-${area}, var(--color-accent))`);
	const values = $derived(points.map((point) => point.value));
	const secondaryValues = $derived(secondary ? points.map((_, index) => secondary.values[index] ?? null) : []);
	const geometry = $derived(createChartGeometry(values, width, { secondaryValues }));
	const availableIndexes = $derived(points.flatMap((point, index) =>
		(typeof point.value === 'number' && Number.isFinite(point.value)) ||
		(typeof secondaryValues[index] === 'number' && Number.isFinite(secondaryValues[index])) ? [index] : []
	));
	const firstAvailableIndex = $derived(availableIndexes[0] ?? null);
	const activeIndex = $derived(focusedIndex ?? firstAvailableIndex);
	const latestIndex = $derived(availableIndexes.at(-1) ?? null);
	const latestSecondary = $derived(latestIndex !== null && typeof secondaryValues[latestIndex] === 'number' && Number.isFinite(secondaryValues[latestIndex]));
	const latestValue = $derived(latestIndex === null ? null : latestSecondary ? secondaryValues[latestIndex] : values[latestIndex]);
	const summaryText = $derived(summary ?? (latestValue === null || latestValue === undefined
		? $t('No chart data is available.')
		: $t('Latest value: {value}{unit}.', { value: formatValue(latestValue), unit: unit ? ` ${unit}` : '' })));
	const labelIndexes = $derived(thinLabelIndexes(points.map((point) => point.label), geometry.plot.width, { measure: measureLabel }));
	const unitSuffix = $derived(unit ? ` ${unit}` : '');
	const tickFormatter = $derived(new Intl.NumberFormat($numberLocale, { notation: 'compact', maximumSignificantDigits: 3 }));
	const domainScale = $derived(Math.max(Math.abs(geometry.domain.minimum), Math.abs(geometry.domain.maximum), Number.MIN_VALUE));

	function measureLabel(label: string): number {
		if (typeof document !== 'undefined') {
			const context = document.createElement('canvas').getContext('2d');
			if (context) {
				context.font = '12px system-ui, sans-serif';
				return context.measureText(label).width;
			}
		}
		return Math.max(1, label.length) * 6.5;
	}

	function valueText(value: ChartValue): string {
		return typeof value === 'number' && Number.isFinite(value) ? `${formatValue(value)}${unitSuffix}` : $t('No value');
	}

	function pointText(index: number): string {
		const entries: string[] = [];
		const primaryValue = values[index];
		const additionalValue = secondaryValues[index];
		if (typeof primaryValue === 'number' && Number.isFinite(primaryValue)) {
			entries.push(`${seriesLabel ?? $t('Chart value')}: ${valueText(primaryValue)}`);
		}
		if (secondary && typeof additionalValue === 'number' && Number.isFinite(additionalValue)) {
			entries.push(`${secondary.label}: ${valueText(additionalValue)}`);
		}
		return `${points[index].label}: ${entries.join(' · ')}`;
	}

	function linePath(segment: ReturnType<typeof splitLineSegments>[number]): string {
		return segment.map((point, index) => `${index === 0 ? 'M' : 'L'}${point.x},${point.y}`).join(' ');
	}

	function barPath(x: number, zeroY: number, valueY: number, barWidth: number): string {
		const radius = Math.min(4, barWidth / 2, Math.abs(valueY - zeroY) / 2);
		if (valueY < zeroY) {
			return `M${x},${zeroY} L${x},${valueY + radius} Q${x},${valueY} ${x + radius},${valueY} L${x + barWidth - radius},${valueY} Q${x + barWidth},${valueY} ${x + barWidth},${valueY + radius} L${x + barWidth},${zeroY} Z`;
		}
		return `M${x},${zeroY} L${x + barWidth},${zeroY} L${x + barWidth},${valueY - radius} Q${x + barWidth},${valueY} ${x + barWidth - radius},${valueY} L${x + radius},${valueY} Q${x},${valueY} ${x},${valueY - radius} Z`;
	}

	function latestPointY(): number {
		if (latestIndex === null) return geometry.zeroY;
		return latestSecondary
			? geometry.secondaryPoints[latestIndex]?.y ?? geometry.zeroY
			: geometry.points[latestIndex]?.y ?? geometry.zeroY;
	}

	function latestPointX(): number {
		return latestIndex === null ? geometry.plot.left : geometry.points[latestIndex]?.x ?? geometry.plot.left;
	}

	function latestAnchor(): 'start' | 'middle' | 'end' {
		if (latestIndex === null || points.length < 2) return 'middle';
		if (latestIndex === 0) return 'start';
		if (latestIndex === points.length - 1) return 'end';
		return 'middle';
	}

	function positionTooltip(): void {
		if (!tooltipVisible || !tooltipAnchor || !chartRegion || !tooltipElement) return;
		const containerRect = chartRegion.getBoundingClientRect();
		const anchorRect = tooltipAnchor.getBoundingClientRect();
		const tipRect = tooltipElement.getBoundingClientRect();
		const maxLeft = Math.max(4, containerRect.width - tipRect.width - 4);
		const maxTop = Math.max(4, containerRect.height - tipRect.height - 4);
		const left = anchorRect.left + anchorRect.width / 2 - containerRect.left - tipRect.width / 2;
		let top = anchorRect.top - containerRect.top - tipRect.height - 8;
		if (top < 4) top = anchorRect.bottom - containerRect.top + 8;
		tooltipElement.style.left = `${Math.max(4, Math.min(maxLeft, left))}px`;
		tooltipElement.style.top = `${Math.max(4, Math.min(maxTop, top))}px`;
	}

	async function showTooltip(index: number, anchor: SVGElement): Promise<void> {
		tooltipIndex = index;
		tooltipAnchor = anchor;
		tooltipVisible = true;
		await tick();
		positionTooltip();
	}

	function hideTooltip(): void {
		tooltipVisible = false;
		tooltipIndex = null;
		tooltipAnchor = null;
	}

	function navigatePoint(event: KeyboardEvent, index: number): void {
		if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) {
			if (event.key === 'Escape') hideTooltip();
			return;
		}
		event.preventDefault();
		const direction = event.key === 'ArrowLeft' || event.key === 'ArrowUp' ? -1 : 1;
		const current = availableIndexes.indexOf(index);
		const next = availableIndexes[Math.max(0, Math.min(availableIndexes.length - 1, current + direction))];
		if (next === undefined) return;
		focusedIndex = next;
		const target = chartRegion.querySelector<SVGGElement>(`[data-chart-point="${next}"]`);
		target?.focus();
	}

	onMount(() => {
		const updateWidth = () => {
			if (chartRegion) width = Math.max(220, chartRegion.clientWidth);
		};
		updateWidth();
		const observer = new ResizeObserver(updateWidth);
		observer.observe(chartRegion);
		return () => observer.disconnect();
	});
</script>

<figure class="chart-figure min-w-0 {className}" style={`--chart-color: ${areaColor}`}>
	<figcaption class="text-sm font-semibold text-ink">{title}</figcaption>
	<p class="mt-1 text-sm leading-5 text-ink-muted">{summaryText}</p>
	{#if secondary}
		<div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-ink-muted" role="group" aria-label={$t('Chart series')}>
			<span class="inline-flex items-center gap-2">
				{#if kind === 'bar'}<span class="size-3 rounded-sm bg-[var(--chart-color)]" aria-hidden="true"></span>{:else}<span class="size-2.5 rounded-full bg-[var(--chart-color)]" aria-hidden="true"></span>{/if}
				{seriesLabel ?? $t('Chart value')}
			</span>
			<span class="inline-flex items-center gap-2">
				<span class="w-6 border-t-2 border-dashed border-ink-muted" aria-hidden="true"></span>{secondary.label}
			</span>
		</div>
	{/if}
	<div class="chart-region relative mt-3 min-w-0" bind:this={chartRegion}>
		{#if availableIndexes.length === 0}
			<p class="rounded-lg border border-line px-3 py-4 text-sm text-ink-muted" role="status">{$t('No chart data is available.')}</p>
		{:else}
			<svg
				class="block h-[248px] w-full overflow-visible"
				width={geometry.width}
				height={geometry.height}
				viewBox={`0 0 ${geometry.width} ${geometry.height}`}
				role="group"
				aria-label={`${title}. ${summaryText}`}
			>
				{#if unit}<text x={geometry.plot.left} y="18" class="chart-unit">{unit}</text>{/if}
				{#each geometry.domain.ticks as tick, index (index)}
					{@const minRatio = geometry.domain.minimum / domainScale}
					{@const maxRatio = geometry.domain.maximum / domainScale}
					{@const tickRatio = tick / domainScale}
					{@const y = geometry.plot.bottom - ((tickRatio - minRatio) / (maxRatio - minRatio)) * geometry.plot.height}
					<line
						x1={geometry.plot.left}
						x2={geometry.plot.right}
						y1={y}
						y2={y}
						class={Math.abs(tick) < Math.abs(geometry.domain.step) * 1e-12 ? 'chart-zero-line' : 'chart-grid-line'}
					/>
					<text x={geometry.plot.left - 8} y={y + 4} text-anchor="end" class="chart-axis-label">{tickFormatter.format(tick)}</text>
				{/each}
				{#if kind === 'bar'}
					{#each points as point, index (index)}
						{@const value = point.value}
						{@const valueY = geometry.points[index]?.y}
						{@const slot = points.length < 2 ? geometry.plot.width : (geometry.plot.width - 20) / (points.length - 1)}
						{@const barWidth = Math.max(2, Math.min(36, slot * 0.68))}
						{#if typeof value === 'number' && Number.isFinite(value) && valueY !== null && valueY !== undefined}
							<path d={barPath(geometry.points[index].x - barWidth / 2, geometry.zeroY, valueY, barWidth)} class="chart-bar" />
						{/if}
					{/each}
				{:else}
					{#each splitLineSegments(geometry.points) as segment, segmentIndex (segmentIndex)}
						{#if segment.length > 1}<path d={linePath(segment)} class="chart-line" />{/if}
					{/each}
					{#each geometry.points as point, index (index)}
						{#if point.y !== null}<circle cx={point.x} cy={point.y} r={index === latestIndex && !latestSecondary ? 5 : 3.5} class="chart-dot" />{/if}
					{/each}
				{/if}
				{#if secondary}
					{#each splitLineSegments(geometry.secondaryPoints) as segment, segmentIndex (segmentIndex)}
						{#if segment.length > 1}<path d={linePath(segment)} class="chart-secondary-line" />{/if}
					{/each}
					{#each geometry.secondaryPoints as point, index (index)}
						{#if point.y !== null}<circle cx={point.x} cy={point.y} r={index === latestIndex && latestSecondary ? 5 : 3.5} class="chart-secondary-dot" />{/if}
					{/each}
				{/if}
				{#if latestIndex !== null && latestValue !== null}
					<text x={latestPointX()} y={Math.max(31, latestPointY() - 10)} text-anchor={latestAnchor()} class="chart-latest-label">{formatValue(latestValue)}</text>
				{/if}
				{#each labelIndexes as index (index)}
					{@const point = geometry.points[index]}
					<text x={point?.x ?? geometry.plot.left} y={geometry.height - 10} text-anchor="middle" class="chart-axis-label">{points[index].label}</text>
				{/each}
				{#each points as point, index (index)}
					{@const value = point.value}
					{@const secondaryValue = secondaryValues[index]}
					{#if (typeof value === 'number' && Number.isFinite(value)) || (typeof secondaryValue === 'number' && Number.isFinite(secondaryValue))}
						{@const anchorPoint = geometry.points[index]}
						<g
							class="chart-point"
							role="img"
							aria-label={pointText(index)}
							aria-describedby={tooltipId}
							tabindex={activeIndex === index ? 0 : -1}
							data-chart-point={index}
							onpointerenter={(event) => void showTooltip(index, event.currentTarget)}
							onpointerleave={(event) => { if (event.pointerType !== 'touch') hideTooltip(); }}
							onpointerdown={(event) => { if (event.pointerType === 'touch') void showTooltip(index, event.currentTarget); }}
							onfocus={(event) => { focusedIndex = index; void showTooltip(index, event.currentTarget); }}
							onblur={hideTooltip}
							onkeydown={(event) => navigatePoint(event, index)}
						>
							<circle cx={anchorPoint.x} cy={anchorPoint.y ?? geometry.zeroY} r="12" fill="transparent" />
							<circle cx={anchorPoint.x} cy={anchorPoint.y ?? geometry.zeroY} r="10" class="chart-focus-ring" />
						</g>
					{/if}
				{/each}
			</svg>
		{/if}
		{#if tooltipVisible && tooltipIndex !== null}
			<div bind:this={tooltipElement} id={tooltipId} class="chart-tooltip" role="tooltip">{pointText(tooltipIndex)}</div>
		{:else}
			<div bind:this={tooltipElement} id={tooltipId} class="chart-tooltip" role="tooltip" hidden></div>
		{/if}
	</div>
	<Disclosure summary="Show chart data" hint={$t('Data points: {count}', { count: points.length })} defaultOpen={false} class="mt-3">
		<Table.Root class="mt-2 text-left text-sm">
			<Table.Caption class="text-left text-xs text-ink-muted">{$t('Chart data')}</Table.Caption>
			<Table.Header class="border-b border-line">
				<Table.Row variant="plain">
					<Table.Head scope="col" class="px-2 py-2 text-xs font-semibold text-ink-muted">{$t('Period')}</Table.Head>
					<Table.Head scope="col" class="px-2 py-2 text-right text-xs font-semibold text-ink-muted">{seriesLabel ?? $t('Chart value')}</Table.Head>
					{#if secondary}<Table.Head scope="col" class="px-2 py-2 text-right text-xs font-semibold text-ink-muted">{secondary.label}</Table.Head>{/if}
				</Table.Row>
			</Table.Header>
			<Table.Body class="divide-y divide-line">
				{#if points.length === 0}
					<Table.Row variant="plain"><Table.Cell colspan={secondary ? 3 : 2} class="px-2 py-3 text-ink-muted">{$t('No chart data is available.')}</Table.Cell></Table.Row>
				{:else}
					{#each points as point, index (index)}
						<Table.Row variant="plain">
							<Table.Head scope="row" class="px-2 py-2 text-left font-normal text-ink-secondary">{point.label}</Table.Head>
							<Table.Cell class="px-2 py-2 text-right tabular-nums text-ink-secondary">{valueText(point.value)}</Table.Cell>
							{#if secondary}<Table.Cell class="px-2 py-2 text-right tabular-nums text-ink-secondary">{valueText(secondaryValues[index] ?? null)}</Table.Cell>{/if}
						</Table.Row>
					{/each}
				{/if}
			</Table.Body>
		</Table.Root>
	</Disclosure>
</figure>

<style>
	.chart-unit,
	.chart-axis-label {
		fill: var(--color-ink-muted);
		font-family: var(--font-sans, system-ui, sans-serif);
		font-size: 12px;
		font-variant-numeric: tabular-nums;
	}

	.chart-unit {
		font-weight: 500;
	}

	.chart-grid-line {
		stroke: var(--color-line);
		stroke-width: 1;
	}

	.chart-zero-line {
		stroke: var(--color-ink-muted);
		stroke-width: 1.5;
	}

	.chart-bar {
		fill: var(--chart-color);
	}

	.chart-line {
		fill: none;
		stroke: var(--chart-color);
		stroke-width: 2;
		stroke-linecap: round;
		stroke-linejoin: round;
	}

	.chart-dot {
		fill: var(--chart-color);
		stroke: var(--color-page);
		stroke-width: 1;
	}

	.chart-secondary-line {
		fill: none;
		stroke: var(--color-ink-muted);
		stroke-width: 2;
		stroke-dasharray: 5 4;
		stroke-linecap: round;
		stroke-linejoin: round;
	}

	.chart-secondary-dot {
		fill: var(--color-page);
		stroke: var(--color-ink-muted);
		stroke-width: 2;
	}

	.chart-latest-label {
		fill: var(--color-ink);
		font-family: var(--font-sans, system-ui, sans-serif);
		font-size: 11px;
		font-weight: 600;
		font-variant-numeric: tabular-nums;
	}

	.chart-focus-ring {
		fill: transparent;
		stroke: transparent;
		stroke-width: 2;
	}

	.chart-point:focus-visible {
		outline: none;
	}

	.chart-point:focus-visible .chart-focus-ring {
		stroke: var(--color-ink);
	}

	.chart-tooltip {
		position: absolute;
		z-index: 10;
		max-width: min(16rem, calc(100% - 8px));
		padding: 0.5rem 0.75rem;
		border: 1px solid var(--color-line);
		border-radius: 0.5rem;
		background: var(--popover);
		color: var(--popover-foreground);
		box-shadow: 0 4px 12px rgb(0 0 0 / 0.12);
		font-size: 0.8125rem;
		line-height: 1.35;
		pointer-events: none;
	}

	.chart-tooltip[hidden] {
		display: none;
	}

	@media (forced-colors: active) {
		.chart-grid-line {
			stroke: GrayText;
		}

		.chart-zero-line,
		.chart-line,
		.chart-bar {
			stroke: CanvasText;
			fill: CanvasText;
		}

		.chart-dot {
			fill: Canvas;
			stroke: CanvasText;
		}

		.chart-secondary-line,
		.chart-secondary-dot {
			stroke: CanvasText;
		}

		.chart-secondary-dot {
			fill: Canvas;
		}

		.chart-latest-label,
		.chart-axis-label,
		.chart-unit {
			fill: CanvasText;
		}

		.chart-point:focus-visible .chart-focus-ring {
			stroke: Highlight;
		}
	}
</style>
