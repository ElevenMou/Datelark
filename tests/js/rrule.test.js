/**
 * Unit tests for the repeat rule helpers and the plain-language summary.
 */
import { readFileSync } from 'node:fs';
import { afterEach, describe, expect, it } from 'vitest';
import { setLocaleData, resetLocaleData } from '@wordpress/i18n';
import { getSettings } from '@wordpress/date';

/**
 * Internal dependencies
 */
import {
	defaultFields,
	describeRule,
	fieldErrors,
	fieldsToRule,
	followStart,
	normalizeRule,
	ruleToFields,
} from '../../src/shared/rrule';

const rules = JSON.parse(
	readFileSync( new URL( '../fixtures/rules.json', import.meta.url ) )
);

// Tuesday 5 January 2027, 19:00.
const START = '2027-01-05 19:00:00';

describe( 'normalizeRule matches the PHP RuleParser', () => {
	it.each( rules.accepted )( 'accepts %s', ( input, tidy ) => {
		expect( normalizeRule( input ) ).toBe( tidy );
	} );

	it.each( rules.refused )( 'refuses "%s"', ( input ) => {
		expect( normalizeRule( input ) ).toBe( '' );
	} );
} );

describe( 'ruleToFields and fieldsToRule', () => {
	it.each( [
		'FREQ=DAILY',
		'FREQ=DAILY;INTERVAL=3;COUNT=10',
		'FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20270630',
		'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU;COUNT=10',
		'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU,TH;WKST=MO',
		'FREQ=MONTHLY;BYMONTHDAY=5',
		'FREQ=MONTHLY;BYDAY=1TU',
		'FREQ=YEARLY;BYMONTH=1;BYMONTHDAY=5',
		'FREQ=YEARLY;BYMONTH=1;BYDAY=1TU',
	] )( 'reads and writes %s back unchanged', ( rule ) => {
		const { kind, fields } = ruleToFields( rule, START );
		expect( kind ).toBe( 'simple' );
		expect( fieldsToRule( fields, START ) ).toBe( rule );
	} );

	it( 'treats implied parts as simple', () => {
		expect( ruleToFields( 'FREQ=WEEKLY', START ).kind ).toBe( 'simple' );
		expect( ruleToFields( 'FREQ=MONTHLY', START ).kind ).toBe( 'simple' );
	} );

	it.each( [
		'FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1',
		'FREQ=MONTHLY;BYMONTHDAY=10,20',
		'FREQ=WEEKLY;BYDAY=MO;UNTIL=20270630T225959Z',
		'FREQ=YEARLY;BYMONTH=6,12',
	] )( 'calls %s a custom repeat', ( rule ) => {
		expect( ruleToFields( rule, START ).kind ).toBe( 'custom' );
	} );

	it( 'reads no rule as no repeat', () => {
		expect( ruleToFields( '', START ).kind ).toBe( 'none' );
	} );

	it( 'adds the week start for "every 2 weeks" on a day other than the start', () => {
		const fields = {
			freq: 'WEEKLY',
			interval: 2,
			days: [ 'MO' ],
			ends: 'never',
		};
		// Saturday 2 January 2027, on a site whose week starts on Saturday.
		const rule = fieldsToRule( fields, '2027-01-02 10:00:00', 6 );
		expect( rule ).toBe( 'FREQ=WEEKLY;INTERVAL=2;BYDAY=MO;WKST=SA' );
		expect( ruleToFields( rule, '2027-01-02 10:00:00', 6 ).kind ).toBe(
			'simple'
		);
	} );

	it( 'adds the week start for "every 2 weeks" on several days', () => {
		const fields = {
			freq: 'WEEKLY',
			interval: 2,
			days: [ 'SU', 'MO' ],
			ends: 'never',
		};
		expect( fieldsToRule( fields, START, 0 ) ).toBe(
			'FREQ=WEEKLY;INTERVAL=2;BYDAY=MO,SU;WKST=SU'
		);
	} );
} );

describe( 'a chosen week day of the month', () => {
	it.each( [
		[ 'FREQ=MONTHLY;BYDAY=2MO', 2, 'MO', 'Monthly on the second Monday' ],
		[ 'FREQ=MONTHLY;BYDAY=-1FR', -1, 'FR', 'Monthly on the last Friday' ],
		[ 'FREQ=MONTHLY;BYDAY=1TU', 1, 'TU', 'Monthly on the first Tuesday' ],
	] )( 'reads and writes %s', ( rule, position, weekday, words ) => {
		const { kind, fields } = ruleToFields( rule, START );
		expect( kind ).toBe( 'simple' );
		expect( fields.monthly ).toBe( 'weekday' );
		expect( fields.position ).toBe( position );
		expect( fields.weekday ).toBe( weekday );
		expect( fieldsToRule( fields, START ) ).toBe( rule );
		expect( describeRule( rule, START ) ).toBe( words );
	} );

	it( "offers the start date's own week day first", () => {
		// Friday 29 January 2027 is the fifth Friday, so "the last".
		const fields = defaultFields( 'MONTHLY', '2027-01-29 19:00:00' );
		expect( fields.position ).toBe( -1 );
		expect( fields.weekday ).toBe( 'FR' );
		expect(
			fieldsToRule(
				{ ...fields, monthly: 'weekday' },
				'2027-01-29 19:00:00'
			)
		).toBe( 'FREQ=MONTHLY;BYDAY=-1FR' );
	} );

	it( 'keeps a picked week day when the start moves', () => {
		expect(
			followStart(
				'FREQ=MONTHLY;BYDAY=2MO',
				START,
				'2027-01-06 19:00:00'
			)
		).toBe( 'FREQ=MONTHLY;BYDAY=2MO' );
	} );

	it( 'writes the chosen month for a yearly week day', () => {
		const fields = {
			...defaultFields( 'YEARLY', START ),
			monthly: 'weekday',
			month: 11,
			position: 4,
			weekday: 'TH',
		};
		expect( fieldsToRule( fields, START ) ).toBe(
			'FREQ=YEARLY;BYMONTH=11;BYDAY=4TH'
		);
	} );
} );

describe( 'a chosen day and month', () => {
	it( 'reads and writes a monthly day other than the start', () => {
		const { kind, fields } = ruleToFields(
			'FREQ=MONTHLY;BYMONTHDAY=20',
			START
		);
		expect( kind ).toBe( 'simple' );
		expect( fields.monthly ).toBe( 'day' );
		expect( fields.monthDay ).toBe( 20 );
		expect( fieldsToRule( fields, START ) ).toBe(
			'FREQ=MONTHLY;BYMONTHDAY=20'
		);
	} );

	it( 'reads and writes the last day of the month', () => {
		const { kind, fields } = ruleToFields(
			'FREQ=MONTHLY;BYMONTHDAY=-1',
			START
		);
		expect( kind ).toBe( 'simple' );
		expect( fields.monthDay ).toBe( -1 );
	} );

	it( 'reads and writes a yearly month and day', () => {
		const rule = 'FREQ=YEARLY;BYMONTH=7;BYMONTHDAY=4';
		const { kind, fields } = ruleToFields( rule, START );
		expect( kind ).toBe( 'simple' );
		expect( fields.month ).toBe( 7 );
		expect( fields.monthDay ).toBe( 4 );
		expect( fieldsToRule( fields, START ) ).toBe( rule );
		expect( describeRule( rule, START ) ).toBe( 'Every year on 4 July' );
	} );

	it( 'refuses a day the month never has', () => {
		const fields = {
			...defaultFields( 'YEARLY', START ),
			month: 2,
			monthDay: 30,
		};
		expect( fieldErrors( fields, START ).monthDay ).toBeTruthy();
		expect(
			fieldErrors( { ...fields, monthDay: 29 }, START ).monthDay
		).toBeUndefined();
	} );

	it( 'keeps a picked day when the start moves, and follows the start day', () => {
		expect(
			followStart(
				'FREQ=MONTHLY;BYMONTHDAY=20',
				START,
				'2027-01-06 19:00:00'
			)
		).toBe( 'FREQ=MONTHLY;BYMONTHDAY=20' );
		const own = fieldsToRule( defaultFields( 'MONTHLY', START ), START );
		expect( followStart( own, START, '2027-01-06 19:00:00' ) ).toBe(
			'FREQ=MONTHLY;BYMONTHDAY=6'
		);
	} );
} );

describe( 'followStart', () => {
	it( 'moves "day 15" to "day 16"', () => {
		expect(
			followStart(
				'FREQ=MONTHLY;BYMONTHDAY=15',
				'2027-01-15 19:00:00',
				'2027-01-16 19:00:00'
			)
		).toBe( 'FREQ=MONTHLY;BYMONTHDAY=16' );
	} );

	it( 'moves a lone week day with the start, and keeps chosen days', () => {
		expect(
			followStart( 'FREQ=WEEKLY;BYDAY=TU', START, '2027-01-06 19:00:00' )
		).toBe( 'FREQ=WEEKLY;BYDAY=WE' );
		expect(
			followStart(
				'FREQ=WEEKLY;BYDAY=TU,TH',
				START,
				'2027-01-06 19:00:00'
			)
		).toBe( 'FREQ=WEEKLY;BYDAY=TU,TH' );
	} );

	it( 'keeps "the last Tuesday", a choice, when the start moves', () => {
		expect(
			followStart(
				'FREQ=MONTHLY;BYDAY=-1TU',
				'2027-01-26 19:00:00',
				START
			)
		).toBe( 'FREQ=MONTHLY;BYDAY=-1TU' );
	} );

	it( 'moves "the fourth Tuesday" along with its start', () => {
		expect(
			followStart(
				'FREQ=MONTHLY;BYDAY=4TU',
				'2027-01-26 19:00:00',
				START
			)
		).toBe( 'FREQ=MONTHLY;BYDAY=1TU' );
	} );

	it( 'leaves a custom rule alone', () => {
		const rule = 'FREQ=MONTHLY;BYDAY=MO,TU,WE,TH,FR;BYSETPOS=-1';
		expect( followStart( rule, START, '2027-01-06 19:00:00' ) ).toBe(
			rule
		);
	} );
} );

describe( 'fieldErrors', () => {
	const base = {
		freq: 'WEEKLY',
		interval: 1,
		days: [ 'TU' ],
		ends: 'never',
	};

	it( 'accepts valid fields', () => {
		expect( fieldErrors( base, START ) ).toEqual( {} );
	} );

	it( 'asks for at least one day', () => {
		expect( fieldErrors( { ...base, days: [] }, START ) ).toHaveProperty(
			'days'
		);
	} );

	it( 'refuses a count of 0 and an interval of 100', () => {
		const errors = fieldErrors(
			{ ...base, interval: 100, ends: 'count', count: 0 },
			START
		);
		expect( Object.keys( errors ).sort() ).toEqual( [
			'count',
			'interval',
		] );
	} );

	it( 'refuses an end before the start', () => {
		expect(
			fieldErrors(
				{ ...base, ends: 'until', until: '2027-01-04' },
				START
			)
		).toHaveProperty( 'until' );
	} );
} );

describe( 'describeRule', () => {
	afterEach( () => resetLocaleData() );

	it.each( [
		[
			'FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20270630',
			'Every Tuesday and Thursday until June 30, 2027',
		],
		[
			'FREQ=WEEKLY;INTERVAL=2;BYDAY=TU;COUNT=10',
			'Every 2 weeks on Tuesday, 10 times',
		],
		[ 'FREQ=MONTHLY;BYDAY=1TU', 'Monthly on the first Tuesday' ],
		[ 'FREQ=MONTHLY;BYMONTHDAY=-1', 'Monthly on the last day' ],
		[ 'FREQ=YEARLY;BYMONTH=1;BYMONTHDAY=5', 'Every year on 5 January' ],
		[ 'FREQ=DAILY;COUNT=1', 'Once (no repeat)' ],
		[ 'FREQ=DAILY;INTERVAL=3', 'Every 3 days' ],
		[
			'FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR',
			'Every weekday (Monday to Friday)',
		],
		[
			'FREQ=YEARLY;BYMONTH=3;BYDAY=3TU',
			'Every year on the third Tuesday of March',
		],
	] )( 'describes %s', ( rule, text ) => {
		expect( describeRule( rule, START ) ).toBe( text );
	} );

	it.each( [
		'FREQ=DAILY;BYDAY=MO,TU',
		'FREQ=MONTHLY;BYDAY=FR;BYMONTHDAY=13',
		'FREQ=WEEKLY;BYMONTH=6;BYDAY=MO',
		'FREQ=MONTHLY;BYDAY=TU',
	] )( 'calls %s a custom repeat instead of leaving a part out', ( rule ) => {
		expect( describeRule( rule, START ) ).toBe( 'Custom repeat' );
	} );

	it( 'uses translated strings, day names and list words', () => {
		setLocaleData(
			{
				'': { domain: 'datelark', lang: 'fr' },
				'Every %s': [ 'Chaque %s' ],
				'%1$s until %2$s': [ '%1$s jusqu’au %2$s' ],
			},
			'datelark'
		);
		const settings = {
			...getSettings(),
			formats: { ...getSettings().formats, date: 'Y-m-d' },
			l10n: {
				...getSettings().l10n,
				locale: 'fr_FR',
				weekdays: [
					'dimanche',
					'lundi',
					'mardi',
					'mercredi',
					'jeudi',
					'vendredi',
					'samedi',
				],
			},
		};
		expect(
			describeRule(
				'FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20270630',
				START,
				settings
			)
		).toBe( 'Chaque mardi et jeudi jusqu’au 2027-06-30' );
	} );
} );
