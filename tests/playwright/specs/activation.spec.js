import { test, expect, wp, POLICY } from '../utils/fixtures';

const HOOK = 'revision_rotation_scheduled_prune';

/**
 * Number of scheduled events of the plugin hook.
 *
 * @return {number} Event count.
 */
function scheduledEvents() {
	return Number( wp( [ 'cron', 'event', 'list', `--hook=${ HOOK }`, '--format=count' ] ).split( '\n' ).pop() );
}

test.describe( 'Plugin activation', () => {
	test( 'activating from the Plugins screen deletes nothing and schedules the daily run', async ( {
		admin,
		page,
		seeded,
	} ) => {
		seeded.configure( POLICY );
		wp( [ 'plugin', 'deactivate', 'revision-rotation' ] );
		expect( scheduledEvents() ).toBe( 0 );
		const before = seeded.counts();

		await admin.visitAdminPage( 'plugins.php' );
		await page.getByRole( 'link', { name: 'Activate Revision Rotation', exact: true } ).click();

		await expect( page.getByText( 'Plugin activated.' ) ).toBeVisible();
		expect( seeded.counts() ).toEqual( before );
		expect( scheduledEvents() ).toBe( 1 );
	} );

	test( 'deactivating from the Plugins screen removes the daily run and keeps revisions', async ( {
		admin,
		page,
		seeded,
	} ) => {
		seeded.configure( POLICY );
		await admin.visitAdminPage( 'plugins.php' );
		expect( scheduledEvents() ).toBe( 1 );
		const before = seeded.counts();

		await page.getByRole( 'link', { name: 'Deactivate Revision Rotation', exact: true } ).click();

		await expect( page.getByText( 'Plugin deactivated.' ) ).toBeVisible();
		expect( scheduledEvents() ).toBe( 0 );
		expect( seeded.counts() ).toEqual( before );
	} );
} );
