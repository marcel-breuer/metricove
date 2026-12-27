import { describe, expect, it } from 'bun:test';
import { parse, type AST } from 'svelte/compiler';

const css = await Bun.file(new URL('../../app.css', import.meta.url)).text();
const [lightTokens, rest] = css.split('html[data-theme="dark"]', 2);
const darkTokens = rest.slice(0, rest.indexOf('}'));

function color(tokens: string, name: string): string {
	const hex = tokens.match(new RegExp(`--color-${name}: (#[\\da-f]{6});`, 'i'))?.[1];
	if (!hex) throw new Error(`Missing color token: ${name}`);
	return hex;
}

function luminance(hex: string): number {
	const coefficients = [0.2126, 0.7152, 0.0722];
	return coefficients.reduce((sum, weight, index) => {
		const start = 1 + index * 2;
		const channel = Number.parseInt(hex.slice(start, start + 2), 16) / 255;
		const linear = channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
		return sum + weight * linear;
	}, 0);
}

function contrast(first: string, second: string): number {
	const a = luminance(first);
	const b = luminance(second);
	return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

describe('WCAG non-text contrast', () => {
	for (const [theme, tokens] of Object.entries({ light: lightTokens, dark: darkTokens })) {
		it(`${theme} control and focus colors contrast with the main surfaces`, () => {
			for (const surface of ['page', 'surface', 'surface-subtle', 'control']) {
				for (const boundary of ['control-line', 'ink', 'accent']) {
					expect(contrast(color(tokens, boundary), color(tokens, surface))).toBeGreaterThanOrEqual(3);
				}
			}
			expect(contrast(color(tokens, 'ink'), color(tokens, 'surface'))).toBeGreaterThanOrEqual(9);
			for (const foreground of ['ink-secondary', 'ink-muted', 'ink-subtle']) {
				for (const surface of ['page', 'surface', 'surface-subtle', 'control']) {
					expect(contrast(color(tokens, foreground), color(tokens, surface))).toBeGreaterThanOrEqual(4.5);
				}
			}
			expect(contrast(color(tokens, 'accent'), color(tokens, 'on-accent'))).toBeGreaterThanOrEqual(4.5);
		});
	}
});

describe('area icon contrast', () => {
	const areas = ['today', 'household', 'kitchen', 'home-mobility', 'data', 'electricity', 'gas', 'water'];
	for (const [theme, tokens] of Object.entries({ light: lightTokens, dark: darkTokens })) {
		it(`${theme} area colors contrast with their tint and card`, () => {
			for (const area of areas) {
				const strong = color(tokens, `area-${area}`);
				for (const surface of [`area-${area}-tint`, 'surface']) {
					expect(contrast(strong, color(tokens, surface))).toBeGreaterThanOrEqual(3);
				}
			}
		});
	}
});

it('gives every explicitly icon-sized Button an aria-label', async () => {
	const sourceRoot = new URL('../../', import.meta.url).pathname;
	const failures: string[] = [];
	let iconButtons = 0;

	for (const file of new Bun.Glob('**/*.svelte').scanSync(sourceRoot)) {
		const source = await Bun.file(sourceRoot + file).text();
		for (const node of elements(parse(source, { modern: true }).fragment)) {
			if (!/(?:^|\.)(?:Button|PrimitiveButton)$/.test(node.name)) continue;
			const size = node.attributes.find((attribute) => attribute.type === 'Attribute' && attribute.name === 'size');
			if (size?.type !== 'Attribute' || !Array.isArray(size.value) ||
				size.value[0]?.type !== 'Text' || !/^icon(?:-|$)/.test(size.value[0].data)) continue;

			iconButtons++;
			const label = node.attributes.find((attribute) => attribute.type === 'Attribute' && attribute.name === 'aria-label');
			if (label?.type !== 'Attribute' || label.value === true ||
				(Array.isArray(label.value) && label.value.every((part) => part.type === 'Text' && !part.data.trim()))) {
				failures.push(`${file}:${source.slice(0, node.start).split('\n').length}`);
			}
		}
	}

	expect(iconButtons).toBeGreaterThan(0);
	expect(failures).toEqual([]);
});

// Svelte fragments can nest elements inside blocks and snippets.
function* elements(node: unknown): Generator<AST.Component> {
	if (!node || typeof node !== 'object') return;
	if ('type' in node && node.type === 'Component') yield node as AST.Component;
	for (const child of Object.values(node)) yield* elements(child);
}
