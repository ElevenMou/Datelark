<?php
/**
 * The "Go to date" field of the calendar: its form, its limits, and the
 * normal address of a month asked for with a whole date.
 *
 * @package Datelark
 */

namespace Datelark\Tests;

use Datelark\Clock;
use Datelark\DateField;
use Datelark\Month;
use Datelark\PostTypes;

/**
 * Renders calendars with the field, with events from January to April 2027.
 */
class DateFieldTest extends TestCase {

	/**
	 * REQUEST_URI before the test.
	 *
	 * @var string
	 */
	private string $uri = '';

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'UTC' );
		$this->use_permalinks();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- put back as it was in tear_down().
		$this->uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
		Clock::freeze( new \DateTimeImmutable( '2027-02-10 12:00:00', new \DateTimeZone( 'UTC' ) ) );
		foreach ( array( '2027-01-15', '2027-04-20' ) as $day ) {
			self::factory()->post->create(
				array(
					'post_type'   => PostTypes::EVENT,
					'post_status' => 'publish',
					'post_title'  => 'Concert ' . $day,
					'meta_input'  => array(
						'_datelark_start'    => $day . ' 19:00:00',
						'_datelark_end'      => $day . ' 21:00:00',
						'_datelark_timezone' => 'UTC',
					),
				)
			);
		}
		$this->visit( array() );
	}

	public function tear_down(): void {
		$_GET                      = array();
		$_SERVER['REQUEST_URI']    = $this->uri;
		$_SERVER['REQUEST_METHOD'] = 'GET';
		Clock::freeze( null );
		parent::tear_down();
	}

	/**
	 * Sets the address of the page being rendered.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @param string               $path Path.
	 */
	private function visit( array $args, string $path = '/calendar/' ): void {
		$_GET                      = $args;
		$_SERVER['REQUEST_URI']    = $path . ( $args ? '?' . http_build_query( $args ) : '' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	/**
	 * Renders the calendar.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 */
	private function calendar( array $attributes = array() ): string {
		$attributes += array(
			'calendarId'    => 'cal',
			'showDateField' => true,
			'showSubscribe' => false,
		);
		return do_blocks( '<!-- wp:datelark/month-calendar ' . wp_json_encode( $attributes ) . ' /-->' );
	}

	/**
	 * The form's fields.
	 *
	 * @param string $html Calendar markup.
	 * @return array{action: string, date: array<string, string|true|null>, hidden: array<string, string>}
	 */
	private function form( string $html ): array {
		$tags = new \WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'datelark-goto' ) ), 'The form is there.' );
		$form = array(
			'action' => (string) $tags->get_attribute( 'action' ),
			'date'   => array(),
			'hidden' => array(),
		);
		while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) && 'FORM' !== $tags->get_tag() ) {
			if ( 'INPUT' !== $tags->get_tag() ) {
				continue;
			}
			if ( 'hidden' === $tags->get_attribute( 'type' ) ) {
				$form['hidden'][ (string) $tags->get_attribute( 'name' ) ] = (string) $tags->get_attribute( 'value' );
				continue;
			}
			foreach ( array( 'type', 'name', 'min', 'max', 'required', 'value' ) as $name ) {
				$form['date'][ $name ] = $tags->get_attribute( $name );
			}
		}
		return $form;
	}

	/**
	 * The calendar's part of the script's state.
	 *
	 * @return array<string, mixed>
	 */
	private function state(): array {
		return wp_interactivity_state( 'datelark/month' )['calendars']['cal'];
	}

	public function test_the_field_takes_the_calendars_own_month_and_limits(): void {
		$form = $this->form( $this->calendar() );
		$this->assertSame( '/calendar/', $form['action'] );
		$this->assertSame(
			array(
				'type'     => 'date',
				'name'     => 'datelark_month_cal',
				'min'      => '2027-01-01',
				'max'      => '2027-04-30',
				'required' => true,
				'value'    => null,
			),
			$form['date']
		);
		$this->assertSame( array(), $form['hidden'] );
		$this->assertSame( Month::MONTH_ARG, $this->form( $this->calendar( array( 'calendarId' => '' ) ) )['date']['name'] );
	}

	public function test_the_day_view_takes_a_day(): void {
		$this->visit(
			array(
				'datelark_view_cal' => 'day',
				'datelark_day_cal'  => '2027-03-09',
			)
		);
		$form = $this->form( $this->calendar() );
		$this->assertSame( 'datelark_day_cal', $form['date']['name'] );
		$this->assertSame( array( 'datelark_view_cal' => 'day' ), $form['hidden'] );
		$this->assertSame(
			array(
				'base' => '/calendar/?datelark_view_cal=day',
				'arg'  => 'datelark_day_cal',
				'home' => '2027-02-10',
				'now'  => '2027-03-09',
			),
			$this->state()['goto']
		);
	}

	public function test_the_form_keeps_view_search_and_other_arguments(): void {
		$this->visit(
			array(
				'lang'                 => 'a b&c',
				'tags'                 => array( 'x', 'y' ),
				'datelark_month_cal'   => '2027-03',
				'datelark_view_cal'    => 'list',
				'datelark_month_other' => '2027-04',
				'datelark_search'      => 'jazz "night"',
			)
		);
		$this->assertSame(
			array(
				'lang'                 => 'a b&c',
				'tags[0]'              => 'x',
				'tags[1]'              => 'y',
				'datelark_month_other' => '2027-04',
				'datelark_search'      => 'jazz "night"',
				'datelark_view_cal'    => 'list',
			),
			$this->form( $this->calendar( array( 'showSearch' => true ) ) )['hidden']
		);
	}

	public function test_a_default_view_needs_no_argument(): void {
		$form = $this->form( $this->calendar( array( 'defaultView' => 'day' ) ) );
		$this->assertSame( 'datelark_day_cal', $form['date']['name'] );
		$this->assertSame( array(), $form['hidden'] );
	}

	public function test_the_state_knows_where_the_calendar_opens(): void {
		$this->calendar( array( 'startDate' => '2027-04-09' ) );
		$this->assertSame(
			array(
				'base' => '/calendar/',
				'arg'  => 'datelark_month_cal',
				'home' => '2027-04',
				'now'  => '2027-04',
			),
			$this->state()['goto']
		);
	}

	public function test_the_form_never_leaves_the_site(): void {
		$this->visit( array(), '//evil.example/calendar/' );
		$this->assertSame( '/evil.example/calendar/', $this->form( $this->calendar() )['action'] );
	}

	public function test_existing_blocks_do_not_change(): void {
		$this->assertStringNotContainsString( 'datelark-goto', $this->calendar( array( 'showDateField' => false ) ) );
		$html = do_blocks( '<!-- wp:datelark/month-calendar {"calendarId":"old","showSearch":true} /-->' );
		$this->assertStringContainsString( 'role="search"', $html );
		$this->assertStringNotContainsString( 'type="date"', $html );
		$this->assertStringNotContainsString( 'datelark-month__tools', $html );
		$this->assertArrayNotHasKey( 'goto', wp_interactivity_state( 'datelark/month' )['calendars']['old'] );
	}

	public function test_new_blocks_have_the_field(): void {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'datelark/month-calendar' );
		$this->assertFalse( $type->attributes['showDateField']['default'] );
		$this->assertTrue( $type->variations[0]['isDefault'] );
		$this->assertTrue( $type->variations[0]['attributes']['showDateField'] );
	}

	public function test_the_shortcode_has_it_only_when_asked(): void {
		$this->assertStringNotContainsString( 'datelark-goto', do_shortcode( '[datelark_calendar]' ) );
		$this->assertStringNotContainsString( 'datelark-goto', do_shortcode( '[datelark_calendar jump="no"]' ) );
		$this->assertStringContainsString( 'datelark-goto', do_shortcode( '[datelark_calendar jump="yes" search="no"]' ) );
	}

	/**
	 * Month argument => month shown.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public function months(): array {
		return array(
			'a month'          => array( '2027-03', 'March 2027' ),
			'a whole date'     => array( '2027-03-31', 'March 2027' ),
			'before the first' => array( '1999-05-05', 'January 2027' ),
			'after the last'   => array( '2090-05-05', 'April 2027' ),
			'empty'            => array( '', 'February 2027' ),
			'impossible'       => array( '2027-02-31', 'February 2027' ),
			'words'            => array( 'tomorrow', 'February 2027' ),
			'other order'      => array( '31/03/2027', 'February 2027' ),
			'an array'         => array( array( '2027-03-03' ), 'February 2027' ),
		);
	}

	/**
	 * @dataProvider months
	 *
	 * @param mixed  $value Argument.
	 * @param string $title Month shown.
	 */
	public function test_the_month_argument_takes_a_whole_date( $value, string $title ): void {
		$this->visit( array( 'datelark_month_cal' => $value ) );
		$this->calendar();
		$this->assertSame( $title, $this->state()['title'] );
	}

	/**
	 * Where a request is sent, or null.
	 */
	private function redirected(): ?string {
		$catch = static function ( $url, $status ) {
			throw new \RuntimeException( $status . ' ' . $url ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- test.
		};
		add_filter( 'wp_redirect', $catch, 10, 2 );
		try {
			DateField::redirect();
			return null;
		} catch ( \RuntimeException $sent ) {
			return $sent->getMessage();
		} finally {
			remove_filter( 'wp_redirect', $catch, 10 );
		}
	}

	public function test_a_whole_date_goes_to_the_months_normal_address(): void {
		$this->assertSame( 5, has_action( 'template_redirect', array( DateField::class, 'redirect' ) ) );

		$this->visit(
			array(
				'datelark_month_cal' => '2027-03-14',
				'lang'               => 'a b',
			)
		);
		$this->assertSame( '302 /calendar/?datelark_month_cal=2027-03&lang=a+b', str_replace( '%20', '+', (string) $this->redirected() ) );

		$this->visit( array( 'datelark_month' => '1999-03-14' ) );
		$this->assertSame( '302 /calendar/?datelark_month=2027-01', $this->redirected() );
		$this->visit( array( 'datelark_month' => '2090-03-14' ) );
		$this->assertSame( '302 /calendar/?datelark_month=2027-04', $this->redirected() );

		$this->visit( array( 'datelark_month' => '2027-03-14' ), '//evil.example/' );
		$this->assertSame( '302 /evil.example/?datelark_month=2027-03', $this->redirected() );
	}

	public function test_other_requests_are_left_alone(): void {
		foreach ( array(
			array(),
			array( 'datelark_month' => '2027-03' ),
			array( 'datelark_month' => '2027-02-31' ),
			array( 'datelark_month' => array( '2027-03-14' ) ),
			array( 'datelark_day' => '2027-03-14' ),
			array( 'datelark_monthly' => '2027-03-14' ),
		) as $args ) {
			$this->visit( $args );
			$this->assertNull( $this->redirected(), (string) wp_json_encode( $args ) );
		}
		$this->visit( array( 'datelark_month' => '2027-03-14' ) );
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$this->assertNull( $this->redirected() );
	}
}
