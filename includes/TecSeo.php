<?php
/**
 * Copies the search title and description an old event has in Yoast SEO or
 * Rank Math.
 *
 * Both plugins keep them as post meta, so they are copied whether the SEO
 * plugin is active or not. Both plugins read them back for any post type.
 *
 * Only words the site owner wrote are copied, and the choice to hide an event
 * from search engines. Canonical addresses, scores, schema and redirects belong to the
 * old address and are left behind.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Reads SEO fields and decides which ones may be written.
 */
final class TecSeo {

	/**
	 * Post meta: the SEO values the import wrote. SEO plugins have bulk
	 * editors that change a value without changing the event's modified date,
	 * so this is how a value the owner changed is told apart.
	 */
	public const META = '_datelark_import_seo';

	/**
	 * Text fields per SEO plugin, as post meta keys.
	 */
	private const TEXTS = array(
		'yoast'     => array(
			'_yoast_wpseo_title',
			'_yoast_wpseo_metadesc',
			'_yoast_wpseo_opengraph-title',
			'_yoast_wpseo_opengraph-description',
			'_yoast_wpseo_twitter-title',
			'_yoast_wpseo_twitter-description',
		),
		'rank_math' => array(
			'rank_math_title',
			'rank_math_description',
			'rank_math_facebook_title',
			'rank_math_facebook_description',
			// "off" makes Rank Math use its own X (Twitter) texts instead of Facebook's.
			'rank_math_twitter_use_facebook',
			'rank_math_twitter_title',
			'rank_math_twitter_description',
		),
	);

	/**
	 * "Do not show in search results": '1' in Yoast SEO, "noindex" in a list in Rank Math.
	 */
	private const YOAST_NOINDEX    = '_yoast_wpseo_meta-robots-noindex';
	private const RANK_MATH_ROBOTS = 'rank_math_robots';

	/**
	 * The SEO fields of an old event.
	 *
	 * @param array<string, string[]> $meta Old event meta, as stored.
	 * @return array{fields: array<string, string|string[]>, placeholders: string[]} Values by meta key, and
	 *         placeholders in them that name something of the old plugin.
	 */
	public static function read( array $meta ): array {
		$fields       = array();
		$placeholders = array();
		foreach ( self::TEXTS as $keys ) {
			foreach ( $keys as $key ) {
				$value = (string) ( $meta[ $key ][0] ?? '' );
				if ( '' === trim( $value ) ) {
					continue;
				}
				$fields[ $key ] = $value;
				// %%ct_name%% and %%cf_name%% in Yoast SEO, %customterm(name)% and %customfield(name)% in Rank Math.
				if ( preg_match_all( '/%%c[tf]_[^%]*%%|%custom[a-z_]+\([^)%]*\)%/i', $value, $found ) ) {
					$placeholders = array_merge( $placeholders, preg_grep( '/tribe|(?:cf_|\()_(?:Event|Venue|Organizer)/i', $found[0] ) );
				}
			}
		}
		if ( '1' === ( $meta[ self::YOAST_NOINDEX ][0] ?? '' ) ) {
			$fields[ self::YOAST_NOINDEX ] = '1';
		}
		$robots = (string) ( $meta[ self::RANK_MATH_ROBOTS ][0] ?? '' );
		if ( is_serialized( $robots ) ) {
			$robots = @unserialize( $robots, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- read-only, objects refused.
			if ( is_array( $robots ) && in_array( 'noindex', $robots, true ) ) {
				$fields[ self::RANK_MATH_ROBOTS ] = array( 'noindex' );
			}
		}
		return array(
			'fields'       => $fields,
			'placeholders' => array_values( array_unique( $placeholders ) ),
		);
	}

	/**
	 * What to write on a copy, and what to clear, leaving values the owner changed.
	 *
	 * @param int                            $copy   Copy's ID, or 0 for a new one.
	 * @param array<string, string|string[]> $fields Fields from read().
	 * @return array{write: array<string, string|string[]>, clear: string[], plugins: string[]}
	 */
	public static function changes( int $copy, array $fields ): array {
		$written = $copy ? get_post_meta( $copy, self::META, true ) : array();
		$written = is_array( $written ) ? $written : array();
		$changes = array(
			'write'   => array(),
			'clear'   => array(),
			'plugins' => array(),
		);
		foreach ( self::keys() as $key => $plugin ) {
			$new = $fields[ $key ] ?? '';
			$now = $copy ? get_post_meta( $copy, $key, true ) : '';
			if ( ! in_array( $now, array( $written[ $key ] ?? '', $new ), true ) ) {
				continue; // The owner's own value.
			}
			if ( '' !== $new ) {
				$changes['write'][ $key ] = $new;
				$changes['plugins'][]     = $plugin;
			} elseif ( '' !== $now ) {
				$changes['clear'][] = $key;
			}
		}
		$changes['plugins'] = array_values( array_unique( $changes['plugins'] ) );
		return $changes;
	}

	/**
	 * Remembers what the import wrote, read back as the SEO plugin saved it.
	 *
	 * @param int      $copy  Copy's ID.
	 * @param string[] $keys  Meta keys just written.
	 * @param string[] $clear Meta keys just cleared.
	 */
	public static function remember( int $copy, array $keys, array $clear ): void {
		$written = get_post_meta( $copy, self::META, true );
		$written = array_diff_key( is_array( $written ) ? $written : array(), array_flip( $clear ) );
		foreach ( $keys as $key ) {
			$written[ $key ] = get_post_meta( $copy, $key, true );
		}
		if ( $written ) {
			update_post_meta( $copy, self::META, wp_slash( $written ) );
		} else {
			delete_post_meta( $copy, self::META );
		}
	}

	/**
	 * Every copied meta key, with its plugin.
	 *
	 * @return array<string, string>
	 */
	private static function keys(): array {
		return array_fill_keys( self::TEXTS['yoast'], 'yoast' )
			+ array( self::YOAST_NOINDEX => 'yoast' )
			+ array_fill_keys( self::TEXTS['rank_math'], 'rank_math' )
			+ array( self::RANK_MATH_ROBOTS => 'rank_math' );
	}
}
