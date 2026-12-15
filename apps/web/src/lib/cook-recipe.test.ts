import { describe, expect, it } from 'bun:test';
import { cookQuantityLabel, cookRecipe, newCookIdempotencyKey, previewCookRecipe, type RecipeRequest } from './cook-recipe';

describe('cook recipe request', () => {
	it('sends servings and reuses the idempotency key', async () => {
		let args: unknown[] = [];
		const result = { recipe_id: 4, servings: 3, pantry_skipped: false, ingredients: [] };
		const request = (async (...values: Parameters<RecipeRequest>) => { args = values; return { result }; }) as RecipeRequest;
		const response = await cookRecipe(request, 4, 3, 'key');
		expect(response).toEqual(result);
		expect(args).toEqual(['/api/recipes/4/cook', 'POST', { servings: 3, idempotency_key: 'key' }]);
	});

	it('creates a UUID idempotency key', () => {
		expect(newCookIdempotencyKey()).toMatch(/^[0-9a-f-]{36}$/);
	});

	it('requests a read-only pantry preview with slot context', async () => {
		let args: unknown[] = [];
		const preview = { recipe_id: 4, servings: 2, pantry_skipped: false, ingredients: [] };
		const request = (async (...values: Parameters<RecipeRequest>) => { args = values; return { preview }; }) as RecipeRequest;
		await previewCookRecipe(request, 4, { meal_plan_slot_id: 8 });
		expect(args).toEqual(['/api/recipes/4/cook/preview', 'POST', { meal_plan_slot_id: 8 }]);
	});
});

describe('cookQuantityLabel', () => {
	it('trims zeroes and localizes units', () => {
		expect(cookQuantityLabel('2.000', 'tbsp', 'de')).toBe('2 EL');
		expect(cookQuantityLabel('0.000', 'Stück', 'de')).toBe('0 Stück');
		expect(cookQuantityLabel('2.000', '', 'en')).toBe('2');
	});
});
