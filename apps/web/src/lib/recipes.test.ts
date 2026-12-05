import { describe, expect, it } from 'bun:test';
import { editableRecipeIngredients, emptyRecipeDraft, moveRecipeIngredient, parseImportedIngredient, recipeDraftFrom, type Recipe, type RecipeIngredient, type RecipeIngredientInput } from './recipes';

describe('editableRecipeIngredients', () => {
	it('preserves visible ingredients and leaves missing source measurements blank', () => {
		const ingredients: RecipeIngredient[] = [
			{ id: 1, position: 0, ingredient_id: 11, name: 'Pasta', quantity: '250.0000', unit: 'g', note: null },
			{ id: 2, position: 1, name: 'Salt', quantity: null, unit: null, note: 'to taste' }
		];

		expect(editableRecipeIngredients(ingredients)).toEqual([
			{ name: 'Pasta', ingredientId: 11, quantity: '250', unit: 'g', note: '' },
			{ name: 'Salt', ingredientId: null, quantity: '', unit: '', note: 'to taste' }
		]);
	});
});

describe('moveRecipeIngredient', () => {
	const ingredients: RecipeIngredientInput[] = [
		{ name: 'Pasta', ingredientId: 11, quantity: '250', unit: 'g', note: 'for the sauce' },
		{ name: 'Salt', ingredientId: null, quantity: '1', unit: 'tsp', note: 'to taste' },
		{ name: 'Tomatoes', ingredientId: null, quantity: '400', unit: 'g', note: '' }
	];

	it('moves the entire ingredient row without mutating the original list', () => {
		const reordered = moveRecipeIngredient(ingredients, 0, 2);

		expect(reordered).toEqual([ingredients[1], ingredients[2], ingredients[0]]);
		expect(reordered[2]).toBe(ingredients[0]);
		expect(ingredients).toEqual([
			{ name: 'Pasta', ingredientId: 11, quantity: '250', unit: 'g', note: 'for the sauce' },
			{ name: 'Salt', ingredientId: null, quantity: '1', unit: 'tsp', note: 'to taste' },
			{ name: 'Tomatoes', ingredientId: null, quantity: '400', unit: 'g', note: '' }
		]);
	});

	it('keeps the list unchanged when an index is outside the list', () => {
		expect(moveRecipeIngredient(ingredients, -1, 1)).toBe(ingredients);
		expect(moveRecipeIngredient(ingredients, 1, 3)).toBe(ingredients);
		expect(moveRecipeIngredient(ingredients, 1, 1)).toBe(ingredients);
	});
});

describe('recipe drafts', () => {
	const recipe: Recipe = {
		id: 7, title: 'Soup', category: null, instructions: 'Stir.', servings: null, preparation_minutes: 20, visibility: 'household',
		is_favorite: false, can_edit: true, can_change_visibility: true, needs_review: true, photo_url: null, photo_is_pdf: false, updated_at: null,
		ingredients: [{ id: 1, position: 0, name: 'Water', quantity: '1.5000', unit: 'l', note: null }]
	};

	it('starts a new recipe with one blank ingredient row and the chosen visibility', () => {
		expect(emptyRecipeDraft('household')).toEqual({
			title: '', category: '', servings: '2', preparationMinutes: '', instructions: '', visibility: 'household',
			ingredients: [{ name: '', ingredientId: null, quantity: '', unit: '', note: '' }]
		});
	});

	it('keeps missing servings blank when editing a recipe that needs review', () => {
		expect(recipeDraftFrom(recipe)).toEqual({
			title: 'Soup', category: '', servings: '', preparationMinutes: '20', instructions: 'Stir.', visibility: 'household',
			ingredients: [{ name: 'Water', ingredientId: null, quantity: '1.5', unit: 'l', note: '' }]
		});
	});
});

describe('parseImportedIngredient', () => {
	it('splits quantities, fractions and known units', () => {
		expect(parseImportedIngredient('1 1/2 cups flour')).toEqual({ name: 'flour', ingredientId: null, quantity: '1.5', unit: 'cup', note: '' });
		expect(parseImportedIngredient('½ tsp salt')).toEqual({ name: 'salt', ingredientId: null, quantity: '0.5', unit: 'tsp', note: '' });
		expect(parseImportedIngredient('200,5 g butter')).toEqual({ name: 'butter', ingredientId: null, quantity: '200.5', unit: 'g', note: '' });
		expect(parseImportedIngredient('2 TL Salz', 'de')).toEqual({ name: 'Salz', ingredientId: null, quantity: '2', unit: 'tsp', note: '' });
		expect(parseImportedIngredient('1 Prise Salz', 'de')).toEqual({ name: 'Salz', ingredientId: null, quantity: '1', unit: '', note: 'Einheit prüfen: Prise' });
	});

	it('consumes dotted and German plural unit spellings and recognizes configured custom units', () => {
		const units = ['pf', 'fl_oz', 'piece', 'cup', 'pinch', 'lb'];
		expect(parseImportedIngredient('2 Pf. Mehl', 'de', units)).toMatchObject({ name: 'Mehl', quantity: '2', unit: 'pf', note: '' });
		expect(parseImportedIngredient('2 lb flour', 'en', units)).toMatchObject({ name: 'flour', quantity: '2', unit: 'lb', note: '' });
		expect(parseImportedIngredient('1 fl. oz. Rum', 'en', units)).toMatchObject({ name: 'Rum', quantity: '1', unit: 'fl_oz', note: '' });
		expect(parseImportedIngredient('1 fl oz rum', 'en', units)).toMatchObject({ name: 'rum', quantity: '1', unit: 'fl_oz', note: '' });
		expect(parseImportedIngredient('3 Stk. Eier', 'de', units)).toMatchObject({ name: 'Eier', quantity: '3', unit: 'piece', note: '' });
		expect(parseImportedIngredient('3 pcs eggs', 'en', units)).toMatchObject({ name: 'eggs', quantity: '3', unit: 'piece', note: '' });
		expect(parseImportedIngredient('2 Tassen Mehl', 'de', units)).toMatchObject({ name: 'Mehl', quantity: '2', unit: 'cup', note: '' });
		expect(parseImportedIngredient('2 cups flour', 'en', units)).toMatchObject({ name: 'flour', quantity: '2', unit: 'cup', note: '' });
		expect(parseImportedIngredient('1 Prise Salz', 'de', units)).toMatchObject({ name: 'Salz', quantity: '1', unit: 'pinch', note: '' });
		expect(parseImportedIngredient('1 pinch salt', 'en', units)).toMatchObject({ name: 'salt', quantity: '1', unit: 'pinch', note: '' });
		expect(parseImportedIngredient('1 Prise Salz', 'de', ['g'])).toMatchObject({ name: 'Salz', quantity: '1', unit: '', note: 'Einheit prüfen: Prise' });
		expect(parseImportedIngredient('1 handful flour', 'en', ['g'])).toMatchObject({ name: 'handful flour', quantity: '1', unit: '', note: '' });
	});

	it('keeps unparseable lines as the ingredient name', () => {
		expect(parseImportedIngredient('  Salt to taste ')).toEqual({ name: 'Salt to taste', ingredientId: null, quantity: '', unit: '', note: '' });
		expect(parseImportedIngredient('2 eggs')).toEqual({ name: 'eggs', ingredientId: null, quantity: '2', unit: '', note: '' });
	});
});
