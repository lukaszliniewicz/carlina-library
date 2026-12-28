<?php
/**
 * Durable, identifier-only sharing notification outbox.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Checked persistence and bounded leases; delivery never holds a transaction. */
final class Free_Library_Share_Notification_Store {
	/**
	 * Canonical table.
	 *
	 * @var string
	 */
	private string $table;
	/**
	 * Captured UTC clock.
	 *
	 * @var int
	 */
	private int $now;
	/**
	 * Real clock at capture, for elapsed lease expiry.
	 *
	 * @var int
	 */
	private int $started;

	/**
	 * Capture the original database and one clock for a bounded worker invocation.
	 *
	 * @param wpdb     $db Original database.
	 * @param int|null $now Optional deterministic UTC clock.
	 */
	public function __construct( private readonly wpdb $db, ?int $now = null ) {
		$this->started = time();
		$this->now     = $now ?? $this->started;
		$table         = self::checked( $db, static fn() => Free_Library_Database::instance()->get_table_name( 'share_notifications' ) );
		$this->table   = is_string( $table ) ? $table : '';
	}

	/**
	 * Validate native IDs without truncation, float coercion or overflow.
	 *
	 * @param mixed $value Native value.
	 * @return int|false
	 */
	public static function positive_id( mixed $value ): int|false {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : false;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			return false;
		}
		$max = (string) PHP_INT_MAX;
		return strlen( $value ) < strlen( $max ) || ( strlen( $value ) === strlen( $max ) && strcmp( $value, $max ) <= 0 ) ? (int) $value : false;
	}

	/**
	 * Contain native diagnostics, callbacks, exceptions and global-handle drift.
	 *
	 * @param wpdb     $db Original database.
	 * @param callable $operation Finite operation.
	 * @return mixed
	 */
	public static function checked( wpdb $db, callable $operation ): mixed {
		$previous = null;
		try {
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $db ) {
				return self::unavailable();
			}
			$previous = $db->suppress_errors( true );
			if ( ! self::valid_suppression( $previous ) ) {
				return self::unavailable();
			}
			$db->last_error = '';
			$result         = $operation();
			return self::clean( $db ) ? $result : self::unavailable();
		} catch ( Throwable $error ) {
			return self::unavailable();
		} finally {
			$db->last_error = '';
			if ( is_bool( $previous ) ) {
				try {
					$restored = $db->suppress_errors( $previous );
					if ( ! self::valid_suppression( $restored ) || ! self::clean( $db ) ) {
						return self::unavailable();
					}
				} catch ( Throwable $error ) {
					return self::unavailable();
				} finally {
					$db->last_error = '';
				}
			}
		}
	}

	/**
	 * Validate a native suppression acknowledgement independently of core stubs.
	 *
	 * @param mixed $value Native return value.
	 * @return bool
	 */
	private static function valid_suppression( mixed $value ): bool {
		return is_bool( $value );
	}

	/**
	 * Check fresh diagnostics and ownership after native calls and callbacks.
	 *
	 * @param wpdb $db Original database.
	 * @return bool
	 * @phpstan-impure
	 */
	public static function clean( wpdb $db ): bool {
		return '' === $db->last_error && ( $GLOBALS['wpdb'] ?? null ) === $db;
	}

	/**
	 * Neutral dependency failure without diagnostic or resource data.
	 *
	 * @return WP_Error
	 */
	public static function unavailable(): WP_Error {
		return new WP_Error( 'share_notification_unavailable', 'Library share notification is unavailable.', array( 'status' => 503 ) );
	}

	/**
	 * Add to each person of a share list what became of the notice to them:
	 * `sent`, `waiting`, `failed`, or null where there is nothing to say. A list
	 * is still answered when this cannot be read.
	 *
	 * @param list<array<string,mixed>> $users People, each with `id`.
	 * @param string                    $entity_type `item` or `collection`.
	 * @param int                       $id Entity.
	 * @return list<array<string,mixed>>
	 */
	public static function with_notices( array $users, string $entity_type, int $id ): array {
		global $wpdb;
		$notices = array();
		if ( $users ) {
			try {
				$database = Free_Library_Database::instance();
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The current state of delivery, never cached.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT a.user_id, n.state, n.email_status FROM %i a JOIN %i n ON n.id = a.id WHERE a.entity_type = %s AND a.entity_id = %d', $database->get_table_name( 'shared_access' ), $database->get_table_name( 'share_notifications' ), $entity_type, $id ) );
				foreach ( is_array( $rows ) ? $rows : array() as $row ) {
					$notices[ (int) $row->user_id ] = self::notice( (string) $row->state, (string) $row->email_status );
				}
				$wpdb->last_error = '';
			} catch ( Throwable $error ) {
				$notices = array();
			}
		}
		return array_map( static fn( array $user ): array => $user + array( 'notice' => $notices[ (int) $user['id'] ] ?? null ), $users );
	}

	/**
	 * What became of the email of one event.
	 *
	 * @param string $state State of the event.
	 * @param string $email Status of its email channel.
	 * @return string|null
	 */
	private static function notice( string $state, string $email ): ?string {
		if ( 'sent' === $email ) {
			return 'sent';
		}
		if ( 'pending' !== $email ) {
			return null;
		}
		if ( 'failed' === $state ) {
			return 'failed';
		}
		return in_array( $state, array( 'pending', 'processing' ), true ) ? 'waiting' : null;
	}

	/**
	 * Insert and prove an exact event inside the sharing owner's transaction.
	 *
	 * @param wpdb   $db Captured owner.
	 * @param string $table Admitted canonical outbox.
	 * @param int    $id Actual grant incarnation.
	 * @param int    $sender Sender.
	 * @param string $date Checked grant timestamp.
	 * @param int    $connection Admitted native connection.
	 * @param string $token Admitted transaction fence.
	 * @return bool
	 */
	public static function enqueue( wpdb $db, string $table, int $id, int $sender, string $date, int $connection, string $token ): bool {
		$sql = self::checked( $db, static fn() => $db->prepare( "INSERT INTO %i (id, sender_id, created_at, state, attempts, next_attempt_at, lease_token, lease_until, email_status, in_app_status, push_status) SELECT %d, %d, %s, 'pending', 0, %s, NULL, NULL, 'pending', 'pending', 'pending' WHERE CONNECTION_ID() = %d AND @free_library_sharing_owner = %s", $table, $id, $sender, $date, $date, $connection, $token ) );
		if ( ! is_string( $sql ) || 1 !== self::checked( $db, static fn() => $db->query( $sql ) ) ) {
			return false;
		}
		$sql  = self::checked( $db, static fn() => $db->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 2 FOR UPDATE', $table, $id ) );
		$rows = is_string( $sql ) ? self::checked( $db, static fn() => $db->get_results( $sql, ARRAY_A ) ) : null;
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || 1 !== count( $rows ) || ! self::valid_row( $rows[0] ) ) {
			return false;
		}
		$row = $rows[0];
		return self::positive_id( $row['id'] ) === $id && self::positive_id( $row['sender_id'] ) === $sender && $row['created_at'] === $date && $row['next_attempt_at'] === $date && 'pending' === $row['state'] && 0 === (int) $row['attempts'] && null === $row['lease_token'] && null === $row['lease_until'] && 'pending' === $row['email_status'] && 'pending' === $row['in_app_status'] && 'pending' === $row['push_status'];
	}

	/**
	 * Admit the complete durable row before using any delivery state.
	 *
	 * @param mixed $row Native row.
	 * @return bool
	 */
	public static function valid_row( mixed $row ): bool {
		if ( ! is_array( $row ) || 11 !== count( $row ) || false === self::positive_id( $row['id'] ?? null ) || false === self::positive_id( $row['sender_id'] ?? null ) || ! in_array( $row['state'] ?? null, array( 'pending', 'processing', 'complete', 'cancelled', 'failed' ), true ) ) {
			return false;
		}
		$attempts = $row['attempts'] ?? null;
		if ( ! in_array( $attempts, array( 0, 1, 2, 3, 4, 5, '0', '1', '2', '3', '4', '5' ), true ) ) {
			return false;
		}
		foreach ( array( 'created_at', 'next_attempt_at' ) as $key ) {
			if ( ! self::date( $row[ $key ] ?? null ) ) {
				return false;
			}
		}
		foreach ( array( 'lease_token', 'lease_until' ) as $key ) {
			if ( ! array_key_exists( $key, $row ) ) {
				return false;
			}
		}
		if ( null !== $row['lease_token'] && ( ! is_string( $row['lease_token'] ) || 1 !== preg_match( '/^[a-zA-Z0-9-]{1,64}$/D', $row['lease_token'] ) ) ) {
			return false;
		}
		if ( null !== $row['lease_until'] && ! self::date( $row['lease_until'] ) ) {
			return false;
		}
		if ( 'processing' === $row['state'] && ( null === $row['lease_token'] || null === $row['lease_until'] ) ) {
			return false;
		}
		foreach ( array( 'email_status', 'in_app_status', 'push_status' ) as $key ) {
			if ( ! in_array( $row[ $key ] ?? null, array( 'pending', 'sent', 'skipped' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check a stored native MySQL date.
	 *
	 * @param mixed $value Native date.
	 * @return bool
	 */
	private static function date( mixed $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		return false !== $date && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Execute one finite prepared native operation.
	 *
	 * @param string $method Native query or read.
	 * @param string $template Fixed SQL.
	 * @param array  $values Prepared values after canonical table.
	 * @phpstan-param list<mixed> $values
	 * @return mixed
	 */
	private function run( string $method, string $template, array $values = array() ): mixed {
		if ( '' === $this->table ) {
			return self::unavailable();
		}
		$sql = self::checked( $this->db, fn() => $this->db->prepare( $template, $this->table, ...$values ) );
		return is_string( $sql ) ? self::checked( $this->db, fn() => 'get_results' === $method ? $this->db->get_results( $sql, ARRAY_A ) : $this->db->query( $sql ) ) : self::unavailable();
	}

	/**
	 * Claim at most 25 due rows with independent atomic lease compare-and-swap.
	 *
	 * @return list<array<string,mixed>>|WP_Error
	 */
	public function claim(): array|WP_Error {
		$now  = gmdate( 'Y-m-d H:i:s', $this->now );
		$rows = $this->run( 'get_results', "SELECT * FROM %i WHERE (state = 'pending' AND next_attempt_at <= %s) OR (state = 'processing' AND lease_until <= %s) ORDER BY next_attempt_at, id LIMIT 25", array( $now, $now ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 25 ) {
			return self::unavailable();
		}
		$seen = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_row( $row ) || isset( $seen[ (int) $row['id'] ] ) ) {
				return self::unavailable();
			}
			$seen[ (int) $row['id'] ] = true;
		}
		$claimed = array();
		foreach ( $rows as $row ) {
			if ( ! in_array( $row['state'], array( 'pending', 'processing' ), true ) || ( 'pending' === $row['state'] ? $row['next_attempt_at'] > $now : $row['lease_until'] > $now ) ) {
				return self::unavailable();
			}
			if ( 5 === (int) $row['attempts'] ) {
				$this->run( 'query', "UPDATE %i SET state = 'failed', lease_token = NULL, lease_until = NULL WHERE id = %d AND attempts = 5 AND ((state = 'pending' AND next_attempt_at <= %s) OR (state = 'processing' AND lease_until <= %s))", array( (int) $row['id'], $now, $now ) );
				continue;
			}
			try {
				$token = wp_generate_uuid4();
			} catch ( Throwable $error ) {
				return self::unavailable();
			}
			$until  = gmdate( 'Y-m-d H:i:s', $this->now + 900 );
			$result = $this->run( 'query', "UPDATE %i SET state = 'processing', attempts = attempts + 1, lease_token = %s, lease_until = %s WHERE id = %d AND attempts = %d AND ((state = 'pending' AND next_attempt_at <= %s) OR (state = 'processing' AND lease_until <= %s))", array( $token, $until, (int) $row['id'], (int) $row['attempts'], $now, $now ) );
			if ( 0 === $result ) {
				continue;
			}
			if ( 1 !== $result ) {
				return self::unavailable();
			}
			$proof    = $this->run( 'get_results', 'SELECT * FROM %i WHERE id = %d LIMIT 2', array( (int) $row['id'] ) );
			$expected = array_replace(
				$row,
				array(
					'state'       => 'processing',
					'attempts'    => (int) $row['attempts'] + 1,
					'lease_token' => $token,
					'lease_until' => $until,
				)
			);
			if ( ! is_array( $proof ) || ! array_is_list( $proof ) || 1 !== count( $proof ) || ! self::valid_row( $proof[0] ) ) {
				return self::unavailable();
			}
			foreach ( array( 'id', 'sender_id', 'attempts' ) as $key ) {
				$proof[0][ $key ] = (int) $proof[0][ $key ];
				$expected[ $key ] = (int) $expected[ $key ];
			}
			ksort( $proof[0] );
			ksort( $expected );
			if ( $proof[0] !== $expected ) {
				return self::unavailable();
			}
			$claimed[] = $proof[0];
		}
		return $claimed;
	}

	/**
	 * Persist channel success under an unexpired exact lease before proceeding.
	 *
	 * @param array<string,mixed> $job Claimed row.
	 * @param string              $channel Finite channel.
	 * @param string              $status Sent or skipped.
	 * @return bool
	 */
	public function channel( array $job, string $channel, string $status ): bool {
		if ( ! self::valid_row( $job ) || ! in_array( $channel, array( 'email', 'in_app', 'push' ), true ) || ! in_array( $status, array( 'sent', 'skipped' ), true ) ) {
			return false;
		}
		return 1 === $this->run( 'query', "UPDATE %i SET %i = %s WHERE id = %d AND state = 'processing' AND lease_token = %s AND lease_until > %s AND %i = 'pending'", array( $channel . '_status', $status, (int) $job['id'], $job['lease_token'], gmdate( 'Y-m-d H:i:s', $this->now + max( 0, time() - $this->started ) ), $channel . '_status' ) );
	}

	/**
	 * Freshly prove the exact unexpired lease before any external channel call.
	 *
	 * @param array<string,mixed> $job Claimed row.
	 * @return bool
	 */
	public function owns( array $job ): bool {
		if ( ! self::valid_row( $job ) ) {
			return false;
		}
		$rows = $this->run( 'get_results', 'SELECT * FROM %i WHERE id = %d LIMIT 2', array( (int) $job['id'] ) );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || 1 !== count( $rows ) || ! self::valid_row( $rows[0] ) ) {
			return false;
		}
		$row = $rows[0];
		return 'processing' === $row['state'] && $row['lease_token'] === $job['lease_token'] && $row['lease_until'] > gmdate( 'Y-m-d H:i:s', $this->now + max( 0, time() - $this->started ) ) && (int) $row['attempts'] === (int) $job['attempts'] && $row['email_status'] === $job['email_status'] && $row['in_app_status'] === $job['in_app_status'] && $row['push_status'] === $job['push_status'];
	}

	/**
	 * Read the next bounded wakeup without schema mutation.
	 *
	 * @return int|WP_Error|null
	 */
	public function next_due(): int|WP_Error|null {
		$rows = $this->run( 'get_results', "SELECT * FROM %i WHERE state IN ('pending', 'processing') ORDER BY CASE WHEN state = 'processing' THEN lease_until ELSE next_attempt_at END, id LIMIT 1" );
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > 1 ) {
			return self::unavailable();
		}
		if ( array() === $rows ) {
			return null;
		}
		if ( ! self::valid_row( $rows[0] ) || ! in_array( $rows[0]['state'], array( 'pending', 'processing' ), true ) ) {
			return self::unavailable();
		}
		$date  = 'processing' === $rows[0]['state'] ? $rows[0]['lease_until'] : $rows[0]['next_attempt_at'];
		$value = strtotime( $date . ' UTC' );
		return false === $value ? self::unavailable() : $value;
	}

	/**
	 * Finalize or retry while retaining the event as a permanent dedupe witness.
	 *
	 * @param array<string,mixed> $job Claimed row.
	 * @param string              $state Complete, cancelled or retry.
	 * @return bool
	 */
	public function finish( array $job, string $state ): bool {
		if ( ! self::valid_row( $job ) || ! in_array( $state, array( 'complete', 'cancelled', 'retry' ), true ) ) {
			return false;
		}
		$state = 'retry' === $state ? ( (int) $job['attempts'] >= 5 ? 'failed' : 'pending' ) : $state;
		$next  = gmdate( 'Y-m-d H:i:s', $this->now + min( 240, 30 * ( 2 ** max( 0, (int) $job['attempts'] - 1 ) ) ) );
		return 1 === $this->run( 'query', "UPDATE %i SET state = %s, next_attempt_at = %s, lease_token = NULL, lease_until = NULL WHERE id = %d AND state = 'processing' AND lease_token = %s AND lease_until > %s", array( $state, $next, (int) $job['id'], $job['lease_token'], gmdate( 'Y-m-d H:i:s', $this->now + max( 0, time() - $this->started ) ) ) );
	}
}
