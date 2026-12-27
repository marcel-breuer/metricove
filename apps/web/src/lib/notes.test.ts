import { describe, expect, it } from 'bun:test';
import { parseNoteTags, plainTextNotePreview } from './notes';

describe('parseNoteTags', () => {
	it('trims empty values and deduplicates without changing the first spelling', () => {
		expect(parseNoteTags(' Home, trip,home, , Trip plans ')).toEqual(['Home', 'trip', 'Trip plans']);
	});
});

describe('plainTextNotePreview', () => {
	it('removes common Markdown markers, links and fenced code while keeping the words', () => {
		expect(plainTextNotePreview('## **Plan**\nUse `rice`, [the recipe](https://example.test) and\n- flour.\n```js\nignore()\n```\n> Then cook.'))
			.toBe('Plan Use rice, the recipe and flour. Then cook.');
	});
});
