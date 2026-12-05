import { describe, expect, it } from 'bun:test';
import { pantryStatTone } from './pantry';

describe('pantry summary stats', () => {
	it('uses neutral styling at zero and severity styling only for positive counts', () => {
		expect(pantryStatTone(0, 'warning')).toBe('neutral');
		expect(pantryStatTone(1, 'warning')).toBe('warning');
		expect(pantryStatTone(0, 'danger')).toBe('neutral');
		expect(pantryStatTone(2, 'danger')).toBe('danger');
	});
});
