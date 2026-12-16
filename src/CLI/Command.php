<?php
/**
 * WP-CLI commands.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\CLI;

use BeAPI\RevisionRotation\Policies;
use BeAPI\RevisionRotation\Pruner;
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
	 * @param string[]             $args       Positional arguments (unused).
	 * @param array<string, mixed> $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function prune( array $args, array $assoc_args ): void {
		$dry_run    = (bool) Utils\get_flag_value( $assoc_args, 'dry-run', false );
		$post_type  = (string) Utils\get_flag_value( $assoc_args, 'post_type', '' );
		$post_id    = (int) Utils\get_flag_value( $assoc_args, 'post_id', 0 );
		$batch_size = Utils\get_flag_value( $assoc_args, 'batch-size', 100 );
		$format     = (string) Utils\get_flag_value( $assoc_args, 'format', 'table' );

		if ( ! is_numeric( $batch_size ) || (int) $batch_size < 1 ) {
			WP_CLI::error( '--batch-size must be a strictly positive integer.' );
		}
		$batch_size = (int) $batch_size;

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post || 'revision' === $post->post_type ) {
				WP_CLI::error( sprintf( 'Post %d does not exist.', $post_id ) );
			}
			if ( '' !== $post_type && $post_type !== $post->post_type ) {
				WP_CLI::error( sprintf( 'Post %d is a "%s", not a "%s".', $post_id, $post->post_type, $post_type ) );
			}
		}

		if ( '' !== $post_type && null === Policies::for_post_type( $post_type ) ) {
			WP_CLI::error( sprintf( 'No retention policy applies to post type "%s".', $post_type ) );
		}

		$totals = array();
		$failed = 0;
		$total  = $post_id > 0 ? 1 : $this->count_parents( $post_type );
		// Progress goes to STDERR through WP-CLI; keep it out of machine-readable runs.
		$progress = 'table' === $format ? Utils\make_progress_bar( $dry_run ? 'Simulating' : 'Pruning', $total ) : null;

		foreach ( $this->parents( $post_type, $post_id, $batch_size ) as $parent_id ) {
			$result = Pruner::prune_post( $parent_id, $dry_run );
			$progress?->tick();

			if ( null === $result ) {
				continue;
			}

			$row = $totals[ $result->post_type ] ?? array(
				'post_type' => $result->post_type,
				'posts'     => 0,
				'revisions' => 0,
				'kept'      => 0,
				'deleted'   => 0,
				'failed'    => 0,
			);
			++$row['posts'];
			$row['revisions'] += count( $result->kept ) + count( $result->deleted ) + count( $result->failed );
			$row['kept']      += count( $result->kept );
			$row['deleted']   += count( $result->deleted );
			$row['failed']    += count( $result->failed );
			$failed           += count( $result->failed );

			$totals[ $result->post_type ] = $row;
		}
		$progress?->finish();

		Utils\format_items( $format, array_values( $totals ), array( 'post_type', 'posts', 'revisions', 'kept', 'deleted', 'failed' ) );

		$deleted = array_sum( array_column( $totals, 'deleted' ) );
		if ( $failed > 0 ) {
			WP_CLI::error( sprintf( '%d revision(s) deleted, %d deletion(s) failed.', $deleted, $failed ) );
		}

		if ( 'table' === $format ) {
			WP_CLI::success( $dry_run ? sprintf( 'Dry run: %d revision(s) would be deleted.', $deleted ) : sprintf( '%d revision(s) deleted.', $deleted ) );
		}
	}

	/**
	 * Counts parent posts having revisions, for the progress bar.
	 *
	 * @param string $post_type Optional post type restriction.
	 *
	 * @return int
	 */
	private function count_parents( string $post_type ): int {
		global $wpdb;

		if ( '' === $post_type ) {
			return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_parent) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT r.post_parent) FROM {$wpdb->posts} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type = %s",
				$post_type
			)
		);
	}

	/**
	 * Yields parent post IDs having revisions, by ascending ID cursor.
	 *
	 * The cursor stays stable while revisions are deleted, unlike an OFFSET.
	 *
	 * @param string $post_type  Optional post type restriction.
	 * @param int    $post_id    Optional single parent.
	 * @param int    $batch_size Parents per query.
	 *
	 * @return \Generator<int>
	 */
	private function parents( string $post_type, int $post_id, int $batch_size ): \Generator {
		global $wpdb;

		if ( $post_id > 0 ) {
			yield $post_id;
			return;
		}

		$cursor = 0;
		do {
			if ( '' === $post_type ) {
				$sql = $wpdb->prepare(
					"SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent > %d ORDER BY post_parent ASC LIMIT %d",
					$cursor,
					$batch_size
				);
			} else {
				$sql = $wpdb->prepare(
					"SELECT DISTINCT r.post_parent FROM {$wpdb->posts} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type = %s AND r.post_parent > %d ORDER BY r.post_parent ASC LIMIT %d",
					$post_type,
					$cursor,
					$batch_size
				);
			}

			$ids = array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			foreach ( $ids as $id ) {
				yield $id;
			}

			$cursor = empty( $ids ) ? $cursor : end( $ids );
			// Releases the object cache filled by the batch on long runs.
			wp_cache_flush_runtime();
		} while ( count( $ids ) === $batch_size );
	}
}
