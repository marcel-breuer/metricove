import { describe, expect, it } from 'bun:test';
import { receiptUploadKind } from './receipt-files';

describe('receipt upload routing', () => {
	it('routes a single PDF by MIME type or file extension', () => {
		expect(receiptUploadKind([{ name: 'invoice.pdf', type: 'application/pdf' }])).toBe('pdf');
		expect(receiptUploadKind([{ name: 'invoice.PDF', type: '' }])).toBe('pdf');
	});

	it('routes image selections, including multiple pages, to photo handling', () => {
		expect(receiptUploadKind([{ name: 'front.jpg', type: 'image/jpeg' }])).toBe('photos');
		expect(receiptUploadKind([
			{ name: 'front.heic', type: 'image/heic' },
			{ name: 'back.png', type: 'image/png' },
		])).toBe('photos');
	});

	it('rejects empty, mixed and non-document selections', () => {
		expect(receiptUploadKind([])).toBe('invalid');
		expect(receiptUploadKind([
			{ name: 'invoice.pdf', type: 'application/pdf' },
			{ name: 'photo.jpg', type: 'image/jpeg' },
		])).toBe('invalid');
		expect(receiptUploadKind([{ name: 'notes.txt', type: 'text/plain' }])).toBe('invalid');
		expect(receiptUploadKind([{ name: 'scan.gif', type: 'image/gif' }])).toBe('invalid');
	});
});
