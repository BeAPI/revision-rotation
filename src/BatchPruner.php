<?php
/**
 * Pruning of existing content in batches.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

use InvalidArgumentException;

/**
 * Walks parent posts having revisions and prunes each one.
 *
 * Kept free of WP-CLI so that it can run from a command, a cron event or a test.
 */
final class BatchPruner {

	/**
	 * Report columns, in display order.
	 */
	public const COLUMNS = array( 'post_type', 'posts', 'revisions', 'kept', 'deleted', 'failed' );

	/**
	 * Validates the selection.
	 *
	 * @param string $post_type  Restrict to one post type ('' = every managed post type).
	 * @param int    $post_id    Restrict to one parent post (0 = all).
	 * @param int    $batch_size Parent posts read per query.
	 * @param bool   $dry_run    Report without deleting.
	 *
	 * @throws InvalidArgumentException When the selection is invalid.
	 */
	public function __construct(
		private readonly string $post_type = '',
		private readonly int $post_id = 0,
		private readonly int $batch_size = 100,
		private readonly bool $dry_run = false,
	) {
		if ( $batch_size < 1 ) {
			throw new InvalidArgumentException( 'The batch size must be a strictly positive integer.' );
		}

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post || 'revision' === $post->post_type ) {
				throw new InvalidArgumentException( sprintf( 'Post %d does not exist.', $post_id ) );
			}
			if ( '' !== $post_type && $post_type !== $post->post_type ) {
				throw new InvalidArgumentException( sprintf( 'Post %d is a "%s", not a "%s".', $post_id, $post->post_type, $post_type ) );
			}
		}

		if ( '' !== $post_type && null === Policies::for_post_type( $post_type ) ) {
			throw new InvalidArgumentException( sprintf( 'No retention policy applies to post type "%s".', $post_type ) );
		}
	}

	/**
	 * Counts the parent posts that will be visited.
	 *
	 * @return int
	 */
	public function count(): int {
		global $wpdb;

		if ( $this->post_id > 0 ) {
			return 1;
		}

		if ( '' === $this->post_type ) {
			return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_parent) FROM {$wpdb->posts} WHERE post_type = 'revision'" );
		}

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT r.post_parent) FROM {$wpdb->posts} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type = %s",
				$this->post_type
			)
		);
	}

	/**
	 * Prunes every selected post. Memory stays bounded: only totals per post type are kept.
	 *
	 * @param callable|null $on_post Called after each visited post with its PruneResult or null.
	 *
	 * @return array<string, array<string, int|string>> Totals per post type, keyed by post type.
	 */
	public function run( ?callable $on_post = null ): array {
		$totals = array();

		foreach ( $this->parents() as $parent_id ) {
			$result = Pruner::prune_post( $parent_id, $this->dry_run );
			if ( null !== $on_post ) {
				$on_post( $result );
			}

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

			$totals[ $result->post_type ] = $row;
		}

		return $totals;
	}

	/**
	 * Yields parent post IDs having revisions, by ascending ID cursor.
	 *
	 * The cursor stays stable while revisions are deleted, unlike an OFFSET.
	 *
	 * @return \Generator<int>
	 */
	private function parents(): \Generator {
		global $wpdb;

		if ( $this->post_id > 0 ) {
			yield $this->post_id;
			return;
		}

		$cursor = 0;
		do {
			if ( '' === $this->post_type ) {
				$sql = $wpdb->prepare(
					"SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent > %d ORDER BY post_parent ASC LIMIT %d",
					$cursor,
					$this->batch_size
				);
			} else {
				$sql = $wpdb->prepare(
					"SELECT DISTINCT r.post_parent FROM {$wpdb->posts} r INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type = %s AND r.post_parent > %d ORDER BY r.post_parent ASC LIMIT %d",
					$this->post_type,
					$cursor,
					$this->batch_size
				);
			}

			$ids = array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			foreach ( $ids as $id ) {
				yield $id;
			}

			$cursor = empty( $ids ) ? $cursor : end( $ids );
			// Releases the in-memory object cache filled by the batch on long runs.
			wp_cache_flush_runtime();
		} while ( count( $ids ) === $this->batch_size );
	}
}
