<?php
/**
 * The current time, in one place.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Gives the engine and the daily job the current time.
 *
 * Tests freeze it at a fixed date, so expected dates never depend on the day
 * the tests run.
 */
final class Clock {

	/**
	 * Frozen time, or null for the real time.
	 *
	 * @var \DateTimeImmutable|null
	 */
	private static ?\DateTimeImmutable $frozen = null;

	/**
	 * The current time in UTC.
	 */
	public static function now(): \DateTimeImmutable {
		return self::$frozen ?? new \DateTimeImmutable( 'now', new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Freezes the clock at a given time, or unfreezes it with null.
	 *
	 * @param \DateTimeImmutable|null $at Time to freeze at.
	 */
	public static function freeze( ?\DateTimeImmutable $at ): void {
		self::$frozen = $at ? $at->setTimezone( new \DateTimeZone( 'UTC' ) ) : null;
	}
}
