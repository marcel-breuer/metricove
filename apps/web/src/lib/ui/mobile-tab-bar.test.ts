import { afterEach, describe, expect, it } from 'bun:test';
import { render } from 'svelte/server';
import { setUserPreferences } from '../i18n';
import type { NavigationLink } from '../navigation';

import './test-rendering';

const { default: MobileTabBar } = await import('./MobileTabBar.svelte');

afterEach(() => setUserPreferences({ language: 'en' }));

describe('mobile tab bar', () => {
	const links: NavigationLink[] = [
		{ href: '/', label: 'Today', icon: 'overview' },
		{ href: '/modules/shopping', label: 'Shopping', icon: 'shopping', moduleKey: 'shopping' },
		{ href: '/modules/tasks', label: 'Tasks', icon: 'tasks', moduleKey: 'tasks' }
	];

	it('keeps Today, two modules, Add and More on one line with a balanced five-column bar', () => {
		setUserPreferences({ language: 'de' });
		const { body } = render(MobileTabBar, {
			props: { links, isActive: (href: string) => href === '/modules/shopping', canCreate: true, onCreate: () => {}, onMore: () => {} }
		});

		expect(body).toContain('aria-label="Hauptnavigation"');
		expect(body).toContain('href="/modules/shopping"');
		expect(body).toContain('aria-current="page"');
		expect(body).toContain('>Einkauf</span>');
		expect(body).toContain('>Neu</span>');
		expect(body).toContain('>Mehr</span>');
		expect(body).toContain('repeat(5, minmax(0, 1fr))');
		expect(body).toContain('whitespace-nowrap');
		expect(body).not.toContain('Suchen');
		expect(body).not.toContain('Postfach');
		expect(body).toContain('env(safe-area-inset-bottom)');
	});

	it('removes Add when no create action is available and redistributes the columns', () => {
		const { body } = render(MobileTabBar, {
			props: { links, isActive: () => false, canCreate: false, onCreate: () => {}, onMore: () => {} }
		});

		expect(body).not.toContain('Quick add');
		expect(body).not.toContain('>Add</span>');
		expect(body).toContain('repeat(4, minmax(0, 1fr))');
		expect(body).toContain('>More</span>');
	});
});
