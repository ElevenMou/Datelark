<?php
/**
 * Text and pictures of venues and organizers that visitors do not see.
 *
 * Before venues and organizers had pages, their text and picture showed
 * nowhere, and people kept notes there. An update must not publish those, so
 * the ones that were there when the pages arrived are marked (see
 * mark_existing()), and stay hidden until the owner turns on "Show this text
 * and picture on the page". Without the mark they show.
 *
 * Hidden means: not on the page, nor in feeds, embeds, the public REST API,
 * search results, or what SEO plugins tell search engines and social sites.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Marks and hides the text and picture of a venue or organizer.
 */
final class HiddenText {

	/**
	 * Venue and organizer meta: true while visitors do not see the text and picture.
	 */
	public const META = '_datelark_hide_text';

	/**
	 * Filters with a description, and where an SEO plugin keeps the one the
	 * owner wrote for search engines or social sites. That one still shows.
	 */
	private const DESCRIPTIONS = array(
		'wpseo_metadesc'                                  => array( '_yoast_wpseo_metadesc' ),
		'wpseo_opengraph_desc'                            => array( '_yoast_wpseo_opengraph-description', '_yoast_wpseo_metadesc' ),
		'wpseo_twitter_description'                       => array( '_yoast_wpseo_twitter-description', '_yoast_wpseo_metadesc' ),
		'rank_math/frontend/description'                  => array( 'rank_math_description' ),
		'rank_math/opengraph/facebook/og_description'     => array( 'rank_math_facebook_description', 'rank_math_description' ),
		'rank_math/opengraph/twitter/twitter_description' => array( 'rank_math_twitter_description', 'rank_math_facebook_description', 'rank_math_description' ),
		'slim_seo_meta_description'                       => array(),
		'seopress_titles_desc'                            => array(),
		'seopress_social_og_desc'                         => array(),
		'seopress_social_og_thumb'                        => array(),
		'seopress_social_twitter_card_desc'               => array(),
		'seopress_social_twitter_card_thumb'              => array(),
	);

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// Core: pages in every theme, feeds, embeds and excerpts.
		add_filter( 'content_pagination', array( self::class, 'pages' ), 10, 2 );
		add_filter( 'get_the_excerpt', array( self::class, 'excerpt' ), PHP_INT_MAX, 2 );
		add_filter( 'post_thumbnail_id', array( self::class, 'thumbnail' ), PHP_INT_MAX, 2 );
		add_filter( 'posts_search', array( self::class, 'search' ), 10, 2 );
		foreach ( array_keys( ContactPage::TYPES ) as $type ) {
			add_filter( 'rest_prepare_' . $type, array( self::class, 'rest' ), 99, 3 );
		}

		// SEO plugins read the stored text and picture themselves.
		foreach ( array_keys( self::DESCRIPTIONS ) as $filter ) {
			add_filter( $filter, array( self::class, 'description' ), 99 );
		}
		foreach ( array( 'aioseo_facebook_tags', 'aioseo_twitter_tags', 'jetpack_open_graph_tags' ) as $filter ) {
			add_filter( $filter, array( self::class, 'tags' ), 99 );
		}
		foreach ( array( 'wpseo_schema_graph', 'rank_math/json_ld', 'slim_seo_schema_graph', 'aioseo_schema_output' ) as $filter ) {
			add_filter( $filter, array( self::class, 'graph' ), 100 );
		}
		foreach ( array( 'wpseo_sitemap_urlimages', 'rank_math/sitemap/urlimages', 'aioseo_sitemap_images' ) as $filter ) {
			add_filter( $filter, array( self::class, 'sitemap_images' ), 99, 2 );
		}
		foreach ( array( 'rank_math/opengraph/pre_set_featured_image', 'rank_math/opengraph/pre_set_content_image' ) as $filter ) {
			add_filter( $filter, array( self::class, 'skip_image' ), 99 );
		}
		add_filter( 'wpseo_frontend_presenters', array( self::class, 'yoast_presenters' ), 99 );
		add_filter( 'aioseo_generate_descriptions_from_content', array( self::class, 'generate' ), 99 );
	}

	/**
	 * Whether visitors do not see the text and picture of a venue or organizer.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function is_hidden( int $post_id ): bool {
		return $post_id > 0
			&& isset( ContactPage::TYPES[ (string) get_post_type( $post_id ) ] )
			&& (bool) get_post_meta( $post_id, self::META, true );
	}

	/**
	 * The venues and organizers with a hidden text and picture.
	 *
	 * @return int[]
	 */
	public static function ids(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- sitemaps only.
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = '1'", self::META ) ) );
	}

	/**
	 * Marks the venues and organizers that have a text or picture from before
	 * their pages existed. Copies of The Events Calendar's are left as they
	 * are: that plugin showed them to visitors already.
	 *
	 * Runs once, in the database upgrade. Stopped halfway it runs again, and
	 * goes on where it was: the ones with a mark, or a choice, are passed over.
	 */
	public static function mark_existing(): void {
		global $wpdb;
		$after = 0;
		do {
			$ids = array_map(
				'intval',
				$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- once, in the upgrade.
					$wpdb->prepare(
						"SELECT p.ID FROM {$wpdb->posts} p
						WHERE p.post_type IN (%s, %s) AND p.ID > %d
						AND ( p.post_content <> '' OR p.post_excerpt <> ''
							OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} t WHERE t.post_id = p.ID AND t.meta_key = '_thumbnail_id' AND t.meta_value NOT IN ('', '0') ) )
						AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} h WHERE h.post_id = p.ID AND h.meta_key = %s )
						ORDER BY p.ID ASC LIMIT 200",
						PostTypes::VENUE,
						PostTypes::ORGANIZER,
						$after,
						self::META
					)
				)
			);
			foreach ( $ids as $id ) {
				if ( ! self::was_public( $id ) ) {
					add_post_meta( $id, self::META, true, true );
				}
				$after = $id;
			}
		} while ( $ids );
	}

	/**
	 * Whether visitors could already read this text and see this picture on a
	 * page of The Events Calendar.
	 *
	 * @param int $post_id Venue or organizer post ID.
	 */
	private static function was_public( int $post_id ): bool {
		if ( ! preg_match( '/^tec:(?:venue|organizer):(\d+)$/', (string) get_post_meta( $post_id, ImportCopies::SOURCE_META, true ), $source ) ) {
			return false;
		}
		if ( ! ImportCopies::is_edited( $post_id ) ) {
			return true;
		}
		// Saved since the import, maybe only to correct the address: the old post tells, while it is there.
		$old = get_post( (int) $source[1] );
		return $old instanceof \WP_Post
			&& in_array( $old->post_type, TecSource::CONTACTS, true )
			&& get_post_field( 'post_content', $post_id ) === $old->post_content
			&& (int) get_post_meta( $post_id, '_thumbnail_id', true ) === (int) get_post_meta( $old->ID, '_thumbnail_id', true );
	}

	/**
	 * Whether this request shows things as visitors see them, not wp-admin.
	 */
	private static function for_visitors(): bool {
		return ! is_admin() || wp_doing_ajax();
	}

	/**
	 * On `content_pagination`: the text of a post, wherever it is about to show.
	 * Unlike `the_content`, this filter knows which post the text is from.
	 *
	 * @param string[] $pages The text, in pages.
	 * @param mixed    $post  Post.
	 * @return string[]
	 */
	public static function pages( $pages, $post = null ) {
		return $post instanceof \WP_Post && self::for_visitors() && self::is_hidden( $post->ID ) ? array( '' ) : $pages;
	}

	/**
	 * On `get_the_excerpt`.
	 *
	 * @param string $excerpt Excerpt.
	 * @param mixed  $post    Post.
	 */
	public static function excerpt( $excerpt, $post = null ) {
		return $post instanceof \WP_Post && self::for_visitors() && self::is_hidden( $post->ID ) ? '' : $excerpt;
	}

	/**
	 * On `post_thumbnail_id`.
	 *
	 * @param int|false $thumbnail_id Attachment ID.
	 * @param mixed     $post         Post, or its ID.
	 */
	public static function thumbnail( $thumbnail_id, $post = null ) {
		if ( ! $thumbnail_id || ! self::for_visitors() ) {
			return $thumbnail_id;
		}
		$post = get_post( $post );
		return $post && self::is_hidden( $post->ID ) ? 0 : $thumbnail_id;
	}

	/**
	 * On `posts_search`: a search by visitors must not tell which words are in
	 * a hidden text. Such a venue or organizer is found by its name only.
	 *
	 * @param string    $where Search part of the query.
	 * @param \WP_Query $query Query.
	 */
	public static function search( $where, $query ) {
		if ( ! is_string( $where ) || '' === $where || ! self::for_visitors() || current_user_can( 'edit_posts' )
			|| ! array_intersect( (array) $query->get( 'post_type' ), array_keys( ContactPage::TYPES ) ) ) {
			return $where;
		}
		global $wpdb;
		return $where . $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_title LIKE %s OR NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} dlh WHERE dlh.post_id = {$wpdb->posts}.ID AND dlh.meta_key = %s AND dlh.meta_value = '1' ) )",
			'%' . $wpdb->esc_like( trim( (string) $query->get( 's' ) ) ) . '%',
			self::META
		);
	}

	/**
	 * On `rest_prepare_{type}`: only the edit context has the text and picture.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Post.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public static function rest( $response, $post, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! self::is_hidden( $post->ID ) ) {
			return $response;
		}
		$data = (array) $response->get_data();
		if ( 'edit' === $request['context'] ) {
			// thumbnail() took it out, and the editor has to show it.
			if ( isset( $data['featured_media'] ) ) {
				$data['featured_media'] = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
			}
		} else {
			foreach ( array( 'content', 'excerpt' ) as $field ) {
				if ( isset( $data[ $field ]['rendered'] ) ) {
					$data[ $field ]['rendered'] = '';
				}
			}
			// What SEO plugins add: made from the text.
			unset( $data['yoast_head'], $data['yoast_head_json'], $data['aioseo_head'], $data['aioseo_head_json'] );
		}
		$response->set_data( $data );
		return $response;
	}

	/**
	 * The venue or organizer whose page is being viewed, when its text is hidden; or 0.
	 */
	private static function current(): int {
		$post_id = ContactPage::current();
		return self::is_hidden( $post_id ) ? $post_id : 0;
	}

	/**
	 * What the owner wrote in one of an SEO plugin's own boxes, or ''.
	 * Variables such as %%excerpt%% would bring the hidden text back.
	 *
	 * @param int      $post_id Post ID.
	 * @param string[] $keys    Meta keys, the first that is filled in counts.
	 */
	private static function written( int $post_id, array $keys ): string {
		foreach ( $keys as $key ) {
			$text = get_post_meta( $post_id, $key, true );
			if ( is_string( $text ) && '' !== $text ) {
				return preg_match( '/%[a-z0-9_-]+(?:\([^)]*\))?%/i', $text ) ? '' : $text;
			}
		}
		return '';
	}

	/**
	 * On the filters in DESCRIPTIONS: descriptions made from the text.
	 *
	 * @param string $description Description.
	 */
	public static function description( $description ) {
		$post_id = self::current();
		return $post_id ? self::written( $post_id, self::DESCRIPTIONS[ current_filter() ] ?? array() ) : $description;
	}

	/**
	 * On filters with a list of social tags: name => value.
	 *
	 * @param array<string, mixed> $tags Tags.
	 * @return array<string, mixed>
	 */
	public static function tags( $tags ) {
		if ( ! is_array( $tags ) || ! self::current() ) {
			return $tags;
		}
		return array_filter( $tags, static fn( $name ): bool => ! preg_match( '/description|image/', (string) $name ), ARRAY_FILTER_USE_KEY );
	}

	/**
	 * On filters with schema.org data: keeps what is about the site and the
	 * page as such, without a description or picture. Blocks in the text, such
	 * as questions and answers, add parts of their own; those go.
	 *
	 * @param array<int|string, mixed> $graph Parts.
	 * @return array<int|string, mixed>
	 */
	public static function graph( $graph ) {
		if ( ! is_array( $graph ) || ! self::current() ) {
			return $graph;
		}
		$kept = array();
		foreach ( $graph as $key => $part ) {
			$types = is_array( $part ) ? implode( ' ', array_filter( (array) ( $part['@type'] ?? array() ), 'is_string' ) ) : '';
			if ( preg_match( '/Page\b/', $types ) ) {
				unset( $part['description'], $part['image'], $part['thumbnailUrl'], $part['primaryImageOfPage'], $part['mainEntity'] );
				$kept[ $key ] = $part;
			} elseif ( preg_match( '/\b(WebSite|Organization|Person|Place|BreadcrumbList)\b/', $types ) ) {
				$kept[ $key ] = $part;
			}
		}
		return array_is_list( $graph ) ? array_values( $kept ) : $kept;
	}

	/**
	 * On filters with the pictures of a post in a sitemap.
	 *
	 * @param array $images Pictures.
	 * @param mixed $post   Post, or its ID.
	 * @return array
	 */
	public static function sitemap_images( $images, $post = 0 ) {
		return self::is_hidden( (int) ( is_object( $post ) ? ( $post->ID ?? 0 ) : $post ) ) ? array() : $images;
	}

	/**
	 * On Rank Math's `pre_set_..._image` filters: true skips the picture.
	 *
	 * @param bool $skip Whether to skip it.
	 */
	public static function skip_image( $skip ) {
		return self::current() ? true : $skip;
	}

	/**
	 * On `aioseo_generate_descriptions_from_content`.
	 *
	 * @param bool $generate Whether to make a description from the text.
	 */
	public static function generate( $generate ) {
		return self::current() ? false : $generate;
	}

	/**
	 * On `wpseo_frontend_presenters`: Yoast SEO's picture tags, unless the owner
	 * chose a picture for social sites. Its image filters cannot remove one.
	 *
	 * @param object[] $presenters Presenters.
	 * @return object[]
	 */
	public static function yoast_presenters( $presenters ) {
		$post_id = self::current();
		if ( ! $post_id || ! is_array( $presenters ) ) {
			return $presenters;
		}
		$drop = array();
		foreach ( array(
			'Open_Graph\Image_Presenter' => '_yoast_wpseo_opengraph-image',
			'Twitter\Image_Presenter'    => '_yoast_wpseo_twitter-image',
		) as $class => $key ) {
			if ( ! get_post_meta( $post_id, $key, true ) ) {
				$drop[] = $class;
			}
		}
		return array_filter(
			$presenters,
			static function ( $presenter ) use ( $drop ): bool {
				foreach ( $drop as $class ) {
					if ( is_object( $presenter ) && str_ends_with( get_class( $presenter ), $class ) ) {
						return false;
					}
				}
				return true;
			}
		);
	}
}
