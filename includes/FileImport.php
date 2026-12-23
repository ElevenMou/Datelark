<?php
/**
 * Imports events from a file: upload, check, import in batches, undo.
 *
 * A job holds one uploaded file while someone works on it: its rows, then the
 * events read from them, 50 rows to an option. It belongs to the user who
 * uploaded it and goes when the import ends, when it is cancelled, or after a
 * day. The run log remembers past imports, so each can be undone.
 *
 * A row is one row of a CSV file, or in a calendar file the events that share
 * an ID: a series and the changes of its dates. They are written together:
 *
 *   new series ──> saved as a draft ──> changed dates and later parts ──> published
 *   known series ──> changed dates and later parts ──> the series itself
 *
 * A request that dies in between leaves the series without its fingerprint, so
 * the batch that is sent again finishes it.
 *
 * Who owns what: an event belongs to the import that created it. A later file
 * may bring it up to date, but only undoing the import that created it removes it.
 * The same goes for venues, organizers, categories and tags. Ones that were
 * there already are used as they are, never changed and never removed.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Jobs, batches, the run log and undo.
 */
final class FileImport {

	/**
	 * Start of every source mark made here. The Events Calendar's marks start with "tec:".
	 */
	public const PREFIX = 'file:';

	/**
	 * Option: past imports, newest first.
	 */
	public const LOG_OPTION = 'datelark_file_imports';

	/**
	 * Start of the option names of a job, its rows, its events and the identities seen.
	 */
	public const JOB_PREFIX  = 'datelark_file_job_';
	public const TEMP_PREFIX = 'datelark_file_tmp_';

	/**
	 * Rows per chunk, which is also one import batch.
	 */
	private const CHUNK = ImportCopies::BATCH;

	/**
	 * The same for a calendar file. A changed date takes longer to write: it is
	 * tied to its series, whose dates are worked out again.
	 */
	private const CALENDAR_CHUNK = 25;

	/**
	 * Chunks per check request.
	 */
	private const CHUNKS_PER_CHECK = 10;

	/**
	 * Seconds after which a check request leaves the rest to the next one.
	 */
	private const CHECK_SECONDS = 10;

	/**
	 * Past imports remembered.
	 */
	private const MAX_RUNS = 20;

	/**
	 * Problems remembered per import, and kept items per undo.
	 */
	private const MAX_PROBLEMS = 200;

	/**
	 * A job not touched for this long is deleted.
	 */
	private const JOB_LIFE = DAY_IN_SECONDS;

	/**
	 * Undo order: events first, so what they use can be checked after.
	 */
	private const UNDO_PHASES = array( 'events', 'venues', 'organizers', 'categories', 'tags' );

	/**
	 * Event fields and the meta they are saved in.
	 */
	private const META = array(
		'start'         => '_datelark_start',
		'end'           => '_datelark_end',
		'all_day'       => '_datelark_all_day',
		'timezone'      => '_datelark_timezone',
		'cost'          => '_datelark_cost',
		'url'           => '_datelark_url',
		'online_url'    => '_datelark_online_url',
		'status'        => '_datelark_status',
		'status_reason' => '_datelark_status_reason',
		'featured'      => Featured::META,
		'hidden'        => Hidden::META,
		'rrule'         => '_datelark_rrule',
		'rdates'        => '_datelark_rdates',
		'exdates'       => '_datelark_exdates',
	);

	/**
	 * Venues and organizers found in this request, by type and name.
	 *
	 * @var array<string, int>
	 */
	private static array $found = array();

	/**
	 * Registers hooks.
	 */
	public static function hooks(): void {
		add_action( Occurrences::CRON_HOOK, array( self::class, 'clean_up' ), 10, 0 );
		add_action( 'transition_post_status', array( self::class, 'show_contacts' ), 10, 3 );
		add_action( 'transition_post_status', array( self::class, 'show_changes' ), 20, 3 );
	}

	/**
	 * Whether the current user may publish events.
	 */
	public static function can_publish(): bool {
		$type = get_post_type_object( PostTypes::EVENT );
		return $type && current_user_can( $type->cap->publish_posts );
	}

	/**
	 * Reads a file and keeps its rows for the next steps. Replaces the owner's earlier job.
	 *
	 * @param string $bytes File contents.
	 * @param string $file  File name, for the screen and the log.
	 * @param string $owner User ID, or "cli".
	 * @return array<string, mixed>|\WP_Error The job, as public_job() gives it.
	 */
	public static function upload( string $bytes, string $file, string $owner ) {
		$calendar = preg_match( '/\.(ics|ical|zip)$/i', $file ) || IcsReader::is_calendar( $bytes );
		$read     = $calendar ? self::read_calendar( $bytes ) : CsvReader::read( $bytes );
		if ( is_wp_error( $read ) ) {
			return $read;
		}
		// A batch still running in another tab would write its old job over the new one.
		if ( ! ImportCopies::lock() ) {
			return ImportCopies::busy();
		}
		try {
			return self::start_job( $read, $file, $owner );
		} finally {
			ImportCopies::unlock();
		}
	}

	/**
	 * Reads a calendar file into the same shape as a CSV file, without columns.
	 *
	 * @param string $bytes File contents.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function read_calendar( string $bytes ) {
		$read = IcsReader::read( $bytes );
		return is_wp_error( $read ) ? $read : array(
			'format'   => 'ics',
			'encoding' => 'UTF-8',
			'headers'  => array(),
			'rows'     => $read['units'],
			'count'    => $read['count'],
		);
	}

	/**
	 * Splits rows into chunks. A series with many changes stays whole.
	 *
	 * @param array<string, mixed> $read File.
	 * @return array<int, array<int, array<mixed>>>
	 */
	private static function chunks( array $read ): array {
		if ( ! isset( $read['format'] ) ) {
			return array_chunk( $read['rows'], self::CHUNK, true );
		}
		$chunks = array( array() );
		$size   = 0;
		foreach ( $read['rows'] as $number => $unit ) {
			if ( $size && $size + count( $unit ) > self::CALENDAR_CHUNK ) {
				$chunks[] = array();
				$size     = 0;
			}
			$chunks[ array_key_last( $chunks ) ][ $number ] = $unit;

			$size += count( $unit );
		}
		return $chunks;
	}

	/**
	 * Stores a file's rows as the owner's new job.
	 *
	 * @param array<string, mixed> $read  File as CsvReader or read_calendar() gives it.
	 * @param string               $file  File name.
	 * @param string               $owner User ID, or "cli".
	 * @return array<string, mixed>|\WP_Error The job, as public_job() gives it.
	 */
	private static function start_job( array $read, string $file, string $owner ) {
		self::drop( $owner );

		$job    = array(
			'id'           => strtolower( wp_generate_password( 16, false ) ),
			'owner'        => $owner,
			'file'         => sanitize_file_name( $file ),
			'format'       => $read['format'] ?? 'csv',
			'encoding'     => $read['encoding'],
			'headers'      => array_map( 'sanitize_text_field', $read['headers'] ),
			'rows'         => $read['count'] ?? count( $read['rows'] ),
			'map'          => FileColumns::guess( $read['headers'] ),
			'step'         => 'columns',
			'order'        => '',
			'publish'      => self::can_publish(),
			'include_past' => false,
			'next'         => 0,
			'chunks'       => 0,
			'events'       => 0,
			'past'         => 0,
			'floating'     => array(),
			'refused'      => array(),
			'refused_all'  => 0,
			'run'          => '',
			'touched'      => time(),
		);
		$sample = array_fill( 0, count( $job['headers'] ), '' );
		foreach ( self::chunks( $read ) as $number => $rows ) {
			if ( ! self::put( $job['id'], 'rows', $number, $rows ) ) {
				self::delete_temp( $job['id'], $number + 1 );
				return new \WP_Error( 'datelark_file_store', __( 'The file could not be stored in the database. Split it into smaller files.', 'datelark' ), array( 'status' => 500 ) );
			}
			++$job['chunks'];
			foreach ( $rows as $cells ) {
				foreach ( $sample as $column => $text ) {
					if ( '' === $text && isset( $cells[ $column ] ) ) {
						$sample[ $column ] = wp_html_excerpt( $cells[ $column ], 80, '…' );
					}
				}
			}
		}
		$job['sample'] = $sample;
		self::save_job( $job );
		return self::public_job( $owner );
	}

	/**
	 * Checks the next part of the file without writing any event: the dry run.
	 *
	 * Chunk 0 starts the check again with the given settings. When dates in the
	 * file can be read two ways, nothing is checked and "question" is set.
	 *
	 * @param string               $owner    User ID, or "cli".
	 * @param string               $id       Job ID.
	 * @param int                  $chunk    Chunk to check from.
	 * @param array<string, mixed> $settings For chunk 0: map, order, publish, include_past.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function check( string $owner, string $id, int $chunk, array $settings = array() ) {
		if ( ! ImportCopies::lock() ) {
			return ImportCopies::busy();
		}
		self::reset();
		try {
			$job = self::job( $owner );
			if ( ! $job || $job['id'] !== $id ) {
				return self::gone();
			}
			if ( 'importing' === $job['step'] || ( $chunk && ( 'checking' !== $job['step'] || $chunk !== $job['next'] ) ) ) {
				return new \WP_Error( 'datelark_file_step', __( 'This file moved on in another tab. Reload this page to see where it is.', 'datelark' ), array( 'status' => 409 ) );
			}
			if ( ! $chunk ) {
				$question = self::start_check( $job, $settings );
				if ( null !== $question ) {
					return is_wp_error( $question ) ? $question : array( 'question' => $question );
				}
			}

			$seen    = (array) self::get( $job['id'], 'seen', 0 );
			$items   = array();
			$refused = array();
			$last    = min( $job['chunks'], $chunk + self::CHUNKS_PER_CHECK );
			$stop_at = microtime( true ) + self::CHECK_SECONDS;
			for ( $number = $chunk; $number < $last; $number++ ) {
				if ( $number > $chunk && microtime( true ) > $stop_at ) {
					$last = $number;
					break;
				}
				$events = array();
				foreach ( self::read_rows( $job, $number, $seen ) as $read ) {
					$size = isset( $read['event'] ) ? 1 + count( $read['event']['changes'] ?? array() ) : 1;
					if ( '' !== $read['error'] ) {
						$refused[] = array(
							'row'    => $read['row'],
							'title'  => $read['title'],
							'reason' => $read['error'],
						);
					} elseif ( ! $job['include_past'] && self::is_over( $read['event'] ) ) {
						$job['past'] += $size;
					} else {
						$events[]       = $read;
						$job['events'] += $size;
						if ( '' !== $read['floating'] ) {
							$job['floating'] = array_values( array_unique( array_merge( $job['floating'], array( $read['floating'] ) ) ) );
						}
					}
				}
				if ( ! self::put( $job['id'], 'events', $number, $events ) ) {
					return new \WP_Error( 'datelark_file_store', __( 'The events could not be stored in the database.', 'datelark' ), array( 'status' => 500 ) );
				}
				self::prime( $events );
				foreach ( $events as $read ) {
					array_push( $items, ...self::preview( $read, $job ) );
				}
			}

			$job['next']         = $last;
			$job['step']         = $last < $job['chunks'] ? 'checking' : 'checked';
			$job['refused_all'] += count( $refused );
			$job['refused']      = array_slice( array_merge( $job['refused'], $refused ), 0, self::MAX_PROBLEMS );
			if ( 'checked' === $job['step'] ) {
				$job['next'] = 0;
				delete_option( self::TEMP_PREFIX . $job['id'] . '_seen_0' );
				unset( $job['venues'] );
			} else {
				self::put( $job['id'], 'seen', 0, $seen );
			}
			self::save_job( $job );
			return array(
				'question' => null,
				'items'    => $items,
				'refused'  => $refused,
				'next'     => $last,
				'job'      => self::public_job( $owner ),
			);
		} finally {
			ImportCopies::unlock();
		}
	}

	/**
	 * Sets up a check from the first row.
	 *
	 * @param array<string, mixed> $job      Job, changed in place.
	 * @param array<string, mixed> $settings Settings from the screen.
	 * @return array{example: string}|\WP_Error|null A question to answer first, an error, or null to go on.
	 */
	private static function start_check( array &$job, array $settings ) {
		if ( 'ics' === $job['format'] ) {
			self::start_over( $job, $settings );
			return null;
		}
		$map = FileColumns::check( (array) ( $settings['map'] ?? $job['map'] ), count( $job['headers'] ) );
		if ( is_wp_error( $map ) ) {
			return $map;
		}
		$found = FileDates::order( self::date_cells( $job, $map ) );
		$order = $found['order'];
		if ( $found['unclear'] ) {
			$order = (string) ( $settings['order'] ?? '' );
			if ( ! in_array( $order, FileDates::ORDERS, true ) ) {
				return array( 'example' => $found['example'] );
			}
		}
		$job['map']   = $map;
		$job['order'] = $order;
		self::start_over( $job, $settings );
		return null;
	}

	/**
	 * Sets a job's choices and its counts back to the first row.
	 *
	 * @param array<string, mixed> $job      Job, changed in place.
	 * @param array<string, mixed> $settings Settings from the screen.
	 */
	private static function start_over( array &$job, array $settings ): void {
		$job['publish']      = ! empty( $settings['publish'] );
		$job['include_past'] = ! empty( $settings['include_past'] );
		$job['next']         = 0;
		$job['events']       = 0;
		$job['past']         = 0;
		$job['floating']     = array();
		$job['refused']      = array();
		$job['refused_all']  = 0;
		$job['venues']       = array();
		delete_option( self::TEMP_PREFIX . $job['id'] . '_seen_0' );
	}

	/**
	 * Every start and end date cell of the file.
	 *
	 * @param array<string, mixed> $job Job.
	 * @param array<string, int>   $map Field => column number.
	 * @return \Generator<string>
	 */
	private static function date_cells( array $job, array $map ): \Generator {
		for ( $number = 0; $number < $job['chunks']; $number++ ) {
			foreach ( (array) self::get( $job['id'], 'rows', $number ) as $cells ) {
				yield (string) ( $cells[ $map['start_date'] ] ?? '' );
				if ( isset( $map['end_date'] ) ) {
					yield (string) ( $cells[ $map['end_date'] ] ?? '' );
				}
			}
		}
	}

	/**
	 * Reads the events of one chunk.
	 *
	 * @param array<string, mixed> $job    Job.
	 * @param int                  $number Chunk number.
	 * @param array<string, int>   $seen   Identity => row, added to.
	 * @return \Generator<array<string, mixed>> Each with row, event (or null), title, notes, error, changes and floating.
	 */
	private static function read_rows( array $job, int $number, array &$seen ): \Generator {
		foreach ( self::get( $job['id'], 'rows', $number ) as $row => $cells ) {
			if ( 'ics' === $job['format'] ) {
				$reads = IcsEvents::read( $cells );
			} else {
				$reads = array(
					CsvEvents::read( $cells, $job['map'], $job['order'] ) + array(
						'row'      => (int) $row,
						'changes'  => array(),
						'floating' => '',
					),
				);
			}
			foreach ( $reads as $read ) {
				yield self::accept( $job, $read, $seen );
			}
		}
	}

	/**
	 * Lets add-ons change an event, and refuses a second one with the same identity.
	 *
	 * @param array<string, mixed> $job  Job.
	 * @param array<string, mixed> $read Event as it was read.
	 * @param array<string, int>   $seen Identity => row, added to.
	 * @return array<string, mixed>
	 */
	private static function accept( array $job, array $read, array &$seen ): array {
		if ( null === $read['event'] ) {
			return $read;
		}
		/**
		 * Filters an event read from a file, before the dry run shows it and
		 * before anything is written.
		 *
		 * @param array<string, mixed> $event Event, in the shape described in docs/extending.md.
		 * @param array{format: string, file: string, row: int} $context Where it came from.
		 */
		$event = apply_filters(
			'datelark_file_import_event',
			$read['event'],
			array(
				'format' => $job['format'],
				'file'   => $job['file'],
				'row'    => $read['row'],
			)
		);
		if ( ! is_array( $event ) ) {
			$read['error'] = __( 'Another plugin on this site left this event out.', 'datelark' );
			return $read;
		}
		$event = array_merge( $read['event'], $event );
		foreach ( array_merge( array( $event ), $event['changes'] ?? array() ) as $one ) {
			if ( '' === Meta::sanitize_datetime( $one['start'] ) || ! Meta::is_valid_range( $one['start'], $one['end'], (bool) $one['all_day'] ) ) {
				$read['error'] = __( 'Another plugin on this site gave this event a wrong date.', 'datelark' );
				return $read;
			}
		}
		$read['event'] = $event;
		$read['title'] = (string) $event['title'];

		$source = self::source( $event );
		if ( isset( $seen[ $source ] ) ) {
			if ( 'ics' === $job['format'] ) {
				/* translators: %d: line number in the file. */
				$read['error'] = sprintf( __( 'Line %d has the same event. Only that one is imported.', 'datelark' ), $seen[ $source ] );
			} elseif ( '' !== $event['id'] ) {
				/* translators: %d: row number. */
				$read['error'] = sprintf( __( 'Row %d has the same ID. Only that row is imported.', 'datelark' ), $seen[ $source ] );
			} else {
				/* translators: %d: row number. */
				$read['error'] = sprintf( __( 'Row %d has the same title and start. Only that row is imported.', 'datelark' ), $seen[ $source ] );
			}
			return $read;
		}
		$seen[ $source ] = $read['row'];
		return $read;
	}

	/**
	 * The mark that finds an event again: the file's ID, else its title and start.
	 *
	 * @param array<string, mixed> $event Event.
	 */
	private static function source( array $event ): string {
		$identity = '' !== (string) $event['id'] ? 'id|' . $event['id'] : 'start|' . self::name_key( (string) $event['title'] ) . '|' . $event['start'];
		return self::PREFIX . 'event:' . md5( $identity );
	}

	/**
	 * Looks up the copies of many events at once, with those of their changed dates.
	 *
	 * @param array<int, array<string, mixed>> $reads Events.
	 */
	private static function prime( array $reads ): void {
		$sources = array();
		foreach ( $reads as $read ) {
			foreach ( array_merge( array( $read['event'] ), $read['event']['changes'] ?? array() ) as $event ) {
				$sources[] = self::source( $event );
			}
		}
		ImportCopies::prime_posts( $sources );
	}

	/**
	 * Whether every date of an event is over.
	 *
	 * @param array<string, mixed> $event Event.
	 */
	private static function is_over( array $event ): bool {
		$zone = '' !== $event['timezone'] ? new \DateTimeZone( $event['timezone'] ) : wp_timezone();
		$now  = Clock::now();
		if ( new \DateTimeImmutable( $event['end'], $zone ) >= $now ) {
			return false;
		}
		foreach ( $event['changes'] ?? array() as $change ) {
			if ( ! self::is_over( $change ) ) {
				return false;
			}
		}
		if ( empty( $event['rrule'] ) && empty( $event['rdates'] ) ) {
			return true;
		}
		$dates = Recurrence::expand_fields(
			array(
				'start'    => $event['start'],
				'end'      => $event['end'],
				'all_day'  => (bool) $event['all_day'],
				'timezone' => $zone,
				'rrule'    => $event['rrule'],
				'rdates'   => $event['rdates'] ?? array(),
				'exdates'  => $event['exdates'] ?? array(),
				'detached' => array(),
				'stop'     => '',
			)
		);
		if ( null !== $dates['filled_until'] || ! $dates['rows'] ) {
			return false; // It goes on, or cannot be worked out here.
		}
		return end( $dates['rows'] )['end_utc'] < $now->format( Meta::DATETIME_FORMAT );
	}

	/**
	 * What writing an event would do, and to which copy.
	 *
	 * @param array<string, mixed> $event Event.
	 * @return array{action: string, copy: int, hash: string} Action: create, update, unchanged, kept, trashed or denied.
	 */
	private static function plan( array $event ): array {
		$copy   = ImportCopies::post_copy( self::source( $event ) );
		$hashed = $event;
		unset( $hashed['changes'] ); // Each has a fingerprint of its own.
		if ( isset( $hashed['venue'] ) ) {
			// The address only matters when the venue is created.
			$hashed['venue'] = $hashed['venue']['name'];
		}
		$hash   = md5( (string) wp_json_encode( $hashed ) );
		$action = 'create';
		if ( $copy ) {
			$status = get_post_status( $copy );
			if ( ! $status || 'trash' === $status ) {
				$action = 'trashed';
			} elseif ( ImportCopies::is_edited( $copy ) ) {
				$action = 'kept';
			} elseif ( ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! current_user_can( 'edit_post', $copy ) ) {
				$action = 'denied';
			} elseif ( get_post_meta( $copy, ImportCopies::HASH_META, true ) === $hash ) {
				$action = 'unchanged';
			} else {
				$action = 'update';
			}
		}
		return array(
			'action' => $action,
			'copy'   => $copy,
			'hash'   => $hash,
		);
	}

	/**
	 * Imports one chunk. A chunk that was already imported does nothing, so a
	 * request sent twice never writes twice.
	 *
	 * @param string $owner User ID, or "cli".
	 * @param string $id    Job ID.
	 * @param int    $chunk Chunk to import.
	 * @return array<string, mixed>|\WP_Error Items written, the job while it runs, and the run.
	 */
	public static function batch( string $owner, string $id, int $chunk ) {
		if ( ! ImportCopies::lock() ) {
			return ImportCopies::busy();
		}
		self::reset();
		try {
			$job = self::job( $owner );
			if ( ! $job || $job['id'] !== $id ) {
				return self::gone();
			}
			if ( ! in_array( $job['step'], array( 'checked', 'importing' ), true ) ) {
				return new \WP_Error( 'datelark_file_step', __( 'Check the file first.', 'datelark' ), array( 'status' => 409 ) );
			}
			if ( $chunk !== $job['next'] ) {
				return array(
					'items' => array(),
					'job'   => self::public_job( $owner ),
					'run'   => self::public_run( $job['run'] ),
				);
			}
			// The right to publish is checked again: the job may be hours old. The command line has no user to ask.
			$publish = $job['publish'] && ( 'cli' === $owner || self::can_publish() );
			$run     = 'checked' === $job['step'] ? self::start_run( $job ) : self::run( $job['run'] );
			if ( ! $run ) {
				return self::gone();
			}
			if ( 'checked' === $job['step'] ) {
				// Saved before the first event is written: a request that dies halfway goes on in the same run.
				$job['step'] = 'importing';
				$job['run']  = $run['id'];
				self::save_job( $job );
			}

			$events = (array) self::get( $job['id'], 'events', $chunk );
			$items  = array();
			self::prime( $events );
			wp_defer_term_counting( true );
			try {
				foreach ( $events as $read ) {
					array_push( $items, ...self::write_with_changes( $read, $publish, $run['id'] ) );
				}
			} finally {
				wp_defer_term_counting( false );
			}

			foreach ( $items as $item ) {
				$run['counts'][ $item['action'] ] = ( $run['counts'][ $item['action'] ] ?? 0 ) + 1;
				if ( in_array( $item['action'], array( 'kept', 'trashed', 'denied', 'error' ), true ) && count( $run['problems'] ) < self::MAX_PROBLEMS ) {
					$run['problems'][] = array(
						'row'    => $item['row'],
						'title'  => $item['title'],
						'reason' => implode( ' ', $item['notes'] ),
					);
				}
			}
			++$job['next'];
			$done = $job['next'] >= $job['chunks'];
			if ( $done ) {
				$run['status'] = 'done';
			}
			self::save_run( $run );
			if ( $done ) {
				self::delete_job( $owner );
			} else {
				self::save_job( $job );
			}
			return array(
				'items' => $items,
				'job'   => self::public_job( $owner ),
				'run'   => self::public_run( $run['id'] ),
			);
		} finally {
			ImportCopies::unlock();
		}
	}

	/**
	 * What the dry run says about an event and its changed dates.
	 *
	 * @param array<string, mixed> $read Event and notes.
	 * @param array<string, mixed> $job  Job, see venue_notes().
	 * @return array<int, array<string, mixed>> Report items.
	 */
	private static function preview( array $read, array &$job ): array {
		$plan  = self::plan( $read['event'] );
		$notes = self::venue_notes( $read['event'], $job );
		if ( in_array( $plan['action'], array( 'update', 'unchanged', 'kept' ), true ) ) {
			$gone  = self::gone_changes( $plan['copy'], $read );
			$notes = array_merge( $notes, self::gone_notes( $gone ) );
			if ( $gone['remove'] && 'unchanged' === $plan['action'] ) {
				$plan['action'] = 'update';
			}
		}
		$items = array( self::item( $read, $plan['action'], $notes ) );
		$parts = array();
		foreach ( $read['event']['changes'] ?? array() as $change ) {
			$next = self::plan_change( $change, $plan, $parts );
			if ( $change['later'] ) {
				$parts[ $change['day'] ] = $next['copy'];
			}
			$own     = self::read_change( $read, $change );
			$items[] = self::item( $next['why'] + $own, $next['action'], self::venue_notes( $change, $job ) );
		}
		return $items;
	}

	/**
	 * A changed date as an event of its own, for write() and item().
	 *
	 * @param array<string, mixed> $read   Series and notes.
	 * @param array<string, mixed> $change Its change.
	 * @return array<string, mixed>
	 */
	private static function read_change( array $read, array $change ): array {
		$own = $read['changes'][ $change['id'] ] ?? array(
			'row'   => $read['row'],
			'notes' => array(),
		);
		return array( 'event' => $change ) + $own;
	}

	/**
	 * What writing a changed date or a later part would do.
	 *
	 * @param array<string, mixed> $change Change.
	 * @param array<string, mixed> $series What is done with its series, from plan().
	 * @param array<string, int>   $parts  Later parts of the series: first day => event ID, or 0.
	 * @return array{action: string, copy: int, hash: string, why: array<string, mixed>} "why" replaces the notes when the reason is about the series.
	 */
	private static function plan_change( array $change, array $series, array $parts ): array {
		$plan = self::plan( $change ) + array( 'why' => array() );
		if ( $plan['copy'] || ! $series['copy'] ) {
			return $plan;
		}
		if ( in_array( $series['action'], array( 'trashed', 'denied' ), true ) ) {
			$plan['action'] = $series['action'];
			return $plan;
		}
		$owner = '' !== $change['of'] ? ( $parts[ $change['of'] ] ?? 0 ) : $series['copy'];
		if ( ! $owner ) {
			return $plan;
		}
		$there = Continuation::statuses( true );
		$group = Continuation::group_of( $series['copy'] );
		if ( $change['later'] ? in_array( $change['day'], Continuation::parts( $group, $there ), true ) : Series::edit_on( $owner, $change['day'], $there ) ) {
			$plan['action'] = 'kept';
			$plan['why']    = self::why( __( 'You changed this date yourself, so your version stays.', 'datelark' ) );
		} elseif ( 'kept' === $series['action'] ) {
			$dates = Recurrence::expand_fields( Recurrence::saved_fields( $owner, false ), $owner )['rows'];
			$days  = array_map( static fn( $row ) => substr( $row['start_local'], 0, 10 ), $dates );
			if ( ! in_array( $change['day'], $days, true ) ) {
				$plan['action'] = 'kept';
				$plan['why']    = self::why( __( 'You edited the series, and it no longer has this date.', 'datelark' ) );
			}
		}
		return $plan;
	}

	/**
	 * A reason of its own for item(), in place of the usual one.
	 *
	 * @param string $reason Reason.
	 * @return array{why: true, notes: string[]}
	 */
	private static function why( string $reason ): array {
		return array(
			'why'   => true,
			'notes' => array( $reason ),
		);
	}

	/**
	 * Changed dates and later parts an earlier import made, which the file no longer has.
	 *
	 * @param int                  $series Series post ID.
	 * @param array<string, mixed> $read   Series as the file has it now.
	 * @return array{remove: int[], keep: int} Events nobody touched, and how many others there are.
	 */
	private static function gone_changes( int $series, array $read ): array {
		$gone = array(
			'remove' => array(),
			'keep'   => 0,
		);
		// Only a calendar file holds changes. One that was refused may still be right on the site.
		if ( ! isset( $read['event']['changes'] ) || empty( $read['whole'] ) ) {
			return $gone;
		}
		$there = Continuation::statuses( false );
		$parts = Series::series_of( $series ) ? array() : array_keys( Continuation::parts( Continuation::group_of( $series ), $there ) );
		$known = array_map( array( self::class, 'source' ), $read['event']['changes'] );
		foreach ( array_merge( $parts, Series::edits( array_merge( array( $series ), $parts ), $there ) ) as $id ) {
			$source = (string) get_post_meta( $id, ImportCopies::SOURCE_META, true );
			if ( ! str_starts_with( $source, self::PREFIX ) || in_array( $source, $known, true ) ) {
				continue;
			}
			$dates = Occurrences::next_or_last( $id );
			if ( $dates && $dates->end_utc < Clock::now()->format( Meta::DATETIME_FORMAT ) ) {
				continue; // A file may hold only a stretch of a calendar. What is over stays as it was.
			}
			if ( ImportCopies::is_untouched( $id ) && ( ( defined( 'WP_CLI' ) && WP_CLI ) || current_user_can( 'delete_post', $id ) ) ) {
				$gone['remove'][] = $id;
			} else {
				++$gone['keep'];
			}
		}
		return $gone;
	}

	/**
	 * What to say about them.
	 *
	 * @param array{remove: int[], keep: int} $gone From gone_changes().
	 * @return string[]
	 */
	private static function gone_notes( array $gone ): array {
		$notes = array();
		$count = count( $gone['remove'] );
		if ( $count ) {
			/* translators: %s: number of dates. */
			$notes[] = sprintf( _n( '%s changed date is no longer changed in the file, so its own version is removed.', '%s changed dates are no longer changed in the file, so their own versions are removed.', $count, 'datelark' ), number_format_i18n( $count ) );
		}
		if ( $gone['keep'] ) {
			/* translators: %s: number of dates. */
			$notes[] = sprintf( _n( '%s changed date is no longer changed in the file, but it was edited here, so it stays.', '%s changed dates are no longer changed in the file, but they were edited here, so they stay.', $gone['keep'], 'datelark' ), number_format_i18n( $gone['keep'] ) );
		}
		return $notes;
	}

	/**
	 * Writes an event together with its changed dates and later parts. The order
	 * is explained at the top of this file.
	 *
	 * @param array<string, mixed> $read    Event and notes from the check.
	 * @param bool                 $publish Publish new events.
	 * @param string               $run     Run ID.
	 * @return array<int, array<string, mixed>> Report items.
	 */
	private static function write_with_changes( array $read, bool $publish, string $run ): array {
		$plan    = self::plan( $read['event'] );
		$changes = $read['event']['changes'] ?? array();
		$gone    = in_array( $plan['action'], array( 'update', 'unchanged', 'kept' ), true ) ? self::gone_changes( $plan['copy'], $read ) : array(
			'remove' => array(),
			'keep'   => 0,
		);
		if ( ! $changes && ! $gone['remove'] ) {
			return array( self::write( $read, $plan, $publish, $run, array(), false, self::gone_notes( $gone ) ) );
		}
		return Continuation::together( static fn() => self::write_group( $read, $plan, $changes, $gone, $publish, $run ) );
	}

	/**
	 * The work of write_with_changes(), with the rebuilding of dates put off to its end.
	 *
	 * @param array<string, mixed>             $read    Event and notes.
	 * @param array<string, mixed>             $plan    What is done with it.
	 * @param array<int, array<string, mixed>> $changes Its changes, later parts first.
	 * @param array{remove: int[], keep: int}  $gone    Changes that are no longer in the file.
	 * @param bool                             $publish Publish new events.
	 * @param string                           $run     Run ID.
	 * @return array<int, array<string, mixed>> Report items.
	 */
	private static function write_group( array $read, array $plan, array $changes, array $gone, bool $publish, string $run ): array {
		$series = $plan['copy'];
		$notes  = self::gone_notes( $gone );
		$first  = 'create' === $plan['action'] || ( 'update' === $plan['action'] && get_post_meta( $series, ImportCopies::WAITING_META, true ) );
		$shown  = $publish && ! $read['event']['private'];
		$item   = array();
		if ( $first ) {
			$item   = self::write( $read, $plan, $publish, $run, array(), true );
			$series = $item['id'];
		} elseif ( $series ) {
			$shown = 'publish' === get_post_status( $series ) && ! $read['event']['private'];
			if ( in_array( $plan['action'], array( 'update', 'unchanged' ), true ) ) {
				delete_post_meta( $series, ImportCopies::HASH_META );
			}
		}

		$items = array();
		$parts = array();
		foreach ( $changes as $change ) {
			$own = self::read_change( $read, $change );
			if ( ! $series ) {
				$items[] = self::item( $own, 'error', array( __( 'Its series could not be saved.', 'datelark' ) ) );
				continue;
			}
			$next  = self::plan_change( $change, array( 'copy' => $series ) + $plan, $parts );
			$owner = '' !== $change['of'] ? ( $parts[ $change['of'] ] ?? 0 ) : $series;
			$links = $change['later'] ? array(
				Continuation::GROUP_META => Continuation::group_of( $series ),
				Continuation::FROM_META  => $change['day'],
			) : array(
				Series::SERIES_ID_META   => $owner,
				Series::SERIES_DATE_META => $change['day'],
			);
			if ( ! $owner && ! $next['copy'] ) {
				$items[] = self::item( $own, 'error', array( __( 'The later dates it belongs to could not be saved.', 'datelark' ) ) );
				continue;
			}
			if ( $owner && 'unchanged' === $next['action'] && ! self::is_linked( $next['copy'], $links ) ) {
				$next['action'] = 'update'; // Its series was deleted and comes back now.
			}
			if ( $first && $owner && 'kept' === $next['action'] && $next['copy'] ) {
				// The same, for one the site owner edited: it gets its link back and nothing else.
				foreach ( $links as $key => $value ) {
					update_post_meta( $next['copy'], $key, $value );
				}
			}
			// A draft that only waits for its series is shown along with it, also the first time.
			$now    = $shown && ! $first;
			$waits  = ! $now && ( ! $change['private'] || $read['event']['private'] );
			$links += $waits ? array( ImportCopies::WAITING_META => '1' ) : array();
			$done   = self::write( $next['why'] + $own, $next, $now, $run, $owner ? $links : array() );
			if ( $change['later'] ) {
				$parts[ $change['day'] ] = $done['id'];
			}
			$items[] = $done;
		}

		if ( $first && $series ) {
			if ( $shown ) {
				ImportCopies::publish( $series );
			}
			delete_post_meta( $series, ImportCopies::WAITING_META );
			self::complete( $series, $read['event'], $plan, $run );
		} elseif ( ! $first ) {
			array_map( static fn( $id ) => wp_delete_post( $id, true ), $gone['remove'] );
			$item = self::write( $read, $plan, $publish, $run, array(), false, $notes );
			if ( 'unchanged' === $plan['action'] ) {
				update_post_meta( $series, ImportCopies::HASH_META, $plan['hash'] );
				$item['action'] = $gone['remove'] ? 'update' : $item['action'];
			}
		}
		if ( $series ) {
			if ( 'publish' === get_post_status( $series ) ) {
				self::show_waiting( $series );
			}
			// Also after a batch that was cut off before it came to this.
			Continuation::rebuild_group( Continuation::group_of( $series ) );
		}
		return array_merge( array( $item ), $items );
	}

	/**
	 * Whether a changed date still has its link to the series.
	 *
	 * @param int                  $id    Event ID.
	 * @param array<string, mixed> $links Meta it should have.
	 */
	private static function is_linked( int $id, array $links ): bool {
		foreach ( $links as $key => $value ) {
			if ( (string) get_post_meta( $id, $key, true ) !== (string) $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Writes one event.
	 *
	 * @param array<string, mixed> $read    Event and notes from the check.
	 * @param array<string, mixed> $plan    What to do, from plan().
	 * @param bool                 $publish Publish new events.
	 * @param string               $run     Run ID.
	 * @param array<string, mixed> $links   Meta that ties a changed date to its series.
	 * @param bool                 $hold    Keep it a draft, without its fingerprint: write_group() finishes it.
	 * @param string[]             $notes   More notes for the report.
	 * @return array<string, mixed> Report item.
	 */
	private static function write( array $read, array $plan, bool $publish, string $run, array $links = array(), bool $hold = false, array $notes = array() ): array {
		$event = $read['event'];
		$copy  = $plan['copy'];
		if ( in_array( $plan['action'], array( 'update', 'unchanged' ), true ) && get_post_meta( $copy, ImportCopies::RUN_META, true ) === $run ) {
			// Added by this very import, in a batch that was cut off and is sent again.
			$read['again'] = true;
		}
		if ( ! in_array( $plan['action'], array( 'create', 'update' ), true ) ) {
			return self::item( $read, $plan['action'], $notes, $copy );
		}

		$source  = self::source( $event );
		$public  = $publish && ! $event['private'];
		$postarr = array(
			'post_type'  => PostTypes::EVENT,
			'post_title' => $event['title'],
			'meta_input' => $links,
		);
		if ( $hold && $public ) {
			$postarr['meta_input'][ ImportCopies::WAITING_META ] = '1';
		}
		if ( isset( $event['description'] ) ) {
			$postarr['post_content'] = $event['description'];
		}
		if ( isset( $event['excerpt'] ) ) {
			$postarr['post_excerpt'] = $event['excerpt'];
		}
		foreach ( self::META as $field => $key ) {
			if ( isset( $event[ $field ] ) ) {
				$postarr['meta_input'][ $key ] = $event[ $field ];
			}
		}

		if ( $copy ) {
			// An event keeps the status it has, but one that became private is no longer shown.
			$waiting = (bool) get_post_meta( $copy, ImportCopies::WAITING_META, true );
			$public  = ( $waiting ? $publish : 'draft' !== get_post_status( $copy ) ) && ! $event['private'];
			if ( ! $public || $hold ) {
				$postarr['post_status'] = 'draft';
			} elseif ( $waiting ) {
				$postarr['post_status'] = 'publish';
				delete_post_meta( $copy, ImportCopies::WAITING_META );
			}
			if ( $public || ! $waiting ) {
				// A draft the site owner made stays one when its series is shown.
				unset( $postarr['meta_input'][ ImportCopies::WAITING_META ] );
			}
			// What the file does not hold stays as it is.
			foreach ( array_keys( Meta::event_fields() ) as $key ) {
				if ( ! isset( $postarr['meta_input'][ $key ] ) && metadata_exists( 'post', $copy, $key ) ) {
					$postarr['meta_input'][ $key ] = get_post_meta( $copy, $key, true );
				}
			}
		} else {
			$postarr['post_status']                             = $public && ! $hold ? 'publish' : 'draft';
			$postarr['post_author']                             = get_current_user_id();
			$postarr['meta_input'][ ImportCopies::SOURCE_META ] = $source;
			$postarr['meta_input'][ ImportCopies::RUN_META ]    = $run;
		}
		if ( isset( $event['venue'] ) ) {
			$postarr['meta_input']['_datelark_venue_id'] = self::contact( PostTypes::VENUE, $event['venue'], $public, $run );
		}
		if ( isset( $event['organizers'] ) ) {
			$postarr['meta_input']['_datelark_organizer_ids'] = array();
			foreach ( $event['organizers'] as $name ) {
				$postarr['meta_input']['_datelark_organizer_ids'][] = self::contact( PostTypes::ORGANIZER, array( 'name' => $name ), $public, $run );
			}
		}

		$saved = ImportCopies::save( $copy, $postarr );
		if ( is_wp_error( $saved ) || ! $saved ) {
			return self::item( $read, 'error', array( is_wp_error( $saved ) ? $saved->get_error_message() : __( 'WordPress could not save the event.', 'datelark' ) ) );
		}
		ImportCopies::remember( $source, $saved );
		if ( isset( $event['categories'] ) ) {
			wp_set_object_terms( $saved, self::terms( $event['categories'], PostTypes::CATEGORY, 'category', $run ), PostTypes::CATEGORY );
		}
		if ( isset( $event['tags'] ) ) {
			wp_set_object_terms( $saved, self::terms( $event['tags'], 'post_tag', 'tag', $run ), 'post_tag' );
		}
		if ( ! $hold ) {
			self::complete( $saved, $event, $plan, $run );
		}
		return self::item( $read, $plan['action'], $notes, $saved );
	}

	/**
	 * Marks an event as fully written and tells add-ons.
	 *
	 * @param int                  $saved Event ID.
	 * @param array<string, mixed> $event Event as it was read.
	 * @param array<string, mixed> $plan  What was done.
	 * @param string               $run   Run ID.
	 */
	private static function complete( int $saved, array $event, array $plan, string $run ): void {
		ImportCopies::finish( $saved, $plan['hash'] );

		/**
		 * Fires after an event from a file was created, or an earlier import of
		 * it brought up to date, with its dates and terms.
		 * Meta added here does not count as an edit by the site owner.
		 *
		 * @param int                  $saved  Datelark event ID.
		 * @param array<string, mixed> $event  Event as it was read from the file.
		 * @param string               $action "create" or "update".
		 * @param string               $run    ID of the import.
		 */
		do_action( 'datelark_file_imported_event', $saved, $event, $plan['action'], $run );
	}

	/**
	 * One line of the dry run or the report.
	 *
	 * @param array<string, mixed> $read   Event, its row and notes from the check.
	 * @param string               $action What happens or happened.
	 * @param string[]             $notes  More notes.
	 * @param int                  $id     Event ID, once written.
	 * @return array<string, mixed>
	 */
	private static function item( array $read, string $action, array $notes = array(), int $id = 0 ): array {
		$event = $read['event'];
		if ( 'kept' === $action && empty( $read['why'] ) ) {
			$notes[] = __( 'You edited this event since it was imported, so your version stays.', 'datelark' );
		} elseif ( 'denied' === $action ) {
			$notes[] = __( 'You may not edit this event, so it stays as it is.', 'datelark' );
		} elseif ( 'trashed' === $action ) {
			$notes[] = __( 'You moved this event to the Trash, so it was left there.', 'datelark' );
		}
		return array(
			'row'    => $read['row'],
			'title'  => $event['title'],
			'when'   => self::when( $event ),
			'action' => empty( $read['again'] ) ? $action : 'create',
			'draft'  => (bool) $event['private'],
			'notes'  => array_merge( $read['notes'], $notes ),
			'id'     => $id,
			'edit'   => $id ? (string) get_edit_post_link( $id, 'raw' ) : '',
		);
	}

	/**
	 * An event's start for the report. The month is a name, so day and month cannot be mixed up.
	 *
	 * @param array<string, mixed> $event Event.
	 */
	private static function when( array $event ): string {
		/* translators: date format with the month as a name, see https://www.php.net/manual/datetime.format.php. */
		$date = mysql2date( __( 'j M Y', 'datelark' ), $event['start'] );
		if ( $event['all_day'] ) {
			/* translators: %s: date. */
			return sprintf( __( '%s, all day', 'datelark' ), $date );
		}
		$when = $date . ', ' . mysql2date( (string) get_option( 'time_format' ), $event['start'] );
		return '' !== $event['timezone'] && wp_timezone_string() !== $event['timezone'] ? $when . ' (' . $event['timezone'] . ')' : $when;
	}

	/**
	 * A warning when a row's venue shares its name with a venue at another address.
	 *
	 * @param array<string, mixed> $event Event.
	 * @param array<string, mixed> $job   Job; holds the new venues of this file, added to.
	 * @return string[]
	 */
	private static function venue_notes( array $event, array &$job ): array {
		$venue = $event['venue'] ?? array( 'name' => '' );
		$name  = $venue['name'];
		unset( $venue['name'] );
		if ( '' === $name || '' === implode( '', $venue ) ) {
			return array();
		}
		$id  = self::find( PostTypes::VENUE, $name );
		$key = md5( self::name_key( $name ) );
		if ( ! $id && ! isset( $job['venues'][ $key ] ) ) {
			$job['venues'][ $key ] = $venue;
			return array();
		}
		foreach ( $venue as $part => $text ) {
			$there = $id ? (string) get_post_meta( $id, '_datelark_' . $part, true ) : $job['venues'][ $key ][ $part ];
			if ( '' !== $text && self::name_key( $there ) !== self::name_key( $text ) ) {
				/* translators: %s: venue name. */
				return array( sprintf( __( 'There is already a venue named "%s" with another address. That venue is used, and its address stays as it is.', 'datelark' ), $name ) );
			}
		}
		return array();
	}

	/**
	 * The venue or organizer with a name, created when there is none.
	 *
	 * @param string                $type   Post type.
	 * @param array<string, string> $fields Name, and for a venue its address parts.
	 * @param bool                  $shown  Whether the event that uses it is shown.
	 * @param string                $run    Run ID.
	 * @return int ID, or 0 without a name.
	 */
	private static function contact( string $type, array $fields, bool $shown, string $run ): int {
		$name = $fields['name'];
		unset( $fields['name'] );
		if ( '' === $name ) {
			return 0;
		}
		$id = self::find( $type, $name );
		if ( $id ) {
			return $id;
		}

		$meta = array(
			ImportCopies::SOURCE_META => self::PREFIX . ( PostTypes::VENUE === $type ? 'venue:' : 'organizer:' ) . md5( self::name_key( $name ) ),
			ImportCopies::RUN_META    => $run,
		);
		foreach ( array_filter( $fields, 'strlen' ) as $part => $text ) {
			$meta[ '_datelark_' . $part ] = $text;
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'   => $type,
					'post_status' => $shown ? 'publish' : 'draft',
					'post_title'  => $name,
					'post_author' => get_current_user_id(),
					'meta_input'  => $meta,
				)
			)
		);
		if ( $id ) {
			ImportCopies::finish( $id, '' );
			self::$found[ $type . '|' . self::name_key( $name ) ] = $id;
		}
		return $id;
	}

	/**
	 * Publishes an event's venue and organizers together with it. They are made
	 * as drafts for a draft event, so the place of a private one is not shown.
	 * Only ones an import from a file made and nobody edited since.
	 *
	 * @param string   $status New status.
	 * @param string   $old    Status before.
	 * @param \WP_Post $post   Post.
	 */
	public static function show_contacts( string $status, string $old, \WP_Post $post ): void {
		if ( 'publish' !== $status || PostTypes::EVENT !== $post->post_type ) {
			return;
		}
		$ids = array_merge( array( get_post_meta( $post->ID, '_datelark_venue_id', true ) ), (array) get_post_meta( $post->ID, '_datelark_organizer_ids', true ) );
		foreach ( array_filter( array_map( 'intval', $ids ) ) as $id ) {
			if ( 'draft' === get_post_status( $id ) && str_starts_with( (string) get_post_meta( $id, ImportCopies::SOURCE_META, true ), self::PREFIX ) && ! ImportCopies::is_edited( $id ) ) {
				ImportCopies::publish( $id );
				ImportCopies::finish( $id, '' );
			}
		}
	}

	/**
	 * Publishes the changed dates and later parts that were only waiting for
	 * their series. Without them the series would show the old dates.
	 *
	 * @param string   $status New status.
	 * @param string   $old    Status before.
	 * @param \WP_Post $post   Post.
	 */
	public static function show_changes( string $status, string $old, \WP_Post $post ): void {
		if ( 'publish' !== $status || 'publish' === $old || PostTypes::EVENT !== $post->post_type || Series::series_of( $post->ID ) || ! get_post_meta( $post->ID, ImportCopies::SOURCE_META, true ) ) {
			return;
		}
		delete_post_meta( $post->ID, ImportCopies::WAITING_META );
		self::show_waiting( $post->ID );
	}

	/**
	 * Publishes what waits for a series, unless a person edited it.
	 *
	 * @param int $series Series post ID.
	 */
	private static function show_waiting( int $series ): void {
		$changes = array_merge( array_keys( Continuation::parts( $series, array( 'draft' ) ) ), Series::edits( $series, array( 'draft' ) ) );
		$changes = array_filter( $changes, static fn( $id ) => get_post_meta( $id, ImportCopies::WAITING_META, true ) && ! ImportCopies::is_edited( $id ) );
		if ( $changes ) {
			Continuation::together(
				static function () use ( $changes ): void {
					foreach ( $changes as $id ) {
						delete_post_meta( $id, ImportCopies::WAITING_META );
						ImportCopies::publish( $id );
					}
				}
			);
		}
	}

	/**
	 * A venue or organizer by name, whatever its letter case, or 0.
	 *
	 * @param string $type Post type.
	 * @param string $name Name.
	 */
	private static function find( string $type, string $name ): int {
		$key = $type . '|' . self::name_key( $name );
		if ( isset( self::$found[ $key ] ) ) {
			return self::$found[ $key ];
		}
		global $wpdb;
		// WordPress saves "&" as "&amp;" for users who may not write any HTML.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- import only.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish', 'draft', 'pending', 'private', 'future') AND post_title IN (%s, %s) ORDER BY ID ASC", $type, $name, esc_html( $name ) ) );
		$id   = 0;
		foreach ( $rows as $row ) {
			// The database also matches letters with other accents.
			if ( self::name_key( $row->post_title ) === self::name_key( $name ) ) {
				$id = (int) $row->ID;
				break;
			}
		}
		self::$found[ $key ] = $id;
		return $id;
	}

	/**
	 * Term IDs for names, created when missing.
	 *
	 * @param string[] $names    Names.
	 * @param string   $taxonomy Taxonomy.
	 * @param string   $type     Word for the source mark.
	 * @param string   $run      Run ID.
	 * @return int[]
	 */
	private static function terms( array $names, string $taxonomy, string $type, string $run ): array {
		$ids = array();
		foreach ( $names as $name ) {
			$term = get_term_by( 'name', $name, $taxonomy );
			if ( $term ) {
				$ids[] = (int) $term->term_id;
				continue;
			}
			$new = wp_insert_term( wp_slash( $name ), $taxonomy );
			if ( is_wp_error( $new ) ) {
				// Another name with the same address, such as one letter with an accent.
				$existing = (int) $new->get_error_data( 'term_exists' );
				if ( $existing ) {
					$ids[] = $existing;
				}
				continue;
			}
			$ids[] = (int) $new['term_id'];
			add_term_meta( (int) $new['term_id'], ImportCopies::SOURCE_META, self::PREFIX . $type . ':' . md5( self::name_key( $name ) ), true );
			add_term_meta( (int) $new['term_id'], ImportCopies::RUN_META, $run, true );
		}
		return $ids;
	}

	/**
	 * A name for comparing: lower case, no HTML entities.
	 *
	 * @param string $name Name.
	 */
	private static function name_key( string $name ): string {
		$name = trim( html_entity_decode( $name, ENT_QUOTES, 'UTF-8' ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	/**
	 * One undo batch of one past import.
	 *
	 * @param string $id          Run ID.
	 * @param bool   $also_edited Also delete events edited or commented on since.
	 * @return array<string, mixed>|\WP_Error The run after the batch.
	 */
	public static function undo( string $id, bool $also_edited = false ) {
		if ( ! ImportCopies::lock() ) {
			return ImportCopies::busy();
		}
		self::reset();
		try {
			$run = self::run( $id );
			if ( ! $run ) {
				return new \WP_Error( 'datelark_import_none', __( 'There is no import to undo.', 'datelark' ), array( 'status' => 404 ) );
			}
			if ( 'undoing' !== $run['status'] ) {
				// An import that has not finished must not go on after this.
				foreach ( self::jobs() as $job ) {
					if ( $job['run'] === $id ) {
						self::delete_job( $job['owner'] );
					}
				}
				$run['status'] = 'undoing';
				$run['undo']   = ImportCopies::undo_start( self::UNDO_PHASES[0], self::PREFIX, $id );
			}
			// Small groups share a request; a full batch gets one of its own.
			$before = $run['undo']['removed'] + count( $run['undo']['kept'] );
			do {
				$run['undo'] = Continuation::together( static fn() => ImportCopies::undo_step( $run['undo'], $also_edited, self::UNDO_PHASES, self::PREFIX, $id ) );
				$handled     = $run['undo']['removed'] + count( $run['undo']['kept'] ) - $before;
			} while ( '' !== $run['undo']['phase'] && $handled < ImportCopies::BATCH );
			if ( '' === $run['undo']['phase'] ) {
				$run['status']           = 'undone';
				$run['undo']['kept_all'] = count( $run['undo']['kept'] );
				$run['undo']['kept']     = array_slice( $run['undo']['kept'], 0, self::MAX_PROBLEMS );
			}
			self::save_run( $run );
			return self::public_run( $id );
		} finally {
			ImportCopies::unlock();
		}
	}

	/**
	 * Drops the uploaded file before or during the import. What was imported stays.
	 *
	 * @param string $owner User ID, or "cli".
	 * @return true|\WP_Error
	 */
	public static function cancel( string $owner ) {
		if ( ! ImportCopies::lock() ) {
			return ImportCopies::busy();
		}
		try {
			self::drop( $owner );
			return true;
		} finally {
			ImportCopies::unlock();
		}
	}

	/**
	 * Deletes an owner's job and marks its import as stopped. Needs the lock.
	 *
	 * @param string $owner User ID, or "cli".
	 */
	private static function drop( string $owner ): void {
		$job = self::job( $owner );
		if ( $job && '' !== $job['run'] ) {
			$run = self::run( $job['run'] );
			if ( $run && 'running' === $run['status'] ) {
				$run['status'] = 'stopped';
				self::save_run( $run );
			}
		}
		self::delete_job( $owner );
	}

	/**
	 * The owner's job for the screen, or null.
	 *
	 * @param string $owner User ID, or "cli".
	 * @return array<string, mixed>|null
	 */
	public static function public_job( string $owner ): ?array {
		$job = self::job( $owner );
		if ( ! $job ) {
			return null;
		}
		return array_intersect_key(
			$job,
			array_flip( array( 'id', 'file', 'format', 'floating', 'encoding', 'headers', 'sample', 'rows', 'map', 'step', 'order', 'publish', 'include_past', 'next', 'chunks', 'events', 'past', 'refused', 'refused_all', 'run' ) )
		);
	}

	/**
	 * Past imports for the screen, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function public_runs(): array {
		return array_map( array( self::class, 'describe_run' ), self::log() );
	}

	/**
	 * One past import for the screen, or null.
	 *
	 * @param string $id Run ID.
	 * @return array<string, mixed>|null
	 */
	public static function public_run( string $id ): ?array {
		$run = self::run( $id );
		return $run ? self::describe_run( $run ) : null;
	}

	/**
	 * A run with its date and user in words.
	 *
	 * @param array<string, mixed> $run Run.
	 * @return array<string, mixed>
	 */
	private static function describe_run( array $run ): array {
		$user        = $run['user'] ? get_userdata( (int) $run['user'] ) : false;
		$run['user'] = $user ? $user->display_name : '';
		$run['date'] = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $run['time'] );
		return $run;
	}

	/**
	 * Deletes files nobody touched for a day, and rows left without a job.
	 *
	 * @param bool $all Delete every job, however new.
	 */
	public static function clean_up( bool $all = false ): void {
		global $wpdb;
		$live = array();
		foreach ( self::jobs() as $job ) {
			if ( $all || $job['touched'] < time() - self::JOB_LIFE ) {
				self::cancel( $job['owner'] );
			} else {
				$live[] = $job['id'];
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- daily job.
		$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::TEMP_PREFIX ) . '%' ) );
		foreach ( $names as $name ) {
			$id = strtok( substr( $name, strlen( self::TEMP_PREFIX ) ), '_' );
			if ( ! in_array( $id, $live, true ) ) {
				delete_option( $name );
			}
		}
	}

	/**
	 * Every job.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function jobs(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- daily job and undo only.
		$names = (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::JOB_PREFIX ) . '%' ) );
		return array_values( array_filter( array_map( 'get_option', $names ), 'is_array' ) );
	}

	/**
	 * An owner's job, or null.
	 *
	 * @param string $owner User ID, or "cli".
	 * @return array<string, mixed>|null
	 */
	private static function job( string $owner ): ?array {
		$job = get_option( self::JOB_PREFIX . $owner );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Saves a job.
	 *
	 * @param array<string, mixed> $job Job.
	 */
	private static function save_job( array $job ): void {
		$job['touched'] = time();
		update_option( self::JOB_PREFIX . $job['owner'], $job, false );
	}

	/**
	 * Deletes an owner's job with everything stored for it.
	 *
	 * @param string $owner User ID, or "cli".
	 */
	private static function delete_job( string $owner ): void {
		$job = self::job( $owner );
		if ( $job ) {
			self::delete_temp( $job['id'], (int) $job['chunks'] );
			delete_option( self::JOB_PREFIX . $owner );
		}
	}

	/**
	 * Deletes the stored chunks of a job.
	 *
	 * @param string $id     Job ID.
	 * @param int    $chunks Number of chunks.
	 */
	private static function delete_temp( string $id, int $chunks ): void {
		for ( $number = 0; $number < $chunks; $number++ ) {
			foreach ( array( 'rows', 'events' ) as $kind ) {
				delete_option( self::TEMP_PREFIX . "{$id}_{$kind}_{$number}" );
			}
		}
		delete_option( self::TEMP_PREFIX . $id . '_seen_0' );
	}

	/**
	 * Stores a chunk.
	 *
	 * @param string       $id     Job ID.
	 * @param string       $kind   "rows", "events" or "seen".
	 * @param int          $number Chunk number.
	 * @param array<mixed> $data   Data.
	 * @return bool Whether it is stored.
	 */
	private static function put( string $id, string $kind, int $number, array $data ): bool {
		$name = self::TEMP_PREFIX . "{$id}_{$kind}_{$number}";
		$json = wp_json_encode( $data );
		// update_option() also says false when nothing changed.
		return false !== $json && ( update_option( $name, $json, false ) || get_option( $name ) === $json );
	}

	/**
	 * Reads a chunk.
	 *
	 * @param string $id     Job ID.
	 * @param string $kind   "rows", "events" or "seen".
	 * @param int    $number Chunk number.
	 * @return array<mixed>
	 */
	private static function get( string $id, string $kind, int $number ): array {
		$data = json_decode( (string) get_option( self::TEMP_PREFIX . "{$id}_{$kind}_{$number}", '[]' ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Adds a run to the log.
	 *
	 * @param array<string, mixed> $job Job.
	 * @return array<string, mixed> Run.
	 */
	private static function start_run( array $job ): array {
		$run = array(
			'id'          => 'file-' . gmdate( 'YmdHis' ) . '-' . strtolower( wp_generate_password( 6, false ) ),
			'file'        => $job['file'],
			'format'      => $job['format'],
			'user'        => get_current_user_id(),
			'time'        => time(),
			'status'      => 'running',
			'total'       => $job['events'],
			'past'        => $job['past'],
			'refused_all' => $job['refused_all'],
			'refused'     => $job['refused'],
			'counts'      => array(),
			'problems'    => array(),
			'undo'        => null,
		);
		self::save_run( $run );
		return $run;
	}

	/**
	 * The log, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function log(): array {
		return array_values( array_filter( (array) get_option( self::LOG_OPTION, array() ), 'is_array' ) );
	}

	/**
	 * One run, or null.
	 *
	 * @param string $id Run ID.
	 * @return array<string, mixed>|null
	 */
	private static function run( string $id ): ?array {
		foreach ( self::log() as $run ) {
			if ( $run['id'] === $id ) {
				return $run;
			}
		}
		return null;
	}

	/**
	 * Saves a run, new ones first, and forgets the oldest.
	 *
	 * @param array<string, mixed> $run Run.
	 */
	private static function save_run( array $run ): void {
		$log = self::log();
		$at  = array_search( $run['id'], array_column( $log, 'id' ), true );
		if ( false === $at ) {
			array_unshift( $log, $run );
		} else {
			$log[ $at ] = $run;
		}
		update_option( self::LOG_OPTION, array_slice( $log, 0, self::MAX_RUNS ), false );
	}

	/**
	 * Forgets what was found in an earlier batch of the same request.
	 */
	private static function reset(): void {
		ImportCopies::reset();
		self::$found = array();
	}

	/**
	 * The error for a job that is no longer there.
	 */
	private static function gone(): \WP_Error {
		return new \WP_Error( 'datelark_file_gone', __( 'This file is no longer here. Files are deleted after a day. Choose it again.', 'datelark' ), array( 'status' => 410 ) );
	}
}
