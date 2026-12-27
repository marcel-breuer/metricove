<script lang="ts">
	import { onMount, tick } from 'svelte';
	import { numberLocale, t } from '#lib/i18n';
	import { formatNumber } from '#lib/number-format';
	import Disclosure from './Disclosure.svelte';
	import * as Table from '#lib/components/ui/table/index.js';
	import { createChartGeometry, splitLineSegments, thinLabelIndexes, type ChartValue } from './chart-geometry';

	export type ChartArea = 'today' | 'household' | 'kitchen' | 'home-mobility' | 'data' | 'electricity' | 'gas' | 'water';
	export type ChartKind = 'bar' | 'line';
	/** `axisLabel` is a shorter form for the axis; tooltip and table always use `label`. */
	export type ChartPoint = { label: string; axisLabel?: string; value: ChartValue };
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
	let labelFontScale = $state(1);
	let chartRegion = $state<HTMLDivElement>();
	let tooltipElement = $state<HTMLDivElement>();
	let tooltipVisible = $state(false);
	let tooltipIndex = $state<number | null>(null);
	let focusedIndex = $state<number | null>(null);
	const componentId = $props.id();
	const tooltipId = `${componentId}-tooltip`;
	const areaColor = $derived(`var(--color-area-${area})`);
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
	const unitSuffix = $derived(unit ? ` ${unit}` : '');
	const tickFormatter = $derived(new Intl.NumberFormat($numberLocale, { notation: 'compact', maximumSignificantDigits: 3 }));
	const domainScale = $derived(Math.max(Math.abs(geometry.domain.minimum), Math.abs(geometry.domain.maximum), Number.MIN_VALUE));
	const axisItems = $derived(geometry.domain.ticks.map((tick, index) => {
		const minimum = geometry.domain.minimum / domainScale;
		const maximum = geometry.domain.maximum / domainScale;
		const ratio = tick / domainScale;
		return { index, tick, y: geometry.plot.bottom - ((ratio - minimum) / (maximum - minimum)) * geometry.plot.height };
	}));
	const slotWidth = $derived(points.length < 2 ? geometry.plot.width : geometry.points[1].x - geometry.points[0].x);
	const barItems = $derived(points.map((point, index) => {
		return {
			index,
			value: point.value,
			x: geometry.points[index]?.x ?? geometry.plot.left,
			valueY: geometry.points[index]?.y ?? null,
			barWidth: Math.max(2, Math.min(36, slotWidth * 0.68))
		};
	}));
	/** The whole column reacts, so values are easy to reach by touch. Columns end at the chart edge. */
	const hitWidth = $derived(Math.max(8, slotWidth));
	const labelItems = $derived.by(() => {
		labelFontScale;
		const labels = points.map((point) => point.axisLabel ?? point.label);
		return thinLabelIndexes(labels, slotWidth * Math.max(1, points.length - 1), { measure: measureLabel }).map((index) => {
			const half = measureLabel(labels[index]) / 2;
			const x = geometry.points[index]?.x ?? geometry.plot.left;
			return { index, x: Math.max(half, Math.min(geometry.width - half, x)), label: labels[index] };
		});
	});
	const primarySegments = $derived(splitLineSegments(geometry.points));
	const secondarySegments = $derived(splitLineSegments(geometry.secondaryPoints));
	const focusPoints = $derived(availableIndexes.map((index) => {
		const x = geometry.points[index]?.x ?? geometry.secondaryPoints[index]?.x ?? geometry.plot.left;
		const left = Math.max(0, x - hitWidth / 2);
		return {
			index,
			x,
			left,
			width: Math.min(geometry.width, x + hitWidth / 2) - left,
			y: (typeof values[index] === 'number' && Number.isFinite(values[index])
				? geometry.points[index]?.y
				: geometry.secondaryPoints[index]?.y) ?? geometry.zeroY,
			label: pointText(index)
		};
	}));

	function measureLabel(label: string): number {
		if (typeof document !== 'undefined') {
			const context = document.createElement('canvas').getContext('2d');
			if (context) {
				context.font = `${12 * labelFontScale}px system-ui, sans-serif`;
				return context.measureText(label).width;
			}
		}
		return Math.max(1, label.length) * 6.5 * labelFontScale;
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

	function positionTooltip(): void {
		if (!tooltipVisible || !chartRegion || !tooltipElement) return;
		const containerRect = chartRegion.getBoundingClientRect();
		const point = focusPoints.find((item) => item.index === tooltipIndex);
		if (!point) return;
		const pointX = (point.x / geometry.width) * containerRect.width;
		const tipRect = tooltipElement.getBoundingClientRect();
		const maxLeft = Math.max(4, containerRect.width - tipRect.width - 4);
		const maxTop = Math.max(4, containerRect.height - tipRect.height - 4);
		const left = pointX - tipRect.width / 2;
		let top = point.y - tipRect.height - 16;
		if (top < 4) top = point.y + 16;
		tooltipElement.style.left = `${Math.max(4, Math.min(maxLeft, left))}px`;
		tooltipElement.style.top = `${Math.max(4, Math.min(maxTop, top))}px`;
	}

	async function showTooltip(index: number): Promise<void> {
		tooltipIndex = index;
		tooltipVisible = true;
		await tick();
		positionTooltip();
	}

	function hideTooltip(): void {
		tooltipVisible = false;
		tooltipIndex = null;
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
		const target = chartRegion?.querySelector<HTMLButtonElement>(`[data-chart-point="${next}"]`);
		target?.focus();
	}

	onMount(() => {
		if (!chartRegion) return;
		const updateWidth = () => {
			if (chartRegion) width = Math.max(120, chartRegion.clientWidth);
			const rootSize = Number.parseFloat(getComputedStyle(document.documentElement).fontSize);
			if (Number.isFinite(rootSize) && rootSize > 0) labelFontScale = rootSize / 16;
		};
		updateWidth();
		const observer = new ResizeObserver(updateWidth);
		observer.observe(chartRegion);
		const rootObserver = new MutationObserver(updateWidth);
		rootObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class', 'style'] });
		window.addEventListener('resize', updateWidth);
		return () => {
			observer.disconnect();
			rootObserver.disconnect();
			window.removeEventListener('resize', updateWidth);
		};
	});
</script>

<figure class="chart-figure min-w-0 {className}" style={`--chart-color: ${areaColor}`}>
	<figcaption class="text-sm font-semibold text-ink">{title}</figcaption>
	{#if summary}
		<p class="chart-summary mt-1 text-sm leading-5 text-ink-muted">{summary}</p>
	{:else if latestValue !== null && latestValue !== undefined}
		<p class="chart-summary mt-1 text-sm leading-5 text-ink-muted">{$t('Latest value:')} <span class="font-semibold tabular-nums text-ink">{formatValue(latestValue)}{unitSuffix}</span></p>
	{:else}
		<p class="mt-1 text-sm leading-5 text-ink-muted" role="status">{$t('No chart data is available.')}</p>
	{/if}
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
			<div class="h-1" aria-hidden="true"></div>
		{:else}
			<svg
				class="block h-[248px] w-full overflow-visible"
				width={geometry.width}
				height={geometry.height}
				viewBox={`0 0 ${geometry.width} ${geometry.height}`}
				aria-hidden="true"
				focusable="false"
			>
				{#if unit}<text x={geometry.plot.left} y="18" class="chart-unit">{unit}</text>{/if}
				{#each axisItems as axis (axis.index)}
					<line
						x1={geometry.plot.left}
						x2={geometry.plot.right}
						y1={axis.y}
						y2={axis.y}
						class={Math.abs(axis.tick) < Math.abs(geometry.domain.step) * 1e-12 ? 'chart-zero-line' : 'chart-grid-line'}
					/>
					<text x={geometry.plot.left - 8} y={axis.y + 4} text-anchor="end" class="chart-axis-label">{tickFormatter.format(axis.tick)}</text>
				{/each}
				{#if kind === 'bar'}
					{#each barItems as item (item.index)}
						{#if typeof item.value === 'number' && Number.isFinite(item.value) && item.valueY !== null}
							<path d={barPath(item.x - item.barWidth / 2, geometry.zeroY, item.valueY, item.barWidth)} class={item.index === latestIndex ? 'chart-bar chart-bar-latest' : 'chart-bar'} />
						{/if}
					{/each}
				{:else}
					{#each primarySegments as segment, segmentIndex (segmentIndex)}
						{#if segment.length > 1}<path d={linePath(segment)} class="chart-line" />{/if}
					{/each}
					{#each geometry.points as point, index (index)}
						{#if point.y !== null}<circle cx={point.x} cy={point.y} r={index === latestIndex && !latestSecondary ? 5 : 3.5} class="chart-dot" />{/if}
					{/each}
				{/if}
				{#if secondary}
					{#each secondarySegments as segment, segmentIndex (segmentIndex)}
						{#if segment.length > 1}<path d={linePath(segment)} class="chart-secondary-line" />{/if}
					{/each}
					{#each geometry.secondaryPoints as point, index (index)}
						{#if point.y !== null}<circle cx={point.x} cy={point.y} r={index === latestIndex && latestSecondary ? 5 : 3.5} class="chart-secondary-dot" />{/if}
					{/each}
				{/if}
				{#each labelItems as item (item.index)}
					<text x={item.x} y={geometry.height - 10} text-anchor="middle" class="chart-axis-label">{item.label}</text>
				{/each}
			</svg>
			<div class="chart-point-layer absolute inset-0 pointer-events-none">
				{#each focusPoints as point (point.index)}
					<button
						type="button"
						class="chart-hit"
						style={`left: ${point.left / geometry.width * 100}%; width: ${point.width / geometry.width * 100}%; --point-x: ${(point.x - point.left) / point.width * 100}%; --point-y: ${point.y}px`}
						aria-label={point.label}
						aria-describedby={tooltipId}
						aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown"
						tabindex={activeIndex === point.index ? 0 : -1}
						data-chart-point={point.index}
						onpointerenter={() => void showTooltip(point.index)}
						onpointerleave={(event) => { if (event.pointerType !== 'touch') hideTooltip(); }}
						onpointerdown={(event) => { if (event.pointerType === 'touch') void showTooltip(point.index); }}
						onfocus={() => { focusedIndex = point.index; void showTooltip(point.index); }}
						onblur={hideTooltip}
						onkeydown={(event) => navigatePoint(event, point.index)}
					></button>
				{/each}
			</div>
		{/if}
		{#if tooltipVisible && tooltipIndex !== null}
			<div bind:this={tooltipElement} id={tooltipId} class="chart-tooltip" role="tooltip">{pointText(tooltipIndex)}</div>
		{:else}
			<div bind:this={tooltipElement} id={tooltipId} class="chart-tooltip" role="tooltip" hidden></div>
		{/if}
	</div>
	<Disclosure summary="Show data table" defaultOpen={false} class="mt-3">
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
	.chart-summary {
		overflow-wrap: anywhere;
	}

	.chart-unit,
	.chart-axis-label {
		fill: var(--color-ink-muted);
		font-family: var(--font-sans, system-ui, sans-serif);
		font-size: 0.75rem;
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
		opacity: 0.75;
	}

	.chart-bar-latest {
		opacity: 1;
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

	.chart-hit {
		position: absolute;
		z-index: 1;
		top: 0;
		height: 100%;
		padding: 0;
		border: 0;
		background: transparent;
		pointer-events: auto;
		cursor: crosshair;
	}

	.chart-hit::after {
		position: absolute;
		top: calc(var(--point-y) - 10px);
		left: calc(var(--point-x) - 10px);
		width: 20px;
		height: 20px;
		border: 2px solid var(--color-ink);
		border-radius: 50%;
		content: '';
		opacity: 0;
	}

	.chart-hit:focus-visible {
		outline: none;
	}

	.chart-hit:hover::after,
	.chart-hit:focus-visible::after {
		opacity: 1;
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
		}

		.chart-bar {
			fill: CanvasText;
			opacity: 1;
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

		.chart-axis-label,
		.chart-unit {
			fill: CanvasText;
		}

		.chart-hit:focus-visible::after {
			border-color: Highlight;
		}
	}
</style>
