import { execFileSync } from 'node:child_process';
import { test as base, expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * WP-CLI entry point: wp-env by default, or the command in WP_E2E_CLI
 * (space separated, e.g. "wp --path=/var/www/html") for a site run without wp-env.
 */
const CLI = process.env.WP_E2E_CLI
	? process.env.WP_E2E_CLI.split( ' ' )
	: [ 'npx', 'wp-env', 'run', 'cli', '--config=./.wp-env.test.json', '--', 'wp' ];

/**
 * Runs a WP-CLI command. Arguments are passed as an array, never through a shell.
 *
 * @param {string[]} args WP-CLI arguments.
 * @return {{ status: number, stdout: string, stderr: string }} Exit status and output.
 */
export function wpCli( args ) {
	const [ command, ...prefix ] = CLI;
	try {
		const stdout = execFileSync( command, [ ...prefix, ...args ], {
			encoding: 'utf8',
			timeout: 120_000,
			stdio: [ 'ignore', 'pipe', 'pipe' ],
		} );
		return { status: 0, stdout: stdout.trim(), stderr: '' };
	} catch ( error ) {
		if ( typeof error.status !== 'number' ) {
			throw error;
		}
		return {
			status: error.status,
			stdout: String( error.stdout ).trim(),
			stderr: String( error.stderr ).trim(),
		};
	}
}

/**
 * Runs a WP-CLI command that must succeed and returns its standard output.
 *
 * @param {string[]} args WP-CLI arguments.
 * @return {string} Standard output.
 */
export function wp( args ) {
	const result = wpCli( args );
	if ( 0 !== result.status ) {
		throw new Error( `wp ${ args.join( ' ' ) } failed (${ result.status }): ${ result.stderr }` );
	}
	return result.stdout;
}

/**
 * Parses the JSON printed on the last line of a command output (wp-env may print status lines before).
 *
 * @param {string} output Command output.
 * @return {any} Parsed value.
 */
export function lastJson( output ) {
	const lines = output.split( '\n' ).filter( ( line ) => /^[[{]/.test( line.trim() ) );
	return JSON.parse( lines[ lines.length - 1 ] );
}

/**
 * Policy used by most specs: three latest revisions plus everything from the last 30 days.
 * Seeded revision k is k days and 12 hours old, so 30 revisions (k = 0..29) match per parent.
 */
export const POLICY = {
	default: { keep_last: 3, keep_within_days: 30 },
	post_types: { page: false },
};

export const test = base.extend( {
	/**
	 * Fresh database for every test: content, plugin options and scheduling state are reset,
	 * the plugin is active, and 3 posts plus 3 pages with 200 revisions each are created.
	 */
	seeded: async ( {}, use ) => {
		wp( [ 'plugin', 'activate', 'revision-rotation' ] );
		const seeded = lastJson( wp( [ 'revision-rotation-e2e', 'seed', '--posts=3', '--pages=3', '--revisions=200' ] ) );

		await use( {
			...seeded,
			/** @return {Record<string, number>} Revisions (autosaves excluded) per post ID. */
			counts: () => lastJson( wp( [ 'revision-rotation-e2e', 'counts' ] ) ),
			/** @param {object} policy Option value. */
			configure: ( policy ) =>
				wp( [ 'option', 'update', 'revision_rotation_policies', '--format=json', JSON.stringify( policy ) ] ),
		} );
	},
} );

export { expect };
