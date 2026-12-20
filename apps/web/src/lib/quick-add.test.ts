import { describe, expect, it } from 'bun:test';
import { parseQuickAdd } from './quick-add';

describe('parseQuickAdd', () => {
 it.each([
  ['milk 2 l to shopping', 'shopping-item'], ['Milch 2 l auf die Einkaufsliste', 'shopping-item'],
  ['electricity 12345 today', 'meter-reading'], ['Strom 12345 heute', 'meter-reading'],
  ['odometer 55000 today', 'odometer-reading'], ['Kilometerstand 55000 heute', 'odometer-reading'],
  ['task take out bins friday', 'task'], ['Aufgabe Müll rausbringen Freitag', 'task'],
  ['note call the electrician', 'note'], ['Notiz Termin beim Arzt', 'note']
 ] as const)('parses %s', (input, target) => expect((parseQuickAdd(input) as { target?: string } | null)?.target).toBe(target));
 it('returns ambiguous for incomplete target phrases', () => expect(parseQuickAdd('task bins')).toEqual({ ambiguous: true, candidates: ['task'] }));
 it('returns null for unrelated and empty input', () => { expect(parseQuickAdd('hello world')).toBeNull(); expect(parseQuickAdd(' ')).toBeNull(); });
});
