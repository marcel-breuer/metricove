import type { AnalyticsWidget } from './analytics';
import type { MealPlanSlot } from './meal-planning';
import type { PantryItem } from './pantry';
import type { ShoppingItem, ShoppingList } from './shopping';
import type { HouseholdTask } from './tasks';

export type DashboardDueState = 'overdue' | 'today' | 'this_week';

export type DashboardTask = HouseholdTask & { due_state: DashboardDueState };

export type DashboardReminder = {
	id: number;
	title: string;
	due_on: string;
	href: string;
	is_read: boolean;
	due_state: DashboardDueState;
};

export type DashboardUtilityReading = {
	id: number;
	meter_id: number;
	meter_name: string;
	reading_date: string;
	value: string;
	unit: string;
	trend?: Array<{ end_date: string; consumption: string }>;
};

export type DashboardOdometerReading = {
	id: number;
	vehicle_id: number;
	vehicle_name: string;
	reading_date: string;
	value: string;
	unit: string;
	source: 'odometer' | 'maintenance' | 'fuel';
};

export type TodayDashboard = {
	date: string;
	first_run: boolean;
	onboarding_modules: string[];
	cards: {
		due?: { tasks: DashboardTask[]; reminders: DashboardReminder[] };
		meals?: { slots: MealPlanSlot[] };
		shopping?: { lists: ShoppingList[]; active_list: ShoppingList | null; items: ShoppingItem[] };
		pantry?: { items: PantryItem[] };
		readings?: {
			utilities?: DashboardUtilityReading[];
			vehicles?: DashboardOdometerReading[];
			can_add_utility?: boolean;
			can_add_vehicle?: boolean;
		};
		analytics?: { widgets: AnalyticsWidget[] };
	};
};
