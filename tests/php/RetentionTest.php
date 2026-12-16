<?php
/**
 * Tests for the retention engine.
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
	 * Builds revision ID => timestamp from ID => UTC date string.
	 *
	 * @param array<int, string> $dates Revision ID => 'Y-m-d H:i:s' (UTC).
	 *
	 * @return array<int, int>
	 */
	private function revisions( array $dates ): array {
		return array_map(
			static fn( string $date ): int => ( new DateTimeImmutable( $date, new DateTimeZone( 'UTC' ) ) )->getTimestamp(),
			$dates
		);
	}

	/**
	 * Runs the engine with a fixed clock.
	 *
	 * @param array<int, string> $dates    Revision ID => UTC date.
	 * @param Policy             $policy   Policy.
	 * @param string             $timezone Calendar timezone.
	 *
	 * @return int[]
	 */
	private function select( array $dates, Policy $policy, string $timezone = 'UTC' ): array {
		return Retention::select(
			$this->revisions( $dates ),
			$policy,
			new DateTimeImmutable( self::NOW, new DateTimeZone( 'UTC' ) ),
			new DateTimeZone( $timezone )
		);
	}

	public function test_empty_input_keeps_nothing(): void {
		$this->assertSame( array(), $this->select( array(), new Policy( keep_last: 3 ) ) );
	}

	public function test_keep_last_keeps_the_most_recent_revisions_whatever_the_input_order(): void {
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

	public function test_same_timestamp_is_ordered_by_highest_id_first(): void {
		$kept = $this->select(
			array(
				20 => '2026-12-15 10:00:00',
				21 => '2026-12-15 10:00:00',
			),
			new Policy( keep_last: 1 )
		);

		$this->assertSame( array( 21 ), $kept );
	}

	public function test_the_newest_revision_is_always_kept(): void {
		$kept = $this->select(
			array(
				1 => '2015-01-01 10:00:00',
				2 => '2016-01-01 10:00:00',
			),
			new Policy()
		);

		$this->assertSame( array( 2 ), $kept );
	}

	public function test_keep_within_days_keeps_every_revision_younger_than_the_window(): void {
		$kept = $this->select(
			array(
				1 => '2026-12-15 12:00:00', // 1 day.
				2 => '2026-11-17 12:00:01', // Just under 29 days.
				3 => '2026-11-16 12:00:00', // Exactly 30 days: inside.
				4 => '2026-11-15 12:00:00', // 31 days.
				5 => '2026-09-01 12:00:00',
			),
			new Policy( keep_last: 1, keep_within_days: 30 )
		);

		$this->assertSame( array( 1, 2, 3 ), $kept );
	}

	public function test_keep_daily_keeps_the_newest_revision_of_each_recent_day_with_revisions(): void {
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

	public function test_keep_weekly_uses_iso_weeks_starting_on_monday(): void {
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

	public function test_keep_weekly_handles_the_iso_year_boundary(): void {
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

	public function test_keep_monthly_counts_only_months_that_have_revisions(): void {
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

	public function test_keep_yearly_keeps_the_newest_revision_of_each_recent_year(): void {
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

	public function test_buckets_follow_the_site_timezone(): void {
		$dates = array(
			1 => '2026-06-30 22:30:00', // 1 July 00:30 in Paris.
			2 => '2026-06-30 20:00:00', // 30 June 22:00 in Paris.
		);

		$this->assertSame( array( 1 ), $this->select( $dates, new Policy( keep_last: 1, keep_monthly: 2 ), 'UTC' ) );
		$this->assertSame( array( 1, 2 ), $this->select( $dates, new Policy( keep_last: 1, keep_monthly: 2 ), 'Europe/Paris' ) );
	}

	public function test_rules_are_cumulative_like_a_backup_rotation(): void {
		// Everything from the last 30 days, then one per month for the 5 most recent months with revisions, then one per year.
		$policy = new Policy( keep_last: 1, keep_within_days: 30, keep_monthly: 5, keep_yearly: 3 );

		$kept = $this->select(
			array(
				1  => '2026-12-16 10:00:00',
				2  => '2026-12-10 10:00:00',
				3  => '2026-11-20 10:00:00', // Within 30 days.
				4  => '2026-11-10 10:00:00', // Older than 30 days, same month as 3: dropped.
				5  => '2026-10-31 10:00:00', // Newest of October.
				6  => '2026-10-01 10:00:00',
				7  => '2026-01-15 10:00:00', // Newest of January.
				8  => '2025-12-20 10:00:00', // 5th month with revisions, also newest of 2025.
				9  => '2025-11-20 10:00:00', // 6th month: dropped by monthly, 2025 already kept by 8.
				10 => '2024-04-01 10:00:00', // Newest of 2024.
				11 => '2024-02-01 10:00:00',
				12 => '2022-01-01 10:00:00', // 4th year: dropped.
			),
			$policy
		);

		$this->assertSame( array( 1, 2, 3, 5, 7, 8, 10 ), $kept );
	}
}
