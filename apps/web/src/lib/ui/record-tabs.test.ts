import { describe, expect, test } from 'bun:test';
import { recordTabUrl, selectedRecordTab, type RecordTab } from './record-tabs';

const tabs: RecordTab[] = [
	{ value: 'overview', label: 'Overview' },
	{ value: 'history', label: 'History' },
	{ value: 'settings', label: 'Settings' }
];

describe('record detail tabs', () => {
	test('uses the URL tab and falls back for missing or unknown values', () => {
		expect(selectedRecordTab(new URL('https://metricove.test/record?tab=history'), tabs, 'overview')).toBe('history');
		expect(selectedRecordTab(new URL('https://metricove.test/record'), tabs, 'overview')).toBe('overview');
		expect(selectedRecordTab(new URL('https://metricove.test/record?tab=unknown'), tabs, 'overview')).toBe('overview');
	});

	test('updates only the tab query value and preserves the rest of the URL', () => {
		const url = recordTabUrl(new URL('https://metricove.test/record?filter=recent&tab=overview#history'), 'history');
		expect(url.pathname).toBe('/record');
		expect(url.searchParams.get('filter')).toBe('recent');
		expect(url.searchParams.get('tab')).toBe('history');
		expect(url.hash).toBe('#history');
	});
});
