import { expect, type Locator } from '@playwright/test';

type DetailCase = {
	path: string;
	title: string;
	verify: (main: Locator) => Promise<void>;
};

function listWith(item: string): DetailCase['verify'] {
	return async (main) => {
		await expect(main.getByRole('list').getByRole('listitem').filter({ hasText: item })).toBeVisible();
	};
}

export const detailCases: DetailCase[] = [
	{ path: '/modules/shopping', title: 'Shopping', verify: listWith('Apples') },
	{ path: '/modules/notes/1', title: 'Pantry inventory', verify: listWith('Count the rice') },
	{ path: '/modules/recipes/1', title: 'Lemon lentil soup', verify: listWith('Red lentils') },
	{ path: '/modules/vehicles/1', title: 'Family hatchback', verify: listWith('Maintenance') },
	{ path: '/modules/vehicles/1?tab=odometer', title: 'Family hatchback', verify: listWith('Start of month reading.') },
	{ path: '/modules/vehicles/1?tab=maintenance', title: 'Family hatchback', verify: listWith('Winter inspection') },
	{ path: '/modules/vehicles/1?tab=insurance', title: 'Family hatchback', verify: listWith('Example Mutual') },
	{ path: '/modules/vehicles/1?tab=costs', title: 'Family hatchback', verify: listWith('Winter inspection') },
	{ path: '/modules/tracking/1', title: 'Greenhouse conditions', verify: async (main) => { await expect(main.getByText('Afternoon readings from the greenhouse.')).toBeVisible(); } },
	{
		path: '/modules/tracking/1?tab=history',
		title: 'Greenhouse conditions',
		async verify(main) {
			const table = main.getByRole('table');
			await expect(table.getByRole('columnheader', { name: 'Temperature (°C)' })).toBeVisible();
			const row = table.getByRole('row').filter({ hasText: 'Vents open.' });
			await expect(row.getByRole('rowheader')).toBeVisible();
			await expect(row.getByRole('cell', { name: 'Vents open.' })).toBeVisible();
		}
	},
	{ path: '/modules/tracking/1?tab=fields', title: 'Greenhouse conditions', verify: listWith('Temperature') },
	{ path: '/modules/utilities/1', title: 'Kitchen electricity', verify: listWith('monthly base fee') },
	{ path: '/modules/utilities/1?tab=readings', title: 'Kitchen electricity', verify: listWith('Monthly reading.') },
	{
		path: '/modules/utilities/1?tab=settings',
		title: 'Kitchen electricity',
		async verify(main) {
			await expect(main.getByRole('heading', { level: 2, name: 'Settings' })).toBeVisible();
		}
	},
	{
		path: '/admin/members/1/modules',
		title: 'Settings',
		async verify(main) {
			await expect(main.getByRole('listitem').getByRole('heading', { name: 'Recipes' })).toBeVisible();
			await expect(main.getByRole('checkbox', { name: 'View permission for Recipes' })).toBeChecked();
		}
	}
];
