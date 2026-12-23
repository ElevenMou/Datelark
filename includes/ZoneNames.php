<?php
/**
 * Finds the time zone a calendar file means.
 *
 * Calendar programs write three kinds of names: today's names (Europe/Paris),
 * names that were replaced since (Asia/Calcutta), and Microsoft's own
 * (W. Europe Standard Time). WordPress accepts only the first kind, so the
 * other two are looked up here, whatever the server has installed.
 *
 * Where the tables come from:
 *
 * OLD: the file "backward" of the IANA time zone database, which is in the
 * public domain (https://www.iana.org/time-zones).
 *
 * WINDOWS: the Unicode CLDR. Its license is above the table.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Time zone names of calendar files.
 */
final class ZoneNames {

	/**
	 * Names of universal time.
	 */
	private const UTC = array( 'utc', 'gmt', 'z', 'zulu', 'uct', 'universal', 'greenwich', 'gmt0', 'gmt+0', 'gmt-0', 'tzone://microsoft/utc' );

	/**
	 * The time zone's name as WordPress knows it, or "" when nobody can tell which one is meant.
	 *
	 * @param string $name Name from the file.
	 */
	public static function find( string $name ): string {
		$name = trim( $name, " \t\"" );
		$zone = self::exact( $name );
		// Some programs put their own address first: /mozilla.org/20050126_1/Europe/Paris.
		while ( '' === $zone && str_starts_with( $name, '/' ) && str_contains( $name, '/' ) ) {
			$name = substr( $name, 1 );
			$next = strpos( $name, '/' );
			$zone = self::exact( $name );
			$name = false === $next ? '' : substr( $name, $next );
		}
		return $zone;
	}

	/**
	 * Looks up one name, in any letter case.
	 *
	 * @param string $name Name without a prefix.
	 */
	private static function exact( string $name ): string {
		static $tables = null;
		if ( null === $tables ) {
			$tables = array(
				'known'   => self::lower( array_combine( timezone_identifiers_list(), timezone_identifiers_list() ) ),
				'old'     => self::lower( self::OLD ),
				'windows' => self::lower( self::WINDOWS ),
			);
		}
		$name = strtolower( $name );
		if ( in_array( preg_replace( '#^etc/#', '', $name ), self::UTC, true ) ) {
			return 'UTC';
		}
		if ( isset( $tables['known'][ $name ] ) ) {
			return $tables['known'][ $name ];
		}
		$zone = $tables['windows'][ $name ] ?? $tables['old'][ $name ] ?? '';
		if ( '' === $zone || isset( $tables['known'][ strtolower( $zone ) ] ) ) {
			return $zone;
		}
		// A server with older time zone data knows the place by its former name.
		foreach ( array_keys( self::OLD, $zone, true ) as $former ) {
			if ( isset( $tables['known'][ strtolower( $former ) ] ) ) {
				return $former;
			}
		}
		return '';
	}

	/**
	 * A table with its keys in lower case.
	 *
	 * @param array<string, string> $table Table.
	 * @return array<string, string>
	 */
	private static function lower( array $table ): array {
		return array_change_key_case( $table, CASE_LOWER );
	}

	/**
	 * Microsoft's names.
	 *
	 * From windowsZones.xml of the Unicode CLDR, release 49.1: the entries for
	 * the whole world (https://cldr.unicode.org). Where that names a bare offset,
	 * which WordPress does not accept, it is a place of the same table with that
	 * offset all year. The table is used under this license:
	 *
	 * UNICODE LICENSE V3
	 *
	 * COPYRIGHT AND PERMISSION NOTICE
	 *
	 * Copyright © 2001–2026 Unicode, Inc.
	 *
	 * NOTICE TO USER: Carefully read the following legal agreement. BY
	 * DOWNLOADING, INSTALLING, COPYING OR OTHERWISE USING DATA FILES, AND/OR
	 * SOFTWARE, YOU UNEQUIVOCALLY ACCEPT, AND AGREE TO BE BOUND BY, ALL OF THE
	 * TERMS AND CONDITIONS OF THIS AGREEMENT. IF YOU DO NOT AGREE, DO NOT
	 * DOWNLOAD, INSTALL, COPY, DISTRIBUTE OR USE THE DATA FILES OR SOFTWARE.
	 *
	 * Permission is hereby granted, free of charge, to any person obtaining a
	 * copy of data files and any associated documentation (the "Data Files") or
	 * software and any associated documentation (the "Software") to deal in the
	 * Data Files or Software without restriction, including without limitation
	 * the rights to use, copy, modify, merge, publish, distribute, and/or sell
	 * copies of the Data Files or Software, and to permit persons to whom the
	 * Data Files or Software are furnished to do so, provided that either (a)
	 * this copyright and permission notice appear with all copies of the Data
	 * Files or Software, or (b) this copyright and permission notice appear in
	 * associated Documentation.
	 *
	 * THE DATA FILES AND SOFTWARE ARE PROVIDED "AS IS", WITHOUT WARRANTY OF ANY
	 * KIND, EXPRESS OR IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF
	 * MERCHANTABILITY, FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT OF
	 * THIRD PARTY RIGHTS.
	 *
	 * IN NO EVENT SHALL THE COPYRIGHT HOLDER OR HOLDERS INCLUDED IN THIS NOTICE
	 * BE LIABLE FOR ANY CLAIM, OR ANY SPECIAL INDIRECT OR CONSEQUENTIAL DAMAGES,
	 * OR ANY DAMAGES WHATSOEVER RESULTING FROM LOSS OF USE, DATA OR PROFITS,
	 * WHETHER IN AN ACTION OF CONTRACT, NEGLIGENCE OR OTHER TORTIOUS ACTION,
	 * ARISING OUT OF OR IN CONNECTION WITH THE USE OR PERFORMANCE OF THE DATA
	 * FILES OR SOFTWARE.
	 *
	 * Except as contained in this notice, the name of a copyright holder shall
	 * not be used in advertising or otherwise to promote the sale, use or other
	 * dealings in these Data Files or Software without prior written
	 * authorization of the copyright holder.
	 *
	 * SPDX-License-Identifier: Unicode-3.0
	 */
	private const WINDOWS = array(
		'AUS Central Standard Time'       => 'Australia/Darwin',
		'AUS Eastern Standard Time'       => 'Australia/Sydney',
		'Afghanistan Standard Time'       => 'Asia/Kabul',
		'Alaskan Standard Time'           => 'America/Anchorage',
		'Alberta Standard Time'           => 'America/Edmonton',
		'Aleutian Standard Time'          => 'America/Adak',
		'Altai Standard Time'             => 'Asia/Barnaul',
		'Arab Standard Time'              => 'Asia/Riyadh',
		'Arabian Standard Time'           => 'Asia/Dubai',
		'Arabic Standard Time'            => 'Asia/Baghdad',
		'Argentina Standard Time'         => 'America/Argentina/Buenos_Aires',
		'Astrakhan Standard Time'         => 'Europe/Astrakhan',
		'Atlantic Standard Time'          => 'America/Halifax',
		'Aus Central W. Standard Time'    => 'Australia/Eucla',
		'Azerbaijan Standard Time'        => 'Asia/Baku',
		'Azores Standard Time'            => 'Atlantic/Azores',
		'Bahia Standard Time'             => 'America/Bahia',
		'Bangladesh Standard Time'        => 'Asia/Dhaka',
		'Belarus Standard Time'           => 'Europe/Minsk',
		'Bougainville Standard Time'      => 'Pacific/Bougainville',
		'British Columbia Standard Time'  => 'America/Vancouver',
		'Canada Central Standard Time'    => 'America/Regina',
		'Cape Verde Standard Time'        => 'Atlantic/Cape_Verde',
		'Caucasus Standard Time'          => 'Asia/Yerevan',
		'Cen. Australia Standard Time'    => 'Australia/Adelaide',
		'Central America Standard Time'   => 'America/Guatemala',
		'Central Asia Standard Time'      => 'Asia/Bishkek',
		'Central Brazilian Standard Time' => 'America/Cuiaba',
		'Central Europe Standard Time'    => 'Europe/Budapest',
		'Central European Standard Time'  => 'Europe/Warsaw',
		'Central Pacific Standard Time'   => 'Pacific/Guadalcanal',
		'Central Standard Time'           => 'America/Chicago',
		'Central Standard Time (Mexico)'  => 'America/Mexico_City',
		'Chatham Islands Standard Time'   => 'Pacific/Chatham',
		'China Standard Time'             => 'Asia/Shanghai',
		'Cuba Standard Time'              => 'America/Havana',
		'E. Africa Standard Time'         => 'Africa/Nairobi',
		'E. Australia Standard Time'      => 'Australia/Brisbane',
		'E. Europe Standard Time'         => 'Europe/Chisinau',
		'E. South America Standard Time'  => 'America/Sao_Paulo',
		'Easter Island Standard Time'     => 'Pacific/Easter',
		'Eastern Standard Time'           => 'America/New_York',
		'Eastern Standard Time (Mexico)'  => 'America/Cancun',
		'Egypt Standard Time'             => 'Africa/Cairo',
		'Ekaterinburg Standard Time'      => 'Asia/Yekaterinburg',
		'FLE Standard Time'               => 'Europe/Kyiv',
		'Fiji Standard Time'              => 'Pacific/Fiji',
		'GMT Standard Time'               => 'Europe/London',
		'GTB Standard Time'               => 'Europe/Bucharest',
		'Georgian Standard Time'          => 'Asia/Tbilisi',
		'Greenland Standard Time'         => 'America/Nuuk',
		'Greenwich Standard Time'         => 'Africa/Abidjan',
		'Haiti Standard Time'             => 'America/Port-au-Prince',
		'Hawaiian Standard Time'          => 'Pacific/Honolulu',
		'India Standard Time'             => 'Asia/Kolkata',
		'Iran Standard Time'              => 'Asia/Tehran',
		'Israel Standard Time'            => 'Asia/Jerusalem',
		'Jordan Standard Time'            => 'Asia/Amman',
		'Kaliningrad Standard Time'       => 'Europe/Kaliningrad',
		'Korea Standard Time'             => 'Asia/Seoul',
		'Libya Standard Time'             => 'Africa/Tripoli',
		'Line Islands Standard Time'      => 'Pacific/Kiritimati',
		'Lord Howe Standard Time'         => 'Australia/Lord_Howe',
		'Magadan Standard Time'           => 'Asia/Magadan',
		'Magallanes Standard Time'        => 'America/Punta_Arenas',
		'Manitoba Standard Time'          => 'America/Winnipeg',
		'Marquesas Standard Time'         => 'Pacific/Marquesas',
		'Mauritius Standard Time'         => 'Indian/Mauritius',
		'Middle East Standard Time'       => 'Asia/Beirut',
		'Montevideo Standard Time'        => 'America/Montevideo',
		'Morocco Standard Time'           => 'Africa/Casablanca',
		'Mountain Standard Time'          => 'America/Denver',
		'Mountain Standard Time (Mexico)' => 'America/Mazatlan',
		'Myanmar Standard Time'           => 'Asia/Yangon',
		'N. Central Asia Standard Time'   => 'Asia/Novosibirsk',
		'Namibia Standard Time'           => 'Africa/Windhoek',
		'Nepal Standard Time'             => 'Asia/Kathmandu',
		'New Zealand Standard Time'       => 'Pacific/Auckland',
		'Newfoundland Standard Time'      => 'America/St_Johns',
		'Norfolk Standard Time'           => 'Pacific/Norfolk',
		'North Asia East Standard Time'   => 'Asia/Irkutsk',
		'North Asia Standard Time'        => 'Asia/Krasnoyarsk',
		'North Korea Standard Time'       => 'Asia/Pyongyang',
		'Omsk Standard Time'              => 'Asia/Omsk',
		'Pacific SA Standard Time'        => 'America/Santiago',
		'Pacific Standard Time'           => 'America/Los_Angeles',
		'Pacific Standard Time (Mexico)'  => 'America/Tijuana',
		'Pakistan Standard Time'          => 'Asia/Karachi',
		'Paraguay Standard Time'          => 'America/Asuncion',
		'Qyzylorda Standard Time'         => 'Asia/Qyzylorda',
		'Romance Standard Time'           => 'Europe/Paris',
		'Russia Time Zone 10'             => 'Asia/Srednekolymsk',
		'Russia Time Zone 11'             => 'Asia/Kamchatka',
		'Russia Time Zone 3'              => 'Europe/Samara',
		'Russian Standard Time'           => 'Europe/Moscow',
		'SA Eastern Standard Time'        => 'America/Cayenne',
		'SA Pacific Standard Time'        => 'America/Bogota',
		'SA Western Standard Time'        => 'America/La_Paz',
		'SE Asia Standard Time'           => 'Asia/Bangkok',
		'Saint Pierre Standard Time'      => 'America/Miquelon',
		'Sakhalin Standard Time'          => 'Asia/Sakhalin',
		'Samoa Standard Time'             => 'Pacific/Apia',
		'Sao Tome Standard Time'          => 'Africa/Sao_Tome',
		'Saratov Standard Time'           => 'Europe/Saratov',
		'Singapore Standard Time'         => 'Asia/Singapore',
		'South Africa Standard Time'      => 'Africa/Johannesburg',
		'South Sudan Standard Time'       => 'Africa/Juba',
		'Sri Lanka Standard Time'         => 'Asia/Colombo',
		'Sudan Standard Time'             => 'Africa/Khartoum',
		'Syria Standard Time'             => 'Asia/Damascus',
		'Taipei Standard Time'            => 'Asia/Taipei',
		'Tasmania Standard Time'          => 'Australia/Hobart',
		'Tocantins Standard Time'         => 'America/Araguaina',
		'Tokyo Standard Time'             => 'Asia/Tokyo',
		'Tomsk Standard Time'             => 'Asia/Tomsk',
		'Tonga Standard Time'             => 'Pacific/Tongatapu',
		'Transbaikal Standard Time'       => 'Asia/Chita',
		'Turkey Standard Time'            => 'Europe/Istanbul',
		'Turks And Caicos Standard Time'  => 'America/Grand_Turk',
		'US Eastern Standard Time'        => 'America/Indiana/Indianapolis',
		'US Mountain Standard Time'       => 'America/Phoenix',
		'UTC'                             => 'UTC',
		'UTC+12'                          => 'Pacific/Tarawa',
		'UTC+13'                          => 'Pacific/Fakaofo',
		'UTC-02'                          => 'America/Noronha',
		'UTC-08'                          => 'Pacific/Pitcairn',
		'UTC-09'                          => 'Pacific/Gambier',
		'UTC-11'                          => 'Pacific/Pago_Pago',
		'Ulaanbaatar Standard Time'       => 'Asia/Ulaanbaatar',
		'Venezuela Standard Time'         => 'America/Caracas',
		'Vladivostok Standard Time'       => 'Asia/Vladivostok',
		'Volgograd Standard Time'         => 'Europe/Volgograd',
		'W. Australia Standard Time'      => 'Australia/Perth',
		'W. Central Africa Standard Time' => 'Africa/Lagos',
		'W. Europe Standard Time'         => 'Europe/Berlin',
		'W. Mongolia Standard Time'       => 'Asia/Hovd',
		'West Asia Standard Time'         => 'Asia/Tashkent',
		'West Bank Standard Time'         => 'Asia/Hebron',
		'West Pacific Standard Time'      => 'Pacific/Port_Moresby',
		'Yakutsk Standard Time'           => 'Asia/Yakutsk',
		'Yukon Standard Time'             => 'America/Whitehorse',
	);

	/**
	 * Replaced names.
	 */
	private const OLD = array(
		'Africa/Accra'                     => 'Africa/Abidjan',
		'Africa/Addis_Ababa'               => 'Africa/Nairobi',
		'Africa/Asmara'                    => 'Africa/Nairobi',
		'Africa/Asmera'                    => 'Africa/Nairobi',
		'Africa/Bamako'                    => 'Africa/Abidjan',
		'Africa/Bangui'                    => 'Africa/Lagos',
		'Africa/Banjul'                    => 'Africa/Abidjan',
		'Africa/Blantyre'                  => 'Africa/Maputo',
		'Africa/Brazzaville'               => 'Africa/Lagos',
		'Africa/Bujumbura'                 => 'Africa/Maputo',
		'Africa/Conakry'                   => 'Africa/Abidjan',
		'Africa/Dakar'                     => 'Africa/Abidjan',
		'Africa/Dar_es_Salaam'             => 'Africa/Nairobi',
		'Africa/Djibouti'                  => 'Africa/Nairobi',
		'Africa/Douala'                    => 'Africa/Lagos',
		'Africa/Freetown'                  => 'Africa/Abidjan',
		'Africa/Gaborone'                  => 'Africa/Maputo',
		'Africa/Harare'                    => 'Africa/Maputo',
		'Africa/Kampala'                   => 'Africa/Nairobi',
		'Africa/Kigali'                    => 'Africa/Maputo',
		'Africa/Kinshasa'                  => 'Africa/Lagos',
		'Africa/Libreville'                => 'Africa/Lagos',
		'Africa/Lome'                      => 'Africa/Abidjan',
		'Africa/Luanda'                    => 'Africa/Lagos',
		'Africa/Lubumbashi'                => 'Africa/Maputo',
		'Africa/Lusaka'                    => 'Africa/Maputo',
		'Africa/Malabo'                    => 'Africa/Lagos',
		'Africa/Maseru'                    => 'Africa/Johannesburg',
		'Africa/Mbabane'                   => 'Africa/Johannesburg',
		'Africa/Mogadishu'                 => 'Africa/Nairobi',
		'Africa/Niamey'                    => 'Africa/Lagos',
		'Africa/Nouakchott'                => 'Africa/Abidjan',
		'Africa/Ouagadougou'               => 'Africa/Abidjan',
		'Africa/Porto-Novo'                => 'Africa/Lagos',
		'Africa/Timbuktu'                  => 'Africa/Abidjan',
		'America/Anguilla'                 => 'America/Puerto_Rico',
		'America/Antigua'                  => 'America/Puerto_Rico',
		'America/Argentina/ComodRivadavia' => 'America/Argentina/Catamarca',
		'America/Aruba'                    => 'America/Puerto_Rico',
		'America/Atikokan'                 => 'America/Panama',
		'America/Atka'                     => 'America/Adak',
		'America/Blanc-Sablon'             => 'America/Puerto_Rico',
		'America/Buenos_Aires'             => 'America/Argentina/Buenos_Aires',
		'America/Catamarca'                => 'America/Argentina/Catamarca',
		'America/Cayman'                   => 'America/Panama',
		'America/Coral_Harbour'            => 'America/Panama',
		'America/Cordoba'                  => 'America/Argentina/Cordoba',
		'America/Creston'                  => 'America/Phoenix',
		'America/Curacao'                  => 'America/Puerto_Rico',
		'America/Dominica'                 => 'America/Puerto_Rico',
		'America/Ensenada'                 => 'America/Tijuana',
		'America/Fort_Wayne'               => 'America/Indiana/Indianapolis',
		'America/Godthab'                  => 'America/Nuuk',
		'America/Grenada'                  => 'America/Puerto_Rico',
		'America/Guadeloupe'               => 'America/Puerto_Rico',
		'America/Indianapolis'             => 'America/Indiana/Indianapolis',
		'America/Jujuy'                    => 'America/Argentina/Jujuy',
		'America/Knox_IN'                  => 'America/Indiana/Knox',
		'America/Kralendijk'               => 'America/Puerto_Rico',
		'America/Louisville'               => 'America/Kentucky/Louisville',
		'America/Lower_Princes'            => 'America/Puerto_Rico',
		'America/Marigot'                  => 'America/Puerto_Rico',
		'America/Mendoza'                  => 'America/Argentina/Mendoza',
		'America/Montreal'                 => 'America/Toronto',
		'America/Montserrat'               => 'America/Puerto_Rico',
		'America/Nassau'                   => 'America/Toronto',
		'America/Nipigon'                  => 'America/Toronto',
		'America/Pangnirtung'              => 'America/Iqaluit',
		'America/Port_of_Spain'            => 'America/Puerto_Rico',
		'America/Porto_Acre'               => 'America/Rio_Branco',
		'America/Rainy_River'              => 'America/Winnipeg',
		'America/Rosario'                  => 'America/Argentina/Cordoba',
		'America/Santa_Isabel'             => 'America/Tijuana',
		'America/Shiprock'                 => 'America/Denver',
		'America/St_Barthelemy'            => 'America/Puerto_Rico',
		'America/St_Kitts'                 => 'America/Puerto_Rico',
		'America/St_Lucia'                 => 'America/Puerto_Rico',
		'America/St_Thomas'                => 'America/Puerto_Rico',
		'America/St_Vincent'               => 'America/Puerto_Rico',
		'America/Thunder_Bay'              => 'America/Toronto',
		'America/Tortola'                  => 'America/Puerto_Rico',
		'America/Virgin'                   => 'America/Puerto_Rico',
		'America/Yellowknife'              => 'America/Edmonton',
		'Antarctica/DumontDUrville'        => 'Pacific/Port_Moresby',
		'Antarctica/McMurdo'               => 'Pacific/Auckland',
		'Antarctica/South_Pole'            => 'Pacific/Auckland',
		'Antarctica/Syowa'                 => 'Asia/Riyadh',
		'Arctic/Longyearbyen'              => 'Europe/Berlin',
		'Asia/Aden'                        => 'Asia/Riyadh',
		'Asia/Ashkhabad'                   => 'Asia/Ashgabat',
		'Asia/Bahrain'                     => 'Asia/Qatar',
		'Asia/Brunei'                      => 'Asia/Kuching',
		'Asia/Calcutta'                    => 'Asia/Kolkata',
		'Asia/Choibalsan'                  => 'Asia/Ulaanbaatar',
		'Asia/Chongqing'                   => 'Asia/Shanghai',
		'Asia/Chungking'                   => 'Asia/Shanghai',
		'Asia/Dacca'                       => 'Asia/Dhaka',
		'Asia/Harbin'                      => 'Asia/Shanghai',
		'Asia/Istanbul'                    => 'Europe/Istanbul',
		'Asia/Kashgar'                     => 'Asia/Urumqi',
		'Asia/Katmandu'                    => 'Asia/Kathmandu',
		'Asia/Kuala_Lumpur'                => 'Asia/Singapore',
		'Asia/Kuwait'                      => 'Asia/Riyadh',
		'Asia/Macao'                       => 'Asia/Macau',
		'Asia/Muscat'                      => 'Asia/Dubai',
		'Asia/Phnom_Penh'                  => 'Asia/Bangkok',
		'Asia/Rangoon'                     => 'Asia/Yangon',
		'Asia/Saigon'                      => 'Asia/Ho_Chi_Minh',
		'Asia/Tel_Aviv'                    => 'Asia/Jerusalem',
		'Asia/Thimbu'                      => 'Asia/Thimphu',
		'Asia/Ujung_Pandang'               => 'Asia/Makassar',
		'Asia/Ulan_Bator'                  => 'Asia/Ulaanbaatar',
		'Asia/Vientiane'                   => 'Asia/Bangkok',
		'Atlantic/Faeroe'                  => 'Atlantic/Faroe',
		'Atlantic/Jan_Mayen'               => 'Europe/Berlin',
		'Atlantic/Reykjavik'               => 'Africa/Abidjan',
		'Atlantic/St_Helena'               => 'Africa/Abidjan',
		'Australia/ACT'                    => 'Australia/Sydney',
		'Australia/Canberra'               => 'Australia/Sydney',
		'Australia/Currie'                 => 'Australia/Hobart',
		'Australia/LHI'                    => 'Australia/Lord_Howe',
		'Australia/NSW'                    => 'Australia/Sydney',
		'Australia/North'                  => 'Australia/Darwin',
		'Australia/Queensland'             => 'Australia/Brisbane',
		'Australia/South'                  => 'Australia/Adelaide',
		'Australia/Tasmania'               => 'Australia/Hobart',
		'Australia/Victoria'               => 'Australia/Melbourne',
		'Australia/West'                   => 'Australia/Perth',
		'Australia/Yancowinna'             => 'Australia/Broken_Hill',
		'Brazil/Acre'                      => 'America/Rio_Branco',
		'Brazil/DeNoronha'                 => 'America/Noronha',
		'Brazil/East'                      => 'America/Sao_Paulo',
		'Brazil/West'                      => 'America/Manaus',
		'CET'                              => 'Europe/Brussels',
		'Canada/Atlantic'                  => 'America/Halifax',
		'Canada/Central'                   => 'America/Winnipeg',
		'Canada/Eastern'                   => 'America/Toronto',
		'Canada/Mountain'                  => 'America/Edmonton',
		'Canada/Newfoundland'              => 'America/St_Johns',
		'Canada/Pacific'                   => 'America/Vancouver',
		'Canada/Saskatchewan'              => 'America/Regina',
		'Canada/Yukon'                     => 'America/Whitehorse',
		'Chile/Continental'                => 'America/Santiago',
		'Chile/EasterIsland'               => 'Pacific/Easter',
		'Cuba'                             => 'America/Havana',
		'EET'                              => 'Europe/Athens',
		'EST'                              => 'America/Panama',
		'Egypt'                            => 'Africa/Cairo',
		'Eire'                             => 'Europe/Dublin',
		'Europe/Amsterdam'                 => 'Europe/Brussels',
		'Europe/Belfast'                   => 'Europe/London',
		'Europe/Bratislava'                => 'Europe/Prague',
		'Europe/Busingen'                  => 'Europe/Zurich',
		'Europe/Copenhagen'                => 'Europe/Berlin',
		'Europe/Guernsey'                  => 'Europe/London',
		'Europe/Isle_of_Man'               => 'Europe/London',
		'Europe/Jersey'                    => 'Europe/London',
		'Europe/Kiev'                      => 'Europe/Kyiv',
		'Europe/Ljubljana'                 => 'Europe/Belgrade',
		'Europe/Luxembourg'                => 'Europe/Brussels',
		'Europe/Mariehamn'                 => 'Europe/Helsinki',
		'Europe/Monaco'                    => 'Europe/Paris',
		'Europe/Nicosia'                   => 'Asia/Nicosia',
		'Europe/Oslo'                      => 'Europe/Berlin',
		'Europe/Podgorica'                 => 'Europe/Belgrade',
		'Europe/San_Marino'                => 'Europe/Rome',
		'Europe/Sarajevo'                  => 'Europe/Belgrade',
		'Europe/Skopje'                    => 'Europe/Belgrade',
		'Europe/Stockholm'                 => 'Europe/Berlin',
		'Europe/Tiraspol'                  => 'Europe/Chisinau',
		'Europe/Uzhgorod'                  => 'Europe/Kyiv',
		'Europe/Vaduz'                     => 'Europe/Zurich',
		'Europe/Vatican'                   => 'Europe/Rome',
		'Europe/Zagreb'                    => 'Europe/Belgrade',
		'Europe/Zaporozhye'                => 'Europe/Kyiv',
		'GB'                               => 'Europe/London',
		'GB-Eire'                          => 'Europe/London',
		'HST'                              => 'Pacific/Honolulu',
		'Hongkong'                         => 'Asia/Hong_Kong',
		'Iceland'                          => 'Africa/Abidjan',
		'Indian/Antananarivo'              => 'Africa/Nairobi',
		'Indian/Christmas'                 => 'Asia/Bangkok',
		'Indian/Cocos'                     => 'Asia/Yangon',
		'Indian/Comoro'                    => 'Africa/Nairobi',
		'Indian/Kerguelen'                 => 'Indian/Maldives',
		'Indian/Mahe'                      => 'Asia/Dubai',
		'Indian/Mayotte'                   => 'Africa/Nairobi',
		'Indian/Reunion'                   => 'Asia/Dubai',
		'Iran'                             => 'Asia/Tehran',
		'Israel'                           => 'Asia/Jerusalem',
		'Jamaica'                          => 'America/Jamaica',
		'Japan'                            => 'Asia/Tokyo',
		'Kwajalein'                        => 'Pacific/Kwajalein',
		'Libya'                            => 'Africa/Tripoli',
		'MET'                              => 'Europe/Brussels',
		'MST'                              => 'America/Phoenix',
		'Mexico/BajaNorte'                 => 'America/Tijuana',
		'Mexico/BajaSur'                   => 'America/Mazatlan',
		'Mexico/General'                   => 'America/Mexico_City',
		'NZ'                               => 'Pacific/Auckland',
		'NZ-CHAT'                          => 'Pacific/Chatham',
		'Navajo'                           => 'America/Denver',
		'PRC'                              => 'Asia/Shanghai',
		'Pacific/Chuuk'                    => 'Pacific/Port_Moresby',
		'Pacific/Enderbury'                => 'Pacific/Kanton',
		'Pacific/Funafuti'                 => 'Pacific/Tarawa',
		'Pacific/Johnston'                 => 'Pacific/Honolulu',
		'Pacific/Majuro'                   => 'Pacific/Tarawa',
		'Pacific/Midway'                   => 'Pacific/Pago_Pago',
		'Pacific/Pohnpei'                  => 'Pacific/Guadalcanal',
		'Pacific/Ponape'                   => 'Pacific/Guadalcanal',
		'Pacific/Saipan'                   => 'Pacific/Guam',
		'Pacific/Samoa'                    => 'Pacific/Pago_Pago',
		'Pacific/Truk'                     => 'Pacific/Port_Moresby',
		'Pacific/Wake'                     => 'Pacific/Tarawa',
		'Pacific/Wallis'                   => 'Pacific/Tarawa',
		'Pacific/Yap'                      => 'Pacific/Port_Moresby',
		'Poland'                           => 'Europe/Warsaw',
		'Portugal'                         => 'Europe/Lisbon',
		'ROC'                              => 'Asia/Taipei',
		'ROK'                              => 'Asia/Seoul',
		'Singapore'                        => 'Asia/Singapore',
		'Turkey'                           => 'Europe/Istanbul',
		'US/Alaska'                        => 'America/Anchorage',
		'US/Aleutian'                      => 'America/Adak',
		'US/Arizona'                       => 'America/Phoenix',
		'US/Central'                       => 'America/Chicago',
		'US/East-Indiana'                  => 'America/Indiana/Indianapolis',
		'US/Eastern'                       => 'America/New_York',
		'US/Hawaii'                        => 'Pacific/Honolulu',
		'US/Indiana-Starke'                => 'America/Indiana/Knox',
		'US/Michigan'                      => 'America/Detroit',
		'US/Mountain'                      => 'America/Denver',
		'US/Pacific'                       => 'America/Los_Angeles',
		'US/Samoa'                         => 'Pacific/Pago_Pago',
		'W-SU'                             => 'Europe/Moscow',
		'WET'                              => 'Europe/Lisbon',
	);
}
