import { unitLabel, type UnitLanguage } from './measurement-units';
import { formatMeasurement } from './number-format';

export type CookResult = {
	recipe_id: number;
	servings: number;
	pantry_skipped: boolean;
	ingredients: Array<{ name: string; quantity: string; unit: string; deducted: string; shortfall: string; reason: string | null }>;
};

export type RecipeRequest = <T extends object>(path: string, method?: string, body?: object) => Promise<T>;

export async function previewCookRecipe(
	request: RecipeRequest,
	recipeId: number,
	data: { servings?: number; meal_plan_slot_id?: number } = {}
): Promise<CookResult> {
	const response = await request<{ preview: CookResult }>(`/api/recipes/${recipeId}/cook/preview`, 'POST', data);
	return response.preview;
}

export function newCookIdempotencyKey(): string {
	return crypto.randomUUID();
}

export async function cookRecipe(
	request: RecipeRequest,
	recipeId: number,
	servings: number,
	idempotencyKey: string
): Promise<CookResult> {
	const response = await request<{ result: CookResult }>(`/api/recipes/${recipeId}/cook`, 'POST', { servings, idempotency_key: idempotencyKey });
	return response.result;
}

/** Localized amount for a cook preview/result row, e.g. "2 EL" instead of "2.000 tbsp". */
export function cookQuantityLabel(quantity: string, unit: string, language: UnitLanguage): string {
	const amount = formatMeasurement(quantity, unit);
	return unit ? `${amount} ${unitLabel(unit, language)}` : amount;
}
