<?php
/**
 * Plugin bootstrap.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation;

/**
 * Registers the WordPress hooks.
 */
final class Plugin {

	/**
	 * Whether boot() already ran.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hooks the plugin into WordPress. Idempotent.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_filter( 'wp_revisions_to_keep', array( self::class, 'filter_revisions_to_keep' ), 20, 2 );
		add_action( '_wp_put_post_revision', array( self::class, 'on_revision_saved' ) );
		add_action( 'init', array( Scheduler::class, 'schedule' ) );
		add_action( Scheduler::HOOK, array( Scheduler::class, 'run' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'revision-rotation', CLI\Command::class );
		}
	}

	/**
	 * Lifts the native count limit for post types the plugin manages, so that
	 * WordPress does not delete revisions the policy wants to keep.
	 *
	 * Revisions disabled (0) stay disabled: the plugin never re-enables them.
	 *
	 * Arguments are checked rather than trusted: any code can apply this filter.
	 *
	 * @param mixed $num  Number of revisions to keep (-1 = unlimited).
	 * @param mixed $post Post being saved.
	 *
	 * @return mixed
	 */
	public static function filter_revisions_to_keep( $num, $post ) {
		if ( ! is_numeric( $num ) || 0 === (int) $num || ! $post instanceof \WP_Post ) {
			return $num;
		}

		return null === Policies::for_post_type( $post->post_type ) ? $num : -1;
	}

	/**
	 * Prunes the parent post right after a new revision is stored.
	 *
	 * @param mixed $revision_id New revision ID (an integer when fired by core).
	 *
	 * @return void
	 */
	public static function on_revision_saved( $revision_id ): void {
		if ( ! is_numeric( $revision_id ) ) {
			return;
		}

		$revision = get_post( (int) $revision_id );
		if ( ! $revision instanceof \WP_Post || false !== wp_is_post_autosave( $revision ) ) {
			return;
		}

		Pruner::prune_post( $revision->post_parent );
	}
}
