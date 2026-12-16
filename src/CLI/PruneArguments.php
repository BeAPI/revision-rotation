<?php
/**
 * Validated arguments of `wp revision-rotation prune`.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\CLI;

use InvalidArgumentException;

/**
 * Parses the raw WP-CLI associative arguments of the prune command.
 *
 * An empty or malformed `--post_id` or `--post_type` must never fall back to
 * "every post": a script run with an empty variable would otherwise prune the
 * whole site. Kept apart from the command so it can be tested without WP-CLI.
 */
final class PruneArguments {

	/**
	 * Constructor.
	 *
	 * @param string $post_type  Restricted post type ('' = every managed post type).
	 * @param int    $post_id    Restricted parent post (0 = all).
	 * @param int    $batch_size Parent posts read per query.
	 */
	private function __construct(
		public readonly string $post_type,
		public readonly int $post_id,
		public readonly int $batch_size,
	) {
	}

	/**
	 * Builds the arguments from the WP-CLI associative arguments.
	 *
	 * @param array<string, mixed> $assoc_args Raw associative arguments.
	 *
	 * @throws InvalidArgumentException When an argument is present but invalid.
	 *
	 * @return self
	 */
	public static function from_assoc_args( array $assoc_args ): self {
		$post_type = '';
		if ( array_key_exists( 'post_type', $assoc_args ) ) {
			$value = $assoc_args['post_type'];
			if ( ! is_string( $value ) || '' === trim( $value ) ) {
				throw new InvalidArgumentException( '--post_type must be a non-empty post type name.' );
			}
			$post_type = $value;
		}

		$post_id = 0;
		if ( array_key_exists( 'post_id', $assoc_args ) ) {
			$post_id = self::positive_int( $assoc_args['post_id'] );
			if ( null === $post_id ) {
				throw new InvalidArgumentException( '--post_id must be a strictly positive integer.' );
			}
		}

		$batch_size = self::positive_int( $assoc_args['batch-size'] ?? '100' );
		if ( null === $batch_size ) {
			throw new InvalidArgumentException( '--batch-size must be a strictly positive integer.' );
		}

		return new self( $post_type, $post_id, $batch_size );
	}

	/**
	 * Reads a strictly positive integer written in decimal digits only.
	 *
	 * Rejects '', '0', '-5', '1.5', '1e3', '12abc' and a bare flag (true).
	 *
	 * @param mixed $value Raw value.
	 *
	 * @return int|null The integer, null when the value is not a strictly positive integer.
	 */
	private static function positive_int( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}

		if ( ! is_string( $value ) || ! ctype_digit( $value ) ) {
			return null;
		}

		// Digits only: the cast cannot go negative, and an overflow saturates to
		// PHP_INT_MAX, an ID that no post has.
		$int = (int) $value;

		return $int > 0 ? $int : null;
	}
}
