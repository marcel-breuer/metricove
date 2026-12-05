// See https://svelte.dev/docs/kit/types#app.d.ts
// for information about these interfaces
declare global {
	namespace App {
		// interface Error {}
		// interface Locals {}
		// interface PageData {}
		interface PageState {
			assistantQuestion?: string;
			assistantSearchRequestId?: string;
			pantryShoppingDraft?: { name: string; ingredientId: number | null; quantity: string; unit: string };
			recipeShoppingDraft?: { recipeTitle: string; servings: number | null; items: { name: string; ingredientId: number | null; quantity: string; unit: string }[] };
			recipeToPlan?: { id: number; servings: number | null };
		}
		// interface Platform {}
	}
}

export {};
