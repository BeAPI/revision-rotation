<?php
/**
 * Policy resolution per post type.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

use InvalidArgumentException;

/**
 * Resolves the retention policy that applies to a post type.
 *
 * Configuration lives in the `revision_rotation_policies` option:
 *
 *     array(
 *         'default'    => array( 'keep_last' => 10, 'keep_within_days' => 30, 'keep_monthly' => 12, 'keep_yearly' => 5 ),
 *         'post_types' => array(
 *             'page'    => array( 'keep_last' => 20 ),
 *             'product' => false, // Native WordPress behaviour.
 *         ),
 *     )
 *
 * A post type without an entry uses `default`. Without `default`, the plugin
 * does nothing: activating it never deletes a revision on its own.
 */
final class Policies {

	public const OPTION = 'revision_rotation_policies';

	/**
	 * Returns the policy for a post type, or null when the plugin must leave it to WordPress.
	 *
	 * @param string $post_type Post type name.
	 *
	 * @return Policy|null
	 */
	public static function for_post_type( string $post_type ): ?Policy {
		$rules = self::rules( $post_type );

		$policy = null;
		if ( null !== $rules ) {
			try {
				$policy = Policy::from_array( $rules );
			} catch ( InvalidArgumentException $exception ) {
				// An invalid configuration must never delete anything: fall back to native behaviour, loudly.
				_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Invalid policy for post type "%s": %s', $post_type, $exception->getMessage() ) ), '0.1.0' );
				$policy = null;
			}
		}

		/**
		 * Filters the retention policy of a post type.
		 *
		 * Return null to leave the post type to native WordPress behaviour.
		 *
		 * @param Policy|null $policy    Policy resolved from the option.
		 * @param string      $post_type Post type name.
		 */
		$filtered = apply_filters( 'revision_rotation_policy', $policy, $post_type );

		return $filtered instanceof Policy ? $filtered : null;
	}

	/**
	 * Reads the raw rules of a post type from the option: its own entry, else the default.
	 *
	 * @param string $post_type Post type name.
	 *
	 * @return array<mixed>|null Null when no rules apply, or when the post type entry is not an array (false = native).
	 */
	private static function rules( string $post_type ): ?array {
		$option = get_option( self::OPTION, array() );
		if ( ! is_array( $option ) ) {
			return null;
		}

		$post_types = $option['post_types'] ?? array();
		$rules      = is_array( $post_types ) && array_key_exists( $post_type, $post_types ) ? $post_types[ $post_type ] : ( $option['default'] ?? null );

		return is_array( $rules ) ? $rules : null;
	}
}
