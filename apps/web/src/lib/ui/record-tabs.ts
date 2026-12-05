export interface RecordTab {
	value: string;
	label: string;
}

export function selectedRecordTab(url: { searchParams: { get(name: string): string | null } }, tabs: RecordTab[], fallback: string): string {
	const requested = url.searchParams.get('tab');
	return tabs.some((tab) => tab.value === requested) ? requested! : fallback;
}

export function recordTabUrl(url: string | Pick<URL, 'href'>, value: string): URL {
	const next = new URL(typeof url === 'string' ? url : url.href);
	next.searchParams.set('tab', value);
	return next;
}
