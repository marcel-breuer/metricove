import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';
import { compile } from 'svelte/compiler';

test('receipt archive offers pending OCR review without exposing filters in an empty archive', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const { warnings } = compile(source, {
		filename: 'modules/receipts/+page.svelte',
		generate: 'client'
	});

	expect(warnings.filter((warning) => warning.code === 'non_reactive_update')).toEqual([]);
	expect(source).toContain('function resumeReceiptReview(): void');
	expect(source).toContain('if (preview) reviewOpen = true;');
	expect(source).toContain("{#if preview && !reviewOpen}<Button type=\"button\" size=\"small\" variant=\"secondary\" onclick={resumeReceiptReview}>{$t('Needs review')}</Button>{/if}");
	expect(source).toContain('{#if pagination.total > 0 || hasReceiptFilters}');
	expect(source).toContain('{#if pagination.total === 0 && !hasReceiptFilters && preview && !reviewOpen}');
	expect(source).toContain("{#if receipt.linked_expense}<p class=\"mt-2 text-sm text-ink-secondary\">");
	expect(source).toContain('formatCurrency(receipt.linked_expense.amount, receipt.linked_expense.currency)');
});
