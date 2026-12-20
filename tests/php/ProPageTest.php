<?php
/**
 * Get Pro page tests.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\PostTypes;
use Datelark\ProPage;

/**
 * Checks Events > Get Pro and its link on the Plugins screen.
 */
class ProPageTest extends TestCase {

	public function tear_down(): void {
		remove_all_filters( 'datelark_show_pro_page' );
		global $submenu;
		unset( $submenu[ 'edit.php?post_type=' . PostTypes::EVENT ] );
		parent::tear_down();
	}

	/**
	 * Builds the Events menu for a user with the given role, as WordPress does.
	 *
	 * @param string $role Role.
	 * @return string[] Slugs of the Events submenu, in order.
	 */
	private function submenu_for( string $role ): array {
		global $submenu, $_wp_submenu_nopriv;
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		set_current_screen( 'dashboard' );
		$parent = 'edit.php?post_type=' . PostTypes::EVENT;
		unset( $submenu[ $parent ] );
		$_wp_submenu_nopriv = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- reset between tests.

		add_submenu_page( $parent, 'Venues', 'Venues', 'edit_posts', 'edit.php?post_type=' . PostTypes::VENUE );
		ProPage::add_page();
		return wp_list_pluck( $submenu[ $parent ] ?? array(), 2 );
	}

	/**
	 * Renders the page.
	 */
	private function render(): string {
		ob_start();
		ProPage::render();
		return (string) ob_get_clean();
	}

	public function test_hooks_are_registered(): void {
		$this->assertSame( 100, has_action( 'admin_menu', array( ProPage::class, 'add_page' ) ) );
		$this->assertNotFalse( has_filter( 'plugin_row_meta', array( ProPage::class, 'row_meta' ) ) );
	}

	public function test_admins_get_the_page_as_the_last_item(): void {
		$slugs = $this->submenu_for( 'administrator' );
		$this->assertSame( ProPage::SLUG, end( $slugs ) );
	}

	public function test_editors_do_not_get_the_page(): void {
		$this->assertNotContains( ProPage::SLUG, $this->submenu_for( 'editor' ) );
		$this->assertSame( '', $this->render(), 'The page prints nothing for them either.' );
	}

	public function test_filter_hides_the_page_and_the_link(): void {
		add_filter( 'datelark_show_pro_page', '__return_false' );
		$this->assertFalse( ProPage::enabled() );
		$this->assertNotContains( ProPage::SLUG, $this->submenu_for( 'administrator' ) );
		$this->assertSame( array( 'x' ), ProPage::row_meta( array( 'x' ), plugin_basename( DATELARK_FILE ) ) );
	}

	/**
	 * Run alone: a constant cannot be undefined for the tests after it.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_pro_constant_hides_the_page_and_the_link(): void {
		$this->assertTrue( ProPage::enabled() );
		define( 'DATELARK_PRO_VERSION', '1.0.0' );
		$this->assertFalse( ProPage::enabled() );
		$this->assertNotContains( ProPage::SLUG, $this->submenu_for( 'administrator' ) );
		$this->assertSame( array(), ProPage::row_meta( array(), plugin_basename( DATELARK_FILE ) ) );
	}

	public function test_row_link_is_added_for_datelark_only(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$meta = ProPage::row_meta( array( 'Version 1.1.0' ), plugin_basename( DATELARK_FILE ) );
		$this->assertCount( 2, $meta );
		$this->assertStringContainsString( 'page=' . ProPage::SLUG, $meta[1] );
		$this->assertStringContainsString( '>Get Pro<', $meta[1] );

		$this->assertSame( array( 'a' ), ProPage::row_meta( array( 'a' ), 'akismet/akismet.php' ) );
	}

	public function test_row_link_sits_next_to_the_donate_link(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$meta = apply_filters( 'plugin_row_meta', array( 'Version 1.1.0' ), plugin_basename( DATELARK_FILE ), array(), 'all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$this->assertStringContainsString( 'ko-fi.com', $meta[ count( $meta ) - 2 ] );
		$this->assertStringContainsString( 'Get Pro', $meta[ count( $meta ) - 1 ] );
	}

	public function test_page_makes_no_http_request(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$requests = array();
		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( &$requests ) {
				$requests[] = $url;
				return new \WP_Error( 'blocked', 'No HTTP requests allowed.' );
			},
			1,
			3
		);

		$html = $this->render();

		$this->assertSame( array(), $requests );
		$this->assertStringContainsString( '<table', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}

	public function test_page_content_and_buttons(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$html = $this->render();

		$this->assertStringContainsString( 'From $79.99 a year · 14-day refund', $html );
		$this->assertStringContainsString( 'href="' . ProPage::CHECKOUT_URL . '" target="_blank" rel="noopener noreferrer"', $html );
		$this->assertStringContainsString( 'href="' . ProPage::LEARN_MORE_URL . '" target="_blank" rel="noopener noreferrer"', $html );
		$this->assertSame( 'https://checkout.freemius.com/product/49152/plan/86835/', ProPage::CHECKOUT_URL );
		foreach ( ProPage::pro_features() as $feature ) {
			$this->assertStringContainsString( esc_html( $feature['title'] ), $html );
		}
		foreach ( ProPage::free_features() as $feature ) {
			$this->assertStringContainsString( esc_html( $feature ), $html );
		}
	}
}
