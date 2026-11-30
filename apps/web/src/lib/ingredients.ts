export type IngredientUsageCounts = {
	recipes: number | null;
	shopping: number | null;
	pantry: number | null;
};

export type CatalogIngredient = {
	id: number;
	name: string;
	category: string | null;
	usage_counts: IngredientUsageCounts;
};

export type IngredientSelection = {
	name: string;
	ingredientId: number | null;
};

/** Match the catalog's case and whitespace normalization for client-side suggestions. */
export function normalizeIngredientName(name: string): string {
	return name.trim().normalize('NFC').replace(/\s+/gu, ' ').toLowerCase();
}

/** A deliberately conservative plural heuristic; it warns but never chooses a match. */
export function findNearDuplicate(name: string, ingredients: CatalogIngredient[]): CatalogIngredient | null {
	const candidate = normalizeIngredientName(name);
	if (!candidate) return null;
	return ingredients.find((ingredient) => {
		const existing = normalizeIngredientName(ingredient.name);
		if (!existing || existing === candidate) return false;
		return candidate === singularize(existing) || existing === singularize(candidate);
	}) ?? null;
}

/** Include a likely singular query so a catalog match is still found when it is longer than the typed form. */
export function ingredientSearchTerms(name: string): string[] {
	const normalized = normalizeIngredientName(name);
	const singular = singularize(normalized);
	return singular === normalized ? [name.trim()] : [name.trim(), singular];
}

function singularize(name: string): string {
	if (name.length < 4) return name;
	if (name.endsWith('ies') && name.length > 4) return `${name.slice(0, -3)}y`;
	if (name.endsWith('es') && /(ches|shes|xes|zes|sses)$/u.test(name)) return name.slice(0, -2);
	if (name.endsWith('en') && name.length > 5) return name.slice(0, -1);
	if (name.endsWith('n') && name.length > 5) return name.slice(0, -1);
	if (name.endsWith('s') && !name.endsWith('ss')) return name.slice(0, -1);
	return name;
}

export function selectedIngredient(ingredient: CatalogIngredient): IngredientSelection {
	return { name: ingredient.name, ingredientId: ingredient.id };
}

export function typedIngredient(name: string): IngredientSelection {
	return { name, ingredientId: null };
}
