<?php
/**
 * Retention engine.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Pure selection of the revisions to keep. No WordPress dependency, no I/O.
 */
final class Retention {

	/**
	 * Selects the revisions kept by a policy.
	 *
	 * @param array<int, int>   $revisions Revision ID => creation time (Unix timestamp, GMT).
	 * @param Policy            $policy    Rules to apply.
	 * @param DateTimeImmutable $now       Reference time for keep_within_days.
	 * @param DateTimeZone      $timezone  Calendar used for day, week, month and year buckets (the site timezone).
	 *
	 * @return int[] Kept revision IDs, most recent first.
	 */
	public static function select( array $revisions, Policy $policy, DateTimeImmutable $now, DateTimeZone $timezone ): array {
		if ( empty( $revisions ) ) {
			return array();
		}

		// Most recent first; on equal timestamps the highest ID is the latest insert.
		$ordered = array();
		foreach ( $revisions as $id => $timestamp ) {
			$ordered[] = array( (int) $id, (int) $timestamp );
		}
		usort( $ordered, static fn( array $a, array $b ): int => array( $b[1], $b[0] ) <=> array( $a[1], $a[0] ) );

		$keep = array();

		foreach ( array_slice( $ordered, 0, $policy->keep_last ) as $revision ) {
			$keep[ $revision[0] ] = true;
		}

		if ( $policy->keep_within_days > 0 ) {
			$cutoff = $now->getTimestamp() - $policy->keep_within_days * DAY_IN_SECONDS;
			foreach ( $ordered as $revision ) {
				if ( $revision[1] >= $cutoff ) {
					$keep[ $revision[0] ] = true;
				}
			}
		}

		$buckets = array(
			'Y-m-d' => $policy->keep_daily,
			'o-W'   => $policy->keep_weekly,
			'Y-m'   => $policy->keep_monthly,
			'Y'     => $policy->keep_yearly,
		);

		foreach ( $buckets as $format => $limit ) {
			if ( $limit < 1 ) {
				continue;
			}

			$last_bucket = null;
			$count       = 0;
			foreach ( $ordered as $revision ) {
				$bucket = ( new DateTimeImmutable( '@' . $revision[1] ) )->setTimezone( $timezone )->format( $format );
				if ( $bucket === $last_bucket ) {
					continue;
				}

				// First (most recent) revision of a new bucket.
				$last_bucket          = $bucket;
				$keep[ $revision[0] ] = true;
				if ( ++$count >= $limit ) {
					break;
				}
			}
		}

		$kept = array();
		foreach ( $ordered as $revision ) {
			if ( isset( $keep[ $revision[0] ] ) ) {
				$kept[] = $revision[0];
			}
		}

		return $kept;
	}
}
