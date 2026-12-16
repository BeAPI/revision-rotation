<?php
/**
 * Plugin Name: Revision Rotation E2E fixtures
 * Description: WP-CLI commands that seed and inspect the end-to-end test site. Test environment only.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\E2E;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Seeds a deterministic data set and reports revision counts.
 */
final class Fixtures_Command {

	/**
	 * Rows per INSERT when creating revisions.
	 */
	private const INSERT_CHUNK = 500;

	/**
	 * Resets the site content and seeds posts and pages with many revisions.
	 *
	 * Every post, page and revision is deleted first, with the plugin options and
	 * scheduling state, so that each test starts from the same database.
	 * Revision k of a parent is dated k days and 12 hours before the seed.
	 *
	 * ## OPTIONS
	 *
	 * [--posts=<count>]
	 * : Posts to create.
	 * ---
	 * default: 3
	 * ---
	 *
	 * [--pages=<count>]
	 * : Pages to create.
	 * ---
	 * default: 3
	 * ---
	 *
	 * [--revisions=<count>]
	 * : Revisions per post or page.
	 * ---
	 * default: 200
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp revision-rotation-e2e seed --posts=3 --pages=3 --revisions=200
	 *     {"post":[4,5,6],"page":[7,8,9]}
	 *
	 * @param string[]              $args       Positional arguments (unused).
	 * @param array<string, string> $assoc_args Associative arguments.
	 *
	 * @return void
	 */
	public function seed( array $args, array $assoc_args ): void {
		global $wpdb;

		$posts     = max( 0, (int) ( $assoc_args['posts'] ?? 3 ) );
		$pages     = max( 0, (int) ( $assoc_args['pages'] ?? 3 ) );
		$revisions = max( 0, (int) ( $assoc_args['revisions'] ?? 200 ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bulk reset of a disposable test site.
		$wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type IN ( 'post', 'page', 'revision' )" );
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_type IN ( 'post', 'page', 'revision' )" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery
		wp_cache_flush();

		delete_option( 'revision_rotation_policies' );
		delete_option( 'revision_rotation_cursor' );
		delete_option( 'revision_rotation_lock' );
		// A leftover daily or follow-up event could run during a later request of the
		// test and prune the seed. The plugin schedules a fresh one, a day away, on init.
		wp_clear_scheduled_hook( 'revision_rotation_scheduled_prune' );
		update_option( 'timezone_string', 'UTC' );

		$now    = time();
		$seeded = array(
			'post' => array(),
			'page' => array(),
		);
		foreach ( array(
			'post' => $posts,
			'page' => $pages,
		) as $post_type => $count ) {
			for ( $i = 1; $i <= $count; $i++ ) {
				$parent_id = wp_insert_post(
					array(
						'post_type'     => $post_type,
						'post_status'   => 'publish',
						'post_title'    => sprintf( 'E2E %s %d', $post_type, $i ),
						'post_content'  => '<!-- wp:paragraph --><p>Seeded content.</p><!-- /wp:paragraph -->',
						'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $now - ( $revisions + 1 ) * DAY_IN_SECONDS ),
					),
					true
				);
				if ( is_wp_error( $parent_id ) ) {
					\WP_CLI::error( $parent_id );
				}

				$this->insert_revisions( $parent_id, $revisions, $now );
				$seeded[ $post_type ][] = $parent_id;
			}
		}

		\WP_CLI::line( (string) wp_json_encode( $seeded ) );
	}

	/**
	 * Prints the number of revisions (autosaves excluded) of every post and page, as JSON keyed by ID.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp revision-rotation-e2e counts
	 *     {"4":200,"5":200}
	 *
	 * @return void
	 */
	public function counts(): void {
		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test inspection, must read the database.
			"SELECT p.ID, COUNT( r.ID ) AS revisions FROM {$wpdb->posts} p LEFT JOIN {$wpdb->posts} r ON r.post_parent = p.ID AND r.post_type = 'revision' AND r.post_name NOT LIKE CONCAT( p.ID, '-autosave-v%' ) WHERE p.post_type IN ( 'post', 'page' ) GROUP BY p.ID"
		);

		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row->ID ] = (int) $row->revisions;
		}

		\WP_CLI::line( (string) wp_json_encode( (object) $counts ) );
	}

	/**
	 * Inserts revisions in bulk: wp_insert_post() per row would make each seed take minutes.
	 *
	 * @param int $parent_id Parent post ID.
	 * @param int $count     Revisions to create.
	 * @param int $now       Seed timestamp.
	 *
	 * @return void
	 */
	private function insert_revisions( int $parent_id, int $count, int $now ): void {
		global $wpdb;

		$parent = get_post( $parent_id );
		if ( 0 === $count || ! $parent instanceof \WP_Post ) {
			return;
		}

		foreach ( array_chunk( range( 0, $count - 1 ), self::INSERT_CHUNK ) as $chunk ) {
			$values = array();
			foreach ( $chunk as $k ) {
				$date     = gmdate( 'Y-m-d H:i:s', $now - $k * DAY_IN_SECONDS - 12 * HOUR_IN_SECONDS );
				$values[] = $wpdb->prepare(
					"( %d, %s, %s, %s, %s, '', 'inherit', 'closed', 'closed', %s, %s, %s, %d, 'revision' )",
					(int) $parent->post_author,
					$date,
					$date,
					$parent->post_content,
					$parent->post_title,
					"{$parent_id}-revision-v1",
					$date,
					$date,
					$parent_id
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- Each row is prepared above.
			$wpdb->query( "INSERT INTO {$wpdb->posts} ( post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_name, post_modified, post_modified_gmt, post_parent, post_type ) VALUES " . implode( ', ', $values ) );
		}

		clean_post_cache( $parent_id );
	}
}

\WP_CLI::add_command( 'revision-rotation-e2e', Fixtures_Command::class );
