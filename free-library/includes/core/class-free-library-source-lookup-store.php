<?php
/**
 * The lookup switch of each source, the answers, and the proposals they are for.
 *
 * One answer serves every source. The switch is a column of the source's row,
 * written apart from the registry: turning it changes neither the source's
 * revision nor its configuration, so nothing is read again. Every method that
 * gives answers to a source or lists what to ask for reads the switch first.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Lookup_Rules', false ) ) {
	require_once __DIR__ . '/class-free-library-source-lookup-rules.php';
}

/**
 * Database of the lookups. A read or write that fails gives null or false.
 */
final class Free_Library_Source_Lookup_Store {
	/** Proposals read at a time. */
	const PAGE = 100;

	/**
	 * Database port.
	 *
	 * @var object
	 */
	private $wpdb;

	/**
	 * Prefix of the library's tables.
	 *
	 * @var string
	 */
	private $prefix;

	/**
	 * Capture the database.
	 *
	 * @param object $wpdb         Database port.
	 * @param string $table_prefix Site table prefix.
	 * @throws InvalidArgumentException When the dependency is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_results' ) || 1 !== preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $table_prefix ) ) {
			throw new InvalidArgumentException( 'Invalid source lookup store dependency.' );
		}
		$this->wpdb   = $wpdb;
		$this->prefix = $table_prefix . 'free_library_';
	}

	/**
	 * A source's id and switch.
	 *
	 * @param string $source_uuid Source.
	 * @return array{id:int,lookups:bool}|null Null when it cannot be read or is not there.
	 */
	public function source( string $source_uuid ): ?array {
		$rows = $this->rows( "SELECT id, lookups FROM {$this->prefix}catalogue_sources WHERE source_uuid = %s LIMIT 1", array( $source_uuid ) );
		return $rows ? array(
			'id'      => (int) $rows[0]['id'],
			'lookups' => 1 === (int) $rows[0]['lookups'],
		) : null;
	}

	/**
	 * Turn a source's switch.
	 *
	 * @param string $source_uuid Source.
	 * @param bool   $on          Wanted state.
	 */
	public function set_lookups( string $source_uuid, bool $on ): bool {
		return false !== $this->write( "UPDATE {$this->prefix}catalogue_sources SET lookups = %d WHERE source_uuid = %s", array( $on ? 1 : 0, $source_uuid ) );
	}

	/**
	 * The answers there are for some identifiers.
	 *
	 * @param list<array{0:string,1:string}> $identifiers Kind and identifier.
	 * @return array<string,array{state:string,record:array<string,mixed>,attempts:int,try_again_at:int|null}>|null By key.
	 */
	public function answers( array $identifiers ): ?array {
		$wanted = array();
		foreach ( $identifiers as list( $kind, $identifier ) ) {
			$wanted[ $kind ][ $identifier ] = $identifier;
		}
		$answers = array();
		foreach ( $wanted as $kind => $values ) {
			foreach ( array_chunk( array_map( 'strval', array_values( $values ) ), self::PAGE ) as $chunk ) {
				$rows = $this->rows(
					"SELECT identifier, state, record, attempts, try_again_at FROM {$this->prefix}source_lookups WHERE identifier_kind = %s AND identifier IN (" . implode( ', ', array_fill( 0, count( $chunk ), '%s' ) ) . ')',
					array_merge( array( $kind ), $chunk )
				);
				if ( null === $rows ) {
					return null;
				}
				foreach ( $rows as $row ) {
					$record = json_decode( (string) $row['record'], true );
					$answers[ Free_Library_Source_Lookup_Rules::key( array( $kind, (string) $row['identifier'] ) ) ] = array(
						'state'        => (string) $row['state'],
						'record'       => is_array( $record ) ? $record : array(),
						'attempts'     => (int) $row['attempts'],
						'try_again_at' => null === $row['try_again_at'] ? null : (int) strtotime( $row['try_again_at'] . ' UTC' ),
					);
				}
			}
		}
		return $answers;
	}

	/**
	 * Keep what one lookup gave.
	 *
	 * @param array{0:string,1:string} $identifier Kind and identifier.
	 * @param string                   $state      found, not_found or failed.
	 * @param array<string,mixed>|null $record     Record of a found answer.
	 * @param string                   $provider   Who answered.
	 * @param int                      $attempts   Times it has been asked.
	 * @param int                      $now        Unix seconds.
	 * @param int|null                 $again      When a failed one may be asked again; null for never.
	 */
	public function keep( array $identifier, string $state, ?array $record, string $provider, int $attempts, int $now, ?int $again ): bool {
		list( $kind, $value ) = $identifier;
		$table                = "{$this->prefix}source_lookups";
		$values               = array(
			$state,
			null === $record ? '' : (string) wp_json_encode( $record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			$provider,
			$attempts,
			gmdate( 'Y-m-d H:i:s', $now ),
			null === $again ? '' : gmdate( 'Y-m-d H:i:s', $again ),
		);
		$found                = $this->rows( "SELECT id FROM {$table} WHERE identifier_kind = %s AND identifier = %s LIMIT 1", array( $kind, $value ) );
		if ( null === $found ) {
			return false;
		}
		if ( $found ) {
			return false !== $this->write( "UPDATE {$table} SET state = %s, record = NULLIF(%s, ''), provider = %s, attempts = %d, looked_up_at = %s, try_again_at = NULLIF(%s, '') WHERE id = %d", array_merge( $values, array( (int) $found[0]['id'] ) ) );
		}
		return false !== $this->write( "INSERT INTO {$table} (state, record, provider, attempts, looked_up_at, try_again_at, identifier_kind, identifier) VALUES (%s, NULLIF(%s, ''), %s, %d, %s, NULLIF(%s, ''), %s, %s)", array_merge( $values, array( $kind, $value ) ) );
	}

	/**
	 * A page of a source's open and deferred proposals.
	 *
	 * @param int $source_id Source.
	 * @param int $after_id  Last proposal passed.
	 * @return list<array{id:int,work:array<string,mixed>}>|null
	 */
	public function proposals( int $source_id, int $after_id ): ?array {
		$rows = $this->rows(
			"SELECT id, payload FROM {$this->prefix}source_proposals WHERE source_id = %d AND proposal_state IN ( 'open', 'deferred' ) AND id > %d ORDER BY id ASC LIMIT %d",
			array( $source_id, $after_id, self::PAGE )
		);
		if ( null === $rows ) {
			return null;
		}
		$proposals = array();
		foreach ( $rows as $row ) {
			$work = json_decode( (string) $row['payload'], true );
			// What a person set aside is not looked up.
			$usable      = is_array( $work ) && true !== ( $work['ignored'] ?? null ) && is_array( $work['fields'] ?? null );
			$proposals[] = array(
				'id'   => (int) $row['id'],
				'work' => $usable ? $work : array(
					'fields'  => array(),
					'origins' => array(),
				),
			);
		}
		return $proposals;
	}

	/**
	 * Whether a source has a work with an identifier still to ask for.
	 *
	 * @param int $source_id Source.
	 * @param int $now       Unix seconds.
	 * @return bool|null Null when it cannot be read.
	 */
	public function pending( int $source_id, int $now ): ?bool {
		$after = 0;
		do {
			$page = $this->proposals( $source_id, $after );
			$read = is_array( $page ) ? count( $page ) : 0;
			if ( null === $page ) {
				return null;
			}
			$answers = $this->answers_for( array_column( $page, 'work' ) );
			if ( null === $answers ) {
				return null;
			}
			foreach ( $page as $proposal ) {
				if ( null !== Free_Library_Source_Lookup_Rules::next( $proposal['work'], $answers, $now ) ) {
					return true;
				}
				$after = $proposal['id'];
			}
			$full = self::PAGE === $read;
		} while ( $full );
		return false;
	}

	/**
	 * Flag the folders of a source's proposals that an answer would change, so that matching groups them again.
	 *
	 * That covers an answer another source asked for.
	 *
	 * @param int $source_id Source.
	 */
	public function flag_answered( int $source_id ): bool {
		$after = 0;
		do {
			$page = $this->proposals( $source_id, $after );
			$read = is_array( $page ) ? count( $page ) : 0;
			if ( null === $page ) {
				return false;
			}
			$answers = $this->answers_for( array_column( $page, 'work' ) );
			if ( null === $answers ) {
				return false;
			}
			foreach ( $page as $proposal ) {
				if ( Free_Library_Source_Lookup_Rules::apply( $proposal['work'], $answers ) !== $proposal['work'] && ! $this->flag( $proposal['id'] ) ) {
					return false;
				}
				$after = $proposal['id'];
			}
			$full = self::PAGE === $read;
		} while ( $full );
		return true;
	}

	/**
	 * Flag the folder of one proposal for grouping.
	 *
	 * @param int $proposal_id Proposal.
	 */
	public function flag( int $proposal_id ): bool {
		return false !== $this->write(
			"UPDATE {$this->prefix}source_object_analyses SET needs_grouping = 1 WHERE needs_grouping = 0 AND source_object_id IN (SELECT source_object_id FROM {$this->prefix}source_proposal_objects WHERE proposal_id = %d AND object_role = 'file')",
			array( $proposal_id )
		);
	}

	/**
	 * Whether any folder of a source waits for grouping.
	 *
	 * @param int $source_id Source.
	 */
	public function has_flagged( int $source_id ): ?bool {
		$rows = $this->rows( "SELECT id FROM {$this->prefix}source_object_analyses WHERE source_id = %d AND needs_grouping = 1 LIMIT 1", array( $source_id ) );
		return null === $rows ? null : array() !== $rows;
	}

	/**
	 * Fill works of a source from the answers, when its switch is on.
	 *
	 * @param int                       $source_id Source.
	 * @param list<array<string,mixed>> $works     Works as the grouper gives them.
	 * @return list<array<string,mixed>>|null
	 */
	public function enrich( int $source_id, array $works ): ?array {
		$rows = $this->rows( "SELECT lookups FROM {$this->prefix}catalogue_sources WHERE id = %d LIMIT 1", array( $source_id ) );
		if ( null === $rows ) {
			return null;
		}
		if ( 1 !== (int) ( $rows[0]['lookups'] ?? 0 ) ) {
			return $works;
		}
		$answers = $this->answers_for( $works );
		return null === $answers ? null : array_map(
			static fn( array $work ): array => Free_Library_Source_Lookup_Rules::apply( $work, $answers ),
			$works
		);
	}

	/**
	 * The answers there are for the identifiers of some works.
	 *
	 * @param list<array<string,mixed>> $works Works.
	 * @return array<string,array<string,mixed>>|null
	 */
	public function answers_for( array $works ): ?array {
		$identifiers = array();
		foreach ( $works as $work ) {
			$identifiers = array_merge( $identifiers, Free_Library_Source_Lookup_Rules::identifiers( $work['fields'] ?? array() ) );
		}
		return $this->answers( $identifiers );
	}

	/**
	 * Rows of a read.
	 *
	 * @param string           $sql  Statement.
	 * @param array<int,mixed> $args Values.
	 * @return list<array<string,mixed>>|null
	 */
	private function rows( string $sql, array $args ): ?array {
		try {
			$this->wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table names are built from the admitted prefix; every value is bound.
			$rows = $this->wpdb->get_results( $this->wpdb->prepare( $sql, $args ), ARRAY_A );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $rows ) && '' === (string) $this->wpdb->last_error ? array_values( $rows ) : null;
	}

	/**
	 * Run a write.
	 *
	 * @param string           $sql  Statement.
	 * @param array<int,mixed> $args Values.
	 * @return int|false Affected rows, or false.
	 */
	private function write( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table names are built from the admitted prefix; every value is bound.
			$result = $this->wpdb->query( $this->wpdb->prepare( $sql, $args ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		return is_int( $result ) ? $result : false;
	}
}
