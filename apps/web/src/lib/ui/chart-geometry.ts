export type ChartValue = number | null;

export type ChartGeometryPoint = {
	x: number;
	y: number | null;
};

export type ChartDomain = {
	minimum: number;
	maximum: number;
	step: number;
	ticks: number[];
};

export type ChartGeometry = {
	width: number;
	height: number;
	plot: { left: number; right: number; top: number; bottom: number; width: number; height: number };
	domain: ChartDomain;
	zeroY: number;
	points: ChartGeometryPoint[];
	secondaryPoints: ChartGeometryPoint[];
};

const NICE_STEPS = [1, 2, 2.5, 5, 10] as const;

function finiteValues(values: readonly ChartValue[]): number[] {
	return values.filter((value): value is number => typeof value === 'number' && Number.isFinite(value));
}

function cleanNumber(value: number): number {
	if (Object.is(value, -0)) return 0;
	if (value === 0 || !Number.isFinite(value)) return value;
	return Number(value.toPrecision(14));
}

function niceStep(rough: number): number {
	if (!Number.isFinite(rough) || rough <= 0) return 1;
	const exponent = Math.floor(Math.log10(rough));
	const magnitude = 10 ** exponent;
	const fraction = rough / magnitude;
	const choice = NICE_STEPS.find((step) => fraction <= step) ?? 10;
	return choice * magnitude;
}

function adjacentNiceStep(step: number, direction: 'up' | 'down'): number {
	const exponent = Math.floor(Math.log10(step));
	const magnitude = 10 ** exponent;
	const fraction = step / magnitude;
	const index = NICE_STEPS.findIndex((candidate) => fraction <= candidate + 1e-12);
	if (direction === 'up') {
		const next = index < 0 || index === NICE_STEPS.length - 1 ? 1 : NICE_STEPS[index + 1];
		return index < 0 || index === NICE_STEPS.length - 1 ? magnitude * 10 : next * magnitude;
	}
	const current = index < 0 ? NICE_STEPS.length - 1 : index;
	if (current === 0) return (NICE_STEPS[NICE_STEPS.length - 1] / 10) * magnitude;
	return NICE_STEPS[current - 1] * magnitude;
}

function roundedBounds(minimum: number, maximum: number, initialStep: number): { lower: number; upper: number; step: number } {
	let step = initialStep;
	for (let attempt = 0; attempt < 16; attempt += 1) {
		const lower = Math.floor(minimum / step + 1e-12);
		const upper = Math.ceil(maximum / step - 1e-12);
		const intervals = upper - lower;
		if (intervals > 5) {
			step = adjacentNiceStep(step, 'up');
			continue;
		}
		if (intervals < 3) {
			step = adjacentNiceStep(step, 'down');
			continue;
		}
		return { lower, upper, step };
	}
	const lower = Math.floor(minimum / step);
	const upper = Math.ceil(maximum / step);
	return { lower, upper, step };
}

function makeDomain(values: readonly ChartValue[]): { domain: ChartDomain; normalizedMinimum: number; normalizedMaximum: number; scale: number } {
	const finite = finiteValues(values);
	let minimum = Math.min(0, ...finite);
	let maximum = Math.max(0, ...finite);
	if (finite.length === 0) {
		minimum = -1;
		maximum = 1;
	} else if (Math.min(...finite) === Math.max(...finite)) {
		const equalValue = finite[0];
		if (equalValue > 0) maximum = equalValue * 1.25;
		else if (equalValue < 0) minimum = equalValue * 1.25;
		else {
			minimum = -1;
			maximum = 1;
		}
	}

	const scale = Math.max(Math.abs(minimum), Math.abs(maximum), Number.MIN_VALUE);
	const normalizedMinimum = minimum / scale;
	const normalizedMaximum = maximum / scale;
	const rawStep = (maximum - minimum) / 4;
	let step = Number.isFinite(rawStep) && rawStep > 0
		? niceStep(rawStep)
		: niceStep((normalizedMaximum - normalizedMinimum) / 4) * scale;
	const bounds = roundedBounds(minimum, maximum, step);
	step = bounds.step;
	const scaledMinimum = bounds.lower * step / scale;
	const scaledMaximum = bounds.upper * step / scale;
	const ticks: number[] = [];
	for (let index = 0; index <= bounds.upper - bounds.lower; index += 1) {
		const tick = cleanNumber((bounds.lower + index) * step);
		if (ticks.at(-1) !== tick) ticks.push(tick);
	}
	const domain = {
		minimum: cleanNumber(scaledMinimum * scale),
		maximum: cleanNumber(scaledMaximum * scale),
		step: cleanNumber(step),
		ticks
	};
	return { domain, normalizedMinimum: scaledMinimum, normalizedMaximum: scaledMaximum, scale };
}

function mapY(value: number, normalizedMinimum: number, normalizedMaximum: number, scale: number, top: number, bottom: number): number {
	const minimum = normalizedMinimum;
	const maximum = normalizedMaximum;
	const denominator = maximum - minimum;
	const normalized = value / scale;
	const fraction = denominator === 0 ? 0.5 : (normalized - minimum) / denominator;
	return bottom - fraction * (bottom - top);
}

export function createChartGeometry(
	values: readonly ChartValue[],
	width: number,
	options: { height?: number; secondaryValues?: readonly ChartValue[] } = {}
): ChartGeometry {
	const safeWidth = Math.max(120, Number.isFinite(width) ? width : 120);
	const height = options.height ?? 248;
	const secondaryValues = options.secondaryValues ?? [];
	const allValues = [...values, ...secondaryValues];
	const { domain, normalizedMinimum, normalizedMaximum, scale } = makeDomain(allValues);
	const plot = {
		left: 56,
		right: safeWidth - 16,
		top: 38,
		bottom: height - 34,
		width: safeWidth - 72,
		height: height - 72
	};
	// Half a column of space at both ends keeps wide bars off the value axis.
	const inset = Math.min(plot.width / 4, Math.max(12, Math.min(24, plot.width / (2 * Math.max(1, values.length)))));
	const centerStart = plot.left + inset;
	const centerEnd = plot.right - inset;
	const makePoints = (series: readonly ChartValue[]): ChartGeometryPoint[] => series.map((value, index) => {
		const x = series.length <= 1
			? (centerStart + centerEnd) / 2
			: centerStart + (index / (series.length - 1)) * (centerEnd - centerStart);
		return {
			x,
			y: value === null || !Number.isFinite(value)
				? null
				: mapY(value, normalizedMinimum, normalizedMaximum, scale, plot.top, plot.bottom)
		};
	});
	const zeroY = mapY(0, normalizedMinimum, normalizedMaximum, scale, plot.top, plot.bottom);
	return {
		width: safeWidth,
		height,
		plot,
		domain,
		zeroY,
		points: makePoints(values),
		secondaryPoints: makePoints(secondaryValues)
	};
}

export function splitLineSegments(points: readonly ChartGeometryPoint[]): ChartGeometryPoint[][] {
	const segments: ChartGeometryPoint[][] = [];
	let current: ChartGeometryPoint[] = [];
	for (const point of points) {
		if (point.y === null) {
			if (current.length > 0) segments.push(current);
			current = [];
		} else {
			current.push(point);
		}
	}
	if (current.length > 0) segments.push(current);
	return segments;
}

export function createSparklinePoints(values: readonly ChartValue[], width = 120, height = 28): ChartGeometryPoint[] {
	const safeWidth = Math.max(1, width);
	const safeHeight = Math.max(1, height);
	const finite = finiteValues(values);
	const minimum = finite.length ? Math.min(...finite) : 0;
	const maximum = finite.length ? Math.max(...finite) : 1;
	const scale = Math.max(Math.abs(minimum), Math.abs(maximum), Number.MIN_VALUE);
	const normalizedMinimum = minimum / scale;
	const normalizedMaximum = maximum / scale;
	const top = 3;
	const bottom = safeHeight - 3;
	const xStart = Math.min(3, safeWidth / 4);
	const xEnd = safeWidth - xStart;
	return values.map((value, index) => {
		const x = values.length <= 1 ? safeWidth / 2 : xStart + (index / (values.length - 1)) * (xEnd - xStart);
		if (value === null || !Number.isFinite(value)) return { x, y: null };
		if (minimum === maximum) return { x, y: (top + bottom) / 2 };
		return { x, y: mapY(value, normalizedMinimum, normalizedMaximum, scale, top, bottom) };
	});
}

export function thinLabelIndexes(
	labels: readonly string[],
	width: number,
	options: { gap?: number; measure?: (label: string) => number } = {}
): number[] {
	if (labels.length === 0) return [];
	if (labels.length === 1) return [0];
	const availableWidth = Math.max(0, width);
	const gap = options.gap ?? 8;
	const measure = options.measure ?? ((label: string) => Math.max(1, label.length) * 6.5);
	const labelWidths = labels.map((label) => Math.max(0, measure(label)));
	const position = (index: number) => index * availableWidth / (labels.length - 1);
	const enoughSpace = (first: number, second: number) =>
		position(second) - position(first) >= (labelWidths[first] + labelWidths[second]) / 2 + gap;

	const selected = [0];
	for (let index = 1; index < labels.length - 1; index += 1) {
		if (enoughSpace(selected[selected.length - 1], index)) selected.push(index);
	}
	const last = labels.length - 1;
	while (selected.length > 1 && !enoughSpace(selected[selected.length - 1], last)) selected.pop();
	if (!enoughSpace(selected[selected.length - 1], last)) return [last];
	selected.push(last);
	return selected;
}
