<?php
/**
 * Event data for search engines: one schema.org Event, as JSON-LD, on the
 * page of each event date.
 *
 * Where it goes:
 *
 *   Yoast SEO active ──► a piece of Yoast's graph (wpseo_schema_graph_pieces)
 *   Rank Math active ──► an entry in Rank Math's data (rank_math/json_ld),
 *                        unless Rank Math already describes an Event
 *   otherwise ─────────► one <script type="application/ld+json"> in wp_head
 *
 * A repeating event is described on each dated page, never on its series
 * page, so every Event has one address of its own.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and prints the Event data.
 */
final class Schema {

	/**
	 * Yoast SEO's base class for graph pieces.
	 */
	private const YOAST_PIECE = '\Yoast\WP\SEO\Generators\Schema\Abstract_Schema_Piece';

	/**
	 * ISO 4217 codes recognised in a cost, so "VIP" or "VAT" is never taken
	 * for a currency.
	 */
	private const CURRENCIES = array( 'AED', 'ARS', 'AUD', 'BGN', 'BRL', 'CAD', 'CHF', 'CLP', 'CNY', 'COP', 'CZK', 'DKK', 'DZD', 'EGP', 'EUR', 'GBP', 'HKD', 'HUF', 'IDR', 'ILS', 'INR', 'ISK', 'JPY', 'KES', 'KRW', 'MAD', 'MXN', 'MYR', 'NGN', 'NOK', 'NZD', 'PEN', 'PHP', 'PKR', 'PLN', 'QAR', 'RON', 'RSD', 'SAR', 'SEK', 'SGD', 'THB', 'TND', 'TRY', 'TWD', 'UAH', 'USD', 'VND', 'XOF', 'ZAR' );

	/**
	 * Whether an SEO plugin already took (or deliberately left out) the data
	 * on this request, so it is not printed a second time.
	 *
	 * @var bool
	 */
	private static bool $handled = false;

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_filter( 'wpseo_schema_graph_pieces', array( self::class, 'yoast_pieces' ), 11, 2 );
		add_filter( 'rank_math/json_ld', array( self::class, 'rank_math' ), 99, 2 );
		// Late, so both SEO plugins (which print early in wp_head) have run.
		add_action( 'wp_head', array( self::class, 'print' ), 99 );
	}

	/**
	 * The event and date the current page describes, or null.
	 *
	 * @return array{0: int, 1: object}|null
	 */
	public static function current(): ?array {
		if ( ! is_singular( PostTypes::EVENT ) ) {
			return null;
		}
		$event_id = (int) get_queried_object_id();
		if ( ! Visibility::is_public( $event_id ) ) {
			return null;
		}
		$row = Permalinks::current_occurrence();
		if ( null === $row ) {
			// A series page shows its next date, which has a dated page of its own.
			if ( Permalinks::is_series( $event_id ) ) {
				return null;
			}
			$row = Occurrences::next_or_last( $event_id );
		}
		return $row ? array( $event_id, $row ) : null;
	}

	/**
	 * On `wp_head`: prints the data when no SEO plugin took it.
	 */
	public static function print(): void {
		if ( self::$handled ) {
			return;
		}
		$current = self::current();
		if ( null === $current ) {
			return;
		}
		$data = self::event( $current[0], $current[1] );
		if ( null === $data ) {
			return;
		}
		wp_print_inline_script_tag(
			self::json( array( '@context' => 'https://schema.org' ) + $data ),
			array(
				'type'  => 'application/ld+json',
				'class' => 'datelark-schema',
			)
		);
	}

	/**
	 * JSON for a script tag: "</script>" and "<!--" can never close it.
	 *
	 * @param array<string, mixed> $data Data.
	 */
	public static function json( array $data ): string {
		return (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
	}

	/**
	 * On `wpseo_schema_graph_pieces`: adds the Event to Yoast SEO's graph,
	 * as the main thing its WebPage is about.
	 *
	 * @param array<int, object> $pieces  Graph pieces.
	 * @param object             $context Yoast's context for the page.
	 * @return array<int, object>
	 */
	public static function yoast_pieces( $pieces, $context ) {
		if ( ! is_array( $pieces ) || ! class_exists( self::YOAST_PIECE ) ) {
			return $pieces;
		}
		self::$handled = true;
		$pieces[]      = new class( $context ) extends \Yoast\WP\SEO\Generators\Schema\Abstract_Schema_Piece {

			/**
			 * Name in Yoast's filters: wpseo_schema_datelark_event and
			 * wpseo_schema_needs_datelark_event.
			 *
			 * @var string
			 */
			public $identifier = 'datelark_event';

			/**
			 * Remembers the context; Yoast also sets it before generating.
			 *
			 * @param object $context Yoast's context for the page.
			 */
			public function __construct( $context ) {
				$this->context = $context;
			}

			/**
			 * Only on a public event date page.
			 */
			public function is_needed(): bool {
				return null !== Schema::current();
			}

			/**
			 * The Event, linked to Yoast's WebPage.
			 *
			 * @return array<string, mixed>|false
			 */
			public function generate(): array|bool {
				$current = Schema::current();
				$data    = $current ? Schema::event( $current[0], $current[1] ) : null;
				if ( null === $data ) {
					return false;
				}
				$page = '';
				if ( is_object( $this->context ) ) {
					$page = (string) ( $this->context->main_schema_id ?? '' );
					if ( '' === $page ) {
						$page = (string) ( $this->context->canonical ?? '' );
					}
				}
				if ( '' !== $page ) {
					$data['mainEntityOfPage'] = array( '@id' => $page );
				}
				return $data;
			}
		};
		return $pieces;
	}

	/**
	 * On `rank_math/json_ld`: adds the Event to Rank Math's data, unless an
	 * Event is already there (from Rank Math's own Event schema, say).
	 *
	 * @param array<string, mixed> $data   Rank Math's entities.
	 * @param mixed                $jsonld Rank Math's JsonLD object.
	 * @return array<string, mixed>
	 */
	public static function rank_math( $data, $jsonld = null ) {
		unset( $jsonld );
		if ( ! is_array( $data ) ) {
			return $data;
		}
		self::$handled = true;
		foreach ( $data as $entity ) {
			if ( is_array( $entity ) && self::is_event_type( $entity['@type'] ?? '' ) ) {
				return $data;
			}
		}
		$current = self::current();
		$event   = $current ? self::event( $current[0], $current[1] ) : null;
		if ( null === $event ) {
			return $data;
		}
		if ( isset( $event['url'] ) && is_string( $event['url'] ) ) {
			$event['mainEntityOfPage'] = array( '@id' => $event['url'] . '#webpage' );
		}
		$data['DatelarkEvent'] = $event;
		return $data;
	}

	/**
	 * Lets the next request print again. For tests.
	 */
	public static function reset(): void {
		self::$handled = false;
	}

	/**
	 * Whether a schema.org type is an Event or one of its kinds (MusicEvent…).
	 *
	 * @param mixed $type A type or a list of types.
	 */
	private static function is_event_type( $type ): bool {
		foreach ( (array) $type as $one ) {
			if ( is_string( $one ) && str_ends_with( $one, 'Event' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The schema.org Event for one date of an event, or null when the event
	 * is not public.
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 * @return array<string, mixed>|null
	 */
	public static function event( int $event_id, object $row ): ?array {
		if ( ! Visibility::is_public( $event_id ) ) {
			return null;
		}
		$url             = Permalinks::occurrence_url( $event_id, $row->start_local );
		$status          = (string) get_post_meta( $event_id, '_datelark_status', true );
		[ $start, $end ] = self::dates( $event_id, $row );

		$data = array(
			'@type'       => 'Event',
			'@id'         => $url . '#event',
			'name'        => Calendar::plain_title( $event_id ),
			'url'         => $url,
			'startDate'   => $start,
			'endDate'     => $end,
			'eventStatus' => 'https://schema.org/' . self::status_type( $status ),
		);

		$data += self::location( $event_id, $status );

		$description = self::description( $event_id );
		if ( '' !== $description ) {
			$data['description'] = $description;
		}

		$image = get_the_post_thumbnail_url( $event_id, 'full' );
		if ( is_string( $image ) && '' !== $image ) {
			$data['image'] = array( $image );
		}

		$organizers = self::organizers( $event_id );
		if ( $organizers ) {
			$data['organizer'] = 1 === count( $organizers ) ? $organizers[0] : $organizers;
		}

		$offer = self::offer( $event_id, $url, $status );
		if ( null !== $offer ) {
			$data['offers'] = $offer;
		}

		/**
		 * Filters the schema.org Event data of one event date.
		 *
		 * @param array<string, mixed> $data     Event data, without @context.
		 * @param int                  $event_id Event post ID.
		 * @param object               $row      Occurrence row.
		 */
		$data = apply_filters( 'datelark_event_schema', $data, $event_id, $row );
		return is_array( $data ) ? self::no_tags( $data ) : null;
	}

	/**
	 * Removes "<" and ">" from every text in the data. Yoast SEO and Rank
	 * Math print the data themselves, without escaping them, so a title such
	 * as "</script>" could otherwise end their script tag.
	 *
	 * @param array<mixed> $data Data.
	 * @return array<mixed>
	 */
	private static function no_tags( array $data ): array {
		array_walk_recursive(
			$data,
			static function ( &$value ): void {
				if ( is_string( $value ) ) {
					$value = str_replace( array( '<', '>' ), '', $value );
				}
			}
		);
		return $data;
	}

	/**
	 * Start and end in ISO 8601: with the event's UTC offset for timed dates,
	 * plain days for all-day dates (the end being the last day).
	 *
	 * @param int    $event_id Event post ID.
	 * @param object $row      Occurrence row.
	 * @return array{0: string, 1: string}
	 */
	public static function dates( int $event_id, object $row ): array {
		if ( (int) $row->all_day ) {
			$span = Details::span( $row );
			return array( $span['start_day'], $span['end_day'] );
		}
		$utc = new \DateTimeZone( 'UTC' );
		$tz  = Meta::event_timezone( $event_id );
		$out = array();
		foreach ( array( $row->start_utc, $row->end_utc ) as $time ) {
			$out[] = ( new \DateTimeImmutable( $time, $utc ) )->setTimezone( $tz )->format( 'Y-m-d\TH:i:sP' );
		}
		return array( $out[0], $out[1] );
	}

	/**
	 * The schema.org status type for a Datelark status. A sold-out event is
	 * still taking place; its offer says it is sold out.
	 *
	 * @param string $status Datelark status.
	 */
	public static function status_type( string $status ): string {
		$types = array(
			'cancelled'    => 'EventCancelled',
			'postponed'    => 'EventPostponed',
			'moved_online' => 'EventMovedOnline',
		);
		return $types[ $status ] ?? 'EventScheduled';
	}

	/**
	 * Location and attendance mode: the venue as a Place, the online link as
	 * a VirtualLocation, or both.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $status   Datelark status.
	 * @return array<string, mixed>
	 */
	private static function location( int $event_id, string $status ): array {
		$place    = null;
		$venue_id = (int) get_post_meta( $event_id, '_datelark_venue_id', true );
		if ( $venue_id && 'publish' === get_post_status( $venue_id ) ) {
			$place   = array(
				'@type' => 'Place',
				'name'  => Calendar::plain_title( $venue_id ),
			);
			$place  += self::page_and_website( $venue_id );
			$address = array( '@type' => 'PostalAddress' );
			$parts   = array(
				'streetAddress'   => '_datelark_address',
				'addressLocality' => '_datelark_city',
				'addressRegion'   => '_datelark_region',
				'postalCode'      => '_datelark_postcode',
				'addressCountry'  => '_datelark_country',
			);
			foreach ( $parts as $property => $meta_key ) {
				$value = trim( (string) get_post_meta( $venue_id, $meta_key, true ) );
				if ( '' !== $value ) {
					$address[ $property ] = $value;
				}
			}
			if ( count( $address ) > 1 ) {
				$place['address'] = $address;
			}
			$lat = get_post_meta( $venue_id, '_datelark_lat', true );
			$lng = get_post_meta( $venue_id, '_datelark_lng', true );
			if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
				$place['geo'] = array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => (float) $lat,
					'longitude' => (float) $lng,
				);
			}
		}

		$online  = (string) get_post_meta( $event_id, '_datelark_online_url', true );
		$virtual = '' !== $online ? array(
			'@type' => 'VirtualLocation',
			'url'   => esc_url_raw( $online ),
		) : null;

		$mode = 'https://schema.org/';
		if ( 'moved_online' === $status ) {
			$out = array( 'eventAttendanceMode' => $mode . 'OnlineEventAttendanceMode' );
			$loc = $virtual ?? $place;
			if ( null !== $loc ) {
				$out['location'] = $loc;
			}
			return $out;
		}
		if ( $place && $virtual ) {
			return array(
				'eventAttendanceMode' => $mode . 'MixedEventAttendanceMode',
				'location'            => array( $place, $virtual ),
			);
		}
		if ( $virtual ) {
			return array(
				'eventAttendanceMode' => $mode . 'OnlineEventAttendanceMode',
				'location'            => $virtual,
			);
		}
		if ( $place ) {
			return array(
				'eventAttendanceMode' => $mode . 'OfflineEventAttendanceMode',
				'location'            => $place,
			);
		}
		return array();
	}

	/**
	 * A plain-text description: the excerpt, or the start of the content.
	 *
	 * @param int $event_id Event post ID.
	 */
	private static function description( int $event_id ): string {
		$text = (string) get_post_field( 'post_excerpt', $event_id );
		if ( '' === trim( $text ) ) {
			$text = Details::opening_text( $event_id, 55 );
		}
		$text = wp_strip_all_tags( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Published organizers as schema.org Organizations.
	 *
	 * @param int $event_id Event post ID.
	 * @return array<int, array<string, string>>
	 */
	private static function organizers( int $event_id ): array {
		$out = array();
		foreach ( (array) get_post_meta( $event_id, '_datelark_organizer_ids', true ) as $organizer_id ) {
			$organizer_id = (int) $organizer_id;
			if ( ! $organizer_id || 'publish' !== get_post_status( $organizer_id ) ) {
				continue;
			}
			$organizer  = array(
				'@type' => 'Organization',
				'name'  => Calendar::plain_title( $organizer_id ),
			);
			$organizer += self::page_and_website( $organizer_id );
			if ( '' !== $organizer['name'] ) {
				$out[] = $organizer;
			}
		}
		return $out;
	}

	/**
	 * The addresses of a venue or organizer: its page here, and its own website.
	 * Without a page here the website is its address.
	 *
	 * @param int $post_id Venue or organizer post ID.
	 * @return array<string, string>
	 */
	private static function page_and_website( int $post_id ): array {
		$website = esc_url_raw( (string) get_post_meta( $post_id, '_datelark_website', true ), array( 'http', 'https' ) );
		$out     = ContactPage::has_page( $post_id ) ? array( 'url' => (string) get_permalink( $post_id ) ) : array();
		if ( '' !== $website ) {
			$out[ $out ? 'sameAs' : 'url' ] = $website;
		}
		return $out;
	}

	/**
	 * The ticket offer, from the free-text cost and the event's website.
	 *
	 * @param int    $event_id Event post ID.
	 * @param string $url      The date's page.
	 * @param string $status   Datelark status.
	 * @return array<string, mixed>|null
	 */
	private static function offer( int $event_id, string $url, string $status ): ?array {
		$cost    = (string) get_post_meta( $event_id, '_datelark_cost', true );
		$price   = self::price( $cost );
		$sold    = 'sold_out' === $status;
		$website = (string) get_post_meta( $event_id, '_datelark_url', true );
		if ( null === $price && ! $sold ) {
			return null;
		}
		$offer = array(
			'@type'        => 'Offer',
			'url'          => '' !== $website ? esc_url_raw( $website ) : $url,
			'availability' => 'https://schema.org/' . ( $sold ? 'SoldOut' : 'InStock' ),
		);
		if ( null !== $price && ( '' !== $price['currency'] || 0.0 === $price['price'] ) ) {
			$offer['price'] = $price['price'];
			if ( '' !== $price['currency'] ) {
				$offer['priceCurrency'] = $price['currency'];
			}
		}
		return $offer;
	}

	/**
	 * Reads a price from the free-text cost: "Free", "€15", "12.50 EUR",
	 * "$10 – $20" (the lowest price is taken).
	 *
	 * @param string $cost Cost as typed.
	 * @return array{price: float, currency: string}|null Null when no price can be read.
	 */
	public static function price( string $cost ): ?array {
		$cost = trim( $cost );
		if ( '' === $cost ) {
			return null;
		}
		$currency = self::currency( $cost );
		$no_digit = ! preg_match( '/\d/', $cost );
		if ( ( $no_digit && preg_match( '/\bfree\b/iu', $cost ) ) || preg_match( '/^\D*0+(?:[.,]0+)?\D*$/u', $cost ) ) {
			return array(
				'price'    => 0.0,
				'currency' => $currency,
			);
		}
		if ( ! preg_match( '/\d[\d.,]*/', $cost, $match ) ) {
			return null;
		}
		$number = rtrim( $match[0], '.,' );
		if ( preg_match( '/^\d{1,3}(?:([.,])\d{3})+(?:(?!\1)[.,]\d{1,2})?$/', $number, $groups ) ) {
			// Thousands separators: 1,000 or 1.000,50.
			$number = str_replace( $groups[1], '', $number );
		}
		$number = str_replace( ',', '.', $number );
		if ( ! is_numeric( $number ) ) {
			return null;
		}
		return array(
			'price'    => round( (float) $number, 2 ),
			'currency' => $currency,
		);
	}

	/**
	 * The ISO 4217 currency named in a cost: a three-letter code, or a
	 * symbol with one clear meaning. "$" counts as US dollars; the
	 * `datelark_schema_currency` filter can say otherwise.
	 *
	 * @param string $cost Cost as typed.
	 */
	private static function currency( string $cost ): string {
		$code = '';
		preg_match_all( '/\b([A-Z]{3})\b/', $cost, $matches );
		$known = array_values( array_intersect( $matches[1], self::CURRENCIES ) );
		if ( $known ) {
			$code = $known[0];
		} else {
			$symbols = array(
				'€' => 'EUR',
				'£' => 'GBP',
				'¥' => 'JPY',
				'₹' => 'INR',
				'$' => 'USD',
			);
			foreach ( $symbols as $symbol => $iso ) {
				if ( str_contains( $cost, $symbol ) ) {
					$code = $iso;
					break;
				}
			}
		}
		/**
		 * Filters the currency of an event's price, as an ISO 4217 code.
		 *
		 * @param string $code Currency read from the cost, or ''.
		 * @param string $cost Cost as typed.
		 */
		return (string) apply_filters( 'datelark_schema_currency', $code, $cost );
	}
}
