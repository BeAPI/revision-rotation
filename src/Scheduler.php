<?php
/**
 * Daily pruning through WP-Cron.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

/**
 * Applies retention every day to content nobody edits anymore.
 *
 * A run is bounded by a time budget and resumes from an ID cursor, so that a
 * large site is pruned over several short runs instead of one long request.
 */
final class Scheduler {

	public const HOOK   = 'revision_rotation_scheduled_prune';
	public const CURSOR = 'revision_rotation_cursor';
	public const LOCK   = 'revision_rotation_lock';

	/**
	 * Age after which a lock is considered left by a dead run.
	 */
	public const LOCK_TIMEOUT = 10 * MINUTE_IN_SECONDS;

	/**
	 * Delay before the follow-up run of an unfinished pass.
	 */
	public const FOLLOW_UP_DELAY = 5 * MINUTE_IN_SECONDS;

	/**
	 * Default time budget of a run, in seconds.
	 */
	public const DEFAULT_TIME_BUDGET = 20;

	/**
	 * Schedules the daily event when missing.
	 *
	 * Runs on `init`: network activation does not run per site, and a cron array
	 * that lost the event gets it back. wp_next_scheduled() reads the autoloaded
	 * cron option, so the check costs no query.
	 *
	 * The first run is one day away: activating the plugin, or saving a policy
	 * right after, never deletes revisions at once and leaves time for a dry run.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( false === wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	/**
	 * Removes the event of the current site.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Runs one bounded pruning pass.
	 *
	 * @return void
	 */
	public static function run(): void {
		/**
		 * Filters whether the daily pruning runs on this site.
		 *
		 * Return false to rely on `wp revision-rotation prune` from a system cron instead.
		 *
		 * @param bool $enabled Whether scheduled pruning is enabled. Default true.
		 */
		if ( true !== apply_filters( 'revision_rotation_scheduled_pruning_enabled', true ) ) {
			return;
		}

		if ( ! self::has_policy() ) {
			return;
		}

		$lock = self::lock();
		if ( null === $lock ) {
			return;
		}

		try {
			$cursor = get_option( self::CURSOR, 0 );
			$pruner = new BatchPruner( after: is_numeric( $cursor ) ? max( 0, (int) $cursor ) : 0 );
			$start  = microtime( true );
			$budget = self::time_budget();
			$totals = $pruner->run( null, static fn(): bool => microtime( true ) - $start >= $budget );

			if ( $pruner->completed() ) {
				delete_option( self::CURSOR );
			} else {
				update_option( self::CURSOR, $pruner->last_visited(), false );
				wp_schedule_single_event( time() + self::FOLLOW_UP_DELAY, self::HOOK );
			}

			/**
			 * Fires after a scheduled pruning run.
			 *
			 * @param array<string, array{post_type: string, posts: int, revisions: int, kept: int, deleted: int, failed: int}> $totals    Totals per post type.
			 * @param bool                                                                                                     $completed Whether the pass reached the last post.
			 */
			do_action( 'revision_rotation_scheduled_run', $totals, $pruner->completed() );
		} finally {
			self::unlock( $lock );
		}
	}

	/**
	 * Whether at least one post type supporting revisions has a policy.
	 *
	 * Checked before any query, so that an unconfigured site pays one option read per day.
	 *
	 * @return bool
	 */
	private static function has_policy(): bool {
		foreach ( get_post_types_by_support( 'revisions' ) as $post_type ) {
			if ( null !== Policies::for_post_type( $post_type ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Takes the per-site lock, or takes over a stale one.
	 *
	 * Both steps are atomic in the database, as in WP_Upgrader::create_lock():
	 * INSERT IGNORE creates the row for one run only (add_option() would not: its
	 * ON DUPLICATE KEY UPDATE lets two runs win), and a stale lock is replaced
	 * with a compare-and-swap UPDATE that only one run can win.
	 *
	 * @return int|null The value written, which identifies this run's lock, or null when another run holds it.
	 */
	private static function lock(): ?int {
		global $wpdb;

		$now = time();
		$sql = $wpdb->prepare(
			"INSERT IGNORE INTO %i ( option_name, option_value, autoload ) VALUES ( %s, %d, 'off' )",
			$wpdb->options,
			self::LOCK,
			$now
		);
		if ( null === $sql ) {
			return null;
		}

		if ( 1 === $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; atomic lock, no API offers it.
			return $now;
		}

		// The row exists: another run holds it, unless that run died more than LOCK_TIMEOUT ago.
		// Read from the database: a persistent object cache may still believe the option is missing.
		$taken = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See above.
			$wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::LOCK )
		);
		if ( null === $taken || ( is_numeric( $taken ) && (int) $taken > $now - self::LOCK_TIMEOUT ) ) {
			return null;
		}

		$sql = $wpdb->prepare(
			'UPDATE %i SET option_value = %d WHERE option_name = %s AND option_value = %s',
			$wpdb->options,
			$now,
			self::LOCK,
			$taken
		);
		if ( null === $sql ) {
			return null;
		}

		$won = 1 === $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; compare-and-swap, no API offers it.
		wp_cache_delete( self::LOCK, 'options' );

		return $won ? $now : null;
	}

	/**
	 * Releases the lock, unless another run took it over in the meantime.
	 *
	 * @param int $lock Value written by lock().
	 *
	 * @return void
	 */
	private static function unlock( int $lock ): void {
		global $wpdb;

		$sql = $wpdb->prepare(
			'DELETE FROM %i WHERE option_name = %s AND option_value = %s',
			$wpdb->options,
			self::LOCK,
			(string) $lock
		);
		if ( null !== $sql ) {
			$wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; conditional delete, no API offers it.
		}
		wp_cache_delete( self::LOCK, 'options' );
	}

	/**
	 * Time budget of a run, in seconds.
	 *
	 * @return float
	 */
	private static function time_budget(): float {
		/**
		 * Filters the time a scheduled run may spend pruning, in seconds.
		 *
		 * The run stops after the first post that exceeds it, then resumes five minutes later.
		 *
		 * @param int $budget Time budget in seconds. Default 20.
		 */
		$budget = apply_filters( 'revision_rotation_time_budget', self::DEFAULT_TIME_BUDGET );

		return max( 0.0, (float) $budget );
	}
}
