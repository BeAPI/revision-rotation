<?php
/**
 * Scenarios of the batch-pruning capability.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests;

use BeAPI\RevisionRotation\BatchPruner;
use BeAPI\RevisionRotation\CLI\PruneArguments;
use BeAPI\RevisionRotation\Tests\Support\RevisionFactory;
use InvalidArgumentException;
use WP_UnitTestCase;

/**
 * Batch pruning of existing content, as run by `wp revision-rotation prune`.
 */
class BatchPruningTest extends WP_UnitTestCase {

	use RevisionFactory;

	/**
	 * Creates a parent with revisions of the given ages.
	 *
	 * @param string   $post_type Post type.
	 * @param string[] $ages      Relative ages.
	 *
	 * @return int Parent ID.
	 */
	private function parent_with_revisions( string $post_type, array $ages ): int {
		$parent_id = self::factory()->post->create( array( 'post_type' => $post_type ) );
		foreach ( $ages as $age ) {
			$this->revision( $parent_id, $age );
		}

		return $parent_id;
	}

	/**
	 * Scenario: Every managed post type is processed
	 */
	public function test_every_managed_post_type_is_processed(): void {
		$this->configure(
			array(
				'default'    => array( 'keep_last' => 1 ),
				'post_types' => array( 'page' => false ),
			)
		);
		$post_id = $this->parent_with_revisions( 'post', array( '-3 days', '-1 day' ) );
		$page_id = $this->parent_with_revisions( 'page', array( '-3 days', '-1 day' ) );

		$totals = ( new BatchPruner() )->run();

		$this->assertSame( array( 'post' ), array_keys( $totals ) );
		$this->assertCount( 1, $this->stored( $post_id ) );
		$this->assertCount( 2, $this->stored( $page_id ) );
	}

	/**
	 * Scenario: Restricted to one post type
	 */
	public function test_restricted_to_one_post_type(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id = $this->parent_with_revisions( 'post', array( '-3 days', '-1 day' ) );
		$page_id = $this->parent_with_revisions( 'page', array( '-3 days', '-1 day' ) );

		$totals = ( new BatchPruner( post_type: 'page' ) )->run();

		$this->assertSame( array( 'page' ), array_keys( $totals ) );
		$this->assertCount( 2, $this->stored( $post_id ) );
		$this->assertCount( 1, $this->stored( $page_id ) );
	}

	/**
	 * Scenario: Restricted to one post
	 */
	public function test_restricted_to_one_post(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$first  = $this->parent_with_revisions( 'post', array( '-3 days', '-1 day' ) );
		$second = $this->parent_with_revisions( 'post', array( '-3 days', '-1 day' ) );

		$pruner = new BatchPruner( post_id: $second );
		$totals = $pruner->run();

		$this->assertSame( 1, $pruner->count() );
		$this->assertSame( 1, $totals['post']['posts'] );
		$this->assertCount( 2, $this->stored( $first ) );
		$this->assertCount( 1, $this->stored( $second ) );
	}

	/**
	 * Scenario: Batches do not skip posts while deleting
	 */
	public function test_batches_do_not_skip_posts_while_deleting(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$parents = array(
			$this->parent_with_revisions( 'post', array( '-3 days', '-2 days', '-1 day' ) ),
			$this->parent_with_revisions( 'post', array( '-3 days', '-2 days', '-1 day' ) ),
			$this->parent_with_revisions( 'post', array( '-3 days', '-2 days', '-1 day' ) ),
		);
		$visited = 0;

		$pruner = new BatchPruner( batch_size: 1 );
		$this->assertSame( 3, $pruner->count() );
		$pruner->run(
			static function () use ( &$visited ): void {
				++$visited;
			}
		);

		$this->assertSame( 3, $visited );
		foreach ( $parents as $parent_id ) {
			$this->assertCount( 1, $this->stored( $parent_id ) );
		}
	}

	/**
	 * Scenario: Batch size below one
	 */
	public function test_batch_size_below_one(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );

		$this->expectException( InvalidArgumentException::class );
		new BatchPruner( batch_size: 0 );
	}

	/**
	 * Malformed `--post_id` values, as WP-CLI passes them.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function malformed_post_ids(): array {
		return array(
			'empty'        => array( '' ),
			'zero'         => array( '0' ),
			'negative'     => array( '-5' ),
			'non-numeric'  => array( 'abc' ),
			'digits first' => array( '12abc' ),
			'decimal'      => array( '1.5' ),
			'bare flag'    => array( true ),
		);
	}

	/**
	 * Scenario: Malformed post ID
	 *
	 * @dataProvider malformed_post_ids
	 *
	 * @param mixed $post_id Raw `--post_id` value.
	 */
	public function test_malformed_post_id( mixed $post_id ): void {
		$this->expectException( InvalidArgumentException::class );
		PruneArguments::from_assoc_args( array( 'post_id' => $post_id ) );
	}

	/**
	 * Malformed `--post_type` values, as WP-CLI passes them.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function malformed_post_types(): array {
		return array(
			'empty'     => array( '' ),
			'blank'     => array( '  ' ),
			'bare flag' => array( true ),
		);
	}

	/**
	 * Scenario: Empty post type
	 *
	 * @dataProvider malformed_post_types
	 *
	 * @param mixed $post_type Raw `--post_type` value.
	 */
	public function test_empty_post_type( mixed $post_type ): void {
		$this->expectException( InvalidArgumentException::class );
		PruneArguments::from_assoc_args( array( 'post_type' => $post_type ) );
	}

	/**
	 * Scenario: Batch size not an integer
	 *
	 * @testWith ["1.5"]
	 *           ["1e3"]
	 *           ["0"]
	 *
	 * @param string $batch_size Raw `--batch-size` value.
	 */
	public function test_batch_size_not_an_integer( string $batch_size ): void {
		$this->expectException( InvalidArgumentException::class );
		PruneArguments::from_assoc_args( array( 'batch-size' => $batch_size ) );
	}

	/**
	 * Valid arguments are read as typed values, and absent ones select everything.
	 */
	public function test_valid_arguments_are_parsed(): void {
		$arguments = PruneArguments::from_assoc_args(
			array(
				'post_type'  => 'page',
				'post_id'    => '42',
				'batch-size' => '200',
			)
		);
		$defaults  = PruneArguments::from_assoc_args( array() );

		$this->assertSame( array( 'page', 42, 200 ), array( $arguments->post_type, $arguments->post_id, $arguments->batch_size ) );
		$this->assertSame( array( '', 0, 100 ), array( $defaults->post_type, $defaults->post_id, $defaults->batch_size ) );
	}

	/**
	 * Scenario: Unknown post
	 */
	public function test_unknown_post(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );

		$this->expectException( InvalidArgumentException::class );
		new BatchPruner( post_id: PHP_INT_MAX );
	}

	/**
	 * Scenario: Post of another post type
	 */
	public function test_post_of_another_post_type(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$page_id = $this->parent_with_revisions( 'page', array( '-3 days', '-1 day' ) );

		try {
			new BatchPruner( post_type: 'post', post_id: $page_id );
			$this->fail( 'A page was accepted with --post_type=post.' );
		} catch ( InvalidArgumentException $exception ) {
			$this->assertCount( 2, $this->stored( $page_id ) );
		}
	}

	/**
	 * Scenario: Post type without policy
	 */
	public function test_post_type_without_policy(): void {
		$this->configure(
			array(
				'default'    => array( 'keep_last' => 1 ),
				'post_types' => array( 'page' => false ),
			)
		);

		$this->expectException( InvalidArgumentException::class );
		new BatchPruner( post_type: 'page' );
	}

	/**
	 * Scenario: Totals per post type
	 */
	public function test_totals_per_post_type(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$this->parent_with_revisions( 'post', array( '-3 days', '-2 days', '-1 day' ) );
		$this->parent_with_revisions( 'post', array( '-3 days', '-2 days', '-1 day' ) );

		$totals = ( new BatchPruner() )->run();

		$this->assertSame(
			array(
				'post_type' => 'post',
				'posts'     => 2,
				'revisions' => 6,
				'kept'      => 2,
				'deleted'   => 4,
				'failed'    => 0,
			),
			$totals['post']
		);
	}

	/**
	 * Scenario: Dry run summary deletes nothing
	 */
	public function test_dry_run_summary_deletes_nothing(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id = $this->parent_with_revisions( 'post', array( '-3 days', '-2 days', '-1 day' ) );

		$totals = ( new BatchPruner( dry_run: true ) )->run();

		$this->assertSame( 2, $totals['post']['deleted'] );
		$this->assertCount( 3, $this->stored( $post_id ) );
	}

	/**
	 * Scenario: Failed deletions are counted
	 */
	public function test_failed_deletions_are_counted(): void {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );
		$post_id = $this->parent_with_revisions( 'post', array( '-3 days', '-2 days', '-1 day' ) );
		add_filter( 'pre_delete_post', '__return_false' );

		$totals = ( new BatchPruner() )->run();

		$this->assertSame( 2, $totals['post']['failed'] );
		$this->assertSame( 0, $totals['post']['deleted'] );
		$this->assertCount( 3, $this->stored( $post_id ) );
	}

	/**
	 * Creates three posts with two revisions each, in ascending ID order.
	 *
	 * @return int[] Parent IDs.
	 */
	private function three_parents(): array {
		$this->configure( array( 'default' => array( 'keep_last' => 1 ) ) );

		return array(
			$this->parent_with_revisions( 'post', array( '-2 days', '-1 day' ) ),
			$this->parent_with_revisions( 'post', array( '-2 days', '-1 day' ) ),
			$this->parent_with_revisions( 'post', array( '-2 days', '-1 day' ) ),
		);
	}

	/**
	 * Scenario: Start after a cursor
	 */
	public function test_start_after_a_cursor(): void {
		$parents = $this->three_parents();
		$visited = array();

		( new BatchPruner( after: $parents[0] ) )->run(
			static function ( $result ) use ( &$visited ): void {
				$visited[] = $result->post_id;
			}
		);

		$this->assertSame( array( $parents[1], $parents[2] ), $visited );
		$this->assertCount( 2, $this->stored( $parents[0] ) );
	}

	/**
	 * Scenario: Stop condition ends the run early
	 */
	public function test_stop_condition_ends_the_run_early(): void {
		$parents = $this->three_parents();
		$pruner  = new BatchPruner();

		$totals = $pruner->run( null, '__return_true' );

		$this->assertSame( 1, $totals['post']['posts'] );
		$this->assertCount( 1, $this->stored( $parents[0] ) );
		$this->assertCount( 2, $this->stored( $parents[1] ) );
		$this->assertSame( $parents[0], $pruner->last_visited() );
		$this->assertFalse( $pruner->completed() );
	}

	/**
	 * Scenario: Pass reaches the end
	 */
	public function test_pass_reaches_the_end(): void {
		$parents = $this->three_parents();
		$pruner  = new BatchPruner();

		$pruner->run();

		$this->assertTrue( $pruner->completed() );
		$this->assertSame( $parents[2], $pruner->last_visited() );
	}
}
