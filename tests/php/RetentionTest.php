<?php
/**
 * Scenarios of the retention-policy capability.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests;

use BeAPI\RevisionRotation\Policy;
use BeAPI\RevisionRotation\Retention;
use DateTimeImmutable;
use DateTimeZone;
use WP_UnitTestCase;

/**
 * Pure selection logic: no database involved.
 */
class RetentionTest extends WP_UnitTestCase {

	private const NOW = '2026-12-16 12:00:00';

	/**
	 * Runs the engine with a fixed clock.
	 *
	 * @param array<int, string> $dates    Revision ID => 'Y-m-d H:i:s' (UTC).
	 * @param Policy             $policy   Policy.
	 * @param string             $timezone Calendar timezone.
	 *
	 * @return int[] Kept IDs, most recent first.
	 */
	private function select( array $dates, Policy $policy, string $timezone = 'UTC' ): array {
		$utc       = new DateTimeZone( 'UTC' );
		$revisions = array_map( static fn( string $date ): int => ( new DateTimeImmutable( $date, $utc ) )->getTimestamp(), $dates );

		return Retention::select( $revisions, $policy, new DateTimeImmutable( self::NOW, $utc ), new DateTimeZone( $timezone ) );
	}

	/**
	 * Scenario: Rules combine like a backup rotation
	 */
	public function test_rules_combine_like_a_backup_rotation(): void {
		$kept = $this->select(
			array(
				1  => '2026-12-16 10:00:00',
				2  => '2026-12-10 10:00:00',
				3  => '2026-11-20 10:00:00', // Within 30 days.
				4  => '2026-11-10 10:00:00', // Older than 30 days, November already kept by 3.
				5  => '2026-10-31 10:00:00', // Newest of October.
				6  => '2026-10-01 10:00:00',
				7  => '2026-01-15 10:00:00', // Newest of January.
				8  => '2025-12-20 10:00:00', // 5th month with revisions, also newest of 2025.
				9  => '2025-11-20 10:00:00', // 6th month: dropped.
				10 => '2024-04-01 10:00:00', // Newest of 2024.
				11 => '2024-02-01 10:00:00',
				12 => '2022-01-01 10:00:00', // 4th year: dropped.
			),
			new Policy( keep_last: 1, keep_within_days: 30, keep_monthly: 5, keep_yearly: 3 )
		);

		$this->assertSame( array( 1, 2, 3, 5, 7, 8, 10 ), $kept );
	}

	/**
	 * Scenario: A rule set to zero is disabled
	 */
	public function test_a_rule_set_to_zero_is_disabled(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-14 10:00:00',
				2 => '2026-12-15 10:00:00',
				3 => '2026-12-16 10:00:00',
			),
			new Policy( keep_last: 1, keep_daily: 0 )
		);

		$this->assertSame( array( 3 ), $kept );
	}

	/**
	 * Scenario: Post without revisions
	 */
	public function test_post_without_revisions(): void {
		$this->assertSame( array(), $this->select( array(), new Policy( keep_last: 3, keep_daily: 7 ) ) );
	}

	/**
	 * Scenario: Keep the N most recent revisions
	 */
	public function test_keep_the_n_most_recent_revisions(): void {
		$kept = $this->select(
			array(
				10 => '2026-12-01 10:00:00',
				14 => '2026-12-15 10:00:00',
				11 => '2026-12-05 10:00:00',
				13 => '2026-12-10 10:00:00',
				12 => '2026-12-08 10:00:00',
			),
			new Policy( keep_last: 2 )
		);

		$this->assertSame( array( 14, 13 ), $kept );
	}

	/**
	 * Scenario: Newest revision kept when no other rule applies
	 */
	public function test_newest_revision_kept_when_no_other_rule_applies(): void {
		$kept = $this->select(
			array(
				1 => '2015-01-01 10:00:00',
				2 => '2016-01-01 10:00:00',
			),
			new Policy()
		);

		$this->assertSame( array( 2 ), $kept );
	}

	/**
	 * Scenario: Equal creation times favour the latest insert
	 */
	public function test_equal_creation_times_favour_the_latest_insert(): void {
		$kept = $this->select(
			array(
				21 => '2026-12-15 10:00:00',
				20 => '2026-12-15 10:00:00',
			),
			new Policy( keep_last: 1 )
		);

		$this->assertSame( array( 21 ), $kept );
	}

	/**
	 * Scenario: Revisions inside the window are kept
	 */
	public function test_revisions_inside_the_window_are_kept(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-15 12:00:00', // 1 day.
				2 => '2026-11-17 12:00:00', // 29 days.
				3 => '2026-11-15 12:00:00', // 31 days.
				4 => '2026-09-01 12:00:00', // 106 days.
			),
			new Policy( keep_last: 1, keep_within_days: 30 )
		);

		$this->assertSame( array( 1, 2 ), $kept );
	}

	/**
	 * Scenario: Window boundary is inclusive
	 */
	public function test_window_boundary_is_inclusive(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-15 12:00:00',
				2 => '2026-11-16 12:00:00', // Exactly 30 days.
				3 => '2026-11-16 11:59:59', // One second too old.
			),
			new Policy( keep_last: 1, keep_within_days: 30 )
		);

		$this->assertSame( array( 1, 2 ), $kept );
	}

	/**
	 * Scenario: Revision dated in the future is kept
	 */
	public function test_revision_dated_in_the_future_is_kept(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-15 12:00:00',
				2 => '2026-12-16 13:00:00', // One hour after now.
			),
			new Policy( keep_last: 1, keep_within_days: 30 )
		);

		$this->assertSame( array( 2, 1 ), $kept );
	}

	/**
	 * Scenario: Newest revision of each day
	 */
	public function test_newest_revision_of_each_day(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-16 09:00:00',
				2 => '2026-12-16 11:00:00',
				3 => '2026-12-14 08:00:00',
				4 => '2026-12-14 18:00:00',
				5 => '2026-12-10 10:00:00',
			),
			new Policy( keep_last: 1, keep_daily: 2 )
		);

		$this->assertSame( array( 2, 4 ), $kept );
	}

	/**
	 * Scenario: Weeks start on Monday
	 */
	public function test_weeks_start_on_monday(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-14 10:00:00', // Monday, week 51.
				2 => '2026-12-13 10:00:00', // Sunday, week 50.
				3 => '2026-12-07 10:00:00', // Monday, week 50.
				4 => '2026-12-06 10:00:00', // Sunday, week 49.
			),
			new Policy( keep_last: 1, keep_weekly: 3 )
		);

		$this->assertSame( array( 1, 2, 4 ), $kept );
	}

	/**
	 * Scenario: ISO week spanning two calendar years
	 */
	public function test_iso_week_spanning_two_calendar_years(): void {
		$kept = $this->select(
			array(
				1 => '2027-01-01 10:00:00', // ISO week 53 of 2026.
				2 => '2026-12-28 10:00:00', // ISO week 53 of 2026.
				3 => '2026-12-27 10:00:00', // ISO week 52 of 2026.
			),
			new Policy( keep_last: 1, keep_weekly: 5 )
		);

		$this->assertSame( array( 1, 3 ), $kept );
	}

	/**
	 * Scenario: Newest revision of each month
	 */
	public function test_newest_revision_of_each_month(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-01 10:00:00',
				2 => '2026-11-25 10:00:00',
				3 => '2026-11-03 10:00:00',
				4 => '2026-10-15 10:00:00',
			),
			new Policy( keep_last: 1, keep_monthly: 2 )
		);

		$this->assertSame( array( 1, 2 ), $kept );
	}

	/**
	 * Scenario: Newest revision of each year
	 */
	public function test_newest_revision_of_each_year(): void {
		$kept = $this->select(
			array(
				1 => '2026-03-01 10:00:00',
				2 => '2025-11-01 10:00:00',
				3 => '2025-02-01 10:00:00',
				4 => '2023-07-01 10:00:00',
				5 => '2021-07-01 10:00:00',
			),
			new Policy( keep_last: 1, keep_yearly: 3 )
		);

		$this->assertSame( array( 1, 2, 4 ), $kept );
	}

	/**
	 * Scenario: Only periods with revisions are counted
	 */
	public function test_only_periods_with_revisions_are_counted(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-01 10:00:00',
				2 => '2026-06-20 10:00:00',
				3 => '2026-06-02 10:00:00',
				4 => '2020-01-15 10:00:00',
				5 => '2019-05-15 10:00:00',
			),
			new Policy( keep_last: 1, keep_monthly: 3 )
		);

		$this->assertSame( array( 1, 2, 4 ), $kept );
	}

	/**
	 * Scenario: Fewer periods than the limit
	 */
	public function test_fewer_periods_than_the_limit(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-16 08:00:00',
				2 => '2026-12-16 09:00:00',
				3 => '2026-12-16 10:00:00',
				4 => '2026-12-15 08:00:00',
				5 => '2026-12-15 09:00:00',
			),
			new Policy( keep_last: 1, keep_daily: 7 )
		);

		$this->assertSame( array( 3, 5 ), $kept );
	}

	/**
	 * Scenario: Month boundary in a timezone ahead of UTC
	 */
	public function test_month_boundary_in_a_timezone_ahead_of_utc(): void {
		$dates  = array(
			1 => '2026-06-30 22:30:00', // 1 July 00:30 in Paris.
			2 => '2026-06-30 20:00:00', // 30 June 22:00 in Paris.
		);
		$policy = new Policy( keep_last: 1, keep_monthly: 2 );

		$this->assertSame( array( 1 ), $this->select( $dates, $policy, 'UTC' ) );
		$this->assertSame( array( 1, 2 ), $this->select( $dates, $policy, 'Europe/Paris' ) );
	}
}
