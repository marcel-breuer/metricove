export type CookResult = {
	recipe_id: number;
	servings: number;
	pantry_skipped: boolean;
	ingredients: Array<{ name: string; quantity: string; unit: string; deducted: string; shortfall: string; reason: string | null }>;
};

export async function previewCookRecipe(
	request: <T extends object>(path: string, method?: string, body?: object) => Promise<T>,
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
	request: <T extends object>(path: string, method?: string, body?: object) => Promise<T>,
	recipeId: number,
	servings: number,
	idempotencyKey: string
): Promise<CookResult> {
	const response = await request<{ result: CookResult }>(`/api/recipes/${recipeId}/cook`, 'POST', { servings, idempotency_key: idempotencyKey });
	return response.result;
}
