<?php
/**
 * Outcome of pruning one post.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

/**
 * Revisions kept and deleted (or to delete, in dry-run) for one post.
 */
final class PruneResult {

	/**
	 * Constructor.
	 *
	 * @param int    $post_id   Parent post ID.
	 * @param string $post_type Parent post type.
	 * @param int[]  $kept      Kept revision IDs, most recent first.
	 * @param int[]  $deleted   Deleted revision IDs (planned ones in dry-run).
	 * @param int[]  $failed    Revision IDs whose deletion failed.
	 */
	public function __construct(
		public readonly int $post_id,
		public readonly string $post_type,
		public readonly array $kept = array(),
		public readonly array $deleted = array(),
		public readonly array $failed = array(),
	) {
	}
}
