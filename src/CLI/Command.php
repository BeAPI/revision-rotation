<?php
/**
 * WP-CLI commands.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\CLI;

use BeAPI\RevisionRotation\BatchPruner;
use cli\progress\Bar;
use InvalidArgumentException;
use WP_CLI;
use WP_CLI\Utils;

/**
 * Applies revision retention policies to existing content.
 *
 * ## EXAMPLES
 *
 *     # Preview what the policies would delete on the current site.
 *     $ wp revision-rotation prune --dry-run
 *
 *     # Prune pages only, 200 parent posts per batch.
 *     $ wp revision-rotation prune --post_type=page --batch-size=200
 */
final class Command extends \WP_CLI_Command {

	/**
	 * Prunes revisions of existing posts according to their post type policy.
	 *
	 * Post types without a policy are skipped. Autosaves are never touched.
	 * Runs on the site selected by --url; loop over sites for a whole network.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post-type>]
	 * : Restrict to one post type.
	 *
	 * [--post_id=<id>]
	 * : Restrict to one parent post.
	 *
	 * [--batch-size=<size>]
	 * : Number of parent posts read per batch.
	 * ---
	 * default: 100
	 * ---
	 *
	 * [--dry-run]
	 * : Report what would be deleted without deleting anything.
	 *
	 * [--format=<format>]
	 * : Format of the per post type summary.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - yaml
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Preview on posts only.
	 *     $ wp revision-rotation prune --post_type=post --dry-run
	 *     +-----------+-------+-----------+------+---------+--------+
	 *     | post_type | posts | revisions | kept | deleted | failed |
	 *     +-----------+-------+-----------+------+---------+--------+
	 *     | post      | 42    | 1830      | 512  | 1318    | 0      |
	 *     +-----------+-------+-----------+------+---------+--------+
	 *     Success: Dry run: 1318 revision(s) would be deleted.
	 *
	 * @param string[]                   $args       Positional arguments (unused).
	 * @param array<string, bool|string> $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function prune( array $args, array $assoc_args ): void {
		$dry_run    = (bool) Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$batch_size = $assoc_args['batch-size'] ?? '100';
		$format     = (string) ( $assoc_args['format'] ?? 'table' );

		if ( ! is_numeric( $batch_size ) ) {
			WP_CLI::error( '--batch-size must be a strictly positive integer.' );
		}

		try {
			$pruner = new BatchPruner(
				(string) ( $assoc_args['post_type'] ?? '' ),
				(int) ( $assoc_args['post_id'] ?? 0 ),
				(int) $batch_size,
				$dry_run
			);
		} catch ( InvalidArgumentException $exception ) {
			WP_CLI::error( $exception->getMessage() );
			return;
		}

		// Keep machine-readable output clean: progress only with the table format.
		$progress = 'table' === $format ? Utils\make_progress_bar( $dry_run ? 'Simulating' : 'Pruning', $pruner->count() ) : null;
		// make_progress_bar() returns a NoOp when the output is not a terminal: nothing to tick then.
		$progress = $progress instanceof Bar ? $progress : null;
		$totals   = $pruner->run( static fn() => $progress?->tick() );
		$progress?->finish();

		Utils\format_items( $format, array_values( $totals ), BatchPruner::COLUMNS );

		$deleted = array_sum( array_column( $totals, 'deleted' ) );
		$failed  = array_sum( array_column( $totals, 'failed' ) );
		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( '%d revision(s) deleted, %d deletion(s) failed.', $deleted, $failed ) );
		}

		if ( 'table' === $format ) {
			WP_CLI::success( $dry_run ? sprintf( 'Dry run: %d revision(s) would be deleted.', $deleted ) : sprintf( '%d revision(s) deleted.', $deleted ) );
		}
	}
}
