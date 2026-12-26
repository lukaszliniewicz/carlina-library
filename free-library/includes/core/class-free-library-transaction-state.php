<?php
/**
 * Observe the current database transaction state.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Probes MySQL/MariaDB transaction state without owning completion.
 */
final class Free_Library_Transaction_State {
	/**
	 * Uses one shared savepoint probe without a MariaDB-only variable.
	 * A released savepoint proves an active transaction; error 1305 after a
	 * successful SAVEPOINT proves that autocommit discarded the savepoint.
	 * A diagnostic read also needs an exactly empty database error cell. All
	 * other outcomes are unknown. Every exit attempts to restore captured error
	 * suppression; a restoration failure makes the result unavailable. The random name
	 * cannot shadow a caller's savepoint and no persistent application state changes.
	 *
	 * @phpstan-impure
	 *
	 * @param object $db WordPress-compatible database port with a writable error cell.
	 * @return bool|null Active, idle, or unavailable.
	 */
	public static function is_active( $db ) {
		try {
			$name     = 'free_library_command_guard_' . bin2hex( random_bytes( 16 ) );
			$previous = $db->suppress_errors( true );
			try {
				$db->last_error = '';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed prefix and cryptographically random hexadecimal; no input identifier.
				$saved = $db->query( "SAVEPOINT {$name}" );
				if ( false === $saved || '' !== ( $db->last_error ?? null ) ) {
					return null;
				}
				$db->last_error = '';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same generated safe identifier as SAVEPOINT.
				$released = $db->query( "RELEASE SAVEPOINT {$name}" );
				if ( false !== $released && '' === ( $db->last_error ?? null ) ) {
					return true;
				}
				$db->last_error = '';
				$diagnostic     = $db->get_row( 'SHOW ERRORS LIMIT 1', defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
				if ( '' !== ( $db->last_error ?? null ) || ! is_array( $diagnostic ) || ! in_array( $diagnostic['Code'] ?? null, array( 1305, '1305' ), true ) ) {
					return null;
				}
				return false;
			} finally {
				try {
					$db->last_error = '';
				} finally {
					$db->suppress_errors( (bool) $previous );
				}
			}
		} catch ( Throwable $error ) {
			return null;
		}
	}

	/**
	 * The number of the connection, read from the client without a query.
	 *
	 * WordPress connects again without a word when the connection is lost, and
	 * repeats the statement there. A commit that is repeated commits nothing,
	 * so whoever commits compares this with what it was at the start.
	 *
	 * @phpstan-impure
	 *
	 * @param object $db WordPress-compatible database port.
	 * @return int|null Null when the port does not say.
	 */
	public static function connection( $db ): ?int {
		$link = $db->dbh ?? null;
		return is_object( $link ) && isset( $link->thread_id ) ? (int) $link->thread_id : null;
	}

	/**
	 * Whether a statement failed because somebody else is changing the same rows:
	 * a deadlock, a lock that took too long, or, in MariaDB from 11.6.2, a row that
	 * changed since the transaction first read. Trying again can then help.
	 *
	 * @param string $message Error of the statement.
	 */
	public static function is_contention( string $message ): bool {
		return false !== stripos( $message, 'try restarting transaction' ) || false !== stripos( $message, 'deadlock' ) || false !== stripos( $message, 'lock wait timeout' );
	}
}
