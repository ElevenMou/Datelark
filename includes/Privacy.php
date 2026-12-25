<?php
/**
 * Suggested text for the site's privacy policy, and the links on the
 * Plugins screen.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy policy text and plugin row links.
 */
final class Privacy {

	/**
	 * Where people can support Datelark. Shown on the Plugins screen and in
	 * the readme's "Donate link".
	 */
	public const DONATE_URL = 'https://ko-fi.com/moussasaidi';

	/**
	 * The user guide. Shown on the Plugins screen and in the readme.
	 */
	public const DOCS_URL = 'https://datelark.moussasaidi.dev/docs/';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'admin_init', array( self::class, 'add_policy_text' ) );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 10, 2 );
	}

	/**
	 * On `admin_init`: offers a paragraph for Settings > Privacy.
	 */
	public static function add_policy_text(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content( 'Datelark', wp_kses_post( self::policy_text() ) );
	}

	/**
	 * The suggested policy text. Lines for the site owner only carry the
	 * privacy-policy-tutorial class, so they are left out when copied.
	 */
	public static function policy_text(): string {
		$text  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Datelark does not collect or store any personal data about your visitors, sets no cookies, and contacts no outside server. The text below explains the calendar links; edit it to suit your site.', 'datelark' ) . '</p>';
		$text .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'datelark' ) . ' </strong>';
		$text .= esc_html__( 'Our events calendar does not store any information about you. Its calendar feed only lists events we have published.', 'datelark' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Next to our events you will find "Add to calendar" and "Subscribe" links for Google Calendar, Outlook.com and Apple Calendar. Nothing is sent to these services when you view a page. Only when you click one of these links does your browser open that service, which then receives the address of the event or calendar, along with the information your browser sends to any website. Their own privacy policies apply from then on.', 'datelark' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Event pages can have a "Get directions" link. Only when you click it does your browser open Google Maps, which then receives the name and address of the venue, along with the information your browser sends to any website. The privacy policy of Google applies from then on.', 'datelark' ) . '</p>';
		$text .= '<p>' . esc_html__( 'Event pages can have a "Show map" link. Only when you click it does your browser load a map from OpenStreetMap, which then receives your IP address, the position of the venue, the address of our website, and the other information your browser sends to any website, and may set a cookie. The privacy policy of the OpenStreetMap Foundation applies to it. For some venues the link opens Google Maps in a new tab instead, which then receives the name and address of the venue.', 'datelark' ) . '</p>';
		return $text;
	}

	/**
	 * On `plugin_row_meta`: adds "Documentation" and "Donate" links
	 * under Datelark's description.
	 *
	 * @param string[] $meta Row links.
	 * @param string   $file Plugin file, relative to the plugins folder.
	 * @return string[]
	 */
	public static function row_meta( $meta, $file ) {
		if ( ! is_array( $meta ) || plugin_basename( DATELARK_FILE ) !== $file ) {
			return $meta;
		}
		$links = array(
			self::DOCS_URL   => __( 'Documentation', 'datelark' ),
			self::DONATE_URL => __( 'Donate', 'datelark' ),
		);
		foreach ( $links as $url => $label ) {
			$meta[] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( $url ),
				esc_html( $label ),
				/* translators: Accessibility text. */
				esc_html__( '(opens in a new tab)', 'datelark' )
			);
		}
		return $meta;
	}
}
