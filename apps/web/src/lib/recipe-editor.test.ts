import { describe, expect, test } from 'bun:test';
import { isIngredientAddKey, nextServingCount } from './recipe-editor';

describe('recipe editor helpers', () => {
	test('serving controls stay within the existing input range', () => {
		expect(nextServingCount('2', -1)).toBe('1');
		expect(nextServingCount('2', 1)).toBe('3');
		expect(nextServingCount('1000', 1)).toBe('1000');
		expect(nextServingCount('1', -1)).toBe('1');
		expect(nextServingCount('', 1)).toBe('1');
	});

	test('ingredient row shortcut only handles a committed Enter key', () => {
		expect(isIngredientAddKey({ key: 'Enter', isComposing: false })).toBe(true);
		expect(isIngredientAddKey({ key: 'Enter', isComposing: true })).toBe(false);
		expect(isIngredientAddKey({ key: 'ArrowDown', isComposing: false })).toBe(false);
	});
});
