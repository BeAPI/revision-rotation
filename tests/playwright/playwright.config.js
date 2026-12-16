import { join } from 'node:path';
import { defineConfig, devices } from '@playwright/test';

const ARTIFACTS = join( process.cwd(), 'artifacts' );

process.env.STORAGE_STATE_PATH ??= join( ARTIFACTS, 'storage-states/admin.json' );

/*
 * Every test reseeds the same WordPress database: one worker, no retries, so
 * that a failure is never hidden by a rerun or by another test's data.
 */
export default defineConfig( {
	testDir: './specs',
	outputDir: join( ARTIFACTS, 'test-results' ),
	globalSetup: './global-setup.js',
	forbidOnly: Boolean( process.env.CI ),
	fullyParallel: false,
	workers: 1,
	retries: 0,
	timeout: 120_000,
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : 'list',
	use: {
		baseURL: process.env.WP_BASE_URL || 'http://localhost:8889',
		storageState: process.env.STORAGE_STATE_PATH,
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
		video: 'off',
		...devices[ 'Desktop Chrome' ],
		launchOptions: {
			// Lets a machine with a pre-installed Chromium skip `playwright install`.
			executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH || undefined,
		},
	},
	webServer: process.env.WP_E2E_CLI
		? undefined
		: {
				command: 'npm run env:start-ci',
				port: 8889,
				timeout: 300_000,
				reuseExistingServer: true,
		  },
} );
