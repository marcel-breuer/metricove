import { afterEach, describe, expect, it, mock } from 'bun:test';
import { render } from 'svelte/server';
import { setUserPreferences } from '../i18n';
import type { NavigationLink } from '../navigation';

import './test-rendering';

// The tab bar only needs the notification store; keep the HTTP client out of this render test.
mock.module('#lib/api-client', () => ({ apiRequest: async () => ({ unread_count: 0 }) }));

const { default: MobileTabBar } = await import('./MobileTabBar.svelte');

afterEach(() => setUserPreferences({ language: 'en' }));

describe('mobile tab bar', () => {
	it('renders localized links, active page state, search and more actions', () => {
		setUserPreferences({ language: 'de' });
		const links: NavigationLink[] = [
			{ href: '/', label: 'Today', icon: 'overview' },
			{ href: '/modules/shopping', label: 'Shopping', icon: 'shopping', moduleKey: 'shopping' }
		];
		const { body } = render(MobileTabBar, {
			props: { links, isActive: (href: string) => href === '/modules/shopping', onSearch: () => {}, onMore: () => {} }
		});

		expect(body).toContain('aria-label="Hauptnavigation"');
		expect(body).toContain('href="/modules/shopping"');
		expect(body).toContain('aria-current="page"');
		expect(body).toContain('>Einkauf</span>');
		expect(body).toContain('>Suchen</span>');
		expect(body).toContain('>Mehr</span>');
		expect(body).toContain('env(safe-area-inset-bottom)');
		expect(body).toContain('lg:hidden');
	});
});
