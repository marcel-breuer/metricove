import { parseQuickAdd } from '#lib/quick-add';

export type ShoppingQuickEntry = { name: string; quantity: string; unit: string };

export function parseShoppingQuickEntry(value: string, language: 'en' | 'de'): ShoppingQuickEntry | null {
	const input = value.trim()
		.replace(/^(?:add|füge\s+hinzu)\s+/iu, '')
		.replace(/,\s*/gu, ' ')
		.replace(/\s+/gu, ' ');
	if (!input) return null;
	const suffix = /(?:to shopping|auf die einkaufsliste)$/iu.test(input)
		? ''
		: language === 'de' ? ' auf die Einkaufsliste' : ' to shopping';
	const parsed = parseQuickAdd(input + suffix);
	if (parsed && 'target' in parsed && parsed.target === 'shopping-item') {
		return { name: parsed.fields.name, quantity: parsed.fields.quantity, unit: parsed.fields.unit };
	}
	return { name: input, quantity: '', unit: '' };
}
