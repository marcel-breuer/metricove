import { describe, expect, it } from 'bun:test';
import { findNearDuplicate, ingredientSearchTerms, normalizeIngredientName, selectedIngredient, typedIngredient, type CatalogIngredient } from './ingredients';

const catalog: CatalogIngredient[] = [
	{ id: 4, name: 'Tomaten', category: 'Gemüse', usage_counts: { recipes: 2, shopping: 1, pantry: 0 } },
	{ id: 5, name: 'Berries', category: null, usage_counts: { recipes: 0, shopping: 0, pantry: 0 } }
];

describe('ingredient name matching', () => {
	it('normalizes case and whitespace like the catalog', () => {
		expect(normalizeIngredientName('  TOMATEN\t ')).toBe('tomaten');
	});

	it('warns about simple singular and plural variants', () => {
		expect(findNearDuplicate('Tomate', catalog)).toBe(catalog[0]);
		expect(findNearDuplicate('Berry', catalog)).toBe(catalog[1]);
	});

	it('does not flag the same normalized name as a near duplicate', () => {
		expect(findNearDuplicate(' TOMATEN ', catalog)).toBeNull();
	});

	it('searches a likely singular form when the typed plural cannot be a substring match', () => {
		expect(ingredientSearchTerms('Tomaten')).toEqual(['Tomaten', 'tomate']);
	});
});

describe('ingredient combobox payloads', () => {
	it('sends both the selected catalog name and id', () => {
		expect(selectedIngredient(catalog[0])).toEqual({ name: 'Tomaten', ingredientId: 4 });
	});

	it('keeps new or offline names as free text without an id', () => {
		expect(typedIngredient('Olive oil')).toEqual({ name: 'Olive oil', ingredientId: null });
	});
});
