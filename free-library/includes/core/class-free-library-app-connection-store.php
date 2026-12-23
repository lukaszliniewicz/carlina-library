<?php
/**
 * Stored passwords for reading apps (ADR-0192).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One row for each app a person has connected. Only a hash of the password is kept.
 */
final class Free_Library_App_Connection_Store {
	const LIMIT       = 20;
	const NAME_LENGTH = 80;
	const LENGTH      = 16;
	// 32 characters that are hard to confuse: no l, o, 0 or 1.
	const ALPHABET       = 'abcdefghijkmnpqrstuvwxyz23456789';
	const TOUCH_INTERVAL = 600;

	/**
	 * Make a password for one app. It is returned here and can never be read again.
	 *
	 * @param int    $user_id Owner.
	 * @param string $name    What the person calls the app.
	 * @return array{app:array<string,mixed>,password:string}|WP_Error
	 */
	public static function create( int $user_id, string $name ) {
		global $wpdb;
		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name || mb_strlen( $name ) > self::NAME_LENGTH ) {
			return new WP_Error( 'reading_app_name', __( 'Give the app a name of up to 80 characters.', 'free-library' ), array( 'status' => 400 ) );
		}
		$existing = self::for_user( $user_id );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		if ( count( $existing ) >= self::LIMIT ) {
			return new WP_Error( 'reading_apps_limit', __( 'You have connected as many apps as allowed. Remove one first.', 'free-library' ), array( 'status' => 409 ) );
		}

		$password = '';
		for ( $position = 0; $position < self::LENGTH; $position++ ) {
			$password .= self::ALPHABET[ random_int( 0, strlen( self::ALPHABET ) - 1 ) ];
		}
		$row = array(
			'user_id'     => $user_id,
			'name'        => $name,
			'secret_hash' => self::hash( Free_Library_App_Access::fingerprint( $password ) ),
			'created_at'  => gmdate( 'Y-m-d H:i:s' ),
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- The plugin's own table.
		if ( 1 !== $wpdb->insert( self::table(), $row, array( '%d', '%s', '%s', '%s' ) ) ) {
			return self::unavailable();
		}
		unset( $row['secret_hash'] );

		return array(
			'app'      => array( 'id' => (int) $wpdb->insert_id ) + $row + array(
				'last_used_at'  => null,
				'last_used_for' => null,
			),
			'password' => $password,
		);
	}

	/**
	 * A person's connected apps, oldest first, without the hashes.
	 *
	 * @param int $user_id Owner.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	public static function for_user( int $user_id ) {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A withdrawn password must disappear at once.
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, user_id, name, created_at, last_used_at, last_used_for FROM %i WHERE user_id = %d ORDER BY id ASC', self::table(), $user_id ),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return self::unavailable();
		}
		return array_values( $rows );
	}

	/**
	 * Withdraw one of the person's own passwords.
	 *
	 * @param int $user_id Owner.
	 * @param int $id      Connection.
	 * @return bool|WP_Error False when the person has no such connection.
	 */
	public static function revoke( int $user_id, int $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A withdrawal must take effect at once.
		$deleted = $wpdb->delete(
			self::table(),
			array(
				'id'      => $id,
				'user_id' => $user_id,
			),
			array( '%d', '%d' )
		);
		return false === $deleted ? self::unavailable() : $deleted > 0;
	}

	/**
	 * The connection a password opens, if any.
	 *
	 * @param string $fingerprint Lower-case MD5 of the password.
	 * @return array<string,mixed>|WP_Error|null Null when no connection has this password.
	 */
	public static function find_by_fingerprint( string $fingerprint ) {
		global $wpdb;
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A withdrawn password must stop working at once.
		$row = $wpdb->get_row(
			$wpdb->prepare( 'SELECT id, user_id, name, created_at, last_used_at, last_used_for FROM %i WHERE secret_hash = %s', self::table(), self::hash( $fingerprint ) ),
			ARRAY_A
		);
		if ( ! empty( $wpdb->last_error ) ) {
			return self::unavailable();
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Note that a connection was used, at most once in ten minutes for each purpose.
	 *
	 * @param array<string,mixed> $row     Connection.
	 * @param string              $purpose 'catalogue' or 'position'.
	 * @return void
	 */
	public static function touch( array $row, string $purpose ): void {
		global $wpdb;
		$id  = (int) $row['id'];
		$key = 'free_library_app_used_' . $id . '_' . $purpose;
		if ( get_transient( $key ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$noted = $wpdb->update(
			self::table(),
			array(
				'last_used_at'  => gmdate( 'Y-m-d H:i:s' ),
				'last_used_for' => $purpose,
			),
			array( 'id' => $id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		if ( false !== $noted ) {
			// Apps ask often, so spare the table a write on every request.
			set_transient( $key, 1, self::TOUCH_INTERVAL );
		}
	}

	/**
	 * What is stored for a fingerprint. Enough for a random secret of this length.
	 *
	 * @param string $fingerprint Lower-case MD5 of the password.
	 */
	private static function hash( string $fingerprint ): string {
		return hash( 'sha256', $fingerprint );
	}

	/** The connections table. */
	private static function table(): string {
		return (string) Free_Library_Database::instance()->get_table_name( 'app_connections' );
	}

	/** The one answer for a database that did not do as asked. */
	private static function unavailable(): WP_Error {
		return new WP_Error( 'reading_apps_unavailable', __( 'Reading apps are temporarily unavailable. Please retry.', 'free-library' ), array( 'status' => 500 ) );
	}
}
