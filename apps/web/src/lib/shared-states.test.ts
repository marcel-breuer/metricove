import { describe, expect, it } from 'bun:test';
import { readFileSync } from 'node:fs';
import { hasGermanTranslation } from './i18n';

const appRoutes = new URL('../routes/(app)/', import.meta.url);

function route(path: string): string {
	return readFileSync(new URL(path, appRoutes), 'utf8');
}

describe('shared interface states', () => {
	it('shows a retryable receipt load error before an empty receipt list', () => {
		const source = route('modules/receipts/+page.svelte');
		expect(source).toMatch(/\{#if loading\}\s*<Skeleton[^\n]*Loading receipts…[^\n]*\n\s*\{:else if loadError\}\s*<ErrorState[^\n]*loadReceipts\(\)[^\n]*\n\s*\{:else if receipts\.length === 0\}\s*<EmptyState/);
	});

	it('retries the shopping list that failed even when another list is active', () => {
		const source = route('modules/shopping/+page.svelte');
		expect(source).toContain('if (!(isNetworkFailure(cause) && await showSavedList(id))) failedListId = id;');
		expect(source).toContain('if (failedListId !== null) void loadList(failedListId);');
	});

	it('keeps new secondary loading and empty labels available in German', () => {
		for (const message of [
			'Loading completion history…',
			'Loading tariffs and cost summary…',
			'Tariffs or cost summary could not be loaded.',
			'No corrections recorded.',
			'No meals are planned for this week.'
		]) {
			expect(hasGermanTranslation(message)).toBe(true);
		}
	});
});
