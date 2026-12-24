<?php
/**
 * Named database locks, so that two requests never do the same work at once.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Takes and releases a lock of this site.
 *
 * The database server frees a lock by itself when the connection that holds it
 * closes. Taking one twice on the same connection works, and needs two releases.
 */
final class Lock {

	/**
	 * Takes a lock.
	 *
	 * @param string $what Which work it is for, such as "import".
	 * @param int    $wait Seconds to wait while another request holds it.
	 * @return bool Whether this request holds it now.
	 */
	public static function take( string $what, int $wait = 0 ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::name( $what ), $wait ) );
	}

	/**
	 * Releases a lock that take() gave.
	 *
	 * @param string $what The same as for take().
	 */
	public static function release( string $what ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::name( $what ) ) );
	}

	/**
	 * The lock's name on the database server.
	 *
	 * All databases of a server share their lock names, and many sites have the
	 * same table prefix, so the name holds the database too. It is hashed
	 * because MySQL allows 64 characters at most.
	 *
	 * @param string $what Which work it is for.
	 */
	private static function name( string $what ): string {
		global $wpdb;
		// A site on SQLite can do without DB_NAME, as WordPress itself allows.
		return 'datelark_' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $wpdb->prefix . '|' . $what );
	}
}
