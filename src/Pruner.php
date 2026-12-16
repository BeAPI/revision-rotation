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

		// Revisions without a usable date cannot be placed in time: keep them, outside the rotation.
		$undated   = array_keys( array_filter( $revisions, static fn( ?int $timestamp ): bool => null === $timestamp ) );
		$dated     = array_filter( $revisions, static fn( ?int $timestamp ): bool => null !== $timestamp );
		$kept      = Retention::select( $dated, $policy, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ), wp_timezone() );
		$to_delete = array_values( array_diff( array_keys( $dated ), $kept ) );
		$kept      = array_merge( $kept, $undated );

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
	 * @return array<int, int|null> Revision ID => creation timestamp (GMT), null when the date is invalid.
	 */
	private static function revision_dates( int $post_id ): array {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read right before deleting, must not be cached.
			$wpdb->prepare(
				"SELECT ID, post_date_gmt FROM %i WHERE post_parent = %d AND post_type = 'revision' AND post_status = 'inherit' AND post_name NOT LIKE %s",
				$wpdb->posts,
				$post_id,
				// Same match as wp_is_post_autosave(): legacy autosaves have no "-v1" suffix.
				$wpdb->esc_like( "{$post_id}-autosave" ) . '%'
			)
		);

		$revisions = array();
		foreach ( (array) $rows as $row ) {
			$timestamp = is_string( $row->post_date_gmt ) ? strtotime( $row->post_date_gmt . ' UTC' ) : false;

			$revisions[ (int) $row->ID ] = false === $timestamp || $timestamp <= 0 ? null : $timestamp;
		}

		return $revisions;
	}
}
