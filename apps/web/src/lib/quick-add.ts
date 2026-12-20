export type QuickAddTarget = 'shopping-item' | 'meter-reading' | 'odometer-reading' | 'task' | 'note';
export type QuickAddResult = { target: QuickAddTarget; fields: Record<string, string>; confidence: number } | { ambiguous: true; candidates: QuickAddTarget[] } | null;

const shopping = /^(.*?)\s+(\d+(?:[.,]\d+)?)\s*([\p{L}]+)?\s+(?:to shopping|auf die einkaufsliste)$/iu;
const reading = /^(electricity|gas|water|strom|gas|wasser)\s+(\d+(?:[.,]\d+)?)\s+(?:today|heute)$/iu;
const odometer = /^(?:odometer|kilometerstand)\s+(\d+(?:[.,]\d+)?)\s+(?:today|heute)$/iu;
const task = /^(?:task|aufgabe)\s+(.+?)\s+(monday|tuesday|wednesday|thursday|friday|saturday|sunday|montag|dienstag|mittwoch|donnerstag|freitag|samstag|sonntag)$/iu;
const note = /^(?:note|notiz)\s+(.+)$/iu;

export function parseQuickAdd(input: string): QuickAddResult {
 const value = input.trim().replace(/\s+/g, ' ');
 if (!value) return null;
 let match = shopping.exec(value);
 if (match) return { target: 'shopping-item', fields: { name: match[1], quantity: match[2].replace(',', '.'), unit: match[3] ?? '' }, confidence: 1 };
 match = reading.exec(value);
 if (match) return { target: 'meter-reading', fields: { meter: match[1].toLowerCase(), value: match[2].replace(',', '.'), date: 'today' }, confidence: 1 };
 match = odometer.exec(value);
 if (match) return { target: 'odometer-reading', fields: { value: match[1], date: 'today' }, confidence: 1 };
 match = task.exec(value);
 if (match) return { target: 'task', fields: { title: match[1], due: match[2].toLowerCase() }, confidence: 1 };
 match = note.exec(value);
 if (match) return { target: 'note', fields: { title: match[1] }, confidence: 0.9 };
 const candidates: QuickAddTarget[] = [];
 if (/\b(shopping|einkaufsliste)\b/i.test(value)) candidates.push('shopping-item');
 if (/\b(electricity|gas|water|strom|wasser)\b/i.test(value)) candidates.push('meter-reading');
 if (/\b(odometer|kilometerstand)\b/i.test(value)) candidates.push('odometer-reading');
 if (/\b(task|aufgabe)\b/i.test(value)) candidates.push('task');
 if (/\b(note|notiz)\b/i.test(value)) candidates.push('note');
 return candidates.length ? { ambiguous: true, candidates } : null;
}
