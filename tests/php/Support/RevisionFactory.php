<?php
/**
 * Test helpers to create revisions with a given age.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests\Support;

use BeAPI\RevisionRotation\Policies;

/**
 * Shared fixtures for the pruning tests.
 */
trait RevisionFactory {

	/**
	 * Stores the plugin option.
	 *
	 * @param array<string, mixed> $config Option value.
	 */
	protected function configure( array $config ): void {
		update_option( Policies::OPTION, $config );
	}

	/**
	 * Inserts a revision with a given age, bypassing the save flow.
	 *
	 * @param int    $parent_id Parent post ID.
	 * @param string $age       Relative age, e.g. '-3 days'.
	 * @param bool   $autosave  Whether to create an autosave.
	 *
	 * @return int Revision ID.
	 */
	protected function revision( int $parent_id, string $age, bool $autosave = false ): int {
		$date = gmdate( 'Y-m-d H:i:s', strtotime( $age ) );

		return self::factory()->post->create(
			array(
				'post_type'     => 'revision',
				'post_status'   => 'inherit',
				'post_parent'   => $parent_id,
				'post_name'     => $autosave ? "{$parent_id}-autosave-v1" : "{$parent_id}-revision-v1",
				'post_date'     => $date,
				'post_date_gmt' => $date,
			)
		);
	}

	/**
	 * Revision IDs still stored for a parent, autosaves included, highest ID first.
	 *
	 * @param int $parent_id Parent post ID.
	 *
	 * @return int[]
	 */
	protected function stored( int $parent_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'revision',
				'post_status'    => 'inherit',
				'post_parent'    => $parent_id,
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);

		return array_map( 'intval', $ids );
	}
}
