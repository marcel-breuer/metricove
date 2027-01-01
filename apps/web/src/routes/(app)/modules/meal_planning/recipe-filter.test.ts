import { expect, test } from 'bun:test';
import { filterRecipes } from './recipe-filter';
import type { Recipe } from '#lib/recipes';

const recipe = (id: number, title: string, category: string | null): Recipe => ({
	id, title, category, servings: 2, preparation_minutes: 20, instructions: '', ingredients: [],
	is_favorite: false, visibility: 'private', can_edit: true, can_change_visibility: true,
	photo_url: null, photo_is_pdf: false, needs_review: false, updated_at: null
});

test('recipe picker filter matches titles and categories without case sensitivity', () => {
	const recipes = [recipe(1, 'Lemon Rice', 'Dinner'), recipe(2, 'Berry Bowl', 'Breakfast')];
	expect(filterRecipes(recipes, 'LEMON').map((item) => item.id)).toEqual([1]);
	expect(filterRecipes(recipes, 'breakFAST').map((item) => item.id)).toEqual([2]);
	expect(filterRecipes(recipes, 'soup')).toEqual([]);
});
