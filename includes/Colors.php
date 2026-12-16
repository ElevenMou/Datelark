<?php
/**
 * Event category colors: the field on the category screens, its contrast
 * check, and a Color column in the category list.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Stores and edits a color per event category.
 */
final class Colors {

	/**
	 * Contrast the color needs against the page: 3:1, the WCAG 2.2 rule for
	 * parts that are not text (1.4.11), since the calendar shows the color as
	 * a bar beside the event and never as the text's background.
	 */
	public const MIN_CONTRAST = 3.0;

	/**
	 * Nonce action of the color field.
	 */
	private const NONCE = 'datelark_category_color';

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		$tax = PostTypes::CATEGORY;
		add_action( "{$tax}_add_form_fields", array( self::class, 'add_field' ) );
		add_action( "{$tax}_edit_form_fields", array( self::class, 'edit_field' ) );
		add_action( "created_{$tax}", array( self::class, 'save' ) );
		add_action( "edited_{$tax}", array( self::class, 'save' ) );
		add_filter( "manage_edit-{$tax}_columns", array( self::class, 'columns' ) );
		add_filter( "manage_{$tax}_custom_column", array( self::class, 'column' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Registers the color as term meta, readable and writable over REST.
	 */
	public static function register_meta(): void {
		register_term_meta(
			PostTypes::CATEGORY,
			MonthView::COLOR_META,
			array(
				'type'              => 'string',
				'description'       => __( 'Color of the category in calendars, as #rrggbb.', 'datelark' ),
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'    => 'string',
						'pattern' => '^(#[0-9a-fA-F]{6})?$',
					),
				),
				'auth_callback'     => static fn() => current_user_can( 'manage_categories' ),
			)
		);
	}

	/**
	 * A #rrggbb color in lower case, or ''.
	 *
	 * @param mixed $value Raw value.
	 */
	public static function sanitize( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return 1 === preg_match( '/^#[0-9a-fA-F]{6}$/', $value ) ? strtolower( $value ) : '';
	}

	/**
	 * Relative luminance of a #rrggbb color (WCAG 2.2 definition).
	 *
	 * @param string $hex Color.
	 */
	public static function luminance( string $hex ): float {
		$channels = array();
		foreach ( array( 1, 3, 5 ) as $at ) {
			$c          = hexdec( substr( $hex, $at, 2 ) ) / 255;
			$channels[] = $c <= 0.04045 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		}
		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * Contrast ratio between two #rrggbb colors, from 1 to 21.
	 *
	 * @param string $a First color.
	 * @param string $b Second color.
	 */
	public static function contrast( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * A warning when a color is hard to see on light or dark pages, or ''.
	 *
	 * @param string $color #rrggbb color.
	 */
	public static function warning( string $color ): string {
		$color = self::sanitize( $color );
		if ( '' === $color ) {
			return '';
		}
		$on_light = self::contrast( $color, '#ffffff' );
		$on_dark  = self::contrast( $color, '#000000' );
		if ( $on_light < self::MIN_CONTRAST ) {
			/* translators: 1: contrast ratio such as 2.1, 2: needed ratio such as 3. */
			return sprintf( __( 'This color is hard to see on light backgrounds (%1$s:1, needs %2$s:1).', 'datelark' ), number_format_i18n( floor( $on_light * 10 ) / 10, 1 ), number_format_i18n( self::MIN_CONTRAST ) );
		}
		if ( $on_dark < self::MIN_CONTRAST ) {
			/* translators: 1: contrast ratio such as 2.1, 2: needed ratio such as 3. */
			return sprintf( __( 'This color is hard to see on dark backgrounds (%1$s:1, needs %2$s:1).', 'datelark' ), number_format_i18n( floor( $on_dark * 10 ) / 10, 1 ), number_format_i18n( self::MIN_CONTRAST ) );
		}
		return '';
	}

	/**
	 * The field on the "Add category" form.
	 */
	public static function add_field(): void {
		?>
		<div class="form-field datelark-color-field">
			<?php self::input( '' ); ?>
		</div>
		<?php
	}

	/**
	 * The field on the "Edit category" form.
	 *
	 * @param \WP_Term $term Term being edited.
	 */
	public static function edit_field( \WP_Term $term ): void {
		?>
		<tr class="form-field datelark-color-field">
			<th scope="row"><label for="datelark-color"><?php esc_html_e( 'Calendar color', 'datelark' ); ?></label></th>
			<td><?php self::input( MonthView::term_color( (int) $term->term_id ), false ); ?></td>
		</tr>
		<?php
	}

	/**
	 * The color input, its "no color" box and the contrast message.
	 *
	 * @param string $color Current color.
	 * @param bool   $label Print the label (the edit form has it in its own cell).
	 */
	private static function input( string $color, bool $label = true ): void {
		wp_nonce_field( self::NONCE, 'datelark_color_nonce', false );
		if ( $label ) {
			echo '<label for="datelark-color">' . esc_html__( 'Calendar color', 'datelark' ) . '</label>';
		}
		$warning = self::warning( $color );
		?>
		<input type="color" id="datelark-color" name="datelark_color" value="<?php echo esc_attr( '' !== $color ? $color : '#2271b1' ); ?>" aria-describedby="datelark-color-help datelark-color-warning">
		<label class="datelark-color-none">
			<input type="checkbox" name="datelark_color_none" value="1" <?php checked( '' === $color ); ?>>
			<?php esc_html_e( 'No color', 'datelark' ); ?>
		</label>
		<p id="datelark-color-help" class="description"><?php esc_html_e( 'Shown as a bar beside this category’s events in the month calendar.', 'datelark' ); ?></p>
		<p id="datelark-color-warning" class="datelark-color-warning" role="status"<?php echo '' === $warning ? ' hidden' : ''; ?>><?php echo esc_html( $warning ); ?></p>
		<?php
	}

	/**
	 * Saves the color from the category forms.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save( int $term_id ): void {
		if ( ! isset( $_POST['datelark_color_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['datelark_color_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}
		$none  = ! empty( $_POST['datelark_color_none'] );
		$color = ( ! $none && isset( $_POST['datelark_color'] ) ) ? self::sanitize( sanitize_text_field( wp_unslash( $_POST['datelark_color'] ) ) ) : '';
		if ( '' === $color ) {
			delete_term_meta( $term_id, MonthView::COLOR_META );
		} else {
			update_term_meta( $term_id, MonthView::COLOR_META, $color );
		}
		Occurrences::flush_cache();
	}

	/**
	 * Adds a Color column after the name.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'name' === $key ) {
				$out['datelark_color'] = __( 'Color', 'datelark' );
			}
		}
		return $out;
	}

	/**
	 * The Color column: a swatch and the value.
	 *
	 * @param string $output  Column output so far.
	 * @param string $column  Column name.
	 * @param int    $term_id Term ID.
	 */
	public static function column( $output, $column, $term_id ): string {
		if ( 'datelark_color' !== $column ) {
			return (string) $output;
		}
		$color = MonthView::term_color( (int) $term_id );
		if ( '' === $color ) {
			return '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'No color', 'datelark' ) . '</span>';
		}
		return '<span style="display:inline-block;width:1em;height:1em;vertical-align:middle;border:1px solid #8c8f94;background:' . esc_attr( $color ) . '" aria-hidden="true"></span> <code>' . esc_html( $color ) . '</code>';
	}

	/**
	 * Loads the live contrast check on the category screens.
	 *
	 * @param string $hook Admin page.
	 */
	public static function enqueue( string $hook ): void {
		$screen = get_current_screen();
		if ( ! in_array( $hook, array( 'edit-tags.php', 'term.php' ), true ) || ! $screen || PostTypes::CATEGORY !== $screen->taxonomy ) {
			return;
		}
		$asset_file = DATELARK_DIR . 'build/admin/category-color.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return; // Not built yet: run `npm run build`.
		}
		$asset = require $asset_file;
		wp_enqueue_script( 'datelark-category-color', DATELARK_URL . 'build/admin/category-color.js', $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( 'datelark-category-color', 'datelark' );
		wp_add_inline_script( 'datelark-category-color', 'window.datelarkMinContrast = ' . wp_json_encode( self::MIN_CONTRAST ) . ';', 'before' );
	}
}
