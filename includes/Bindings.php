<?php
/**
 * The "datelark/event" block bindings source.
 *
 * Lets core paragraphs, headings and buttons show an event's date, venue,
 * organizers, cost and links, so block themes can build their own event
 * templates and the text takes the theme's styles. Values come from
 * Fields, the same place the editor preview reads.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the bindings source, its editor script and its editor endpoint.
 */
final class Bindings {

	public const SOURCE = 'datelark/event';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register' ) );
		add_filter( 'render_block', array( self::class, 'remove_empty' ), 10, 3 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue' ) );
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
	}

	/**
	 * Registers the source (WordPress 6.5+; field picking in the editor needs 6.9).
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_bindings_source' ) || get_block_bindings_source( self::SOURCE ) ) {
			return;
		}
		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'Datelark event', 'datelark' ),
				'get_value_callback' => array( self::class, 'get_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * The value of one bound attribute.
	 *
	 * @param array     $args      Binding arguments: `field`.
	 * @param \WP_Block $block     Block being rendered.
	 * @param string    $attribute Attribute name.
	 * @return string|null Escaped value; '' removes the block; null keeps its own text.
	 */
	public static function get_value( array $args, $block, string $attribute ): ?string {
		$field = isset( $args['field'] ) ? (string) $args['field'] : '';
		if ( ! isset( Fields::all()[ $field ] ) ) {
			return null;
		}
		$event_id = self::event_id( $block );
		if ( ! $event_id || ! Fields::can_show( $event_id ) ) {
			return '';
		}
		$value = Fields::value( $event_id, $field );
		// A link only takes a link field: "Main Hall" is not an address.
		if ( '' === $value || ( 'url' === $attribute && 'url' !== Fields::all()[ $field ]['kind'] ) ) {
			return '';
		}
		// Link attributes take an address; text attributes take escaped text,
		// which core then runs through wp_kses_post().
		return 'url' === $attribute ? esc_url_raw( $value ) : esc_html( $value );
	}

	/**
	 * The event a bound block belongs to: the post in its context (the
	 * template's event, or each post of a Query Loop), else the event page.
	 *
	 * @param \WP_Block|mixed $block Block.
	 */
	private static function event_id( $block ): int {
		$context = $block instanceof \WP_Block ? $block->context : array();
		if ( ! empty( $context['postId'] ) ) {
			$id = (int) $context['postId'];
			return PostTypes::EVENT === get_post_type( $id ) ? $id : 0;
		}
		return is_singular( PostTypes::EVENT ) ? (int) get_queried_object_id() : 0;
	}

	/**
	 * Removes a block bound to an empty field (no venue, no cost...) instead of
	 * showing its placeholder text, and a buttons row left with no button.
	 *
	 * @param string         $content  Rendered block.
	 * @param array          $parsed   Parsed block.
	 * @param \WP_Block|null $instance Block instance.
	 * @return string
	 */
	public static function remove_empty( $content, $parsed, $instance = null ) {
		if ( ! is_string( $content ) || ! is_array( $parsed ) ) {
			return $content;
		}

		if ( self::is_bound( $parsed ) && $instance instanceof \WP_Block ) {
			foreach ( $parsed['attrs']['metadata']['bindings'] as $attribute => $binding ) {
				if ( self::SOURCE === ( $binding['source'] ?? '' ) && '' === ( $instance->attributes[ $attribute ] ?? null ) ) {
					return '';
				}
			}
			return $content;
		}

		if ( 'core/buttons' === ( $parsed['blockName'] ?? '' ) && ! empty( $parsed['innerBlocks'] ) ) {
			$has_bound = false;
			foreach ( $parsed['innerBlocks'] as $inner ) {
				$has_bound = $has_bound || self::is_bound( $inner );
			}
			if ( $has_bound && ! preg_match( '/<(a|button)\b/i', $content ) ) {
				return '';
			}
		}
		return $content;
	}

	/**
	 * Whether a parsed block has an attribute bound to this source.
	 *
	 * @param array $parsed Parsed block.
	 */
	private static function is_bound( array $parsed ): bool {
		$bindings = $parsed['attrs']['metadata']['bindings'] ?? null;
		if ( ! is_array( $bindings ) ) {
			return false;
		}
		foreach ( $bindings as $binding ) {
			if ( is_array( $binding ) && self::SOURCE === ( $binding['source'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * GET /datelark/v1/fields?event=ID: every field's value, for the editor.
	 * With no event (a template), the newest published event is shown.
	 */
	public static function register_route(): void {
		register_rest_route(
			'datelark/v1',
			'/fields',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'rest_fields' ),
				'permission_callback' => array( self::class, 'can_read_fields' ),
				'args'                => array(
					'event' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
	}

	/**
	 * Editors only; a given event must be one the user may edit.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function can_read_fields( \WP_REST_Request $request ): bool {
		$event_id = (int) $request['event'];
		if ( $event_id ) {
			return PostTypes::EVENT === get_post_type( $event_id ) && current_user_can( 'edit_post', $event_id );
		}
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Field values of an event, or of the newest published one.
	 *
	 * @param \WP_REST_Request $request Request.
	 */
	public static function rest_fields( \WP_REST_Request $request ): \WP_REST_Response {
		$event_id = (int) $request['event'];
		if ( ! $event_id ) {
			$event_id = self::sample_event_id();
		}
		return rest_ensure_response(
			array(
				'event'  => $event_id,
				'values' => $event_id ? Fields::values( $event_id ) : (object) array(),
			)
		);
	}

	/**
	 * The newest published event, shown while editing templates.
	 *
	 * @param string $post_type A venue or organizer instead, for the templates of their pages.
	 */
	public static function sample_event_id( string $post_type = PostTypes::EVENT ): int {
		$ids = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'publish',
				'numberposts'            => 1,
				'fields'                 => 'ids',
				'has_password'           => false,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Loads the editor side of the source and the ready-made variations, in
	 * every block editor (posts, pages, events and the Site Editor).
	 */
	public static function enqueue(): void {
		$asset_file = DATELARK_DIR . 'build/editor/bindings.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return; // Not built yet: run `npm run build`.
		}
		$asset = require $asset_file;
		wp_enqueue_script(
			'datelark-bindings',
			DATELARK_URL . 'build/editor/bindings.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		$fields = array();
		foreach ( Fields::all() as $key => $field ) {
			$fields[] = array(
				'field' => $key,
				'label' => $field['label'],
				'kind'  => $field['kind'],
			);
		}
		wp_add_inline_script(
			'datelark-bindings',
			'window.datelarkBindings = ' . wp_json_encode(
				array(
					'source' => self::SOURCE,
					'label'  => __( 'Datelark event', 'datelark' ),
					'fields' => $fields,
				)
			) . ';',
			'before'
		);
		wp_set_script_translations( 'datelark-bindings', 'datelark' );
	}
}
