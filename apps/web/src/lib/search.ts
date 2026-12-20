import { apiRequest } from '#lib/api-client';

export type SearchRecord = { type: string; title: string; url: string };

export async function recentSearchRecords(): Promise<SearchRecord[]> {
	const response = await apiRequest<{ results: SearchRecord[] }>('/api/search/recent');
	return response.results;
}

export async function rememberSearchRecord(record: SearchRecord): Promise<void> {
	await apiRequest('/api/search/recent', 'POST', {
		module: record.type,
		title: record.title,
		url: record.url
	});
}
