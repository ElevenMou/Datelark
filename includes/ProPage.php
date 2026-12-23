<?php
/**
 * The "Get Pro" page under the Events menu, and its link on the Plugins screen.
 *
 * The page is plain HTML built on the server with WordPress's own admin
 * styles. It loads no script, image, font or frame from another site and
 * sends nothing anywhere: the buy button is an ordinary link that opens the
 * checkout in a new tab. Both the page and the link go away when Datelark
 * Pro is active.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and prints the Get Pro page.
 */
final class ProPage {

	/**
	 * The page's slug.
	 */
	public const SLUG = 'datelark-get-pro';

	/**
	 * Freemius hosted checkout for the Pro plan (product 49152, plan 86835).
	 * Format: https://checkout.freemius.com/product/{product}/plan/{plan}/
	 */
	public const CHECKOUT_URL = 'https://checkout.freemius.com/product/49152/plan/86835/';

	/**
	 * More about Pro on the plugin's site.
	 */
	public const LEARN_MORE_URL = 'https://datelark.moussasaidi.dev/#pro';

	/**
	 * Price shown on the page. Change it here when the plans change.
	 */
	public const PRICE = '$79.99';

	/**
	 * Days in which a purchase can be refunded.
	 */
	public const REFUND_DAYS = 14;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		// Late, so the page is the last item under the Events menu.
		add_action( 'admin_menu', array( self::class, 'add_page' ), 100 );
		add_filter( 'plugin_row_meta', array( self::class, 'row_meta' ), 20, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'styles' ) );
	}

	/**
	 * Whether the page and the Plugins-screen link are shown. Off when Datelark
	 * Pro is active.
	 */
	public static function enabled(): bool {
		/**
		 * Filters whether Datelark shows its Get Pro page and link.
		 *
		 * @param bool $show True unless Datelark Pro is active.
		 */
		return (bool) apply_filters( 'datelark_show_pro_page', ! defined( 'DATELARK_PRO_VERSION' ) );
	}

	/**
	 * Adds Events > Get Pro for people who manage the site.
	 */
	public static function add_page(): void {
		if ( ! self::enabled() ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=' . PostTypes::EVENT,
			__( 'Datelark Pro', 'datelark' ),
			__( 'Get Pro', 'datelark' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * The page's address.
	 */
	public static function url(): string {
		return admin_url( 'edit.php?post_type=' . PostTypes::EVENT . '&page=' . self::SLUG );
	}

	/**
	 * On `plugin_row_meta`: adds "Get Pro" under Datelark's description.
	 *
	 * @param string[] $meta Row links.
	 * @param string   $file Plugin file, relative to the plugins folder.
	 * @return string[]
	 */
	public static function row_meta( $meta, $file ) {
		if ( ! is_array( $meta ) || plugin_basename( DATELARK_FILE ) !== $file || ! self::enabled() || ! current_user_can( 'manage_options' ) ) {
			return $meta;
		}
		$meta[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url() ), esc_html__( 'Get Pro', 'datelark' ) );
		return $meta;
	}

	/**
	 * A few layout rules for the feature cards, on this page only.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function styles( string $hook ): void {
		if ( PostTypes::EVENT . '_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_add_inline_style(
			'common',
			'.datelark-pro{max-width:960px}'
			. '.datelark-pro__compare{margin:1em 0 2em}'
			. '.datelark-pro__compare th,.datelark-pro__compare td{vertical-align:top;width:50%}'
			. '.datelark-pro__compare ul{margin:0;list-style:disc;padding-inline-start:1.25em}'
			. '.datelark-pro__cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:16px;margin:1em 0 2em}'
			. '.datelark-pro__cards .card{margin:0;max-width:none}'
			. '.datelark-pro__cards .dashicons{font-size:28px;width:28px;height:28px;color:#2271b1}'
			. '.datelark-pro__price{font-size:1.15em}'
			. '.datelark-pro__actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}'
		);
	}

	/**
	 * What the free plugin already does.
	 *
	 * @return string[]
	 */
	public static function free_features(): array {
		return array(
			__( 'Events, venues, organizers and categories', 'datelark' ),
			__( 'Repeating events, with skipped, extra and changed dates', 'datelark' ),
			__( 'Event Calendar (Month) block with list, day and summary views', 'datelark' ),
			__( 'Upcoming Events block', 'datelark' ),
			__( 'Search box for calendars and lists', 'datelark' ),
			__( 'Event Details block, with a directions link, and block bindings', 'datelark' ),
			__( 'Shortcodes for classic themes and page builders', 'datelark' ),
			__( 'Google Calendar and Outlook links, .ics files and subscribe feeds', 'datelark' ),
			__( 'Search engine event data', 'datelark' ),
			__( 'Importer from The Events Calendar', 'datelark' ),
			__( 'Import from CSV files and calendar files (.ics)', 'datelark' ),
		);
	}

	/**
	 * What Pro adds: key => icon, title and description.
	 *
	 * @return array<string, array{icon: string, title: string, text: string}>
	 */
	public static function pro_features(): array {
		return array(
			'week'   => array(
				'icon'  => 'dashicons-calendar',
				'title' => __( 'Week view', 'datelark' ),
				'text'  => __( 'Seven days side by side, with the times of each event. On phones it becomes a day-by-day list.', 'datelark' ),
			),
			'photo'  => array(
				'icon'  => 'dashicons-format-gallery',
				'title' => __( 'Photo view', 'datelark' ),
				'text'  => __( 'A grid of event cards led by each featured image, for events that look as good as they sound.', 'datelark' ),
			),
			'filter' => array(
				'icon'  => 'dashicons-filter',
				'title' => __( 'Filter bar', 'datelark' ),
				'text'  => __( 'Visitors combine category, venue, dates and your own fields, with or without a search, and can share the result as a link.', 'datelark' ),
			),
			'submit' => array(
				'icon'  => 'dashicons-edit-page',
				'title' => __( 'Event submission form', 'datelark' ),
				'text'  => __( 'Visitors suggest events from a form on your site. Each one waits for your approval before it appears.', 'datelark' ),
			),
			'fields' => array(
				'icon'  => 'dashicons-forms',
				'title' => __( 'Custom fields', 'datelark' ),
				'text'  => __( 'Add your own event fields, such as age range or dress code, and show them with the event details.', 'datelark' ),
			),
		);
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$new_tab = '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'datelark' ) . '</span>';
		?>
		<div class="wrap datelark-pro">
			<h1><?php esc_html_e( 'Datelark Pro', 'datelark' ); ?></h1>
			<p class="about-description"><?php esc_html_e( 'Datelark Pro is a separate plugin that adds more calendar views, a filter bar, an event submission form and custom fields.', 'datelark' ); ?></p>

			<h2><?php esc_html_e( 'Free and Pro', 'datelark' ); ?></h2>
			<table class="widefat striped datelark-pro__compare">
				<caption class="screen-reader-text"><?php esc_html_e( 'What Datelark and Datelark Pro include', 'datelark' ); ?></caption>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Datelark (free, complete on its own)', 'datelark' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Datelark Pro adds', 'datelark' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td>
							<ul>
								<?php foreach ( self::free_features() as $datelark_feature ) : ?>
									<li><?php echo esc_html( $datelark_feature ); ?></li>
								<?php endforeach; ?>
							</ul>
						</td>
						<td>
							<ul>
								<?php foreach ( self::pro_features() as $datelark_feature ) : ?>
									<li><?php echo esc_html( $datelark_feature['title'] ); ?></li>
								<?php endforeach; ?>
							</ul>
						</td>
					</tr>
				</tbody>
			</table>
			<p><?php esc_html_e( 'Everything in the free plugin stays free, with or without Pro.', 'datelark' ); ?></p>

			<h2><?php esc_html_e( 'What Pro adds', 'datelark' ); ?></h2>
			<div class="datelark-pro__cards">
				<?php foreach ( self::pro_features() as $datelark_feature ) : ?>
					<div class="card">
						<span class="dashicons <?php echo esc_attr( $datelark_feature['icon'] ); ?>" aria-hidden="true"></span>
						<h3><?php echo esc_html( $datelark_feature['title'] ); ?></h3>
						<p><?php echo esc_html( $datelark_feature['text'] ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>

			<p class="datelark-pro__price">
				<strong>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: a price such as "$79.99", 2: number of days. */
							__( 'From %1$s a year · %2$d-day refund', 'datelark' ),
							self::PRICE,
							self::REFUND_DAYS
						)
					);
					?>
				</strong>
			</p>
			<p class="datelark-pro__actions">
				<a class="button button-primary button-hero" href="<?php echo esc_url( self::CHECKOUT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See plans and buy', 'datelark' ); ?><?php echo $new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a>
				<a class="button button-hero" href="<?php echo esc_url( self::LEARN_MORE_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'datelark' ); ?><?php echo $new_tab; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?></a>
			</p>
			<p class="description"><?php esc_html_e( 'Checkout is run by Freemius, which handles payment, tax and your license. Nothing is sent from this site until you click.', 'datelark' ); ?></p>
		</div>
		<?php
	}
}
