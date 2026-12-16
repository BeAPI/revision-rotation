import { test, expect, wp, wpCli, lastJson, POLICY } from '../utils/fixtures';

/**
 * Totals printed by `wp revision-rotation prune --format=json`, keyed by post type.
 *
 * @param {string[]} extra Extra arguments.
 * @return {Record<string, object>} Totals per post type.
 */
function prune( extra = [] ) {
	const rows = lastJson( wp( [ 'revision-rotation', 'prune', '--format=json', ...extra ] ) );
	return Object.fromEntries( rows.map( ( row ) => [ row.post_type, row ] ) );
}

test.describe( 'wp revision-rotation prune', () => {
	test( 'dry run reports the deletions and deletes nothing', async ( { seeded } ) => {
		seeded.configure( POLICY );
		const before = seeded.counts();

		const totals = prune( [ '--dry-run' ] );

		expect( totals ).toEqual( {
			post: { post_type: 'post', posts: 3, revisions: 600, kept: 90, deleted: 510, failed: 0 },
		} );
		expect( seeded.counts() ).toEqual( before );
	} );

	test( 'prune applies the policy to every managed post type and is idempotent', async ( { seeded } ) => {
		seeded.configure( POLICY );

		expect( prune().post.deleted ).toBe( 510 );

		const counts = seeded.counts();
		seeded.post.forEach( ( id ) => expect( counts[ id ] ).toBe( 30 ) );
		seeded.page.forEach( ( id ) => expect( counts[ id ] ).toBe( 200 ) );
		expect( prune() ).toEqual( {
			post: { post_type: 'post', posts: 3, revisions: 90, kept: 90, deleted: 0, failed: 0 },
		} );
	} );

	test( 'prune is restricted to one post type, and to one post', async ( { seeded } ) => {
		seeded.configure( { default: { keep_last: 5 } } );

		expect( Object.keys( prune( [ '--post_type=page' ] ) ) ).toEqual( [ 'page' ] );
		expect( prune( [ `--post_id=${ seeded.post[ 0 ] }` ] ).post.posts ).toBe( 1 );

		const counts = seeded.counts();
		seeded.page.forEach( ( id ) => expect( counts[ id ] ).toBe( 5 ) );
		expect( counts[ seeded.post[ 0 ] ] ).toBe( 5 );
		expect( counts[ seeded.post[ 1 ] ] ).toBe( 200 );
	} );

	test( 'small batches give the same result as one batch', async ( { seeded } ) => {
		seeded.configure( POLICY );

		expect( prune( [ '--batch-size=1' ] ).post.deleted ).toBe( 510 );
	} );

	test( 'the daily cron event prunes like the command', async ( { seeded } ) => {
		seeded.configure( POLICY );

		wp( [ 'cron', 'event', 'run', 'revision_rotation_scheduled_prune' ] );

		const counts = seeded.counts();
		seeded.post.forEach( ( id ) => expect( counts[ id ] ).toBe( 30 ) );
	} );

	test( 'invalid arguments fail without deleting anything', async ( { seeded } ) => {
		seeded.configure( POLICY );
		const before = seeded.counts();

		const unmanaged = wpCli( [ 'revision-rotation', 'prune', '--post_type=page' ] );
		const batch = wpCli( [ 'revision-rotation', 'prune', '--batch-size=0' ] );

		expect( unmanaged.status ).not.toBe( 0 );
		expect( unmanaged.stderr ).toContain( 'No retention policy applies to post type page.' );
		expect( batch.status ).not.toBe( 0 );

		// An empty variable in a script (`--post_id=$ID`) must not widen the run to every post.
		for ( const arg of [ '--post_id=', '--post_id=0', '--post_id=abc', '--post_type=' ] ) {
			const result = wpCli( [ 'revision-rotation', 'prune', arg ] );
			expect( result.status, arg ).not.toBe( 0 );
		}
		expect( seeded.counts() ).toEqual( before );
	} );
} );
