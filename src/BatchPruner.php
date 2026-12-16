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
	 * ID of the last parent post visited by run(), 0 before any.
	 *
	 * @var int
	 */
	private int $last_visited = 0;

	/**
	 * Whether the last run() visited every selected post.
	 *
	 * @var bool
	 */
	private bool $completed = false;

	/**
	 * Validates the selection.
	 *
	 * @param string $post_type  Restrict to one post type ('' = every managed post type).
	 * @param int    $post_id    Restrict to one parent post (0 = all).
	 * @param int    $batch_size Parent posts read per query.
	 * @param bool   $dry_run    Report without deleting.
	 * @param int    $after      Visit only parent posts with a higher ID (resume cursor).
	 *
	 * @throws InvalidArgumentException When the selection is invalid.
	 */
	public function __construct(
		private readonly string $post_type = '',
		private readonly int $post_id = 0,
		private readonly int $batch_size = 100,
		private readonly bool $dry_run = false,
		private readonly int $after = 0,
	) {
		if ( $batch_size < 1 ) {
			throw new InvalidArgumentException( 'The batch size must be a strictly positive integer.' );
		}

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );
			if ( ! $post instanceof \WP_Post || 'revision' === $post->post_type ) {
				throw new InvalidArgumentException( esc_html( sprintf( 'Post %d does not exist.', $post_id ) ) );
			}
			if ( '' !== $post_type && $post_type !== $post->post_type ) {
				throw new InvalidArgumentException( esc_html( sprintf( 'Post %d is a %s, not a %s.', $post_id, $post->post_type, $post_type ) ) );
			}
		}

		if ( '' !== $post_type && null === Policies::for_post_type( $post_type ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'No retention policy applies to post type %s.', $post_type ) ) );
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
			// Bulk maintenance query on the revisions themselves: no WordPress API covers it, and caching would serve stale counts.
			return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT post_parent) FROM {$wpdb->posts} WHERE post_type = 'revision'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Same bulk query, scoped to one post type.
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT r.post_parent) FROM %i r INNER JOIN %i p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type = %s",
				$wpdb->posts,
				$wpdb->posts,
				$this->post_type
			)
		);
	}

	/**
	 * Prunes every selected post. Memory stays bounded: only totals per post type are kept.
	 *
	 * @param callable|null $on_post     Called after each visited post with its PruneResult or null.
	 * @param callable|null $should_stop Called after each visited post; returning true ends the run.
	 *
	 * @return array<string, array{post_type: string, posts: int, revisions: int, kept: int, deleted: int, failed: int}> Totals per post type, keyed by post type.
	 */
	public function run( ?callable $on_post = null, ?callable $should_stop = null ): array {
		$totals          = array();
		$this->completed = false;

		foreach ( $this->parents() as $parent_id ) {
			$result             = Pruner::prune_post( $parent_id, $this->dry_run );
			$this->last_visited = $parent_id;
			if ( null !== $on_post ) {
				$on_post( $result );
			}

			if ( null !== $result ) {
				$totals[ $result->post_type ] = $this->add( $totals[ $result->post_type ] ?? null, $result );
			}

			if ( null !== $should_stop && true === $should_stop() ) {
				return $totals;
			}
		}

		$this->completed = true;

		return $totals;
	}

	/**
	 * ID of the last parent post visited by run(), 0 before any.
	 *
	 * @return int
	 */
	public function last_visited(): int {
		return $this->last_visited;
	}

	/**
	 * Whether the last run() visited every selected post, rather than stopping early.
	 *
	 * @return bool
	 */
	public function completed(): bool {
		return $this->completed;
	}

	/**
	 * Adds a post result to the totals of its post type.
	 *
	 * @param array{post_type: string, posts: int, revisions: int, kept: int, deleted: int, failed: int}|null $row    Current totals, null for the first post of the type.
	 * @param PruneResult                                                                                     $result Post result.
	 *
	 * @return array{post_type: string, posts: int, revisions: int, kept: int, deleted: int, failed: int}
	 */
	private function add( ?array $row, PruneResult $result ): array {
		$row ??= array(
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

		return $row;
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

		$cursor = $this->after;
		do {
			if ( '' === $this->post_type ) {
				$sql = $wpdb->prepare(
					"SELECT DISTINCT post_parent FROM %i WHERE post_type = 'revision' AND post_parent > %d ORDER BY post_parent ASC LIMIT %d",
					$wpdb->posts,
					$cursor,
					$this->batch_size
				);
			} else {
				$sql = $wpdb->prepare(
					"SELECT DISTINCT r.post_parent FROM %i r INNER JOIN %i p ON p.ID = r.post_parent WHERE r.post_type = 'revision' AND p.post_type = %s AND r.post_parent > %d ORDER BY r.post_parent ASC LIMIT %d",
					$wpdb->posts,
					$wpdb->posts,
					$this->post_type,
					$cursor,
					$this->batch_size
				);
			}

			$ids = array_map( 'intval', $wpdb->get_col( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; keyset pagination over revisions, never cached.
			foreach ( $ids as $id ) {
				yield $id;
			}

			$fetched = count( $ids );
			$cursor  = 0 === $fetched ? $cursor : end( $ids );
			// Releases the in-memory object cache filled by the batch on long runs.
			wp_cache_flush_runtime();
		} while ( $fetched === $this->batch_size );
	}
}
