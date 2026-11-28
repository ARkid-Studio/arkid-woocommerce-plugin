<?php
/**
 * The row actions of the Products list: link, change and unlink a viewer.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\ProductListActions;
use Arkid\CatalogueLink\Settings\Options;

final class ProductListActionsTest extends ProductListTestCase {

	public function tear_down(): void {
		remove_all_filters( 'arkid_catalogue_link_write_capability' );
		parent::tear_down();
	}

	private function actions(): ProductListActions {
		return new ProductListActions( $this->account() );
	}

	/**
	 * The row actions of a product as the list builds them.
	 *
	 * @param array<string, string> $existing What the list already has in the row.
	 *
	 * @return array<string, string>
	 */
	private function row_actions( int $product_id, array $existing = array( 'edit' => '<a>Edit</a>' ) ): array {
		$actions = $this->actions()->add_actions( $existing, get_post( $product_id ) );
		$this->assertIsArray( $actions );

		return $actions;
	}

	private function html( int $product_id ): string {
		return $this->row_actions( $product_id )[ ProductListActions::ACTION ] ?? '';
	}

	public function test_it_is_hooked_to_the_rows_of_the_list(): void {
		$this->actions()->register();

		$this->assertNotFalse( has_filter( 'post_row_actions' ) );
	}

	public function test_a_product_without_a_viewer_can_have_one_linked(): void {
		$this->stub_account( array( $this->viewer( 'viewer-a', 'Maxi-Cosi', 'Fame' ) ) );
		$id = $this->product( 'Garden hose' );

		$html = $this->html( $id );

		$this->assertMatchesRegularExpression( '/<button type="button" class="button-link arkid-catalogue-link__link-action"[^>]*>Link viewer<\/button>/', $html );
		$this->assertStringContainsString( 'aria-label="Link viewer to “Garden hose”"', $html, 'The rows can be told apart by a screen reader.' );
		$this->assertStringContainsString( 'data-product-id="' . $id . '"', $html );
		$this->assertStringContainsString( 'data-product-title="Garden hose"', $html );
		$this->assertStringContainsString( 'aria-haspopup="dialog"', $html );
		$this->assertStringContainsString( 'data-embed-id=""', $html );
		$this->assertStringContainsString( 'data-suggested-id=""', $html );
	}

	public function test_a_product_whose_name_matches_a_viewer_starts_the_dialog_with_it(): void {
		$this->stub_account( array( $this->viewer( 'viewer-a', 'Maxi-Cosi', 'Fame', 12 ) ) );
		$id = $this->product( 'Maxi-Cosi Fame' );

		$html = $this->html( $id );

		$this->assertStringContainsString( 'data-suggested-id="viewer-a"', $html );
		$this->assertStringContainsString( 'data-suggested-label="#12 - Maxi-Cosi - Fame - 2026-01-01"', $html, 'The viewer as the picker names it.' );
	}

	public function test_a_catalogue_product_is_not_a_viewer_to_start_with(): void {
		$this->stub_account( array(), array( $this->catalog_product( 'p1', 'Maxi-Cosi', 'Fame' ) ) );
		$id = $this->product( 'Maxi-Cosi Fame' );

		$this->assertStringContainsString( 'data-suggested-id=""', $this->html( $id ) );
	}

	public function test_a_product_with_a_viewer_can_have_it_changed_or_unlinked(): void {
		$this->stub_account( array( $this->viewer( 'viewer-a', 'Maxi-Cosi', 'Fame', 12 ) ) );
		$id = $this->linked( 'Fame stroller', 'viewer-a' );

		$html = $this->html( $id );

		$this->assertMatchesRegularExpression( '/<button[^>]*arkid-catalogue-link__link-action[^>]*>Change viewer<\/button>/', $html );
		$this->assertStringContainsString( 'aria-label="Change viewer of “Fame stroller”"', $html );
		$this->assertStringContainsString( 'data-embed-id="viewer-a"', $html );
		$this->assertStringContainsString( 'data-embed-label="#12 - Maxi-Cosi - Fame - 2026-01-01"', $html );
		$this->assertStringContainsString( 'data-suggested-id=""', $html, 'The viewer it has is the one to start from.' );

		$this->assertMatchesRegularExpression( '/<span class="arkid-catalogue-link__unlink-wrap"> \| <button[^>]*arkid-catalogue-link__unlink-action[^>]*>Unlink viewer<\/button><\/span>/', $html );
		$this->assertStringContainsString( 'aria-label="Unlink viewer from “Fame stroller”"', $html );
	}

	/**
	 * The script shows "Unlink viewer" when it links one from the list, so it is
	 * there for a product without one, with its separator, hidden.
	 */
	public function test_unlink_is_in_the_row_of_a_product_without_a_viewer_but_hidden(): void {
		$this->stub_account( array() );

		$this->assertMatchesRegularExpression( '/<span class="arkid-catalogue-link__unlink-wrap" hidden> \| <button/', $this->html( $this->product( 'Garden hose' ) ) );
	}

	public function test_a_viewer_the_account_does_not_list_is_named_by_its_id(): void {
		$this->stub_account( array() );
		$id = $this->linked( 'Fame stroller', 'viewer-gone' );

		$this->assertStringContainsString( 'data-embed-label="viewer-gone"', $this->html( $id ) );
	}

	public function test_when_arkid_cannot_be_reached_the_actions_are_still_there(): void {
		$this->stub_http_status( '/api/ecom/', 503 );
		$id = $this->linked( 'Fame stroller', 'viewer-a' );

		$html = $this->html( $id );

		$this->assertStringContainsString( 'Change viewer', $html );
		$this->assertStringContainsString( 'data-embed-label="viewer-a"', $html );
		$this->assertStringContainsString( 'Unlink viewer', $html );
	}

	public function test_it_adds_to_the_actions_of_the_row_and_does_not_replace_them(): void {
		$this->stub_account( array() );
		$id = $this->product( 'Garden hose' );

		$actions = $this->row_actions(
			$id,
			array(
				'edit'  => '<a>Edit</a>',
				'trash' => '<a>Trash</a>',
			)
		);

		$this->assertSame( array( 'edit', 'trash', 'arkid' ), array_keys( $actions ) );
		$this->assertSame( '<a>Edit</a>', $actions['edit'] );
	}

	/**
	 * Nothing here is a link: a state change that a link, a prefetch or a forged
	 * image could follow would be a GET.
	 */
	public function test_the_actions_are_buttons_and_never_links(): void {
		$this->stub_account( array( $this->viewer( 'viewer-a', 'Maxi-Cosi', 'Fame' ) ) );

		foreach ( array( $this->product( 'Garden hose' ), $this->linked( 'Fame stroller', 'viewer-a' ) ) as $id ) {
			$html = $this->html( $id );

			$this->assertStringNotContainsString( '<a ', $html );
			$this->assertStringNotContainsString( 'href', $html );
			$this->assertStringNotContainsString( 'admin-post.php', $html );
			$this->assertStringNotContainsString( '_wpnonce', $html );
			$this->assertSame( 2, substr_count( $html, 'type="button"' ) );
		}
	}

	public function test_a_title_cannot_break_out_of_an_attribute(): void {
		$this->stub_account( array() );
		$id = $this->product( 'Chair "x" onclick="alert(1)" <b>bold</b> & more' );

		$html = $this->html( $id );

		$this->assertStringNotContainsString( 'onclick="alert(1)"', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringContainsString( 'data-product-title="Chair &quot;x&quot; onclick=&quot;alert(1)&quot; bold &amp; more"', $html );
	}

	public function test_a_viewer_name_cannot_break_out_of_an_attribute(): void {
		$this->stub_account( array( $this->viewer( 'viewer-a', 'Maxi" onfocus="x', '<script>alert(1)</script>' ) ) );
		$id = $this->linked( 'Fame stroller', 'viewer-a' );

		$html = $this->html( $id );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( 'onfocus="x"', $html );
		$this->assertStringContainsString( '&quot; onfocus=&quot;x', $html );
	}

	public function test_a_post_of_another_type_gets_no_actions(): void {
		$post = (int) self::factory()->post->create( array( 'post_type' => 'post' ) );

		$actions = $this->actions()->add_actions( array( 'edit' => 'x' ), get_post( $post ) );

		$this->assertSame( array( 'edit' => 'x' ), $actions );
	}

	/**
	 * Quick Edit builds the row of the product it saved again, in an Ajax request
	 * that has no screen. The row must keep its actions, and the ARkid column.
	 */
	public function test_a_row_that_quick_edit_builds_again_keeps_its_actions(): void {
		$this->stub_account( array() );
		$id = $this->product( 'Garden hose' );
		set_current_screen( 'front' );

		$this->assertArrayHasKey( 'arkid', $this->row_actions( $id ) );
		$this->assertFalse( ProductListActions::is_active(), 'The page itself is not the list, so it has no dialog to print.' );
	}

	public function test_a_product_in_the_trash_gets_none(): void {
		$this->stub_account( array() );
		$id = $this->product( 'Old hose', '', array(), 'trash' );

		$this->assertArrayNotHasKey( 'arkid', $this->row_actions( $id ) );
	}

	public function test_a_post_that_is_not_a_product_gets_none_even_on_the_products_list(): void {
		$post = (int) self::factory()->post->create( array( 'post_type' => 'post' ) );

		$this->assertArrayNotHasKey( 'arkid', $this->row_actions( $post ) );
	}

	/**
	 * @dataProvider people_who_may_not
	 */
	public function test_someone_who_may_not_write_the_link_gets_none( string $role ): void {
		$this->stub_account( array() );
		$id = $this->product( 'Garden hose' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => $role ) ) );

		$this->assertArrayNotHasKey( 'arkid', $this->row_actions( $id ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function people_who_may_not(): array {
		return array(
			'an editor'     => array( 'editor' ),
			'an author'     => array( 'author' ),
			'a subscriber'  => array( 'subscriber' ),
		);
	}

	public function test_a_shop_manager_gets_them(): void {
		$this->stub_account( array() );
		$id = $this->product( 'Garden hose' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->assertArrayHasKey( 'arkid', $this->row_actions( $id ) );
	}

	public function test_a_site_that_makes_writing_stricter_takes_them_from_the_shop_manager(): void {
		$this->stub_account( array() );
		$id = $this->product( 'Garden hose' );
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'manage_options' );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertArrayNotHasKey( 'arkid', $this->row_actions( $id ) );
		$this->assertFalse( ProductListActions::is_active() );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertArrayHasKey( 'arkid', $this->row_actions( $id ) );
		$this->assertTrue( ProductListActions::is_active() );
	}

	public function test_a_product_one_may_not_edit_gets_none(): void {
		$this->stub_account( array() );
		$id = $this->product( 'Garden hose' );
		add_filter(
			'map_meta_cap',
			static fn( array $caps, string $cap, int $user, array $args ): array => 'edit_post' === $cap && ( $args[0] ?? 0 ) === $id ? array( 'do_not_allow' ) : $caps,
			10,
			4
		);

		$this->assertArrayNotHasKey( 'arkid', $this->row_actions( $id ) );
	}

	public function test_without_a_key_there_is_nothing_to_link_and_only_a_viewer_can_be_taken_off(): void {
		delete_option( Options::OPTION_KEY );
		$plain  = $this->product( 'Garden hose' );
		$linked = $this->linked( 'Fame stroller', 'viewer-a' );

		$this->assertArrayNotHasKey( 'arkid', $this->row_actions( $plain ) );

		$html = $this->html( $linked );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__link-action', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__unlink-action', $html );
		$this->assertStringNotContainsString( ' | ', $html, 'There is nothing for a separator to separate.' );
		$this->assertSame( array(), $this->http_calls );
	}

	public function test_the_account_is_read_once_for_all_the_rows_of_a_page(): void {
		$this->stub_account( array( $this->viewer( 'viewer-a', 'Maxi-Cosi', 'Fame' ) ), array( $this->catalog_product( 'p1', 'Cybex', 'Priam' ) ) );
		$actions = $this->actions();

		foreach ( array( $this->product( 'Maxi-Cosi Fame' ), $this->product( 'Plain' ), $this->linked( 'One', 'viewer-a' ), $this->linked( 'Two', 'viewer-a' ) ) as $id ) {
			$actions->add_actions( array(), get_post( $id ) );
		}

		$this->assertCount( 1, $this->calls_to( '/api/ecom/embed' ) );
	}

	public function test_the_names_of_the_buttons_are_the_ones_the_script_uses_to_change_them(): void {
		$this->assertSame( 'Link viewer', ProductListActions::link_label( false ) );
		$this->assertSame( 'Change viewer', ProductListActions::link_label( true ) );
		$this->assertSame( 'Link viewer to “%s”', ProductListActions::link_title( false, '%s' ) );
		$this->assertSame( 'Change viewer of “%s”', ProductListActions::link_title( true, '%s' ) );
		$this->assertSame( 'Unlink viewer from “%s”', ProductListActions::unlink_title( '%s' ) );
	}

	/**
	 * WCAG 2.5.3 (Label in Name): a person who says what they see ("click Link
	 * viewer") must reach the button, so the name the row's buttons are given for
	 * a screen reader contains the words they show.
	 */
	public function test_the_accessible_names_of_the_buttons_contain_their_visible_words(): void {
		$this->assertStringContainsString( ProductListActions::link_label( false ), ProductListActions::link_title( false, 'X' ) );
		$this->assertStringContainsString( ProductListActions::link_label( true ), ProductListActions::link_title( true, 'X' ) );
		$this->assertStringContainsString( 'Unlink viewer', ProductListActions::unlink_title( 'X' ) );
	}
}
