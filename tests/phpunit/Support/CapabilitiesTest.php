<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Support;

use Arkid\CatalogueLink\Support\Capabilities;
use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class CapabilitiesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * What the current user may do, as `current_user_can()` answers it.
	 *
	 * @param array<int, string> $granted Capabilities the user has.
	 */
	private function user_can( array $granted ): void {
		Functions\when( 'current_user_can' )->alias(
			static fn( string $capability ): bool => in_array( $capability, $granted, true )
		);
	}

	public function test_writing_needs_the_capability_of_a_store_manager_by_default(): void {
		$this->assertSame( 'manage_woocommerce', Capabilities::write() );
	}

	public function test_a_site_can_choose_another_capability(): void {
		Filters\expectApplied( 'arkid_catalogue_link_write_capability' )
			->once()
			->with( 'manage_woocommerce' )
			->andReturn( 'manage_options' );

		$this->assertSame( 'manage_options', Capabilities::write() );
	}

	/**
	 * A filter that fails must not turn a stricter rule into a looser one.
	 *
	 * @dataProvider unusable_answers
	 */
	public function test_an_answer_that_is_no_capability_lets_nobody_write( mixed $answer ): void {
		Filters\expectApplied( 'arkid_catalogue_link_write_capability' )->once()->andReturn( $answer );

		$this->assertSame( 'do_not_allow', Capabilities::write() );
	}

	/**
	 * @return array<string, array{0: mixed}>
	 */
	public static function unusable_answers(): array {
		return array(
			'false'        => array( false ),
			'null'         => array( null ),
			'empty'        => array( '' ),
			'white space'  => array( "  \t" ),
			'an array'     => array( array( 'manage_options' ) ),
			'a number'     => array( 7 ),
		);
	}

	public function test_writing_without_a_product_needs_only_the_capability(): void {
		$this->user_can( array( 'manage_woocommerce' ) );

		$this->assertTrue( Capabilities::can_write() );
	}

	public function test_a_product_the_person_may_not_edit_cannot_be_written(): void {
		Functions\when( 'current_user_can' )->alias(
			static fn( string $capability, mixed ...$args ): bool => 'manage_woocommerce' === $capability
				|| ( 'edit_post' === $capability && 12 === ( $args[0] ?? 0 ) )
		);

		$this->assertTrue( Capabilities::can_write( 12 ) );
		$this->assertFalse( Capabilities::can_write( 13 ) );
	}

	public function test_without_the_capability_nothing_can_be_written_even_a_product_one_may_edit(): void {
		Functions\when( 'current_user_can' )->alias(
			static fn( string $capability ): bool => 'edit_post' === $capability
		);

		$this->assertFalse( Capabilities::can_write( 12 ) );
		$this->assertFalse( Capabilities::can_write() );
	}

	public function test_a_stricter_capability_takes_the_store_managers_right_to_write_away(): void {
		Filters\expectApplied( 'arkid_catalogue_link_write_capability' )->andReturn( 'manage_options' );
		$this->user_can( array( 'manage_woocommerce', 'edit_post' ) );

		$this->assertFalse( Capabilities::can_write() );
	}

	public function test_reading_the_viewers_is_for_store_managers_and_for_whoever_may_write(): void {
		$this->user_can( array( 'manage_woocommerce' ) );
		$this->assertTrue( Capabilities::can_read() );

		Filters\expectApplied( 'arkid_catalogue_link_write_capability' )->andReturn( 'edit_products' );
		$this->user_can( array( 'edit_products' ) );
		$this->assertTrue( Capabilities::can_read() );

		$this->user_can( array( 'edit_posts' ) );
		$this->assertFalse( Capabilities::can_read() );
	}
}
