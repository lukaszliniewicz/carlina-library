<?php
/**
 * The proposals of an imported catalogue file: appended batch by batch, or discarded with their source.
 *
 * A record with a title is one proposal, in the order of the file, so their
 * number says how far the import is. The source row is locked and the number
 * checked again before each write, so two runs cannot write a batch twice.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/trait-free-library-source-store.php';

if ( ! class_exists( 'Free_Library_Source_Work_Payload', false ) ) {
	require_once __DIR__ . '/class-free-library-source-work-payload.php';
}

/**
 * Persist the works of catalogue files. Such a proposal belongs to no scan and has no files.
 */
final class Free_Library_Catalogue_Import_Store {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;

	/**
	 * How many works of a source have been read.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return int|null Null when it cannot be read.
	 */
	public function read_count( string $source_uuid ): ?int {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT COUNT(*) AS works FROM {$tables['proposals']} p INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE s.source_uuid = %s", array( $source_uuid ) );
		return is_array( $row ) ? self::count_int( $row['works'] ?? null ) : null;
	}

	/**
	 * The number of the last record of the file that became a work, so that a slice need not clean the ones before.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return int|null 0 before the first one; null when it cannot be read.
	 */
	public function last_record( string $source_uuid ): ?int {
		$tables = $this->tables();
		if ( null === $tables ) {
			return null;
		}
		$row = $this->row( "SELECT p.payload FROM {$tables['proposals']} p INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE s.source_uuid = %s ORDER BY p.id DESC LIMIT 1", array( $source_uuid ) );
		if ( null === $row ) {
			return 0;
		}
		$payload = is_array( $row ) ? json_decode( (string) $row['payload'], true ) : null;
		return is_int( $payload['record'] ?? null ) ? $payload['record'] : null;
	}

	/**
	 * Add the next works of a source, all or none.
	 *
	 * @param string                    $source_uuid Source uuid.
	 * @param int                       $expected    Works already there.
	 * @param list<array<string,mixed>> $works       Payloads with their `kind`.
	 * @return array{state:'ok'|'conflict'|'gone'|'failed'} `conflict` when the number moved, `gone` when the source is not there.
	 */
	public function append( string $source_uuid, int $expected, array $works ): array {
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null === $tables || null === $timestamp || ! $this->begin_transaction() ) {
			return array( 'state' => 'failed' );
		}
		try {
			$source = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1 FOR UPDATE", array( $source_uuid ) );
			if ( ! is_array( $source ) ) {
				$this->rollback();
				return array( 'state' => null === $source ? 'gone' : 'failed' );
			}
			$source_id = self::positive_int( $source['id'] ?? null );
			$held      = null === $source_id ? null : $this->row( "SELECT COUNT(*) AS works FROM {$tables['proposals']} WHERE source_id = %d", array( $source_id ) );
			$held      = is_array( $held ) ? self::count_int( $held['works'] ?? null ) : null;
			if ( null === $held || $held !== $expected ) {
				$this->rollback();
				return array( 'state' => null === $held ? 'failed' : 'conflict' );
			}
			foreach ( $works as $work ) {
				$encoded = Free_Library_Source_Work_Payload::encode( $work, array() );
				if ( 'accepted' !== $encoded['state'] || 1 !== $this->write(
					"INSERT INTO {$tables['proposals']} (proposal_uuid, source_id, proposal_kind, proposal_state, revision, payload, payload_fingerprint, first_scan_id, last_scan_id, created_at, updated_at) VALUES (%s, %d, %s, 'open', 1, %s, %s, 0, 0, %s, %s)",
					array( self::uuid(), $source_id, $work['kind'], $encoded['payload'], $encoded['fingerprint'], $timestamp, $timestamp )
				) ) {
					$this->rollback();
					return array( 'state' => 'failed' );
				}
			}
			return array( 'state' => $this->commit() ? 'ok' : 'failed' );
		} catch ( Throwable $exception ) {
			$this->rollback();
			return array( 'state' => 'failed' );
		}
	}

	/**
	 * Delete a source with its proposals and configurations, while none of its works was added.
	 *
	 * A job that waits for the source finds it gone, and the runner sets it aside.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array{state:'ok'|'has_works'|'gone'|'failed'}
	 */
	public function discard( string $source_uuid ): array {
		$tables = $this->tables();
		if ( null === $tables || ! $this->begin_transaction() ) {
			return array( 'state' => 'failed' );
		}
		try {
			$source = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1 FOR UPDATE", array( $source_uuid ) );
			if ( ! is_array( $source ) ) {
				$this->rollback();
				return array( 'state' => null === $source ? 'gone' : 'failed' );
			}
			$id   = (int) $source['id'];
			$rows = $this->rows( "SELECT proposal_state FROM {$tables['proposals']} WHERE source_id = %d ORDER BY id ASC FOR UPDATE", array( $id ) );
			if ( null === $rows ) {
				$this->rollback();
				return array( 'state' => 'failed' );
			}
			// One that is accepted is about to become a draft.
			if ( array_intersect( array_column( $rows, 'proposal_state' ), array( 'accepted', 'applied' ) ) ) {
				$this->rollback();
				return array( 'state' => 'has_works' );
			}
			$deletions = array(
				array( "DELETE FROM {$tables['reservations']} WHERE proposal_id IN (SELECT id FROM {$tables['proposals']} WHERE source_id = %d)", $id ),
				array( "DELETE FROM {$tables['proposals']} WHERE source_id = %d", $id ),
				array( "DELETE FROM {$tables['configurations']} WHERE source_uuid = %s", $source_uuid ),
				array( "DELETE FROM {$tables['sources']} WHERE id = %d", $id ),
			);
			foreach ( $deletions as list( $sql, $value ) ) {
				if ( null === $this->write( $sql, array( $value ) ) ) {
					$this->rollback();
					return array( 'state' => 'failed' );
				}
			}
			return array( 'state' => $this->commit() ? 'ok' : 'failed' );
		} catch ( Throwable $exception ) {
			$this->rollback();
			return array( 'state' => 'failed' );
		}
	}

	/**
	 * Table names once the schema is verified.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		if ( $this->rollback_unconfirmed || null !== $this->schema_ready() ) {
			return null;
		}
		return array(
			'sources'        => $this->table_prefix . 'catalogue_sources',
			'configurations' => $this->table_prefix . 'source_configurations',
			'proposals'      => $this->table_prefix . 'source_proposals',
			'reservations'   => $this->table_prefix . 'source_apply_reservations',
		);
	}

	/** A random version 4 uuid. */
	private static function uuid(): string {
		$bytes    = random_bytes( 16 );
		$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
		$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
		return vsprintf( '%s%s-%s-%s-%s-%s%s%s', str_split( bin2hex( $bytes ), 4 ) );
	}

	/**
	 * A failure envelope, as the shared store code expects one.
	 *
	 * @param string $reason Reason.
	 * @param string $state  State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'reason_code'    => $reason,
		);
	}
}
