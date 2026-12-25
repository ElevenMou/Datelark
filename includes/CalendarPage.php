<?php
/**
 * A page at the old calendar's address, after a switch from The Events Calendar.
 *
 * Links and bookmarks lead to the old calendar's own address, such as /events2/.
 * Redirects sends it to the events list; an owner who wants the calendar there
 * can make a page for it, and the importer does the typing. The page is a draft:
 * nothing on the site changes until the owner publishes it.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Finds or drafts the page at the old calendar's address.
 */
final class CalendarPage {

	/**
	 * What the importer's last screen shows about the old calendar's address.
	 *
	 * @return array{url: string, listed: bool, page: ?array<string, mixed>, can_create: bool}|null Null with plain permalinks, where the calendar had no address of its own.
	 */
	public static function info(): ?array {
		global $wp_rewrite;
		if ( ! $wp_rewrite->using_permalinks() ) {
			return null;
		}
		$slug = Redirects::calendar_slug();
		$page = self::find( $slug );
		$type = get_post_type_object( 'page' );
		return array(
			'url'        => home_url( user_trailingslashit( '/' . $wp_rewrite->root . $slug ) ),
			// Datelark's events list has this address itself, so it answers there with the redirects off too.
			'listed'     => trim( Permalinks::event_slug(), '/' ) === $slug,
			'page'       => $page ? array(
				'title'     => wp_specialchars_decode( $page->post_title ),
				'published' => 'publish' === $page->post_status,
				'edit'      => (string) get_edit_post_link( $page, 'raw' ),
			) : null,
			'can_create' => ! $page && $type && current_user_can( $type->cap->create_posts ),
		);
	}

	/**
	 * Drafts the page with the calendar block. A page that is already there stays as it is.
	 *
	 * @return array<string, mixed>|\WP_Error The new info(), or why there is no page.
	 */
	public static function create() {
		$info = self::info();
		if ( null === $info ) {
			return new \WP_Error( 'datelark_no_address', __( 'This site uses plain permalinks, so the old calendar had no address of its own.', 'datelark' ), array( 'status' => 409 ) );
		}
		if ( $info['page'] ) {
			return $info;
		}
		if ( ! $info['can_create'] ) {
			return new \WP_Error( 'rest_cannot_create', __( 'Sorry, you are not allowed to create pages on this site.', 'datelark' ), array( 'status' => rest_authorization_required_code() ) );
		}
		$page_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'page',
					'post_status'  => 'draft',
					'post_title'   => __( 'Events', 'datelark' ),
					'post_name'    => Redirects::calendar_slug(),
					'post_content' => self::content(),
				)
			),
			true
		);
		return is_wp_error( $page_id ) ? $page_id : self::info();
	}

	/**
	 * The page at the top level with this slug, in any status but the trash.
	 *
	 * @param string $slug Slug.
	 */
	private static function find( string $slug ): ?\WP_Post {
		$page = get_page_by_path( $slug );
		return $page instanceof \WP_Post && 'page' === $page->post_type ? $page : null;
	}

	/**
	 * The calendar block, set up as the editor inserts a new one. A month needs
	 * more room than text, so it is wide where the theme can show wide blocks. It opens in the view
	 * visitors know from the old calendar.
	 */
	private static function content(): string {
		$name = 'datelark/month-calendar';
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		$with = array();
		foreach ( $type ? $type->get_variations() : array() as $variation ) {
			if ( ! empty( $variation['isDefault'] ) ) {
				$with = (array) ( $variation['attributes'] ?? array() );
			}
		}
		$with['defaultView'] = TecSource::first_view();
		if ( wp_is_block_theme() || current_theme_supports( 'align-wide' ) ) {
			$with['align'] = 'wide';
		}
		return get_comment_delimited_block_content( $name, $with, '' );
	}
}
