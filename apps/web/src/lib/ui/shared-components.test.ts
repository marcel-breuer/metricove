import { afterEach, describe, expect, it, mock } from 'bun:test';
import { createRawSnippet } from 'svelte';
import { render } from 'svelte/server';
import { setUserPreferences } from '../i18n';

import './test-rendering';

// $app/state only exists inside SvelteKit.
mock.module('$app/state', () => ({ page: { url: new URL('http://localhost/modules/recipes') } }));

const { default: Button } = await import('./Button.svelte');
const { default: EmptyState } = await import('./EmptyState.svelte');
const { default: Skeleton } = await import('./Skeleton.svelte');
const { default: ErrorState } = await import('./ErrorState.svelte');
const { default: Disclosure } = await import('./Disclosure.svelte');
const { default: PageHeader } = await import('./PageHeader.svelte');
const { default: PageHeading } = await import('./PageHeading.svelte');
const { default: MarkdownEditor } = await import('./MarkdownEditor.svelte');
const { default: VehicleFormField } = await import('./VehicleFormField.svelte');
const { default: RowActions } = await import('./RowActions.svelte');
const { default: FilterChips } = await import('./FilterChips.svelte');
const { default: TaskCheck } = await import('./TaskCheck.svelte');

const text = (value: string) => createRawSnippet(() => ({ render: () => `<span>${value}</span>` }));

afterEach(() => setUserPreferences({ language: 'en' }));

describe('shared UI components', () => {
	it('renders a localized Markdown toolbar and preserves textarea constraints', () => {
		setUserPreferences({ language: 'de' });
		const { body } = render(MarkdownEditor, { props: { id: 'details', value: 'Text', maxlength: 500, required: true, disabled: true } });
		expect(body).toContain('aria-label="Markdown-Formatierung"');
		expect(body).toContain('aria-label="Fett"');
		expect(body).toContain('title="Aufzählung"');
		expect((body.match(/<svg/g) ?? []).length).toBeGreaterThanOrEqual(5);
		expect(body).toContain('id="details"');
		expect(body).toContain('maxlength="500"');
		expect(body).toContain('disabled');
	});

	it('renders a localized required field marker linked to its label', () => {
		setUserPreferences({ language: 'de' });
		const field = render(VehicleFormField, { props: { label: 'Reading date', for: 'reading-date', required: true, children: text('<input id="reading-date">') } }).body;
		expect(field).toContain('for="reading-date"');
		expect(field).toContain('Erforderlich');
		expect(field).toContain('aria-hidden="true">*</span>');
	});

	it('renders navigation buttons as links with the shared button styling', () => {
		const { body } = render(Button, { props: { href: '/modules/tracking', variant: 'secondary', size: 'small', children: text('Open') } });
		expect(body).toContain('<a');
		expect(body).toContain('href="/modules/tracking"');
		expect(body).not.toContain('<button');
	});

	it('renders localized accessible filter chips with a pressed state', () => {
		setUserPreferences({ language: 'de' });
		const { body } = render(FilterChips, { props: {
			options: [{ value: 'mine', label: 'Mine' }, { value: 'today', label: 'Today' }],
			value: 'mine', label: 'Aufgabenansicht', onSelect: () => {}
		} });
		expect(body).toContain('role="group" aria-label="Aufgabenansicht"');
		expect(body).toContain('aria-pressed="true"');
		expect(body).toContain('Meine');
		expect(body).toContain('Heute');
	});

	it('names repeating task completion as this occurrence only', () => {
		setUserPreferences({ language: 'de' });
		const body = render(TaskCheck, { props: { title: 'Müll rausbringen', repeating: true, onclick: () => {} } }).body;
		expect(body).toContain('aria-label="Diesen Durchlauf von Müll rausbringen erledigen"');
		expect(body).toContain('size-11');
	});

	it('keeps action buttons as native buttons', () => {
		const { body } = render(Button, { props: { type: 'submit', children: text('Save') } });
		expect(body).toContain('<button');
		expect(body).toContain('type="submit"');
	});

	it('renders standard row actions in edit-then-delete order with destructive styling', () => {
		setUserPreferences({ language: 'de' });
		const { body } = render(RowActions, { props: { onEdit: () => {}, onDelete: () => {} } });
		expect(body.indexOf('Bearbeiten')).toBeLessThan(body.indexOf('Löschen'));
		expect(body).toContain('text-destructive');
	});

	it('translates empty state and disclosure copy', () => {
		setUserPreferences({ language: 'de' });
		expect(render(EmptyState, { props: { title: 'Nothing in the pantry yet' } }).body).toContain('Dein Vorrat ist noch leer');
		const disclosure = render(Disclosure, { props: { summary: 'Filter and sort', children: text('x') } }).body;
		expect(disclosure).toContain('Filtern und sortieren');
		expect(render(Disclosure, { props: { summary: 'Filter and sort', compact: true, children: text('x') } }).body).toContain('px-2 py-1 text-xs');
	});

	it('renders shared loading and retry states with localized accessible labels', () => {
		setUserPreferences({ language: 'de' });
		const loading = render(Skeleton, { props: { variant: 'list', count: 2 } }).body;
		expect(loading).toContain('role="status"');
		expect(loading).toContain('aria-busy="true"');
		expect(loading).toContain('Inhalte werden geladen');
		const failed = render(ErrorState, { props: { message: 'Today could not be loaded. Check your connection and try again.', retry: () => {} } }).body;
		expect(failed).toContain('role="alert"');
		expect(failed).toContain('Erneut versuchen');
	});

	it('translates the page title', () => {
		setUserPreferences({ language: 'de' });
		const { body } = render(PageHeading, { props: { eyebrow: 'Household access', title: 'Manage members' } });
		expect(body).toContain('>Mitglieder verwalten</h1>');
	});

	it('renders module area, plain title, record details and actions in the shared heading', () => {
		setUserPreferences({ language: 'de' });
		const { body } = render(PageHeading, { props: {
			area: 'Home & mobility', title: 'Vehicles',
			details: text('<p>Private</p>'), actions: text('<button>Bearbeiten</button>')
		} });
		expect(body).not.toContain('Wohnen &amp; Mobilität');
		expect(body).toContain('bg-area-home-mobility-tint');
		expect(body).toContain('>Fahrzeuge</h1>');
		expect(body).toContain('<p>Private</p>');
		expect(body.indexOf('<button>Bearbeiten</button>')).toBeGreaterThan(body.indexOf('Fahrzeuge'));
		expect(render(PageHeading, { props: { area: 'Household', title: 'Fahrzeuge', translateTitle: false } }).body)
			.toContain('>Fahrzeuge</h1>');
		expect(render(PageHeading, { props: { eyebrow: 'Household', title: 'Tasks' } }).body).not.toContain('>Haushalt</p>');
	});
	it('keeps record content literal and renders optional actions after the heading', () => {
		setUserPreferences({ language: 'de' });
		const children = text('Overview');
		const { body } = render(PageHeader, { props: { children, actions: text('Edit') } });
		expect(body).toContain('<span>Overview</span>');
		expect(body.indexOf('<span>Edit</span>')).toBeGreaterThan(body.indexOf('<span>Overview</span>'));
		expect(render(PageHeader, { props: { children } }).body).not.toContain('<span>Edit</span>');
	});

});
