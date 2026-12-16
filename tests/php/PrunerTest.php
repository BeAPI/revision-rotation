<?php
/**
 * Integration tests for pruning stored revisions.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests;

use BeAPI\RevisionRotation\Plugin;
use BeAPI\RevisionRotation\Policies;
use BeAPI\RevisionRotation\Pruner;
use WP_UnitTestCase;

/**
 * Pruning through the database and the WordPress save flow.
 */
class PrunerTest extends WP_UnitTestCase {

	/**
	 * Configures the option for the test.
	 *
	 * @param array<string, mixed> $config Option value.
	 */
	private function configure( array $config ): void {
		update_option( Policies::OPTION, $config );
	}

	/**
	 * Inserts a revision with a given age, bypassing the save flow.
	 *
	 * @param int    $parent_id Parent post ID.
	 * @param string $age       Relative age, e.g. '-3 days'.
	 * @param bool   $autosave  Whether to create an autosave.
	 *
	 * @return int Revision ID.
	 */
	private function revision( int $parent_id, string $age, bool $autosave = false ): int {
		$date = gmdate( 'Y-m-d H:i:s', strtotime( $age ) );

		return self::factory()->post->create(
			array(
				'post_type'     => 'revision',
				'post_status'   => 'inherit',
				'post_parent'   => $parent_id,
				'post_name'     => $autosave ? "{$parent_id}-autosave-v1" : "{$parent_id}-revision-v1",
				'post_date'     => $date,
				'post_date_gmt' => $date,
			)
		);
	}

	/**
	 * Revision IDs still stored for a parent.
	 *
	 * @param int $parent_id Parent post ID.
	 *
	 * @return int[]
	 */
	private function stored( int $parent_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => 'revision',
				'post_status'    => 'inherit',
				'post_parent'    => $parent_id,
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);

		return array_map( 'intval', $ids );
	}

	public function test_post_type_without_policy_is_left_untouched(): void {
		delete_option( Policies::OPTION );
		$post_id = self::factory()->post->create();
		$ids     = array( $this->revision( $post_id, '-3 days' ), $this->revision( $post_id, '-2 days' ) );

		$this->assertNull( Pruner::prune_post( $post_id ) );
		$this->assertEqualSets( $ids, $this->stored( $post_id ) );
	}

	public function test_missing_post_returns_null(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );

		$this->assertNull( Pruner::prune_post( PHP_INT_MAX ) );
	}

	public function test_deletes_revisions_the_policy_does_not_keep(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 2 ) ) );
		$post_id = self::factory()->post->create();
		$old     = $this->revision( $post_id, '-30 days' );
		$older   = $this->revision( $post_id, '-60 days' );
		$recent  = $this->revision( $post_id, '-2 days' );
		$newest  = $this->revision( $post_id, '-1 day' );

		$result = Pruner::prune_post( $post_id );

		$this->assertSame( $post_id, $result->post_id );
		$this->assertSame( 'post', $result->post_type );
		$this->assertSame( array( $newest, $recent ), $result->kept );
		$this->assertEqualSets( array( $old, $older ), $result->deleted );
		$this->assertSame( array(), $result->failed );
		$this->assertEqualSets( array( $newest, $recent ), $this->stored( $post_id ) );
	}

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

	public function test_autosaves_are_never_deleted_nor_counted(): void {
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

	public function test_revisions_without_a_valid_date_are_kept_and_never_displace_the_newest(): void {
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

	public function test_policy_follows_the_parent_post_type(): void {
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

	public function test_native_limit_is_lifted_only_for_managed_post_types(): void {
		$this->configure( array( 'post_types' => array( 'page' => array( 'keep_last' => 3 ) ) ) );
		$post = get_post( self::factory()->post->create() );
		$page = get_post( self::factory()->post->create( array( 'post_type' => 'page' ) ) );

		$this->assertSame( -1, wp_revisions_to_keep( $page ) );
		$this->assertSame( 5, Plugin::filter_revisions_to_keep( 5, $post ) );
	}

	public function test_disabled_revisions_stay_disabled(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 3 ) ) );
		$post = get_post( self::factory()->post->create() );

		$this->assertSame( 0, Plugin::filter_revisions_to_keep( 0, $post ) );
	}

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
}
