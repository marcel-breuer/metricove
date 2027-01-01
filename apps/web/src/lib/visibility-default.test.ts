import { expect, test } from 'bun:test';
import { defaultVisibility } from './visibility-default';

test('new content defaults to the broadest visibility the member may create', () => {
	expect(defaultVisibility(true)).toBe('household');
	expect(defaultVisibility(false)).toBe('private');
});
