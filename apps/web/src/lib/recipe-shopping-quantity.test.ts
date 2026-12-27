import { describe, expect, it } from 'bun:test';
import { scaleDisplayQuantity, recipeShoppingUnitOptions, scaleRecipeShoppingQuantity } from './recipe-shopping-quantity';

describe('recipe shopping quantities', () => {
	it('scales quantities to a selected serving count exactly', () => {
		expect(scaleRecipeShoppingQuantity('2.5', 'kg', 'kg', 4, 6)).toEqual({
			quantity: '3.75', unit: 'kg', rounded: false, supported: true
		});
	});

	it('converts only compatible known units using explicit factors', () => {
		expect(scaleRecipeShoppingQuantity('1000', 'g', 'kg', 2, 2)).toEqual({
			quantity: '1', unit: 'kg', rounded: false, supported: true
		});
		expect(scaleRecipeShoppingQuantity('1', 'lb', 'g', 1, 1)).toEqual({
			quantity: '453.592', unit: 'g', rounded: true, supported: true
		});
		expect(scaleRecipeShoppingQuantity('1', 'tbsp', 'ml', 1, 1)).toEqual({
			quantity: '15', unit: 'ml', rounded: false, supported: true
		});
	});

	it('keeps unknown and incompatible units unchanged', () => {
		expect(scaleRecipeShoppingQuantity('2', 'g', 'ml', 1, 2)).toEqual({
			quantity: '2', unit: 'g', rounded: false, supported: false
		});
		expect(scaleRecipeShoppingQuantity('2', 'handful', 'cup', 1, 2)).toEqual({
			quantity: '2', unit: 'handful', rounded: false, supported: false
		});
		expect(scaleRecipeShoppingQuantity('2', '', '', 1, 2)).toEqual({
			quantity: '2', unit: '', rounded: false, supported: false
		});
	});

	it('scales an unknown saved unit without converting it', () => {
		expect(scaleRecipeShoppingQuantity('2', 'handful', 'handful', 1, 2)).toEqual({
			quantity: '4', unit: 'handful', rounded: false, supported: true
		});
	});

	it('keeps ambiguous units selectable only in their saved unit', () => {
		expect(recipeShoppingUnitOptions('cup', ['cup', 'ml', 'g', 'custom'])).toEqual(['cup']);
		expect(recipeShoppingUnitOptions('g', ['kg', 'ml', 'g', 'dag'])).toEqual(['g', 'kg', 'dag']);
	});

	it('rejects unrepresentable or invalid serving conversions without changing the saved value', () => {
		expect(scaleRecipeShoppingQuantity('0.001', 'g', 'g', 1000, 1)).toEqual({
			quantity: '0.001', unit: 'g', rounded: false, supported: false
		});
		expect(scaleRecipeShoppingQuantity('1', 'g', 'g', 0, 2)).toEqual({
			quantity: '1', unit: 'g', rounded: false, supported: false
		});
		expect(scaleRecipeShoppingQuantity('1', 'g', 'g', null, 2)).toEqual({
			quantity: '1', unit: 'g', rounded: false, supported: false
		});
		expect(scaleRecipeShoppingQuantity('1', 'g', 'g', 3, 1)).toEqual({
			quantity: '1', unit: 'g', rounded: false, supported: false
		});
		expect(scaleRecipeShoppingQuantity('not-a-number', 'g', 'g', 1, 2)).toEqual({
			quantity: 'not-a-number', unit: 'g', rounded: false, supported: false
		});
	});
});

describe('amounts shown while cooking', () => {
	it('scales every amount, including inexact ones and items without a unit', () => {
		expect(scaleDisplayQuantity('100', 3, 4)).toBe('133');
		expect(scaleDisplayQuantity('1', 4, 6)).toBe('1.5');
		expect(scaleDisplayQuantity('2', 4, 8)).toBe('4');
	});

	it('keeps the saved amount for the original or an invalid serving count', () => {
		expect(scaleDisplayQuantity('0.125', 4, 4)).toBe('0.125');
		expect(scaleDisplayQuantity('300', 4, 0)).toBe('300');
		expect(scaleDisplayQuantity('300', null, 2)).toBe('300');
	});
});
