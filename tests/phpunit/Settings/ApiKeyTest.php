<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Settings;

use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ApiKeyTest extends TestCase {

	/**
	 * The options table, as the functions below see it.
	 *
	 * @var array<string, mixed>
	 */
	private array $options = array();

	/**
	 * What was written, by option name.
	 *
	 * @var array<int, string>
	 */
	private array $writes = array();

	private bool $writes_stick = true;

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		$this->options      = array();
		$this->writes       = array();
		$this->writes_stick = true;

		Functions\when( 'get_option' )->alias(
			fn( string $name, mixed $default_value = false ): mixed => $this->options[ $name ] ?? $default_value
		);
		Functions\when( 'update_option' )->alias(
			function ( string $name, mixed $value ): bool {
				$this->writes[] = $name;
				if ( $this->writes_stick ) {
					$this->options[ $name ] = $value;
				}

				return $this->writes_stick;
			}
		);
	}

	protected function tearDown(): void {
		putenv( 'ARKID_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Puts back what the test set.
		Monkey\tearDown();
		parent::tearDown();
	}

	private function connector( mixed $value ): void {
		$this->options[ ApiKey::SETTING ] = $value;
	}

	private function legacy( mixed $value ): void {
		$this->options[ Options::OPTION_KEY ] = array(
			'api_key'          => $value,
			'default_position' => 'below_product',
		);
	}

	public function test_there_is_no_key_until_one_is_set(): void {
		$key = new ApiKey();

		$this->assertSame( '', $key->value() );
		$this->assertSame( ApiKey::SOURCE_NONE, $key->source() );
	}

	public function test_the_connector_setting_is_the_key(): void {
		$this->connector( 'from-connector' );

		$key = new ApiKey();

		$this->assertSame( 'from-connector', $key->value() );
		$this->assertSame( ApiKey::SOURCE_CONNECTOR, $key->source() );
	}

	public function test_the_old_place_is_the_key_until_it_has_been_moved(): void {
		$this->legacy( 'from-the-old-settings' );

		$key = new ApiKey();

		$this->assertSame( 'from-the-old-settings', $key->value() );
		$this->assertSame( ApiKey::SOURCE_LEGACY, $key->source() );
	}

	public function test_the_connector_setting_comes_before_the_old_place(): void {
		$this->connector( 'from-connector' );
		$this->legacy( 'from-the-old-settings' );

		$this->assertSame( 'from-connector', ( new ApiKey() )->value() );
	}

	public function test_the_constant_comes_before_both(): void {
		define( 'ARKID_UNIT_TEST_KEY_FIRST', 'from-wp-config' );
		$this->connector( 'from-connector' );
		$this->legacy( 'from-the-old-settings' );

		$key = new ApiKey( 'ARKID_UNIT_TEST_KEY_FIRST' );

		$this->assertSame( 'from-wp-config', $key->value() );
		$this->assertSame( ApiKey::SOURCE_CONSTANT, $key->source() );
	}

	public function test_an_empty_constant_is_not_a_key(): void {
		define( 'ARKID_UNIT_TEST_KEY_EMPTY', '   ' );
		$this->connector( 'from-connector' );

		$key = new ApiKey( 'ARKID_UNIT_TEST_KEY_EMPTY' );

		$this->assertSame( 'from-connector', $key->value() );
		$this->assertSame( ApiKey::SOURCE_CONNECTOR, $key->source() );
	}

	public function test_a_constant_that_is_not_text_is_not_a_key(): void {
		define( 'ARKID_UNIT_TEST_KEY_NOT_TEXT', 12345 );

		$this->assertSame( '', ( new ApiKey( 'ARKID_UNIT_TEST_KEY_NOT_TEXT' ) )->value() );
	}

	/**
	 * The repository's own tooling puts ARKID_API_KEY into the environment of the
	 * tests and the dev containers. A site must not pick a key up from there.
	 */
	public function test_an_environment_variable_is_not_a_key(): void {
		putenv( 'ARKID_API_KEY=from-the-environment' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The point of the test.

		$this->assertSame( '', ( new ApiKey() )->value() );
		$this->assertSame( ApiKey::SOURCE_NONE, ( new ApiKey() )->source() );
	}

	public function test_a_space_or_a_line_break_around_the_key_is_not_a_part_of_it(): void {
		$this->connector( "  from-connector\n" );

		$this->assertSame( 'from-connector', ( new ApiKey() )->value() );
	}

	public function test_a_value_that_is_not_text_is_no_key(): void {
		$this->connector( array( 'from-connector' ) );
		$this->legacy( 42 );

		$this->assertSame( '', ( new ApiKey() )->value() );
		$this->assertSame( ApiKey::SOURCE_NONE, ( new ApiKey() )->source() );
	}

	public function test_settings_that_are_not_an_array_hold_no_key(): void {
		$this->options[ Options::OPTION_KEY ] = 'garbage';

		$this->assertSame( '', ( new ApiKey() )->value() );
	}

	public function test_migrating_copies_the_old_key_and_clears_it_and_keeps_the_other_settings(): void {
		$this->legacy( 'from-the-old-settings' );

		( new ApiKey() )->migrate_legacy();

		$this->assertSame( 'from-the-old-settings', $this->options[ ApiKey::SETTING ] );
		$this->assertSame( array( 'default_position' => 'below_product' ), $this->options[ Options::OPTION_KEY ] );
		$this->assertSame( ApiKey::SOURCE_CONNECTOR, ( new ApiKey() )->source() );
	}

	public function test_migrating_twice_changes_nothing_the_second_time(): void {
		$this->legacy( 'from-the-old-settings' );
		$key = new ApiKey();

		$key->migrate_legacy();
		$this->writes = array();
		$key->migrate_legacy();

		$this->assertSame( array(), $this->writes );
		$this->assertSame( 'from-the-old-settings', $key->value() );
	}

	public function test_migrating_never_replaces_a_key_chosen_in_connectors(): void {
		$this->connector( 'chosen-in-connectors' );
		$this->legacy( 'from-the-old-settings' );

		( new ApiKey() )->migrate_legacy();

		$this->assertSame( 'chosen-in-connectors', $this->options[ ApiKey::SETTING ] );
		$this->assertArrayNotHasKey( 'api_key', $this->options[ Options::OPTION_KEY ] );
	}

	public function test_a_copy_that_does_not_stick_leaves_the_old_key_where_it_was_found(): void {
		$this->legacy( 'from-the-old-settings' );
		$this->writes_stick = false;

		( new ApiKey() )->migrate_legacy();

		$this->assertSame( 'from-the-old-settings', ( new ApiKey() )->value() );
		$this->assertSame( array( ApiKey::SETTING ), $this->writes, 'it was tried, and nothing else was touched' );
	}

	public function test_migrating_with_nothing_to_move_writes_nothing(): void {
		( new ApiKey() )->migrate_legacy();

		$this->legacy( '' );
		( new ApiKey() )->migrate_legacy();

		$this->assertArrayNotHasKey( ApiKey::SETTING, $this->options );
		$this->assertSame( array( Options::OPTION_KEY ), $this->writes, 'only the empty entry of the old settings was cleared' );
		$this->assertArrayNotHasKey( 'api_key', $this->options[ Options::OPTION_KEY ] );
	}

	public function test_dropping_the_old_key_writes_nothing_when_there_is_none(): void {
		$this->options[ Options::OPTION_KEY ] = array( 'default_position' => 'below_product' );

		( new ApiKey() )->drop_legacy();

		$this->assertSame( array(), $this->writes );
	}
}
