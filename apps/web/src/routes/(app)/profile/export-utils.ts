export type ExportFormat = 'csv' | 'json';

export function exportDownloadUrl(dataset: string, format: ExportFormat): string {
	return `/api/exports/${encodeURIComponent(dataset)}?format=${format}`;
}
