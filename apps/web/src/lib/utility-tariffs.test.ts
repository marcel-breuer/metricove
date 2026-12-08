import { describe, expect, it } from 'bun:test';
import { utilityAdvanceStatus } from './utility-tariffs';

describe('utilityAdvanceStatus', () => {
	it('compares money without converting to floating point', () => {
		expect(utilityAdvanceStatus('100000000000000.01', '100000000000000.00')).toBe('under');
		expect(utilityAdvanceStatus('12.00', '12')).toBe('ok');
		expect(utilityAdvanceStatus('9.99', '10.00')).toBe('over');
	});

	it('returns unavailable when either amount is missing', () => {
		expect(utilityAdvanceStatus(null, '1.00')).toBeNull();
	});
});
