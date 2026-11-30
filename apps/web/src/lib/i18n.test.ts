import { afterEach, describe, expect, it } from 'bun:test';
import { get } from 'svelte/store';
import { ACTION_LABELS } from './action-labels';
import { defaultCurrency, formatDate, numberLocale, setUserPreferences, t, uiLanguage, visibilityLabel } from './i18n';

afterEach(() => setUserPreferences({ language: 'en', number_locale: 'en-US', default_currency: 'EUR', currency_display: 'code' }));

describe('interface translations', () => {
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
		expect(translate('Active')).toBe('Aktiv');
		expect(translate('Create note')).toBe('Notiz erstellen');
		expect(translate('Edit meter reading')).toBe('Zählerstand bearbeiten');
		expect(translate('Actions for {meal}', { meal: 'Tomatensuppe' })).toBe('Aktionen für Tomatensuppe');
		expect(translate('This removes the meal from your plan. The linked recipe stays unchanged.'))
			.toBe('Dadurch wird die Mahlzeit aus deinem Plan entfernt. Das verknüpfte Rezept bleibt unverändert.');
		expect(translate('Remove meal from the plan?')).toBe('Mahlzeit aus dem Plan entfernen?');

		expect(get(uiLanguage)).toBe('de');
		expect(get(numberLocale)).toBe('de-DE');
		expect(get(defaultCurrency)).toBe('CHF');
		expect(translate('Invite a member.')).toBe('Lade ein Mitglied ein.');
		expect(translate('Analytics dashboard')).toBe('Analyseübersicht');
		expect(translate('The list everyone can trust')).toBe('Eine Liste, auf die sich alle verlassen können');
		expect(translate('Manage modules.')).toBe('Module verwalten.');
		expect(translate('Open dashboard')).toBe('Dashboard öffnen');
		expect(translate('Network access')).toBe('Netzwerkzugriff');
		expect(translate('Allowed IP addresses and networks')).toBe('Erlaubte IP-Adressen und Netzwerke');
		expect(translate('Monthly distance')).toBe('Monatliche Fahrstrecke');
		expect(translate('Average monthly projection')).toBe('Durchschnittliche Monatsprognose');
		expect(translate('Swipe or scroll horizontally to view the full chart.')).toBe('Wische oder scrolle horizontal, um das vollständige Diagramm zu sehen.');
		expect(translate('Swipe or scroll horizontally to view all columns.')).toBe('Wische oder scrolle horizontal, um alle Spalten zu sehen.');
		expect(translate('Monthly distance chart description', { unit: 'km' })).toBe('Monatliche Fahrstrecke in km für die letzten 12 Monate, gefolgt von einer Durchschnittsprognose für die nächsten 3 Monate.');
		expect(translate('Add two visible odometer readings from the last 12 months to see monthly distance and an average projection for the next three months.')).toBe('Erfasse zwei sichtbare Kilometerstände aus den letzten 12 Monaten, um die monatliche Fahrstrecke und eine Durchschnittsprognose für die nächsten drei Monate zu sehen.');
		expect(translate('Choose the capabilities available to {name}.', { name: 'Alex' })).toBe('Lege fest, welche Berechtigungen Alex erhält.');
		expect(translate('Alert above {value} {unit} per interval', { value: '12,5', unit: 'kWh' })).toBe('Warnung über 12,5 kWh pro Intervall');
		expect(translate('Reorder ingredients')).toBe('Zutaten neu anordnen');
		expect(translate('Drag ingredient {number} to reorder', { number: 2 })).toBe('Zutat 2 zum Neuordnen ziehen');
		expect(translate('Move ingredient {number} up', { number: 2 })).toBe('Zutat 2 nach oben verschieben');
		expect(translate('Move ingredient {number} down', { number: 2 })).toBe('Zutat 2 nach unten verschieben');
		expect(translate('Moved ingredient to position {position}', { position: 3 })).toBe('Zutat an Position 3 verschoben');
		expect(translate(visibilityLabel('private'))).toBe('Privat');
		expect(translate(visibilityLabel('household'))).toBe('Gemeinsam');
		expect(translate('active administrators')).toBe('aktive Admins');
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
