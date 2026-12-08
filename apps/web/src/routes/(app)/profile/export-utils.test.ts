import { expect, test } from 'bun:test';
import { exportDownloadUrl } from './export-utils';

test('builds a format-specific download URL and safely encodes dataset keys', () => {
	expect(exportDownloadUrl('vehicle_costs', 'csv')).toBe('/api/exports/vehicle_costs?format=csv');
	expect(exportDownloadUrl('notes/secret', 'json')).toBe('/api/exports/notes%2Fsecret?format=json');
});
