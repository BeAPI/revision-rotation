<?php
/**
 * Scenarios of the scheduled-pruning capability.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests;

use BeAPI\RevisionRotation\Policies;
use BeAPI\RevisionRotation\Scheduler;
use BeAPI\RevisionRotation\Tests\Support\RevisionFactory;
use MockAction;
use RuntimeException;
use WP_UnitTestCase;

/**
 * Daily WP-Cron pruning of content nobody edits anymore.
 */
class ScheduledPruningTest extends WP_UnitTestCase {

	use RevisionFactory;

	/**
	 * Starts every test without event, cursor or lock.
	 */
	public function set_up(): void {
		parent::set_up();
		wp_clear_scheduled_hook( Scheduler::HOOK );
		delete_option( Scheduler::CURSOR );
		delete_option( Scheduler::LOCK );
	}

	/**
	 * Clears the cron array: it is not rolled back with the test transaction.
	 */
	public function tear_down(): void {
		wp_clear_scheduled_hook( Scheduler::HOOK );
		parent::tear_down();
	}

	/**
	 * Events of the plugin hook, as [timestamp, schedule] pairs (schedule false for a single event).
	 *
	 * @return array<int, array{0: int, 1: string|false}>
	 */
	private function events(): array {
		$events = array();
		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks[ Scheduler::HOOK ] ?? array() as $event ) {
				$events[] = array( (int) $timestamp, $event['schedule'] );
			}
		}

		return $events;
	}

	/**
	 * Creates a post with revisions of the given ages.
	 *
	 * @param string[] $ages Relative ages.
	 *
	 * @return int Parent ID.
	 */
	private function parent_with_revisions( array $ages ): int {
		$parent_id = self::factory()->post->create();
		foreach ( $ages as $age ) {
			$this->revision( $parent_id, $age );
		}

		return $parent_id;
	}

	/**
	 * Scenario: Missing event is scheduled
	 */
	public function test_missing_event_is_scheduled(): void {
		$this->assertNotFalse( has_action( 'init', array( Scheduler::class, 'schedule' ) ) );

		$before = time();
		Scheduler::schedule();

		$events = $this->events();
		$this->assertCount( 1, $events );
		$this->assertSame( 'daily', $events[0][1] );
		$this->assertGreaterThanOrEqual( $before + DAY_IN_SECONDS, $events[0][0] );
		$this->assertLessThanOrEqual( time() + DAY_IN_SECONDS, $events[0][0] );
	}

	/**
	 * Scenario: Existing event is not duplicated
	 */
	public function test_existing_event_is_not_duplicated(): void {
		Scheduler::schedule();
		$first = wp_next_scheduled( Scheduler::HOOK );

		Scheduler::schedule();

		$this->assertCount( 1, $this->events() );
		$this->assertSame( $first, wp_next_scheduled( Scheduler::HOOK ) );
	}

	/**
	 * Scenario: Deactivation removes the event
	 */
	public function test_deactivation_removes_the_event(): void {
		Scheduler::schedule();

		do_action( 'deactivate_' . plugin_basename( dirname( __DIR__, 2 ) . '/revision-rotation.php' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core deactivation hook.

		$this->assertSame( array(), $this->events() );
	}

	/**
	 * Scenario: Revision leaving the recent window is pruned
	 */
	public function test_revision_leaving_the_recent_window_is_pruned(): void {
		$this->configure(
			array(
				'default' => array(
					'keep_last'        => 1,
					'keep_within_days' => 30,
				),
			)
		);
		$parent_id = self::factory()->post->create( array( 'post_date' => gmdate( 'Y-m-d H:i:s', strtotime( '-40 days' ) ) ) );
		$newest    = $this->revision( $parent_id, '-40 days' );
		$this->revision( $parent_id, '-45 days' );
		$this->revision( $parent_id, '-50 days' );

		do_action( Scheduler::HOOK ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed constant.

		$this->assertSame( array( $newest ), $this->stored( $parent_id ) );
	}

	/**
	 * Scenario: Run stops at the time budget
	 */
	public function test_run_stops_at_the_time_budget(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$first  = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$second = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$third  = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		add_filter( 'revision_rotation_time_budget', '__return_zero' );

		$before = time();
		Scheduler::run();

		$this->assertCount( 1, $this->stored( $first ) );
		$this->assertCount( 2, $this->stored( $second ) );
		$this->assertCount( 2, $this->stored( $third ) );
		$this->assertSame( $first, (int) get_option( Scheduler::CURSOR ) );

		$events = $this->events();
		$this->assertCount( 1, $events );
		$this->assertFalse( $events[0][1], 'The follow-up must be a single event.' );
		$this->assertGreaterThanOrEqual( $before + 5 * MINUTE_IN_SECONDS, $events[0][0] );
		$this->assertLessThanOrEqual( time() + 5 * MINUTE_IN_SECONDS, $events[0][0] );
	}

	/**
	 * Scenario: Next run resumes after the cursor
	 */
	public function test_next_run_resumes_after_the_cursor(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$first  = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$second = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$third  = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		update_option( Scheduler::CURSOR, $first, false );

		Scheduler::run();

		$this->assertCount( 2, $this->stored( $first ) );
		$this->assertCount( 1, $this->stored( $second ) );
		$this->assertCount( 1, $this->stored( $third ) );
	}

	/**
	 * Scenario: Completed pass resets the cursor
	 */
	public function test_completed_pass_resets_the_cursor(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$this->parent_with_revisions( array( '-2 days', '-1 day' ) );

		Scheduler::run();

		$this->assertSame( 0, (int) get_option( Scheduler::CURSOR, 0 ) );
		$this->assertSame( array(), $this->events() );
	}

	/**
	 * Scenario: Run skipped while another run holds the lock
	 */
	public function test_run_skipped_while_another_run_holds_the_lock(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$parent_id = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$taken     = time() - MINUTE_IN_SECONDS;
		update_option( Scheduler::LOCK, $taken, false );

		Scheduler::run();

		$this->assertCount( 2, $this->stored( $parent_id ) );
		$this->assertSame( $taken, (int) get_option( Scheduler::LOCK ) );
	}

	/**
	 * Scenario: Stale lock is taken over
	 */
	public function test_stale_lock_is_taken_over(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$parent_id = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		update_option( Scheduler::LOCK, time() - 11 * MINUTE_IN_SECONDS, false );

		Scheduler::run();

		$this->assertCount( 1, $this->stored( $parent_id ) );
		$this->assertFalse( get_option( Scheduler::LOCK ) );
	}

	/**
	 * Scenario: Stale lock taken over by another run first
	 */
	public function test_stale_lock_taken_over_by_another_run_first(): void {
		global $wpdb;

		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$parent_id = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		update_option( Scheduler::LOCK, time() - 11 * MINUTE_IN_SECONDS, false );
		$other = time() + 1;

		// Right before this run's takeover query, another run wins the takeover.
		$raced = false;
		add_filter(
			'query',
			static function ( string $query ) use ( &$raced, $wpdb, $other ): string {
				if ( ! $raced && str_starts_with( ltrim( $query ), 'UPDATE' ) && str_contains( $query, Scheduler::LOCK ) ) {
					$raced = true;
					$wpdb->update( $wpdb->options, array( 'option_value' => (string) $other ), array( 'option_name' => Scheduler::LOCK ) );
				}
				return $query;
			}
		);

		Scheduler::run();

		$this->assertTrue( $raced, 'The takeover query was not reached.' );
		$this->assertCount( 2, $this->stored( $parent_id ) );
		wp_cache_delete( Scheduler::LOCK, 'options' );
		$this->assertSame( $other, (int) get_option( Scheduler::LOCK ) );
	}

	/**
	 * Scenario: Lock taken over during the run is kept
	 */
	public function test_lock_taken_over_during_the_run_is_kept(): void {
		global $wpdb;

		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$other = time() + 1;
		add_action(
			'wp_delete_post_revision',
			static function () use ( $wpdb, $other ): void {
				$wpdb->update( $wpdb->options, array( 'option_value' => (string) $other ), array( 'option_name' => Scheduler::LOCK ) );
			}
		);

		Scheduler::run();

		wp_cache_delete( Scheduler::LOCK, 'options' );
		$this->assertSame( $other, (int) get_option( Scheduler::LOCK ) );
	}

	/**
	 * Scenario: Lock released when the run fails
	 */
	public function test_lock_released_when_the_run_fails(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		add_action(
			'wp_delete_post_revision',
			static function (): void {
				throw new RuntimeException( 'Deletion hook failure.' );
			}
		);

		try {
			Scheduler::run();
			$this->fail( 'The exception must propagate.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Deletion hook failure.', $exception->getMessage() );
		}

		$this->assertFalse( get_option( Scheduler::LOCK ) );
	}

	/**
	 * Scenario: Filter disables scheduled pruning
	 */
	public function test_filter_disables_scheduled_pruning(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$parent_id = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		add_filter( 'revision_rotation_scheduled_pruning_enabled', '__return_false' );
		$lock = $this->lock_watcher();

		Scheduler::run();

		$this->assertCount( 2, $this->stored( $parent_id ) );
		$this->assertSame( 0, $lock->get_call_count() );
	}

	/**
	 * Scenario: Site without policy does nothing
	 */
	public function test_site_without_policy_does_nothing(): void {
		delete_option( Policies::OPTION );
		$parent_id = $this->parent_with_revisions( array( '-2 days', '-1 day' ) );
		$lock      = $this->lock_watcher();
		$queries   = $this->query_counter();

		Scheduler::run();
		$run_queries = $queries();

		$this->assertSame( array(), $run_queries );
		$this->assertSame( 0, $lock->get_call_count() );
		$this->assertCount( 2, $this->stored( $parent_id ) );
	}

	/**
	 * Scenario: Totals reported after a run
	 */
	public function test_totals_reported_after_a_run(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$this->parent_with_revisions( array( '-3 days', '-2 days', '-1 day' ) );
		$action = new MockAction();
		add_action( 'revision_rotation_scheduled_run', array( $action, 'action' ), 10, 2 );

		Scheduler::run();

		$this->assertSame( 1, $action->get_call_count() );
		list( $totals, $completed ) = $action->get_args()[0];
		$this->assertSame( 2, $totals['post']['deleted'] );
		$this->assertTrue( $completed );
	}

	/**
	 * Scenario: Uninstall removes the cursor and the lock
	 */
	public function test_uninstall_removes_the_cursor_and_the_lock(): void {
		update_option( Scheduler::CURSOR, 42, false );
		update_option( Scheduler::LOCK, time(), false );
		Scheduler::schedule();

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'revision-rotation/revision-rotation.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant.
		}
		include dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertFalse( get_option( Scheduler::CURSOR ) );
		$this->assertFalse( get_option( Scheduler::LOCK ) );
		$this->assertSame( array(), $this->events() );
	}

	/**
	 * Watches writes of the lock option.
	 *
	 * @return MockAction Called once per write of the lock.
	 */
	private function lock_watcher(): MockAction {
		$action = new MockAction();
		add_action( 'add_option_' . Scheduler::LOCK, array( $action, 'action' ) );
		add_action( 'update_option_' . Scheduler::LOCK, array( $action, 'action' ) );
		add_filter(
			'query',
			static function ( string $query ) use ( $action ): string {
				if ( str_contains( $query, Scheduler::LOCK ) ) {
					$action->action();
				}
				return $query;
			}
		);

		return $action;
	}

	/**
	 * Records the queries run on the posts table from now on.
	 *
	 * @return callable(): string[] Returns the recorded queries.
	 */
	private function query_counter(): callable {
		global $wpdb;

		$queries = array();
		add_filter(
			'query',
			static function ( string $query ) use ( &$queries, $wpdb ): string {
				if ( str_contains( $query, $wpdb->posts ) ) {
					$queries[] = $query;
				}
				return $query;
			}
		);

		return static function () use ( &$queries ): array {
			return $queries;
		};
	}
}
