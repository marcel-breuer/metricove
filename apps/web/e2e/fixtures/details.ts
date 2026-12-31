import type { NotesResponse, PersonalNote } from '../../src/lib/notes';
import type { RecipeResponse } from '../../src/lib/recipes';
import type { ShoppingItem, ShoppingList } from '../../src/lib/shopping';
import type { TrackerResponse } from '../../src/lib/tracking';
import type { UtilitiesResponse } from '../../src/lib/utilities';
import type { UtilityCostSummary, UtilityTariff } from '../../src/lib/utility-tariffs';
import type { VehicleCostSummary } from '../../src/lib/vehicle-cost-summary';
import type { VehicleResponse } from '../../src/lib/vehicles';

const dates = { created_at: '2026-10-01T10:00:00Z', updated_at: '2026-12-01T10:00:00Z' };

export const pantryNote = {
	id: 1,
	title: 'Pantry inventory',
	preview: 'Check the pantry on Saturday.',
	body: 'Check the pantry on Saturday.\n\n- Count the rice\n- Check the dates on the beans',
	markdown_html: '<p>Check the pantry on Saturday.</p><ul><li>Count the rice</li><li>Check the dates on the beans</li></ul>',
	folder: { id: 1, name: 'Household' },
	tags: [{ id: 1, name: 'Kitchen' }],
	shared_with_household: false,
	is_owner: true,
	can_edit: true,
	can_share: true,
	archived_at: null,
	version: 1,
	...dates
} satisfies PersonalNote;

const trackerField = {
	key: 'temperature', label: 'Temperature', type: 'number', unit: '°C',
	required: true, minimum: '0.000', maximum: '50.000'
} as const;

const { key, label, type, unit } = trackerField;
const trackerValue = { key, label, type, unit };

const trackerSchema = {
	name: 'Greenhouse conditions',
	description: 'Afternoon readings from the greenhouse.',
	fields: [trackerField]
};

const tariffSummary = {
	currency: 'EUR', consumption: '84.000', cost: '38.88', base_fees: '12.00',
	forecast_yearly: '466.56', advance_payment: '40.00', advance_status: 'over',
	advance_difference: '1.12', cost_unavailable_reason: null, forecast_unavailable_reason: null,
	advance_unavailable_reason: null, unavailable_reason: null
} satisfies UtilityCostSummary;

const meterReading = {
	id: 1, reading_date: '2026-11-01', value: '1240.000', unit: 'kWh', note: null,
	photo_url: null, consumption_since_previous: null, days_since_previous: null, alert: false,
	revision_count: 0, can_edit: true, ...dates
};

const odometerReading = {
	id: 1, source: 'odometer', reading_date: '2026-11-01', value: '42000.000', unit: 'km',
	distance_since_previous: null, days_since_previous: null, note: 'Start of month reading.',
	revision_count: 0, can_edit: true, ...dates
} as const;

const shoppingList = {
	id: 1, name: 'Weekly groceries', visibility: 'household', is_private: false, version: 1,
	categories: ['Produce'], item_count: 1, open_item_count: 1, can_edit: true, can_add_items: true, ...dates
} satisfies ShoppingList;

const shoppingItem = {
	id: 1, ingredient_id: null, name: 'Apples', category: 'Produce', quantity: '4.000', unit: null,
	sort_order: 1, is_checked: false, checked_at: null, checked_by: null, pantry_received: false,
	version: 1, can_edit: true, ...dates
} satisfies ShoppingItem;

export const detailResponses: Readonly<Record<string, object>> = {
	'/api/shopping/lists': { lists: [shoppingList] },
	'/api/shopping/lists/1': { list: shoppingList, items: [shoppingItem] },
	'/api/notes/1': { note: pantryNote } satisfies NotesResponse,
	'/api/recipes/1': {
		recipe: {
			id: 1, title: 'Lemon lentil soup', category: 'Dinner',
			instructions: '1. Rinse the lentils.\n2. Simmer until tender.',
			servings: 4, preparation_minutes: 35, visibility: 'household', is_favorite: true,
			can_edit: true, can_change_visibility: true, needs_review: false, photo_url: null,
			photo_is_pdf: false, ingredients: [
				{ id: 1, position: 0, ingredient_id: null, name: 'Red lentils', quantity: '250.000', unit: 'g', note: 'Rinsed' },
				{ id: 2, position: 1, ingredient_id: null, name: 'Lemon juice', quantity: '30.000', unit: 'ml', note: null }
			],
			updated_at: dates.updated_at
		}
	} satisfies RecipeResponse,
	'/api/tracking/trackers/1': {
		tracker: {
			id: 1, ...trackerSchema, visibility: 'household', schema_version: 1, can_manage_schema: true,
			fields: [{ ...trackerField, id: 1, active: true, created_version: 1, retired_version: null, sort_order: 0 }],
			...dates
		},
		schema_revisions: [{ version: 1, schema: trackerSchema, created_at: dates.created_at }]
	} satisfies TrackerResponse,
	'/api/tracking/trackers/1/entries': {
		entries: [
			{ id: 2, tracker_id: 1, schema_version: 1, recorded_at: '2026-12-01T14:00:00Z',
				note: 'Vents open.', attachment: null, can_edit: true,
				values: [{ ...trackerValue, value: '22.000' }], ...dates },
			{ id: 1, tracker_id: 1, schema_version: 1, recorded_at: '2026-11-30T14:00:00Z',
				note: 'Cloudy afternoon.', attachment: null, can_edit: true,
				values: [{ ...trackerValue, value: '19.000' }], ...dates }
		],
		has_more: false
	} satisfies TrackerResponse,
	'/api/utilities/meters/1': {
		meter: {
			id: 1, name: 'Kitchen electricity', meter_type: 'electricity', meter_label: 'Electricity',
			unit: 'kWh', description: 'Kitchen circuit submeter.', visibility: 'household',
			alert_threshold: '100.000', ...dates
		},
		readings: [
			{ ...meterReading, reading_date: '2026-08-01', value: '1200.000' },
			{ ...meterReading, id: 2, reading_date: '2026-12-31', value: '1324.000',
				consumption_since_previous: '124.000', days_since_previous: 152, note: 'Monthly reading.' }
		],
		monthly: {
			months: [
				{ month: '2026-08', consumption: '25.000000', projected: null, measured_days: 31, days_in_month: 31 },
				{ month: '2026-09', consumption: '25.000000', projected: null, measured_days: 30, days_in_month: 30 },
				{ month: '2026-10', consumption: '25.000000', projected: null, measured_days: 31, days_in_month: 31 },
				{ month: '2026-11', consumption: '25.000000', projected: null, measured_days: 30, days_in_month: 30 },
				{ month: '2026-12', consumption: '24.000000', projected: '24.800000', measured_days: 30, days_in_month: 31 },
				{ month: '2027-01', consumption: null, projected: '25.600000', measured_days: 0, days_in_month: 31 }
			],
			average_daily: '0.819672', average_monthly: '25.600000'
		}
	} satisfies UtilitiesResponse,
	'/api/utilities/meters/1/tariffs': {
		tariffs: [{ id: 1, valid_from: '2026-10-01', unit_price: '0.3200', base_fee_monthly: '12.00',
			advance_payment_monthly: '40.00', note: null, version: 1 }] satisfies UtilityTariff[],
		can_create: true,
		can_edit: true
	},
	'/api/utilities/meters/1/cost-summary': tariffSummary,
	'/api/vehicles/1': {
		vehicle: { id: 1, name: 'Family hatchback', make: 'Toyota', model: 'Yaris', model_year: 2020,
			fuel_type: 'hybrid', odometer_unit: 'km', description: 'Shared household car.', visibility: 'household', ...dates },
		distance_trend: { unit: 'km', months: [{ period: '2026-11', distance: '480.000' }],
			average_monthly_distance: '480.000', projection: [{ period: '2027-01', distance: '480.000' }], has_data: true },
		latest_odometer: { value: '42480.000', date: '2026-12-01', source: 'odometer' },
		odometer_readings: [
			odometerReading,
			{ ...odometerReading, id: 2, reading_date: '2026-12-01', value: '42480.000',
				distance_since_previous: '480.000', days_since_previous: 30, note: null }
		],
		maintenance_records: [{ id: 1, title: 'Winter inspection', service_type: 'inspection',
			occurred_on: '2026-11-15', next_due_on: '2027-11-15', odometer_value: '42200.000',
			odometer_unit: 'km', note: 'Checked tire pressure.', can_edit: true }],
		insurance_policies: [{ id: 1, provider: 'Example Mutual', coverage_type: 'comprehensive',
			valid_from: '2026-01-01', valid_until: '2027-12-31', note: null, status: 'active', can_edit: true }],
		costs: [{ id: 1, category: 'maintenance', amount: '84.50', currency: 'EUR',
			period_start: '2026-11-15', period_end: null, period: 'once', description: 'Winter inspection',
			fuel_liters: null, fuel_unit_price: null, fuel_odometer_value: null, fuel_full_tank: false,
			fuel_consumption_l_per_100km: null, fuel_consumption_unavailable_reason: null,
			charging_kwh: null, charging_unit_price: null, charging_odometer_value: null,
			charging_charger_type: null, charging_start_soc: null, charging_end_soc: null, charging_full_charge: false,
			charging_location: null, charging_consumption_kwh_per_100km: null, charging_consumption_unavailable_reason: null,
			fuel_cost_per_km: null, charging_cost_per_km: null, can_edit: true,
			invoice_url: null, invoice_name: null, invoice_mime: null }],
		active_insurance_count: 1,
		has_more_odometer_readings: false, has_more_maintenance_records: false,
		has_more_insurance_policies: false, has_more_costs: false
	} satisfies VehicleResponse,
	'/api/vehicles/1/cost-summary': {
		vehicle: { id: 1, name: 'Family hatchback' }, year: 2026, distance: '480.000',
		distance_unit: 'km', unavailable_reason: null,
		currencies: [{ currency: 'EUR', categories: { fuel: '0.00', charging: '0.00', insurance: '0.00',
			maintenance: '84.50', other: '0.00' }, total: '84.50', monthly_average: '7.04', cost_per_km: '0.1760' }]
	} satisfies VehicleCostSummary,
	'/api/admin/members/1/module-permissions': {
		member: { id: 1, name: 'Test User' },
		modules: [{ key: 'recipes', label: 'Recipes', description: 'Organize household recipes.', enabled: true,
			capabilities: { view: true, create: true, edit: true, manage: true } }]
	}
};
