<?php
/**
 * Retention policy value object.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

use InvalidArgumentException;

/**
 * Immutable set of retention rules, applied to the revisions of one post.
 *
 * Every rule adds revisions to the kept set; a revision is deleted only when no
 * rule keeps it. The semantics mirror backup rotation tools (restic `forget`):
 *
 * - keep_last:        the N most recent revisions, always (minimum 1).
 * - keep_within_days: every revision younger than N days.
 * - keep_daily/weekly/monthly/yearly: for the N most recent days, ISO weeks,
 *   months or years that contain revisions, the most recent revision of each.
 */
final class Policy {

	/**
	 * Rule names accepted by from_array(), in evaluation order.
	 */
	public const RULES = array(
		'keep_last',
		'keep_within_days',
		'keep_daily',
		'keep_weekly',
		'keep_monthly',
		'keep_yearly',
	);

	/**
	 * Builds a policy. Use from_array() for untrusted configuration.
	 *
	 * @param int $keep_last        Most recent revisions always kept, at least 1.
	 * @param int $keep_within_days Keep every revision younger than this many days.
	 * @param int $keep_daily       Number of most recent days with revisions to keep one revision for.
	 * @param int $keep_weekly      Number of most recent ISO weeks with revisions to keep one revision for.
	 * @param int $keep_monthly     Number of most recent months with revisions to keep one revision for.
	 * @param int $keep_yearly      Number of most recent years with revisions to keep one revision for.
	 *
	 * @throws InvalidArgumentException When a value is out of range.
	 */
	public function __construct(
		public readonly int $keep_last = 1,
		public readonly int $keep_within_days = 0,
		public readonly int $keep_daily = 0,
		public readonly int $keep_weekly = 0,
		public readonly int $keep_monthly = 0,
		public readonly int $keep_yearly = 0,
	) {
		// The newest revision mirrors the current content: deleting it would break the revisions screen diff.
		if ( $keep_last < 1 ) {
			throw new InvalidArgumentException( 'keep_last must be at least 1.' );
		}

		foreach ( array( $keep_within_days, $keep_daily, $keep_weekly, $keep_monthly, $keep_yearly ) as $value ) {
			if ( $value < 0 ) {
				throw new InvalidArgumentException( 'Retention rules must be positive integers.' );
			}
		}
	}

	/**
	 * Builds a policy from a configuration array (option, filter, CLI).
	 *
	 * Unknown keys are rejected so that a typo never silently widens deletion.
	 *
	 * @param array<mixed> $config Rule name => non-negative integer.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When a key is unknown or a value is not an integer in range.
	 */
	public static function from_array( array $config ): self {
		$unknown = array_diff( array_keys( $config ), self::RULES );
		if ( ! empty( $unknown ) ) {
			throw new InvalidArgumentException( esc_html( sprintf( 'Unknown retention rule(s): %s.', implode( ', ', $unknown ) ) ) );
		}

		$values = array();
		foreach ( $config as $rule => $value ) {
			if ( ! is_int( $value ) && ! ( is_string( $value ) && ctype_digit( $value ) ) ) {
				throw new InvalidArgumentException( esc_html( sprintf( 'Retention rule %s must be an integer.', $rule ) ) );
			}
			$values[ $rule ] = (int) $value;
		}

		return new self( ...$values );
	}

	/**
	 * Exports the policy as a configuration array.
	 *
	 * @return array<string, int>
	 */
	public function to_array(): array {
		$values = array();
		foreach ( self::RULES as $rule ) {
			$values[ $rule ] = $this->$rule;
		}

		return $values;
	}
}
