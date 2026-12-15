/**
 * Repeat rules for the event editor: read and write the iCalendar rule text
 * (RRULE) the engine stores, turn it into simple form fields and back, and
 * describe it in plain, translated words.
 *
 * The checks in parseRule() match includes/RuleParser.php exactly; both are
 * tested against tests/fixtures/rules.json, so the editor never writes a rule
 * the server would refuse.
 *
 * Start dates are stored local wall time ("Y-m-d H:i:s"), so all date maths
 * here uses plain calendar numbers through Date.UTC and never shifts time zones.
 */
import { __, _n, _x, sprintf } from '@wordpress/i18n';
import { dateI18n, getSettings } from '@wordpress/date';

export const FREQUENCIES = [ 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ];
export const MAX_INTERVAL = 99;
export const MAX_COUNT = 1000;

/**
 * Week day codes in JavaScript's getUTCDay() order (0 = Sunday).
 */
// Most days each month can have; February counts 29 for leap years.
const DAYS_IN_MONTH = [ 31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 ];

export const DAY_CODES = [ 'SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA' ];

/**
 * Week day codes in the order the engine writes them back (Monday first).
 */
const DAY_ORDER = [ 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU' ];

/**
 * Parts in the order they are written back, as RuleParser::ORDER.
 */
const ORDER = [
	'FREQ',
	'INTERVAL',
	'BYMONTH',
	'BYMONTHDAY',
	'BYDAY',
	'BYSETPOS',
	'WKST',
	'COUNT',
	'UNTIL',
];

const isIntIn = ( value, min, max ) =>
	/^\d{1,4}$/.test( value ) &&
	Number( value ) >= min &&
	Number( value ) <= max;

const isSignedIn = ( value, max ) => {
	if ( ! /^[+-]?\d{1,2}$/.test( value ) ) {
		return false;
	}
	const n = Math.abs( Number( value ) );
	return n >= 1 && n <= max;
};

const all = ( value, check ) => value.split( ',' ).every( check );

const isRealDate = ( year, month, day ) => {
	const date = new Date( Date.UTC( year, month - 1, day ) );
	return (
		date.getUTCFullYear() === year &&
		date.getUTCMonth() === month - 1 &&
		date.getUTCDate() === day
	);
};

/**
 * Whether an UNTIL value is a date (20270630) or a UTC time (20270630T225959Z).
 *
 * @param {string} until UNTIL value.
 * @return {boolean} True when valid.
 */
function validUntil( until ) {
	const m = /^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})Z)?$/.exec(
		until
	);
	if (
		! m ||
		! isRealDate( Number( m[ 1 ] ), Number( m[ 2 ] ), Number( m[ 3 ] ) )
	) {
		return false;
	}
	return (
		m[ 4 ] === undefined ||
		( Number( m[ 4 ] ) <= 23 &&
			Number( m[ 5 ] ) <= 59 &&
			Number( m[ 6 ] ) <= 59 )
	);
}

/**
 * Whether BYDAY is valid: week days, with a position only for monthly and yearly rules.
 *
 * @param {string} value BYDAY value.
 * @param {string} freq  FREQ value.
 * @return {boolean} True when valid.
 */
function validByday( value, freq ) {
	return value.split( ',' ).every( ( day ) => {
		const m = /^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/.exec( day );
		if ( ! m ) {
			return false;
		}
		if ( m[ 1 ] !== undefined ) {
			return (
				[ 'MONTHLY', 'YEARLY' ].includes( freq ) &&
				isSignedIn( m[ 1 ], 5 )
			);
		}
		return true;
	} );
}

/**
 * Splits and checks a rule, as RuleParser::parse() does.
 *
 * @param {string} rule Rule text, e.g. FREQ=MONTHLY;BYDAY=-1FR.
 * @return {Object|null} Parts keyed by name, in write order; null when refused.
 */
export function parseRule( rule ) {
	let text = String( rule || '' )
		.toUpperCase()
		.trim()
		.replace( /^RRULE:/, '' );
	if ( text === '' ) {
		return null;
	}
	text = text.replace( /;+$/, '' );

	const parts = {};
	for ( const pair of text.split( ';' ) ) {
		const bits = pair.split( '=' );
		if (
			bits.length !== 2 ||
			bits[ 1 ] === '' ||
			bits[ 0 ] in parts ||
			! ORDER.includes( bits[ 0 ] )
		) {
			return null;
		}
		parts[ bits[ 0 ] ] = bits[ 1 ];
	}

	const { FREQ, INTERVAL, COUNT, UNTIL, WKST, BYMONTH, BYMONTHDAY } = parts;
	const checks = [
		FREQUENCIES.includes( FREQ ),
		! ( COUNT !== undefined && UNTIL !== undefined ),
		INTERVAL === undefined || isIntIn( INTERVAL, 1, MAX_INTERVAL ),
		COUNT === undefined || isIntIn( COUNT, 1, MAX_COUNT ),
		UNTIL === undefined || validUntil( UNTIL ),
		WKST === undefined || DAY_ORDER.includes( WKST ),
		BYMONTH === undefined || all( BYMONTH, ( v ) => isIntIn( v, 1, 12 ) ),
		BYMONTHDAY === undefined ||
			( FREQ !== 'WEEKLY' &&
				all( BYMONTHDAY, ( v ) => isSignedIn( v, 31 ) ) ),
		parts.BYDAY === undefined || validByday( parts.BYDAY, FREQ ),
		parts.BYSETPOS === undefined ||
			( ( parts.BYDAY !== undefined ||
				BYMONTHDAY !== undefined ||
				BYMONTH !== undefined ) &&
				all( parts.BYSETPOS, ( v ) => isSignedIn( v, 5 ) ) ),
	];
	if ( checks.includes( false ) ) {
		return null;
	}

	const ordered = {};
	for ( const key of ORDER ) {
		if ( key in parts ) {
			ordered[ key ] = parts[ key ];
		}
	}
	return ordered;
}

/**
 * Writes parts back as rule text, in the engine's order.
 *
 * @param {Object} parts Parts keyed by name.
 * @return {string} Rule text.
 */
export function writeRule( parts ) {
	return ORDER.filter( ( key ) => parts[ key ] !== undefined )
		.map( ( key ) => `${ key }=${ parts[ key ] }` )
		.join( ';' );
}

/**
 * The tidy form of a rule, or '' when it is refused, as RuleParser::normalize().
 *
 * @param {string} rule Rule text.
 * @return {string} Tidy rule.
 */
export function normalizeRule( rule ) {
	const parts = parseRule( rule );
	return parts ? writeRule( parts ) : '';
}

/**
 * Calendar facts about a stored start ("Y-m-d H:i:s").
 *
 * @param {string} start Local start.
 * @return {Object|null} year, month, day, weekday (0 = Sunday), code, nth, isLastWeek, isLastDay, daysInMonth.
 */
export function startInfo( start ) {
	const m = /^(\d{4})-(\d{2})-(\d{2})/.exec( String( start || '' ) );
	if ( ! m ) {
		return null;
	}
	const [ year, month, day ] = m.slice( 1 ).map( Number );
	if ( ! isRealDate( year, month, day ) ) {
		return null;
	}
	const weekday = new Date( Date.UTC( year, month - 1, day ) ).getUTCDay();
	const daysInMonth = new Date( Date.UTC( year, month, 0 ) ).getUTCDate();
	return {
		year,
		month,
		day,
		weekday,
		code: DAY_CODES[ weekday ],
		nth: Math.ceil( day / 7 ),
		isLastWeek: day + 7 > daysInMonth,
		isLastDay: day === daysInMonth,
		daysInMonth,
	};
}

/**
 * Ways a monthly or yearly event can fall, offered for this start date.
 *
 * @param {string} start Local start.
 * @return {string[]} Some of 'day', 'nth', 'last', 'lastDay'.
 */
export function monthlyModes( start ) {
	const info = startInfo( start );
	if ( ! info ) {
		return [ 'day' ];
	}
	const modes = [ 'day' ];
	if ( info.nth <= 4 ) {
		modes.push( 'nth' );
	}
	if ( info.isLastWeek ) {
		modes.push( 'last' );
	}
	if ( info.isLastDay ) {
		modes.push( 'lastDay' );
	}
	return modes;
}

/**
 * Default form fields for a new repeat of the given frequency.
 *
 * @param {string} freq  FREQ value, or '' for no repeat.
 * @param {string} start Local start.
 * @return {Object} Fields.
 */
export function defaultFields( freq, start ) {
	const info = startInfo( start );
	return {
		freq,
		interval: 1,
		days: info ? [ info.code ] : [ 'MO' ],
		monthly: 'day',
		monthDay: info ? info.day : 1,
		month: info ? info.month : 1,
		ends: 'never',
		until: '',
		count: 10,
	};
}

/**
 * The monthly or yearly day part for a mode and start.
 *
 * @param {string} mode   'day', 'nth', 'last' or 'lastDay'.
 * @param {Object} info   startInfo().
 * @param {number} chosen Chosen day of the month for 'day': 1 to 31, or -1 for the last day.
 * @return {Object} BYMONTHDAY or BYDAY part.
 */
function dayPart( mode, info, chosen ) {
	switch ( mode ) {
		case 'nth':
			return { BYDAY: `${ Math.min( info.nth, 4 ) }${ info.code }` };
		case 'last':
			return { BYDAY: `-1${ info.code }` };
		case 'lastDay':
			return { BYMONTHDAY: '-1' };
		default:
			return { BYMONTHDAY: String( chosen || info.day ) };
	}
}

/**
 * Sorts day codes Monday first and drops duplicates.
 *
 * @param {string[]} days Day codes.
 * @return {string[]} Sorted codes.
 */
function sortDays( days ) {
	return DAY_ORDER.filter( ( code ) => days.includes( code ) );
}

/**
 * Builds rule text from form fields. Returns '' for no repeat.
 *
 * @param {Object} fields      Fields from defaultFields() or ruleToFields().
 * @param {string} start       Local start.
 * @param {number} startOfWeek Site week start (0 = Sunday), used for WKST.
 * @return {string} Rule text.
 */
export function fieldsToRule( fields, start, startOfWeek = 1 ) {
	const info = startInfo( start );
	if ( ! fields.freq || ! info ) {
		return '';
	}
	const parts = { FREQ: fields.freq };
	const interval = Number( fields.interval ) || 1;
	if ( interval !== 1 ) {
		parts.INTERVAL = String( interval );
	}
	if ( fields.freq === 'WEEKLY' ) {
		const days = sortDays( fields.days || [] );
		parts.BYDAY = days.join( ',' );
		// Which weeks count in "every 2 weeks" depends on where the week starts,
		// unless the only day is the start's own day.
		if ( interval > 1 && ( days.length > 1 || days[ 0 ] !== info.code ) ) {
			parts.WKST = DAY_CODES[ startOfWeek ] || 'MO';
		}
	}
	if ( fields.freq === 'MONTHLY' ) {
		Object.assign(
			parts,
			dayPart( fields.monthly, info, Number( fields.monthDay ) )
		);
	}
	if ( fields.freq === 'YEARLY' ) {
		parts.BYMONTH = String( Number( fields.month ) || info.month );
		Object.assign(
			parts,
			dayPart( fields.monthly, info, Number( fields.monthDay ) )
		);
	}
	if ( fields.ends === 'count' ) {
		parts.COUNT = String( Number( fields.count ) || 0 );
	}
	if ( fields.ends === 'until' && fields.until ) {
		parts.UNTIL = fields.until.replace( /-/g, '' );
	}
	return writeRule( parts );
}

/**
 * The rule with its implied parts written out, so FREQ=WEEKLY and
 * FREQ=WEEKLY;BYDAY=TU compare equal for a Tuesday start.
 *
 * @param {Object} parts Parsed parts.
 * @param {Object} info  startInfo().
 * @return {string} Rule text.
 */
function explicitRule( parts, info ) {
	const full = { ...parts };
	if ( full.FREQ === 'WEEKLY' ) {
		full.BYDAY = sortDays(
			full.BYDAY ? full.BYDAY.split( ',' ) : [ info.code ]
		).join( ',' );
	}
	const hasDay = full.BYDAY !== undefined || full.BYMONTHDAY !== undefined;
	if ( full.FREQ === 'MONTHLY' && ! hasDay ) {
		full.BYMONTHDAY = String( info.day );
	}
	if ( full.FREQ === 'YEARLY' && ! hasDay ) {
		full.BYMONTH = full.BYMONTH ?? String( info.month );
		full.BYMONTHDAY = String( info.day );
	}
	if ( full.BYDAY ) {
		full.BYDAY = full.BYDAY.replace( /^\+/, '' );
	}
	return writeRule( full );
}

/**
 * Reads a rule into form fields.
 *
 * @param {string} rule        Rule text; '' for no repeat.
 * @param {string} start       Local start.
 * @param {number} startOfWeek Site week start (0 = Sunday).
 * @return {{kind: 'none'|'simple'|'custom', fields: Object}} kind 'custom' means the fields cannot show this rule.
 */
export function ruleToFields( rule, start, startOfWeek = 1 ) {
	const parts = parseRule( rule );
	if ( ! rule || ! parts ) {
		return { kind: 'none', fields: defaultFields( '', start ) };
	}
	const info = startInfo( start );
	const fields = defaultFields( parts.FREQ, start );
	fields.interval = Number( parts.INTERVAL || 1 );
	if ( parts.FREQ === 'WEEKLY' && parts.BYDAY ) {
		fields.days = sortDays( parts.BYDAY.split( ',' ) );
	}
	if ( info && [ 'MONTHLY', 'YEARLY' ].includes( parts.FREQ ) ) {
		// The chosen day and month, when the rule names a single one.
		if ( /^(-1|[1-9]|[12]\d|3[01])$/.test( parts.BYMONTHDAY || '' ) ) {
			fields.monthDay = Number( parts.BYMONTHDAY );
		}
		if (
			parts.FREQ === 'YEARLY' &&
			/^([1-9]|1[0-2])$/.test( parts.BYMONTH || '' )
		) {
			fields.month = Number( parts.BYMONTH );
		}
		// "The last day" is the day list's last entry, not a mode of its own.
		const modes = monthlyModes( start ).filter( ( m ) => m !== 'lastDay' );
		const mode = modes.find(
			( candidate ) =>
				fieldsToRule(
					{ ...fields, monthly: candidate, ends: 'never' },
					start,
					startOfWeek
				) ===
				explicitRule(
					{ ...parts, COUNT: undefined, UNTIL: undefined },
					info
				)
		);
		fields.monthly = mode || 'day';
	}
	if ( parts.COUNT ) {
		fields.ends = 'count';
		fields.count = Number( parts.COUNT );
	}
	if ( parts.UNTIL ) {
		fields.ends = 'until';
		fields.until = parts.UNTIL.replace(
			/^(\d{4})(\d{2})(\d{2}).*$/,
			'$1-$2-$3'
		);
	}

	const simple =
		!! info &&
		( parts.UNTIL === undefined || parts.UNTIL.length === 8 ) &&
		fieldsToRule( fields, start, startOfWeek ) ===
			explicitRule( parts, info );
	return { kind: simple ? 'simple' : 'custom', fields };
}

/**
 * Keeps a simple rule in step when the start date moves: "Day 15" becomes
 * "Day 16", and a weekly rule on the old start's day alone moves to the new
 * day. Custom rules are left alone.
 *
 * @param {string} rule        Rule text.
 * @param {string} oldStart    Previous local start.
 * @param {string} newStart    New local start.
 * @param {number} startOfWeek Site week start.
 * @return {string} Rule text for the new start.
 */
export function followStart( rule, oldStart, newStart, startOfWeek = 1 ) {
	const before = startInfo( oldStart );
	const after = startInfo( newStart );
	if ( ! rule || ! before || ! after ) {
		return rule;
	}
	const { kind, fields } = ruleToFields( rule, oldStart, startOfWeek );
	if ( kind !== 'simple' ) {
		return rule;
	}
	const next = { ...fields };
	if (
		fields.freq === 'WEEKLY' &&
		fields.days.length === 1 &&
		fields.days[ 0 ] === before.code
	) {
		next.days = [ after.code ];
	}
	// A day or month that was the start's own follows it; one picked on purpose stays.
	if (
		fields.monthDay === before.day ||
		( fields.monthDay === -1 && before.isLastDay && ! after.isLastDay )
	) {
		next.monthDay = after.day;
	}
	if ( fields.month === before.month ) {
		next.month = after.month;
	}
	if ( ! monthlyModes( newStart ).includes( next.monthly ) ) {
		next.monthly = next.monthly === 'last' ? 'nth' : 'day';
		if ( ! monthlyModes( newStart ).includes( next.monthly ) ) {
			next.monthly = 'day';
		}
	}
	return fieldsToRule( next, newStart, startOfWeek );
}

/**
 * Problems with the form fields, keyed by field name. Empty when valid.
 *
 * @param {Object} fields Fields.
 * @param {string} start  Local start.
 * @return {Object<string, string>} Messages.
 */
export function fieldErrors( fields, start ) {
	const errors = {};
	if ( ! fields.freq ) {
		return errors;
	}
	const interval = Number( fields.interval );
	if (
		! Number.isInteger( interval ) ||
		interval < 1 ||
		interval > MAX_INTERVAL
	) {
		errors.interval = sprintf(
			/* translators: %d: largest allowed number, 99. */
			__( 'Enter a whole number from 1 to %d.', 'datelark' ),
			MAX_INTERVAL
		);
	}
	if (
		fields.freq === 'YEARLY' &&
		fields.monthly === 'day' &&
		Number( fields.monthDay ) > DAYS_IN_MONTH[ Number( fields.month ) - 1 ]
	) {
		errors.monthDay = __(
			'This month does not have that day.',
			'datelark'
		);
	}
	if ( fields.freq === 'WEEKLY' && ! ( fields.days || [] ).length ) {
		errors.days = __( 'Choose at least one day.', 'datelark' );
	}
	if ( fields.ends === 'count' ) {
		const count = Number( fields.count );
		if ( ! Number.isInteger( count ) || count < 1 || count > MAX_COUNT ) {
			errors.count = sprintf(
				/* translators: %s: largest allowed number, 1,000. */
				__( 'Enter a whole number from 1 to %s.', 'datelark' ),
				MAX_COUNT.toLocaleString()
			);
		}
	}
	if ( fields.ends === 'until' ) {
		if ( ! fields.until ) {
			errors.until = __( 'Choose the last date.', 'datelark' );
		} else if ( start && fields.until < String( start ).slice( 0, 10 ) ) {
			errors.until = __(
				'The last date cannot be before the first.',
				'datelark'
			);
		}
	}
	return errors;
}

/**
 * Joins names into a list in the site's language: "Tuesday and Thursday".
 *
 * @param {string[]} items  Names.
 * @param {string}   locale WordPress locale, such as fr_FR.
 * @return {string} List.
 */
export function joinList( items, locale ) {
	try {
		return new Intl.ListFormat(
			String( locale || 'en' ).replace( '_', '-' ),
			{
				style: 'long',
				type: 'conjunction',
			}
		).format( items );
	} catch {
		return items.join( ', ' );
	}
}

/**
 * "the third Tuesday", "the last Friday": ordinals are whole strings, since
 * many languages change them by gender or case.
 *
 * @param {number} position 1 to 5, or -1 to -5.
 * @param {string} weekday  Translated week day name.
 * @return {string} Phrase.
 */
function ordinalDay( position, weekday ) {
	const phrases = {
		1: /* translators: %s: week day, such as Tuesday. */ _x(
			'the first %s',
			'repeat on a week day of the month',
			'datelark'
		),
		2: /* translators: %s: week day, such as Tuesday. */ _x(
			'the second %s',
			'repeat on a week day of the month',
			'datelark'
		),
		3: /* translators: %s: week day, such as Tuesday. */ _x(
			'the third %s',
			'repeat on a week day of the month',
			'datelark'
		),
		4: /* translators: %s: week day, such as Tuesday. */ _x(
			'the fourth %s',
			'repeat on a week day of the month',
			'datelark'
		),
		5: /* translators: %s: week day, such as Tuesday. */ _x(
			'the fifth %s',
			'repeat on a week day of the month',
			'datelark'
		),
		'-1': /* translators: %s: week day, such as Friday. */ _x(
			'the last %s',
			'repeat on a week day of the month',
			'datelark'
		),
		'-2': /* translators: %s: week day, such as Friday. */ _x(
			'the second to last %s',
			'repeat on a week day of the month',
			'datelark'
		),
	};
	const phrase = phrases[ position ];
	return phrase
		? sprintf( phrase, weekday )
		: sprintf(
				/* translators: 1: position counted from the start (or from the end when negative), 2: week day. */
				_x(
					'week day %1$d: %2$s',
					'repeat on a week day of the month',
					'datelark'
				),
				position,
				weekday
			);
}

/**
 * "day 15", "the last day".
 *
 * @param {number} day -31 to 31, not 0.
 * @return {string} Phrase.
 */
function monthDay( day ) {
	if ( day === -1 ) {
		return _x( 'the last day', 'repeat on a day of the month', 'datelark' );
	}
	if ( day < 0 ) {
		const before = Math.abs( day ) - 1;
		return sprintf(
			/* translators: %d: days before the last day of the month, such as 2. */
			_n(
				'%d day before the last day',
				'%d days before the last day',
				before,
				'datelark'
			),
			before
		);
	}
	return sprintf(
		/* translators: %d: day of the month, such as 15. */
		_x( 'day %d', 'repeat on a day of the month', 'datelark' ),
		day
	);
}

/**
 * The rule's end in words, added after the repeat: "until 30 June 2027", "10 times".
 *
 * @param {string} base     Repeat phrase.
 * @param {Object} parts    Parsed parts.
 * @param {Object} settings Date settings.
 * @return {string} Sentence.
 */
function withEnd( base, parts, settings ) {
	if ( parts.COUNT ) {
		const count = Number( parts.COUNT );
		return sprintf(
			/* translators: 1: how the event repeats, such as "Every Tuesday", 2: number of times. */
			_n( '%1$s, %2$d time', '%1$s, %2$d times', count, 'datelark' ),
			base,
			count
		);
	}
	if ( parts.UNTIL ) {
		const m = /^(\d{4})(\d{2})(\d{2})/.exec( parts.UNTIL );
		const date = dateI18n(
			settings.formats.date,
			`${ m[ 1 ] }-${ m[ 2 ] }-${ m[ 3 ] }T00:00:00`,
			'UTC'
		);
		return sprintf(
			/* translators: 1: how the event repeats, such as "Every Tuesday", 2: last date. */
			__( '%1$s until %2$s', 'datelark' ),
			base,
			date
		);
	}
	return base;
}

/**
 * Whether the summary can say a rule in words without leaving a part out.
 * Anything else, such as "every Friday the 13th", is called a custom repeat.
 *
 * @param {Object} parts Parsed parts.
 * @return {boolean} True when describeRule() can word it.
 */
function isDescribable( parts ) {
	const { FREQ, BYDAY, BYMONTHDAY, BYMONTH } = parts;
	const positioned =
		! BYDAY || BYDAY.split( ',' ).every( ( d ) => /^[+-]?\d/.test( d ) );
	switch ( FREQ ) {
		case 'DAILY':
			return ! BYDAY && ! BYMONTHDAY && ! BYMONTH;
		case 'WEEKLY':
			return ! BYMONTHDAY && ! BYMONTH;
		case 'MONTHLY':
			return ! BYMONTH && ! ( BYDAY && BYMONTHDAY ) && positioned;
		default:
			return ! ( BYDAY && BYMONTHDAY ) && positioned;
	}
}

/**
 * Describes a rule in plain words in the site's language:
 * "Every Tuesday and Thursday until 30 June 2027".
 *
 * @param {string} rule     Rule text.
 * @param {string} start    Local start.
 * @param {Object} settings Result of getSettings() from `@wordpress/date`.
 * @return {string} Summary; '' for no repeat.
 */
export function describeRule( rule, start, settings = getSettings() ) {
	const parts = parseRule( rule );
	if ( ! rule || ! parts ) {
		return '';
	}
	if ( parts.COUNT === '1' ) {
		return __( 'Once (no repeat)', 'datelark' );
	}
	if ( parts.BYSETPOS ) {
		return withEnd( __( 'Custom repeat', 'datelark' ), parts, settings );
	}

	if ( ! isDescribable( parts ) ) {
		return withEnd( __( 'Custom repeat', 'datelark' ), parts, settings );
	}

	const info = startInfo( start );
	const weekdays = settings.l10n.weekdays;
	const months = settings.l10n.months;
	const interval = Number( parts.INTERVAL || 1 );
	const list = ( items ) => joinList( items, settings?.l10n?.locale );

	const byday = parts.BYDAY
		? parts.BYDAY.split( ',' ).map( ( item ) => {
				const m = /^([+-]?\d{1,2})?([A-Z]{2})$/.exec( item );
				return {
					position: m[ 1 ] ? Number( m[ 1 ] ) : 0,
					name: weekdays[ DAY_CODES.indexOf( m[ 2 ] ) ],
					code: m[ 2 ],
				};
			} )
		: [];
	// What a monthly or yearly event falls on: "day 15", "the third Tuesday".
	const onWhat = () => {
		if ( parts.BYMONTHDAY ) {
			return list(
				parts.BYMONTHDAY.split( ',' ).map( ( d ) =>
					monthDay( Number( d ) )
				)
			);
		}
		if ( byday.length ) {
			return list(
				byday.map( ( d ) =>
					d.position ? ordinalDay( d.position, d.name ) : d.name
				)
			);
		}
		return info ? monthDay( info.day ) : '';
	};

	let base = '';
	switch ( parts.FREQ ) {
		case 'DAILY':
			base =
				interval === 1
					? __( 'Every day', 'datelark' )
					: sprintf(
							/* translators: %d: number of days, 2 or more. */
							_n(
								'Every %d day',
								'Every %d days',
								interval,
								'datelark'
							),
							interval
						);
			break;
		case 'WEEKLY': {
			const codes = byday.length
				? byday.map( ( d ) => d.code )
				: [ info?.code ];
			const workweek = [ 'MO', 'TU', 'WE', 'TH', 'FR' ];
			const isWorkweek =
				codes.length === 5 &&
				workweek.every( ( c ) => codes.includes( c ) );
			const names = sortDays( codes ).map(
				( code ) => weekdays[ DAY_CODES.indexOf( code ) ]
			);
			if ( interval === 1 ) {
				base = isWorkweek
					? __( 'Every weekday (Monday to Friday)', 'datelark' )
					: sprintf(
							/* translators: %s: one or more week days, such as "Tuesday and Thursday". */
							__( 'Every %s', 'datelark' ),
							list( names )
						);
			} else {
				base = sprintf(
					/* translators: 1: number of weeks, 2 or more, 2: one or more week days, such as "Tuesday and Thursday". */
					_n(
						'Every %1$d week on %2$s',
						'Every %1$d weeks on %2$s',
						interval,
						'datelark'
					),
					interval,
					list( names )
				);
			}
			break;
		}
		case 'MONTHLY':
			base =
				interval === 1
					? sprintf(
							/* translators: %s: when in the month, such as "day 15" or "the third Tuesday". */
							__( 'Monthly on %s', 'datelark' ),
							onWhat()
						)
					: sprintf(
							/* translators: 1: number of months, 2 or more, 2: when in the month, such as "day 15". */
							_n(
								'Every %1$d month on %2$s',
								'Every %1$d months on %2$s',
								interval,
								'datelark'
							),
							interval,
							onWhat()
						);
			break;
		case 'YEARLY': {
			const monthNumbers = parts.BYMONTH
				? parts.BYMONTH.split( ',' ).map( Number )
				: [ info?.month ];
			const monthNames = list(
				monthNumbers.map( ( n ) => months[ n - 1 ] )
			);
			let when;
			if (
				parts.BYMONTHDAY &&
				! parts.BYMONTHDAY.includes( ',' ) &&
				Number( parts.BYMONTHDAY ) > 0
			) {
				when = sprintf(
					/* translators: 1: day of the month, such as 5, 2: month, such as January. Change the order if your language needs it. */
					_x( '%1$d %2$s', 'yearly repeat date', 'datelark' ),
					Number( parts.BYMONTHDAY ),
					monthNames
				);
			} else if ( ! parts.BYMONTHDAY && ! byday.length ) {
				when = sprintf(
					/* translators: 1: day of the month, such as 5, 2: month, such as January. Change the order if your language needs it. */
					_x( '%1$d %2$s', 'yearly repeat date', 'datelark' ),
					info?.day,
					monthNames
				);
			} else {
				when = sprintf(
					/* translators: 1: when in the month, such as "the third Tuesday", 2: month, such as March. */
					_x( '%1$s of %2$s', 'yearly repeat', 'datelark' ),
					onWhat(),
					monthNames
				);
			}
			base =
				interval === 1
					? sprintf(
							/* translators: %s: date in the year, such as "5 January" or "the third Tuesday of March". */
							__( 'Every year on %s', 'datelark' ),
							when
						)
					: sprintf(
							/* translators: 1: number of years, 2 or more, 2: date in the year, such as "5 January". */
							_n(
								'Every %1$d year on %2$s',
								'Every %1$d years on %2$s',
								interval,
								'datelark'
							),
							interval,
							when
						);
			break;
		}
	}
	return withEnd( base, parts, settings );
}
