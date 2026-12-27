import { afterEach, describe, expect, it } from 'bun:test';
import { createRawSnippet } from 'svelte';
import { render } from 'svelte/server';
import { setUserPreferences } from '../i18n';
import './test-rendering';

const { default: Chart } = await import('./Chart.svelte');
const { default: Sparkline } = await import('./Sparkline.svelte');

afterEach(() => setUserPreferences({ language: 'en' }));

describe('shared charts', () => {
	it('renders a localized accessible chart summary and an openable data table', () => {
		setUserPreferences({ language: 'de', number_locale: 'de-DE' });
		const body = render(Chart, { props: {
			title: 'Stromverbrauch',
			points: [{ label: 'Januar', value: 1200 }, { label: 'Februar', value: 1350 }],
			unit: 'kWh', area: 'electricity', kind: 'bar'
		} }).body;
		expect(body).toContain('aria-hidden="true"');
		expect(body).toContain('type="button" class="chart-hit');
		expect(body).toContain('Letzter Wert:');
		expect(body).toContain('1.350 kWh');
		expect(body).toContain('Datentabelle anzeigen');
		expect(body).toContain('Diagrammdaten');
		expect(body).toContain('Januar');
		expect(body).toContain('--chart-color: var(--color-area-electricity, var(--color-accent))');
	});

	it('renders gaps and a second series with separate labels and a textual distinction', () => {
		const body = render(Chart, { props: {
			title: 'Distance',
			points: [{ label: 'Jan', value: 10 }, { label: 'Feb', value: null }, { label: 'Mar', value: null }],
			secondary: { label: 'Projection', values: [null, 15, 18] },
			unit: 'km',
			kind: 'bar'
		} }).body;
		expect(body).toContain('Projection');
		expect(body).toContain('No value');
		expect(body).toContain('chart-secondary-line');
		expect(body).toContain('aria-label="Mar: Projection: 18 km"');
	});

	it('renders an empty chart as a status and keeps a table disclosure available', () => {
		const body = render(Chart, { props: { title: 'No readings', points: [] } }).body;
		expect(body).toContain('role="status"');
		expect(body).toContain('No chart data is available.');
		expect(body).toContain('Show data table');
	});

	it('renders a sparkline as decorative by default and labels it when requested', () => {
		const decorative = render(Sparkline, { props: { values: [2, 3, null, 4] } }).body;
		const named = render(Sparkline, { props: { values: [2, 3, null, 4], label: 'Monthly trend' } }).body;
		expect(decorative).toContain('aria-hidden="true"');
		expect(decorative).toContain('--chart-color: var(--color-area-data, var(--color-accent))');
		expect(named).toContain('role="img"');
		expect(named).toContain('aria-label="Monthly trend"');
	});
});
