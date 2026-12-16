<?php
/**
 * Tests for the policy value object and its resolution.
 *
 * @package BeAPI\RevisionRotation
 */

namespace BeAPI\RevisionRotation\Tests;

use BeAPI\RevisionRotation\Policies;
use BeAPI\RevisionRotation\Policy;
use InvalidArgumentException;
use WP_UnitTestCase;

/**
 * Configuration parsing and per post type resolution.
 */
class PolicyTest extends WP_UnitTestCase {

	public function test_from_array_builds_a_policy_and_round_trips(): void {
		$config = array(
			'keep_last'        => 5,
			'keep_within_days' => 30,
			'keep_daily'       => 0,
			'keep_weekly'      => 4,
			'keep_monthly'     => '12',
			'keep_yearly'      => 3,
		);

		$policy = Policy::from_array( $config );

		$this->assertSame( array_map( 'intval', $config ), $policy->to_array() );
	}

	public function test_missing_rules_default_to_keeping_only_the_newest_revision(): void {
		$this->assertSame(
			array(
				'keep_last'        => 1,
				'keep_within_days' => 0,
				'keep_daily'       => 0,
				'keep_weekly'      => 0,
				'keep_monthly'     => 0,
				'keep_yearly'      => 0,
			),
			Policy::from_array( array() )->to_array()
		);
	}

	/**
	 * @dataProvider data_invalid_configs
	 *
	 * @param array<string, mixed> $config Invalid configuration.
	 */
	public function test_invalid_configs_are_rejected( array $config ): void {
		$this->expectException( InvalidArgumentException::class );
		Policy::from_array( $config );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function data_invalid_configs(): array {
		return array(
			'unknown rule'       => array( array( 'keep_hourly' => 3 ) ),
			'typo'               => array( array( 'keep_mothly' => 3 ) ),
			'keep_last zero'     => array( array( 'keep_last' => 0 ) ),
			'negative'           => array( array( 'keep_daily' => -1 ) ),
			'negative string'    => array( array( 'keep_daily' => '-1' ) ),
			'float'              => array( array( 'keep_daily' => 1.5 ) ),
			'non numeric string' => array( array( 'keep_daily' => 'ten' ) ),
			'boolean'            => array( array( 'keep_daily' => true ) ),
		);
	}

	public function test_no_configuration_leaves_every_post_type_to_wordpress(): void {
		delete_option( Policies::OPTION );

		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	public function test_default_policy_applies_to_post_types_without_entry(): void {
		update_option(
			Policies::OPTION,
			array(
				'default'    => array( 'keep_last' => 7 ),
				'post_types' => array( 'page' => array( 'keep_last' => 20 ) ),
			)
		);

		$this->assertSame( 7, Policies::for_post_type( 'post' )?->keep_last );
		$this->assertSame( 20, Policies::for_post_type( 'page' )?->keep_last );
	}

	public function test_false_entry_leaves_the_post_type_to_wordpress(): void {
		update_option(
			Policies::OPTION,
			array(
				'default'    => array( 'keep_last' => 7 ),
				'post_types' => array( 'page' => false ),
			)
		);

		$this->assertNull( Policies::for_post_type( 'page' ) );
	}

	public function test_invalid_configuration_never_yields_a_policy(): void {
		$this->setExpectedIncorrectUsage( Policies::class . '::for_post_type' );
		update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 0 ) ) );

		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	public function test_filter_can_set_or_remove_a_policy(): void {
		update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 7 ) ) );

		$filter = static fn( ?Policy $policy, string $post_type ) => 'product' === $post_type ? new Policy( keep_last: 3 ) : null;
		add_filter( 'revision_rotation_policy', $filter, 10, 2 );

		$this->assertSame( 3, Policies::for_post_type( 'product' )?->keep_last );
		$this->assertNull( Policies::for_post_type( 'post' ) );
	}
}
