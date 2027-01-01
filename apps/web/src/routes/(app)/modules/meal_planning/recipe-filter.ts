import type { Recipe } from '#lib/recipes';

export function filterRecipes(recipes: Recipe[], query: string): Recipe[] {
	const normalized = query.trim().toLocaleLowerCase();
	if (!normalized) return recipes;
	return recipes.filter((recipe) => `${recipe.title} ${recipe.category ?? ''}`.toLocaleLowerCase().includes(normalized));
}
