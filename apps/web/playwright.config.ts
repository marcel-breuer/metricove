import { defineConfig, devices } from '@playwright/test';

export default defineConfig({
	testDir: './e2e',
	testMatch: '**/*.playwright.ts',
	fullyParallel: true,
	reporter: [['list'], ['html', { outputFolder: 'playwright-report', open: 'never' }]],
	use: { baseURL: 'http://127.0.0.1:4173', ...devices['Desktop Chrome'] },
	webServer: {
		command: 'bun run --bun build && bun run preview --host 0.0.0.0 --port 4173',
		url: 'http://127.0.0.1:4173',
		reuseExistingServer: !process.env.CI,
		timeout: 180_000
	}
});
