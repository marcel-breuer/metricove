import { describe, expect, it } from 'bun:test';
import { moduleAccessLabel, type AvailableModule } from './app-shell';
import { hasGermanTranslation } from './i18n';

const capabilities = (enabled: Array<keyof AvailableModule['capabilities']>) => ({
	view: enabled.includes('view'),
	create: enabled.includes('create'),
	edit: enabled.includes('edit'),
	manage: enabled.includes('manage')
});

describe('moduleAccessLabel', () => {
	it('shows the highest granted capability', () => {
		expect(moduleAccessLabel(capabilities(['view', 'create', 'edit', 'manage']))).toBe('Full access');
		expect(moduleAccessLabel(capabilities(['view', 'create', 'edit']))).toBe('Can edit');
		expect(moduleAccessLabel(capabilities(['view', 'create']))).toBe('Can add');
		expect(moduleAccessLabel(capabilities(['view']))).toBe('Read only');
		expect(['Full access', 'Can edit', 'Can add', 'Read only'].every(hasGermanTranslation)).toBe(true);
	});
});
