<?php
/**
 * Scenarios of the policy-configuration capability.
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
class PolicyConfigurationTest extends WP_UnitTestCase {

	/**
	 * Scenario: Plugin activated without configuration
	 */
	public function test_plugin_activated_without_configuration(): void {
		delete_option( Policies::OPTION );

		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	/**
	 * Scenario: Option holding a non-array value
	 */
	public function test_option_holding_a_non_array_value(): void {
		update_option( Policies::OPTION, 'keep everything' );

		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	/**
	 * Scenario: Post type without entry uses the default
	 */
	public function test_post_type_without_entry_uses_the_default(): void {
		update_option(
			Policies::OPTION,
			array(
				'default'    => array( 'keep_last' => 7 ),
				'post_types' => array( 'page' => array( 'keep_last' => 20 ) ),
			)
		);

		$this->assertSame( 7, Policies::for_post_type( 'post' )?->keep_last );
	}

	/**
	 * Scenario: Post type entry overrides the default
	 */
	public function test_post_type_entry_overrides_the_default(): void {
		update_option(
			Policies::OPTION,
			array(
				'default'    => array( 'keep_last' => 7 ),
				'post_types' => array( 'page' => array( 'keep_last' => 20 ) ),
			)
		);

		$this->assertSame( 20, Policies::for_post_type( 'page' )?->keep_last );
	}

	/**
	 * Scenario: Post type entry set to false
	 */
	public function test_post_type_entry_set_to_false(): void {
		update_option(
			Policies::OPTION,
			array(
				'default'    => array( 'keep_last' => 7 ),
				'post_types' => array( 'page' => false ),
			)
		);

		$this->assertNull( Policies::for_post_type( 'page' ) );
	}

	/**
	 * Scenario: Only listed post types are managed without default
	 */
	public function test_only_listed_post_types_are_managed_without_default(): void {
		update_option( Policies::OPTION, array( 'post_types' => array( 'page' => array( 'keep_last' => 3 ) ) ) );

		$this->assertSame( 3, Policies::for_post_type( 'page' )?->keep_last );
		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	/**
	 * Scenario: Missing rules take their defaults
	 */
	public function test_missing_rules_take_their_defaults(): void {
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
	 * Scenario: Numeric strings are accepted
	 */
	public function test_numeric_strings_are_accepted(): void {
		$config = array(
			'keep_last'        => 5,
			'keep_within_days' => 30,
			'keep_daily'       => 0,
			'keep_weekly'      => 4,
			'keep_monthly'     => '12',
			'keep_yearly'      => 3,
		);

		$policy = Policy::from_array( $config );

		$this->assertSame( 12, $policy->keep_monthly );
		$this->assertSame( array_map( 'intval', $config ), $policy->to_array() );
	}

	/**
	 * Scenario: Unknown or misspelt rule is rejected
	 *
	 * @dataProvider data_unknown_rules
	 *
	 * @param array<string, mixed> $config Invalid configuration.
	 */
	public function test_unknown_or_misspelt_rule_is_rejected( array $config ): void {
		$this->expectException( InvalidArgumentException::class );
		Policy::from_array( $config );
	}

	/**
	 * Unknown or misspelt rule names.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function data_unknown_rules(): array {
		return array(
			'typo'         => array( array( 'keep_mothly' => 3 ) ),
			'unknown rule' => array( array( 'keep_hourly' => 3 ) ),
		);
	}

	/**
	 * Scenario: Out of range value is rejected
	 *
	 * @dataProvider data_out_of_range
	 *
	 * @param array<string, mixed> $config Invalid configuration.
	 */
	public function test_out_of_range_value_is_rejected( array $config ): void {
		$this->expectException( InvalidArgumentException::class );
		Policy::from_array( $config );
	}

	/**
	 * Values outside the allowed range.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function data_out_of_range(): array {
		return array(
			'keep_last zero'  => array( array( 'keep_last' => 0 ) ),
			'negative'        => array( array( 'keep_daily' => -1 ) ),
			'negative string' => array( array( 'keep_yearly' => '-1' ) ),
		);
	}

	/**
	 * Scenario: Non integer value is rejected
	 *
	 * @dataProvider data_non_integers
	 *
	 * @param array<string, mixed> $config Invalid configuration.
	 */
	public function test_non_integer_value_is_rejected( array $config ): void {
		$this->expectException( InvalidArgumentException::class );
		Policy::from_array( $config );
	}

	/**
	 * Values that are not integers.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public function data_non_integers(): array {
		return array(
			'float'              => array( array( 'keep_daily' => 1.5 ) ),
			'boolean'            => array( array( 'keep_daily' => true ) ),
			'non numeric string' => array( array( 'keep_daily' => 'ten' ) ),
		);
	}

	/**
	 * Scenario: Invalid policy never deletes
	 */
	public function test_invalid_policy_never_deletes(): void {
		$this->setExpectedIncorrectUsage( Policies::class . '::for_post_type' );
		update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 0 ) ) );

		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	/**
	 * Scenario: Filter sets a policy
	 */
	public function test_filter_sets_a_policy(): void {
		add_filter(
			'revision_rotation_policy',
			static fn( ?Policy $policy, string $post_type ) => 'product' === $post_type ? new Policy( keep_last: 3 ) : $policy,
			10,
			2
		);

		$this->assertSame( 3, Policies::for_post_type( 'product' )?->keep_last );
	}

	/**
	 * Scenario: Filter removes a policy
	 */
	public function test_filter_removes_a_policy(): void {
		update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 7 ) ) );
		add_filter( 'revision_rotation_policy', '__return_null' );

		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	/**
	 * Scenario: Filter returns an unexpected value
	 */
	public function test_filter_returns_an_unexpected_value(): void {
		update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 7 ) ) );
		add_filter( 'revision_rotation_policy', static fn() => array( 'keep_last' => 1 ) );

		$this->assertNull( Policies::for_post_type( 'post' ) );
	}

	/**
	 * Scenario: Sites of a network have independent policies
	 *
	 * @group ms-required
	 */
	public function test_sites_of_a_network_have_independent_policies(): void {
		$site_a = self::factory()->blog->create();
		$site_b = self::factory()->blog->create();

		switch_to_blog( $site_a );
		update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 2 ) ) );
		$policy_a = Policies::for_post_type( 'post' );
		restore_current_blog();

		switch_to_blog( $site_b );
		$policy_b = Policies::for_post_type( 'post' );
		restore_current_blog();

		$this->assertSame( 2, $policy_a?->keep_last );
		$this->assertNull( $policy_b );
	}

	/**
	 * Scenario: Uninstall removes the settings
	 *
	 * @group ms-excluded
	 */
	public function test_uninstall_removes_the_settings(): void {
		update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 2 ) ) );

		$this->uninstall();

		$this->assertFalse( get_option( Policies::OPTION ) );
	}

	/**
	 * Scenario: Uninstall removes the settings of every site
	 *
	 * @group ms-required
	 */
	public function test_uninstall_removes_the_settings_of_every_site(): void {
		$sites = array( self::factory()->blog->create(), self::factory()->blog->create() );
		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			update_option( Policies::OPTION, array( 'default' => array( 'keep_last' => 2 ) ) );
			restore_current_blog();
		}

		$this->uninstall();

		foreach ( $sites as $site_id ) {
			switch_to_blog( $site_id );
			$this->assertFalse( get_option( Policies::OPTION ), "Site {$site_id} kept its policies." );
			restore_current_blog();
		}
	}

	/**
	 * Runs the plugin uninstall script.
	 */
	private function uninstall(): void {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'revision-rotation/revision-rotation.php' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Core constant.
		}

		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}
}
