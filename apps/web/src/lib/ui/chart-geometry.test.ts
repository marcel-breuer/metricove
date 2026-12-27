import { describe, expect, it } from 'bun:test';
import { createChartGeometry, createSparklinePoints, splitLineSegments, thinLabelIndexes } from './chart-geometry';

describe('chart geometry', () => {
	it('uses rounded axis steps and includes the zero line for positive and negative values', () => {
		const geometry = createChartGeometry([-8, -2, 0, 3, 12], 360);
		expect(geometry.domain.minimum).toBeLessThanOrEqual(-8);
		expect(geometry.domain.maximum).toBeGreaterThanOrEqual(12);
		expect(geometry.domain.ticks).toContain(0);
		expect(geometry.domain.ticks.length - 1).toBeGreaterThanOrEqual(3);
		expect(geometry.domain.ticks.length - 1).toBeLessThanOrEqual(5);
		expect(geometry.domain.step).toBeGreaterThan(0);
		expect(Number.isFinite(geometry.zeroY)).toBe(true);
	});

	it('keeps gaps in place and splits line runs around them', () => {
		const geometry = createChartGeometry([2, null, 4, 5], 320);
		expect(geometry.points.map((point) => point.y === null)).toEqual([false, true, false, false]);
		expect(geometry.points[0].x).toBeLessThan(geometry.points[1].x);
		expect(splitLineSegments(geometry.points).map((segment) => segment.length)).toEqual([1, 2]);
	});

	it('centers a single value and creates a readable domain for equal values', () => {
		const single = createChartGeometry([7], 320);
		expect(single.points[0].x).toBeCloseTo((single.plot.left + single.plot.right) / 2, 5);
		const equal = createChartGeometry([7, 7, 7], 320);
		expect(equal.domain.minimum).toBeLessThan(7);
		expect(equal.domain.maximum).toBeGreaterThan(7);
		expect(equal.points.every((point) => point.y !== null && Number.isFinite(point.y))).toBe(true);
	});

	it('keeps both end points inside the plot bounds', () => {
		const geometry = createChartGeometry([1, 3, 2], 320);
		expect(geometry.points[0].x).toBeGreaterThan(geometry.plot.left);
		expect(geometry.points.at(-1)?.x).toBeLessThan(geometry.plot.right);
		expect(geometry.points.every((point) => point.y === null || (point.y >= geometry.plot.top && point.y <= geometry.plot.bottom))).toBe(true);
	});

	it('keeps very large and very small finite values inside finite geometry', () => {
		for (const values of [[-1e300, 0, 8e299], [0, 1e-12, 3e-12]]) {
			const geometry = createChartGeometry(values, 390);
			expect(geometry.domain.ticks.every(Number.isFinite)).toBe(true);
			expect(geometry.points.every((point) => point.y === null || Number.isFinite(point.y))).toBe(true);
			expect(geometry.domain.minimum).toBeLessThanOrEqual(Math.min(...values));
			expect(geometry.domain.maximum).toBeGreaterThanOrEqual(Math.max(...values));
		}
	});

	it('uses a second series when finding the shared vertical domain', () => {
		const geometry = createChartGeometry([2, 4, null], 360, { secondaryValues: [null, 5, 20] });
		expect(geometry.domain.maximum).toBeGreaterThanOrEqual(20);
		expect(geometry.secondaryPoints.map((point) => point.y === null)).toEqual([true, false, false]);
	});

	it('thins x labels so measured labels do not overlap', () => {
		const labels = ['Jan', 'February', 'March', 'April', 'May', 'June', 'July', 'August'];
		const measure = (label: string) => label.length * 7;
		const selected = thinLabelIndexes(labels, 220, { gap: 8, measure });
		expect(selected[0]).toBe(0);
		expect(selected.at(-1)).toBe(labels.length - 1);
		for (let index = 1; index < selected.length; index += 1) {
			const previous = selected[index - 1];
			const current = selected[index];
			const previousX = previous * 220 / (labels.length - 1);
			const currentX = current * 220 / (labels.length - 1);
			expect(currentX - previousX).toBeGreaterThanOrEqual((measure(labels[previous]) + measure(labels[current])) / 2 + 8);
		}
	});

	it('keeps a single x label when two end labels cannot fit', () => {
		expect(thinLabelIndexes(['a very long first label', 'a very long last label'], 80)).toEqual([1]);
	});

	it('centers equal sparkline values and leaves gaps between line segments', () => {
		const points = createSparklinePoints([5, 5, null, 5], 120, 28);
		expect(points[0].y).toBe(14);
		expect(points[1].y).toBe(14);
		expect(points[2].y).toBeNull();
		expect(splitLineSegments(points).map((segment) => segment.length)).toEqual([2, 1]);
	});
});
