import { describe, expect, it } from 'bun:test';
import { parseShoppingQuickEntry } from './quick-entry';

describe('shopping quick entry', () => {
	it('uses quick-add parsing for a name and quantity in both locales', () => {
		expect(parseShoppingQuickEntry('Add milk, 2 l', 'en')).toEqual({ name: 'milk', quantity: '2', unit: 'l' });
		expect(parseShoppingQuickEntry('Milch, 2 l', 'de')).toEqual({ name: 'Milch', quantity: '2', unit: 'l' });
	});

	it('keeps plain names available without a quantity and rejects an empty entry', () => {
		expect(parseShoppingQuickEntry('Olive oil', 'en')).toEqual({ name: 'Olive oil', quantity: '', unit: '' });
		expect(parseShoppingQuickEntry('   ', 'de')).toBeNull();
	});
});
