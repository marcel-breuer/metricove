export const PROFILE_TABS = ['account', 'region', 'security', 'exports', 'integrations'] as const;

export type ProfileTab = (typeof PROFILE_TABS)[number];

export function selectedProfileTab(url: { searchParams: { get(name: string): string | null } }): ProfileTab {
	const requested = url.searchParams.get('tab');
	return PROFILE_TABS.includes(requested as ProfileTab) ? (requested as ProfileTab) : 'account';
}

export function profileTabUrl(url: string | Pick<URL, 'href'>, tab: ProfileTab): string {
	const next = new URL(typeof url === 'string' ? url : url.href);
	next.searchParams.set('tab', tab);
	return `${next.pathname}${next.search}${next.hash}`;
}
