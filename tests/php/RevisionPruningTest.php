<?php
/**
 * Scenarios of the revision-pruning capability.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests;

use BeAPI\RevisionRotation\Plugin;
use BeAPI\RevisionRotation\Policies;
use BeAPI\RevisionRotation\Pruner;
use BeAPI\RevisionRotation\Tests\Support\RevisionFactory;
use WP_UnitTestCase;

/**
 * Pruning through the database and the WordPress save flow.
 */
class RevisionPruningTest extends WP_UnitTestCase {

	use RevisionFactory;

	/**
	 * Scenario: Managed post type has no native limit
	 */
	public function test_managed_post_type_has_no_native_limit(): void {
		$this->configure( array( 'post_types' => array( 'page' => array( 'keep_last' => 3 ) ) ) );
		$page = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );

		$this->assertSame( -1, wp_revisions_to_keep( $page ) );
	}

	/**
	 * Scenario: Unmanaged post type keeps the native limit
	 */
	public function test_unmanaged_post_type_keeps_the_native_limit(): void {
		$this->configure( array( 'post_types' => array( 'page' => array( 'keep_last' => 3 ) ) ) );
		$post = get_post( self::factory()->post->create() );

		$this->assertSame( 5, Plugin::filter_revisions_to_keep( 5, $post ) );
	}

	/**
	 * Scenario: Disabled revisions stay disabled
	 */
	public function test_disabled_revisions_stay_disabled(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 3 ) ) );
		$post = get_post( self::factory()->post->create() );

		$this->assertSame( 0, Plugin::filter_revisions_to_keep( 0, $post ) );
	}

	/**
	 * Scenario: Saving a post prunes its revisions
	 */
	public function test_saving_a_post_prunes_its_revisions(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 2 ) ) );
		$post_id = self::factory()->post->create( array( 'post_content' => 'v0' ) );

		foreach ( array( 'v1', 'v2', 'v3', 'v4' ) as $content ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
		}

		$stored = $this->stored( $post_id );
		$this->assertCount( 2, $stored );
		$this->assertSame( 'v4', get_post( $stored[0] )->post_content );
	}

	/**
	 * Scenario: Saving an autosave does not prune
	 */
	public function test_saving_an_autosave_does_not_prune(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id   = self::factory()->post->create();
		$revisions = array( $this->revision( $post_id, '-30 days' ), $this->revision( $post_id, '-20 days' ) );
		$autosave  = $this->revision( $post_id, '-1 minute', true );

		Plugin::on_revision_saved( $autosave );

		$this->assertEqualSets( array_merge( $revisions, array( $autosave ) ), $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Post type without policy is left untouched
	 */
	public function test_post_type_without_policy_is_left_untouched(): void {
		delete_option( Policies::OPTION );
		$post_id = self::factory()->post->create();
		$ids     = array( $this->revision( $post_id, '-3 days' ), $this->revision( $post_id, '-2 days' ) );

		$this->assertNull( Pruner::prune_post( $post_id ) );
		$this->assertEqualSets( $ids, $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Page revisions follow the page policy
	 */
	public function test_page_revisions_follow_the_page_policy(): void {
		$this->configure(
			array(
				'default'    => array( 'keep_last' => 1 ),
				'post_types' => array( 'page' => array( 'keep_last' => 3 ) ),
			)
		);
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$ids     = array(
			$this->revision( $page_id, '-4 days' ),
			$this->revision( $page_id, '-3 days' ),
			$this->revision( $page_id, '-2 days' ),
		);

		$result = Pruner::prune_post( $page_id );

		$this->assertSame( 'page', $result->post_type );
		$this->assertSame( array(), $result->deleted );
		$this->assertEqualSets( $ids, $this->stored( $page_id ) );
	}

	/**
	 * Scenario: Old autosave survives pruning
	 */
	public function test_old_autosave_survives_pruning(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id  = self::factory()->post->create();
		$autosave = $this->revision( $post_id, '-90 days', true );
		$old      = $this->revision( $post_id, '-30 days' );
		$newest   = $this->revision( $post_id, '-1 day' );

		$result = Pruner::prune_post( $post_id );

		$this->assertSame( array( $newest ), $result->kept );
		$this->assertSame( array( $old ), $result->deleted );
		$this->assertEqualSets( array( $autosave, $newest ), $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Legacy autosave survives pruning
	 */
	public function test_legacy_autosave_survives_pruning(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id  = self::factory()->post->create();
		$autosave = $this->revision( $post_id, '-90 days', true );
		// Rename directly: the pre-3.6 naming must survive untouched by core slug handling.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => "{$post_id}-autosave" ), array( 'ID' => $autosave ) );
		clean_post_cache( $autosave );
		$old    = $this->revision( $post_id, '-30 days' );
		$newest = $this->revision( $post_id, '-1 day' );

		$this->assertSame( "{$post_id}-autosave", get_post_field( 'post_name', $autosave ) );

		$result = Pruner::prune_post( $post_id );

		$this->assertSame( array( $newest ), $result->kept );
		$this->assertSame( array( $old ), $result->deleted );
		$this->assertEqualSets( array( $autosave, $newest ), $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Undated revision does not displace the newest
	 */
	public function test_undated_revision_does_not_displace_the_newest(): void {
		global $wpdb;

		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id = self::factory()->post->create();
		$broken  = $this->revision( $post_id, '-1 day' );
		$old     = $this->revision( $post_id, '-30 days' );
		$newest  = $this->revision( $post_id, '-1 hour' );
		$wpdb->update( $wpdb->posts, array( 'post_date_gmt' => '0000-00-00 00:00:00' ), array( 'ID' => $broken ) );

		$result = Pruner::prune_post( $post_id );

		$this->assertSame( array( $newest, $broken ), $result->kept );
		$this->assertSame( array( $old ), $result->deleted );
		$this->assertEqualSets( array( $broken, $newest ), $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Deleted revisions go through core
	 */
	public function test_deleted_revisions_go_through_core(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id = self::factory()->post->create();
		$older   = $this->revision( $post_id, '-30 days' );
		$old     = $this->revision( $post_id, '-20 days' );
		$this->revision( $post_id, '-1 day' );
		add_metadata( 'post', $older, 'footnotes', 'kept in meta' );
		$action = new \MockAction();
		add_action( 'wp_delete_post_revision', array( $action, 'action' ) );

		Pruner::prune_post( $post_id );

		$this->assertSame( 2, $action->get_call_count() );
		$this->assertEqualSets( array( $older, $old ), array_map( static fn( array $args ): int => (int) $args[0], $action->get_args() ) );
		$this->assertSame( array(), get_metadata( 'post', $older, 'footnotes', false ) );
	}

	/**
	 * Scenario: Failed deletion is reported
	 */
	public function test_failed_deletion_is_reported(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id = self::factory()->post->create();
		$old     = $this->revision( $post_id, '-30 days' );
		$newest  = $this->revision( $post_id, '-1 day' );
		add_filter( 'pre_delete_post', '__return_false' );

		$result = Pruner::prune_post( $post_id );

		$this->assertSame( array(), $result->deleted );
		$this->assertSame( array( $old ), $result->failed );
		$this->assertEqualSets( array( $old, $newest ), $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Dry run reports without deleting
	 */
	public function test_dry_run_reports_without_deleting(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id = self::factory()->post->create();
		$old     = $this->revision( $post_id, '-30 days' );
		$newest  = $this->revision( $post_id, '-1 day' );

		$result = Pruner::prune_post( $post_id, true );

		$this->assertSame( array( $newest ), $result->kept );
		$this->assertSame( array( $old ), $result->deleted );
		$this->assertEqualSets( array( $old, $newest ), $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Missing post
	 */
	public function test_missing_post(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );

		$this->assertNull( Pruner::prune_post( PHP_INT_MAX ) );
	}

	/**
	 * Scenario: Revision passed as parent
	 */
	public function test_revision_passed_as_parent(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id  = self::factory()->post->create();
		$revision = $this->revision( $post_id, '-30 days' );
		$newest   = $this->revision( $post_id, '-1 day' );

		$this->assertNull( Pruner::prune_post( $revision ) );
		$this->assertEqualSets( array( $revision, $newest ), $this->stored( $post_id ) );
	}
}
