import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'bun:test';

const read = (path: string) => readFileSync(new URL(path, import.meta.url), 'utf8');

describe('quick create destinations', () => {
	it('routes ordinary actions into the existing authorized forms', () => {
		const routes = [
			{ path: './tasks/+page.svelte', query: "searchParams.get('new') === 'task'", form: 'formOpen = true', permission: 'canCreateShared' },
			{ path: './notes/+page.svelte', query: "searchParams.get('new') === 'note'", form: 'editorOpen = true', permission: 'canCreate' },
			{ path: './recipes/+page.svelte', query: "searchParams.get('new') === 'recipe'", form: 'createRecipe()', permission: 'canAddRecipe' },
			{ path: './pantry/+page.svelte', query: "searchParams.get('new') === 'item'", form: 'openNewItem()', permission: 'canAdd' },
			{ path: './shopping/+page.svelte', query: "searchParams.get('new') === 'item'", form: 'openAddItem()', permission: 'canCreate' },
			{ path: './tracking/+page.svelte', query: "searchParams.get('create') === '1'", form: 'createOpen = true', permission: 'canCreateShared', cleanup: "goto('/modules/tracking', { replaceState: true })" }
		];

		for (const route of routes) {
			const source = read(route.path);
			expect(source, route.path).toContain(route.query);
			expect(source, route.path).toContain(route.form);
			expect(source, route.path).toContain(route.permission);
			expect(source, route.path).toContain((route as { cleanup?: string }).cleanup ?? 'clearQuickCreateFromUrl');
		}
	});

	it('requires an explicit viewable record choice before opening private reading and tracker entry forms', () => {
		const routes = [
			{ path: './utilities/+page.svelte', selection: 'readingPickerOpen = true', detail: 'goto(`/modules/utilities/${id}?new=reading`)', detailPath: './utilities/[meterId]/+page.svelte', form: 'readingModalOpen = true', access: 'canCreate' },
			{ path: './vehicles/+page.svelte', selection: 'odometerPickerOpen = true', detail: 'goto(`/modules/vehicles/${id}?new=odometer`)', detailPath: './vehicles/[vehicleId]/+page.svelte', form: 'odometerModalOpen = true', access: 'canCreate' },
			{ path: './tracking/+page.svelte', selection: 'entryPickerOpen = true', detail: 'goto(`/modules/tracking/${id}?new=entry`)', detailPath: './tracking/[trackerId]/+page.svelte', form: 'entryModalOpen = true', access: 'canCreate' }
		];

		for (const route of routes) {
			const list = read(route.path);
			const detail = read(route.detailPath);
			expect(list, route.path).toContain(route.selection);
			expect(list, route.path).toContain('clearQuickCreateFromUrl(page.url)');
			expect(list, route.path).toContain(route.detail);
			expect(list, route.path).toContain('QuickRecordPicker');
			expect(detail, route.detailPath).toContain(route.form);
			expect(detail, route.detailPath).toContain(route.access);
			expect(detail, route.detailPath).toContain('clearQuickCreateFromUrl');
		}
	});

	it('takes receipt scanning to the existing upload form and preserves its create permission gate', () => {
		const registry = read('../../../lib/navigation.ts');
		const receipts = read('./receipts/+page.svelte');

		expect(registry).toContain("href: '/modules/receipts#receipt-upload'");
		expect(receipts).toContain('id="receipt-upload"');
		expect(receipts).toContain('{#if canCreate}');
	});
});
