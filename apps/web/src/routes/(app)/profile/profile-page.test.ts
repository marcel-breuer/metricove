import { readFile } from 'node:fs/promises';
import { expect, test } from 'bun:test';
import { compile } from 'svelte/compiler';
import { profileTabUrl, selectedProfileTab } from './profile-tabs';

test('profile page keeps mutable state reactive in runes mode', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	const { warnings } = compile(source, {
		filename: 'profile/+page.svelte',
		generate: 'client'
	});

	const nonReactiveUpdates = warnings
		.filter((warning) => warning.code === 'non_reactive_update')
		.map((warning) => warning.message);

	expect(nonReactiveUpdates).toEqual([]);
});

test('profile tabs are URL synced and the profile no longer edits household units', async () => {
	const source = await readFile(new URL('./+page.svelte', import.meta.url), 'utf8');
	expect(source).toContain('selectedProfileTab(page.url)');
	expect(source).toContain('profileTabUrl(page.url, profileTab)');
	expect(source).toContain('replace: true, reset: false');
	expect(source).toContain('href="/mcp-docs"');
	expect(source).toContain('pendingActionCount > 0');
	expect(source).not.toContain('recipe_units');
	expect(source).not.toContain('Recipe units');
});

test('profile tabs accept deep links and fall back for unknown tabs', () => {
	expect(selectedProfileTab(new URL('https://metricove.test/profile?tab=integrations'))).toBe('integrations');
	expect(selectedProfileTab(new URL('https://metricove.test/profile?tab=unknown'))).toBe('account');
	expect(selectedProfileTab(new URL('https://metricove.test/profile'))).toBe('account');
});

test('changing profile tabs preserves other query parameters and the hash', () => {
	const url = profileTabUrl(new URL('https://metricove.test/profile?filter=recent&tab=account#security'), 'security');
	expect(url).toBe('/profile?filter=recent&tab=security#security');
});
