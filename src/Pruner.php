<?php
/**
 * Applies a policy to the revisions stored in the database.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Prunes the revisions of one post according to its post type policy.
 */
final class Pruner {

	/**
	 * Prunes the revisions of a post. Autosaves are never touched.
	 *
	 * @param int  $post_id Parent post ID.
	 * @param bool $dry_run When true, computes the result without deleting anything.
	 *
	 * @return PruneResult|null Null when the post does not exist or its post type has no policy.
	 */
	public static function prune_post( int $post_id, bool $dry_run = false ): ?PruneResult {
		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'revision' === $post->post_type ) {
			return null;
		}

		$policy = Policies::for_post_type( $post->post_type );
		if ( null === $policy ) {
			return null;
		}

		$revisions = self::revision_dates( $post->ID );
		$kept      = Retention::select( $revisions, $policy, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ), wp_timezone() );
		$to_delete = array_values( array_diff( array_keys( $revisions ), $kept ) );

		if ( $dry_run ) {
			return new PruneResult( $post->ID, $post->post_type, $kept, $to_delete );
		}

		$deleted = array();
		$failed  = array();
		foreach ( $to_delete as $revision_id ) {
			// Native API: fires wp_delete_post_revision and cleans meta, terms and caches.
			$result = wp_delete_post_revision( $revision_id );
			if ( $result instanceof \WP_Post ) {
				$deleted[] = $revision_id;
			} else {
				$failed[] = $revision_id;
			}
		}

		return new PruneResult( $post->ID, $post->post_type, $kept, $deleted, $failed );
	}

	/**
	 * Reads the creation date of every revision of a post, autosaves excluded.
	 *
	 * A direct query instead of wp_get_post_revisions(): only ID and date are
	 * needed, and loading the full content of hundreds of revisions per post
	 * would cost memory for nothing.
	 *
	 * @param int $post_id Parent post ID.
	 *
	 * @return array<int, int> Revision ID => creation timestamp (GMT).
	 */
	private static function revision_dates( int $post_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_date_gmt FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'revision' AND post_status = 'inherit' AND post_name NOT LIKE %s",
				$post_id,
				$wpdb->esc_like( "{$post_id}-autosave-v" ) . '%'
			)
		);

		$revisions = array();
		foreach ( (array) $rows as $row ) {
			$timestamp = strtotime( $row->post_date_gmt . ' UTC' );
			// A revision without a valid GMT date is treated as brand new: never deleted by age.
			$revisions[ (int) $row->ID ] = false === $timestamp || $timestamp <= 0 ? time() : $timestamp;
		}

		return $revisions;
	}
}
