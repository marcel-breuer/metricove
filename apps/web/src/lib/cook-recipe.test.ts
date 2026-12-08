import { describe, expect, it } from 'bun:test';
import { cookRecipe, newCookIdempotencyKey, previewCookRecipe } from './cook-recipe';

describe('cook recipe request', () => {
	it('sends servings and reuses the idempotency key', async () => {
		let args: unknown[] = [];
		const result = { recipe_id: 4, servings: 3, pantry_skipped: false, ingredients: [] };
		const response = await cookRecipe(async (...values) => { args = values; return { result }; }, 4, 3, 'key');
		expect(response).toEqual(result);
		expect(args).toEqual(['/api/recipes/4/cook', 'POST', { servings: 3, idempotency_key: 'key' }]);
	});

	it('creates a UUID idempotency key', () => {
		expect(newCookIdempotencyKey()).toMatch(/^[0-9a-f-]{36}$/);
	});

	it('requests a read-only pantry preview with slot context', async () => {
		let args: unknown[] = [];
		const preview = { recipe_id: 4, servings: 2, pantry_skipped: false, ingredients: [] };
		await previewCookRecipe(async (...values) => { args = values; return { preview }; }, 4, { meal_plan_slot_id: 8 });
		expect(args).toEqual(['/api/recipes/4/cook/preview', 'POST', { meal_plan_slot_id: 8 }]);
	});
});
