import { afterEach, describe, expect, it } from 'bun:test';
import { readdir, readFile } from 'node:fs/promises';
import { join, relative, resolve } from 'node:path';
import { get } from 'svelte/store';
import { ACTION_LABELS } from './action-labels';
import { defaultCurrency, formatDate, hasGermanTranslation, numberLocale, setUserPreferences, t, uiLanguage, visibilityLabel } from './i18n';

const sourceRoot = resolve(import.meta.dir, '..');

async function sourceFiles(directory: string): Promise<string[]> {
	const entries = await readdir(directory, { withFileTypes: true });
	const nested = await Promise.all(entries.map(async (entry) => {
		const path = join(directory, entry.name);
		if (entry.isDirectory()) return sourceFiles(path);
		return /\.(svelte|ts)$/.test(entry.name) && !/\.test\.ts$/.test(entry.name) ? [path] : [];
	}));
	return nested.flat();
}

function literalTranslationKeys(source: string): string[] {
	const keys: string[] = [];
	const pattern = /(?:\$t|\bt)\(\s*(['"])((?:\\.|(?!\1)[^\\])*)\1/g;
	for (const match of source.matchAll(pattern)) {
		const quote = match[1];
		const value = match[2];
		keys.push(quote === '"' ? JSON.parse(`"${value}"`) as string : value.replace(/\\'/g, "'").replace(/\\\\/g, '\\'));
	}
	// These shared wrappers translate literal props internally, so include those keys in the catalog check too.
	const translatedProps = new Set(['AuthShell', 'BackLink', 'EmptyState', 'IconChoiceGroup', 'Notice', 'PageHeading', 'TextField']);
	const tags = /<([A-Za-z][\w.]*)\b((?:[^"'<>]|"[^"]*"|'[^']*'|\{[^{}]*\})*)>/g;
	const props = /(?:^|\s)(label|title|eyebrow|description|message|note)\s*=\s*(["'])(.*?)\2/g;
	for (const tag of source.matchAll(tags)) {
		if (!translatedProps.has(tag[1].split('.').at(-1)!)) continue;
		for (const prop of tag[2].matchAll(props)) {
			if (prop[3].includes('$t(') || prop[3].includes('t(')) continue;
			keys.push(prop[3]);
		}
	}
	const statusAssignments = /\b(?:error|failure|formError|message|networkError|networkMessage|statusMessage|contextMessage)\s*=\s*([^;\n]+)/g;
	for (const assignment of source.matchAll(statusAssignments)) {
		for (const value of assignment[1].matchAll(/(['"])((?:\\.|(?!\1)[^\\])*)\1/g)) {
			const quote = value[1];
			const text = value[2];
			const decoded = quote === '"' ? JSON.parse(`"${text}"`) as string : text.replace(/\\'/g, "'").replace(/\\\\/g, '\\');
			if (/[A-Za-zÀ-ÿ]{2}/.test(decoded) && /\s/.test(decoded)) keys.push(decoded);
		}
	}
	return keys;
}

function unwrappedButtonCopy(source: string): string[] {
	const markup = source.slice(source.lastIndexOf('</script>') + '</script>'.length);
	const findings: string[] = [];
	const actions = /<(Button|Badge)\b/g;
	for (const opening of markup.matchAll(actions)) {
		const tagName = opening[1];
		let end = opening.index! + opening[0].length;
		let quote = '';
		let expressionDepth = 0;
		for (; end < markup.length; end++) {
			const character = markup[end];
			if (quote) {
				if (character === quote && markup[end - 1] !== '\\') quote = '';
				continue;
			}
			if ((character === '"' || character === "'") && expressionDepth === 0) quote = character;
			else if (character === '{') expressionDepth++;
			else if (character === '}') expressionDepth--;
			else if (character === '>' && expressionDepth === 0) break;
		}
		const close = markup.indexOf(`</${tagName}>`, end);
		if (close < 0) continue;
		const body = markup.slice(end + 1, close);
		for (const text of body.matchAll(/>([^<>{}]+)</g)) {
			const value = text[1].trim();
			if (/[A-Za-zÀ-ÿ]{2}/.test(value) && !/^[A-Z]{2,5}$/.test(value)) findings.push(value);
		}
		for (const expression of body.matchAll(/\{([^{}]*\?[^{}]*)\}/g)) {
			if (expression[1].includes('$t(') || expression[1].includes('t(')) continue;
			for (const value of expression[1].matchAll(/[?:]\s*(['"])([^'"\n]*[A-Za-zÀ-ÿ][^'"\n]*)\1/g)) {
				if (/\s/.test(value[2]) || value[2].length > 10) findings.push(value[2]);
			}
		}
	}
	return findings;
}

function unwrappedUserFacingProps(source: string): string[] {
	const markup = source.slice(source.lastIndexOf('</script>') + '</script>'.length);
	const findings: string[] = [];
	const componentsThatTranslateProps = new Set(['AuthShell', 'BackLink', 'EmptyState', 'IconChoiceGroup', 'Notice', 'PageHeading', 'TextField']);
	const tags = /<([A-Za-z][\w.]*)\b((?:[^"'<>]|"[^"]*"|'[^']*'|\{[^{}]*\})*)>/g;
	const copyAttributes = /(?:^|\s)(label|title|eyebrow|description|placeholder|aria-label|confirmLabel|message)\s*=\s*(["'])(.*?)\2/g;
	const ternaryAttributes = /(?:^|\s)(label|title|eyebrow|description|placeholder|aria-label|confirmLabel|message)\s*=\s*\{([^{}]*\?[^{}]*)\}/g;
	for (const tag of markup.matchAll(tags)) {
		const component = tag[1].split('.').at(-1)!;
		if (componentsThatTranslateProps.has(component)) continue;
		for (const attribute of tag[2].matchAll(copyAttributes)) {
			if (!attribute[3].includes('$t(') && !attribute[3].includes('t(')) findings.push(attribute[3]);
		}
		for (const attribute of tag[2].matchAll(ternaryAttributes)) {
			if (attribute[2].includes('$t(') || attribute[2].includes('t(')) continue;
			for (const value of attribute[2].matchAll(/[?:]\s*(['"])([^'"\n]*[A-Za-zÀ-ÿ][^'"\n]*)\1/g)) findings.push(value[2]);
		}
	}
	return findings;
}

afterEach(() => setUserPreferences({ language: 'en', number_locale: 'en-US', default_currency: 'EUR', currency_display: 'code' }));

describe('interface translations', () => {
	it('formats numeric interpolation values with the selected number locale and preserves strings', () => {
		setUserPreferences({ language: 'de', number_locale: 'de-DE' });
		expect(get(t)('Count {value}', { value: 1234 })).toBe('Count 1.234');
		expect(get(t)('Count {value}', { value: '1234' })).toBe('Count 1234');

		setUserPreferences({ language: 'en', number_locale: 'en-US' });
		expect(get(t)('Count {value}', { value: 1234 })).toBe('Count 1,234');
	});

	it('has German entries for every literal translation key used in web source', async () => {
		const files = await sourceFiles(sourceRoot);
		const missing = new Map<string, string[]>();
		for (const file of files) {
			const source = await readFile(file, 'utf8');
			for (const key of literalTranslationKeys(source)) {
				if (!hasGermanTranslation(key)) missing.set(key, [...(missing.get(key) ?? []), relative(sourceRoot, file)]);
			}
		}
		expect([...missing.entries()].map(([key, files]) => `${key}: ${[...new Set(files)].join(', ')}`)).toEqual([]);
	});

	it('keeps button and badge copy and button ternaries behind the translation helper', async () => {
		const files = await sourceFiles(sourceRoot);
		const allowlist = new Set<string>([
			// Icon buttons may display a short nonverbal glyph; words and phrases still require translation.
			'↑', '↓', '+', '−', '− 1', '+ 1'
		]);
		const findings: string[] = [];
		for (const file of files.filter((path) => path.endsWith('.svelte'))) {
			const source = await readFile(file, 'utf8');
			for (const value of unwrappedButtonCopy(source)) {
				if (!allowlist.has(value)) findings.push(`${relative(sourceRoot, file)}: ${value}`);
			}
		}
		expect(findings).toEqual([]);
	});

	it('keeps common user-facing Svelte props behind translations', async () => {
		const files = await sourceFiles(sourceRoot);
		const findings: string[] = [];
		const allowlist = new Set([
			// Locale-neutral examples and provider identifiers are data, not translated copy.
			'V60', '1234', 'tools/list', 'tools/call', 'https://example.com/recipe', 'provider/model', 'gemini-2.5-flash', 'claude-sonnet-4-5'
		]);
		for (const file of files.filter((path) => path.endsWith('.svelte'))) {
			const source = await readFile(file, 'utf8');
			for (const value of unwrappedUserFacingProps(source)) {
				if (!allowlist.has(value)) findings.push(`${relative(sourceRoot, file)}: ${value}`);
			}
		}
		expect(findings).toEqual([]);
	});

	it('translates headings used across account, admin and module routes', () => {
		setUserPreferences({ language: 'de', number_locale: 'de-DE', default_currency: 'CHF', currency_display: 'symbol' });
		const translate = get(t);
		expect(translate(ACTION_LABELS.create)).toBe('Erstellen');
		expect(translate(ACTION_LABELS.add)).toBe('Hinzufügen');
		expect(translate(ACTION_LABELS.edit)).toBe('Bearbeiten');
		expect(translate(ACTION_LABELS.delete)).toBe('Löschen');
		expect(translate(ACTION_LABELS.remove)).toBe('Entfernen');
		expect(translate(ACTION_LABELS.save)).toBe('Speichern');
		expect(translate(ACTION_LABELS.cancel)).toBe('Abbrechen');
		expect(translate('Actions for {meal}', { meal: 'Tomatensuppe' })).toBe('Aktionen für Tomatensuppe');

		expect(get(uiLanguage)).toBe('de');
		expect(get(numberLocale)).toBe('de-DE');
		expect(get(defaultCurrency)).toBe('CHF');
		expect(translate(visibilityLabel('private'))).toBe('Privat');
		expect(translate(visibilityLabel('household'))).toBe('Gemeinsam');
		expect(translate('{open} open of {total} items', { open: 0, total: 4 })).toBe('0 offen von 4 Artikeln');
	});
});

describe('locale date formatting', () => {
	it('formats date-only values in the selected locale without shifting the calendar day', () => {
		setUserPreferences({ language: 'de', number_locale: 'de-DE' });
		expect(formatDate('2024-01-02', { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'America/Los_Angeles' })).toBe('02.01.2024');

		setUserPreferences({ language: 'en', number_locale: 'en-US' });
		expect(formatDate('2024-01-02', { day: '2-digit', month: '2-digit', year: 'numeric' })).toBe('01/02/2024');
	});

	it('keeps timestamp formatting on the existing locale-aware path', () => {
		setUserPreferences({ language: 'en', number_locale: 'en-US' });
		expect(formatDate('2024-01-02T00:30:00.000Z', { day: 'numeric', month: 'numeric', year: 'numeric', timeZone: 'America/Los_Angeles' }))
			.toBe('1/1/2024');
	});
});
