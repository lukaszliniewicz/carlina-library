<?php
/**
 * Check runs: an agent compares what a scan found with the first pages of each file.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Free_Library_Source_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/core/trait-free-library-source-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Check_Edits', false ) ) {
	require_once __DIR__ . '/class-free-library-source-check-edits.php';
}

/**
 * The server chooses the works, hands out packets and writes the corrections
 * that come back. No model runs here.
 *
 * Everything that changes a run or a work holds one lock of the site, so two
 * callers never get the same work.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Checks {
	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;
	const FILTERS               = array( 'to_review', 'check', 'all_open' );
	const MAX_WORKS             = 5000;
	const PACKET                = 10;
	const MAX_PACKET            = 20;
	/** Seconds for which a work handed out is nobody else's. */
	const LEASE = 1800;
	/** Seconds one call of undo() works. */
	const UNDO_SECONDS = 10;
	/** Seconds a caller waits for another to finish. */
	const LOCK_SECONDS = 15;
	/** A work with an answer that undo() has not gone through, and may. */
	private const TO_UNDO = "( k.answer IS NOT NULL AND k.state IN ( 'changed', 'out', 'waiting' ) AND p.proposal_state IN ( 'open', 'deferred' ) AND s.readiness_state <> 'quarantined' )";


	/**
	 * Reads and writes proposals.
	 *
	 * @var Free_Library_Source_Review_Store
	 */
	private $review;

	/** @var Free_Library_Source_Check_Edits */
	private $edits;

	/**
	 * Takes source uuids and gives each its `folder`, as the source service does.
	 *
	 * @var callable
	 */
	private $places;

	/**
	 * Takes an account and gives the name to show.
	 *
	 * @var callable
	 */
	private $name;

	/**
	 * Seconds counter that limits one call of undo().
	 *
	 * @var callable
	 */
	private $seconds;

	/**
	 * Configure the service.
	 *
	 * @param object                           $wpdb            Database port.
	 * @param string                           $table_prefix    Per-site WordPress prefix.
	 * @param mixed                            $schema_verifier Read-only verifier of the source schema.
	 * @param Free_Library_Source_Review_Store $review          Reads and writes proposals.
	 * @param callable|null                    $places          Source folders by uuid.
	 * @param callable|null                    $name            Name of an account.
	 * @param callable|null                    $may             Says whether an account may manage sources.
	 * @param callable|null                    $clock           Returns the UTC time.
	 * @param callable|null                    $seconds         Returns a monotonic number of seconds.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier, Free_Library_Source_Review_Store $review, ?callable $places = null, ?callable $name = null, ?callable $may = null, ?callable $clock = null, ?callable $seconds = null ) {
		$this->set_store_ports( $wpdb, $table_prefix, $schema_verifier, $clock );
		$this->may     = $may;
		$this->review  = $review;
		$this->edits   = new Free_Library_Source_Check_Edits( $wpdb, $table_prefix, $schema_verifier, $review, $clock );
		$this->places  = $places ?? static function (): array {
			return array();
		};
		$this->name    = $name ?? static function (): string {
			return '';
		};
		$this->seconds = $seconds ?? static function (): float {
			return hrtime( true ) / 1e9;
		};
	}

	/**
	 * How many works start() would hand out, without starting anything.
	 *
	 * @param int         $actor  Who asks.
	 * @param string|null $source Source uuid, or null for every source.
	 * @param string      $filter One of FILTERS.
	 * @param bool        $again  Take works that an earlier run has answered too.
	 * @return array<string,mixed> With `works`, and `resumed` when an open run would go on.
	 */
	public function preview( int $actor, ?string $source, string $filter, bool $again ): array {
		if ( ! in_array( $filter, self::FILTERS, true ) || ( null !== $source && ! self::valid_uuid( $source ) ) ) {
			return self::failure( 'invalid_request' );
		}
		$tables = $this->admitted( $actor );
		if ( isset( $tables['reason_code'] ) ) {
			return $tables;
		}
		$found  = $this->unfinished( $tables, $actor, $source, $filter );
		$folder = null === $source ? array( 'id' => null ) : $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $source ) );
		if ( null === $folder ) {
			return self::failure( 'not_found' );
		}
		if ( false === $found || false === $folder ) {
			return Free_Library_Source_Check_Format::unavailable();
		}
		list( $where, $args ) = self::selection( $tables, null === $folder['id'] ? null : (int) $folder['id'], $filter, $again );
		$total = null === $found
			? $this->row( "SELECT COUNT(*) AS n FROM {$tables['proposals']} p WHERE 1 = %d AND {$where}", array_merge( array( 1 ), $args ) )
			: $this->row( "SELECT COUNT(*) AS n FROM {$tables['works']} k INNER JOIN {$tables['proposals']} p ON p.proposal_uuid = k.proposal_uuid INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE k.run_id = %d AND k.state IN ( 'waiting', 'out' ) AND p.proposal_state = 'open' AND s.readiness_state <> 'quarantined'", array( (int) $found['id'] ) );
		return is_array( $total ) ? Free_Library_Source_Check_Format::success(
			array(
				'works'   => min( self::MAX_WORKS, (int) $total['n'] ),
				'resumed' => null !== $found,
			)
		) : Free_Library_Source_Check_Format::unavailable();
	}

	/**
	 * Begin a run over the works of one filter, or go on with the person's open one,
	 * and hand out the first packet.
	 *
	 * @param int         $actor  Who checks.
	 * @param string|null $source Source uuid, or null for every source.
	 * @param string      $filter One of FILTERS.
	 * @param bool        $again  Take works that an earlier run has answered too.
	 * @param int         $size   Works of the packet.
	 * @return array<string,mixed>
	 */
	public function start( int $actor, ?string $source = null, string $filter = 'to_review', bool $again = false, int $size = self::PACKET ): array {
		if ( ! in_array( $filter, self::FILTERS, true ) || ( null !== $source && ! self::valid_uuid( $source ) ) || ! self::valid_size( $size ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->locked(
			$actor,
			function ( array $tables ) use ( $actor, $source, $filter, $again, $size ): array {
				$found = $this->unfinished( $tables, $actor, $source, $filter );
				if ( false === $found ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
				$resumed = null !== $found;
				if ( ! $resumed ) {
					$found = $this->create( $tables, $actor, $source, $filter, $again );
					if ( isset( $found['reason_code'] ) ) {
						return $found;
					}
				}
				$packet = $this->claim_locked( $tables, (int) $found['id'], $size );
				$total  = $this->row( "SELECT COUNT(*) AS n FROM {$tables['works']} WHERE run_id = %d", array( (int) $found['id'] ) );
				if ( isset( $packet['reason_code'] ) || ! is_array( $total ) ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
				return Free_Library_Source_Check_Format::success(
					array(
						'run'          => (string) $found['run_key'],
						'resumed'      => $resumed,
						'total'        => (int) $total['n'],
						'instructions' => Free_Library_Source_Check_Format::INSTRUCTIONS,
					) + $packet
				);
			}
		);
	}

	/**
	 * Hand out waiting works, and those whose time is over.
	 *
	 * @param int    $actor        Who checks.
	 * @param string $run          Run uuid.
	 * @param int    $size         Most works.
	 * @param bool   $instructions Whether to send the instructions again.
	 * @return array<string,mixed>
	 */
	public function claim( int $actor, string $run, int $size = self::PACKET, bool $instructions = false ): array {
		if ( ! self::valid_size( $size ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->locked(
			$actor,
			function ( array $tables ) use ( $actor, $run, $size, $instructions ): array {
				$found = $this->owned( $tables, $actor, $run );
				if ( isset( $found['reason_code'] ) ) {
					return $found;
				}
				$packet = $this->claim_locked( $tables, (int) $found['id'], $size );
				return isset( $packet['reason_code'] ) ? $packet : Free_Library_Source_Check_Format::success( array( 'run' => $run ) + $packet + ( $instructions ? array( 'instructions' => Free_Library_Source_Check_Format::INSTRUCTIONS ) : array() ) );
			}
		);
	}

	/**
	 * Write the answers of one packet. Nothing is written unless all of them are
	 * sound, and the same call again writes nothing and answers the same counts.
	 *
	 * @param int    $actor   Who checks.
	 * @param string $run     Run uuid.
	 * @param mixed  $token   Token of the packet.
	 * @param mixed  $answers One answer for each work of the packet.
	 * @param bool   $next    Whether to hand out the next packet.
	 * @param int    $size    Works of that packet.
	 * @return array<string,mixed>
	 */
	public function submit( int $actor, string $run, $token, $answers, bool $next = true, int $size = self::PACKET ): array {
		if ( ! is_string( $token ) || ! is_array( $answers ) || array() === $answers || count( $answers ) > self::MAX_PACKET || ! self::valid_size( $size ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->locked(
			$actor,
			function ( array $tables ) use ( $actor, $run, $token, $answers, $next, $size ): array {
				$found = $this->owned( $tables, $actor, $run );
				if ( isset( $found['reason_code'] ) ) {
					return $found;
				}
				$run_id = (int) $found['id'];
				$works  = $this->rows(
					"SELECT id, proposal_uuid, state, answer FROM {$tables['works']} WHERE run_id = %d AND token_hash = %s ORDER BY id ASC",
					array( $run_id, hash( 'sha256', $token ) )
				);
				if ( null === $works ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
				if ( ! $works ) {
					return self::failure( 'stale_token', 'conflict' );
				}
				$checked = Free_Library_Source_Check_Format::answers( $answers, array_column( $works, 'proposal_uuid' ) );
				if ( isset( $checked['reason_code'] ) ) {
					return $checked;
				}
				foreach ( $works as $work ) {
					if ( 'out' !== $work['state'] ) {
						continue;
					}
					$failed = $this->edits->apply( $tables, $actor, $work, $checked['answers'][ $work['proposal_uuid'] ] );
					if ( null !== $failed ) {
						return $failed;
					}
				}
				$counts = $this->row(
					"SELECT SUM(CASE WHEN state IN ( 'right', 'changed', 'unsure', 'undone' ) THEN 1 ELSE 0 END) AS checked, SUM(CASE WHEN state IN ( 'changed', 'undone' ) THEN 1 ELSE 0 END) AS changed, SUM(CASE WHEN INSTR(answer, '\"kept\":true') > 0 THEN 1 ELSE 0 END) AS left_as_edited, SUM(CASE WHEN state = 'gone' THEN 1 ELSE 0 END) AS gone FROM {$tables['works']} WHERE run_id = %d AND token_hash = %s",
					array( $run_id, hash( 'sha256', $token ) )
				);
				$left   = $this->remaining( $tables, $run_id );
				if ( ! is_array( $counts ) || null === $left ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
				$answer = array_map( 'intval', $counts ) + array( 'remaining' => $left );
				if ( $next && $left > 0 ) {
					// The same call sent again finds the packet it was given by the token that follows from its own.
					$packet = $this->claim_locked( $tables, $run_id, $size, hash( 'sha256', 'next ' . $token ) );
					// The answers are written: a packet that cannot be made is claimed later.
					if ( ! isset( $packet['reason_code'] ) && $packet['works'] ) {
						$answer['next'] = array( 'run' => $run ) + $packet;
					}
				}
				return Free_Library_Source_Check_Format::success( array( 'run' => $run ) + $answer );
			}
		);
	}

	/**
	 * Give the works of a packet back.
	 *
	 * @param int    $actor Who checks.
	 * @param string $run   Run uuid.
	 * @param mixed  $token Token of the packet.
	 * @return array<string,mixed>
	 */
	public function release( int $actor, string $run, $token ): array {
		if ( ! is_string( $token ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->locked(
			$actor,
			function ( array $tables ) use ( $actor, $run, $token ): array {
				$found = $this->owned( $tables, $actor, $run );
				if ( isset( $found['reason_code'] ) ) {
					return $found;
				}
				$count = $this->write(
					"UPDATE {$tables['works']} SET state = 'waiting', token_hash = NULL, out_until = NULL, updated_at = %s WHERE run_id = %d AND token_hash = %s AND state = 'out'",
					array( (string) $this->now(), (int) $found['id'], hash( 'sha256', $token ) )
				);
				return null === $count ? Free_Library_Source_Check_Format::unavailable() : Free_Library_Source_Check_Format::success(
					array(
						'run'      => $run,
						'released' => $count,
					)
				);
			}
		);
	}

	/**
	 * One run with its works by state.
	 *
	 * @param int    $actor Who asks.
	 * @param string $run   Run uuid.
	 * @return array<string,mixed>
	 */
	public function status( int $actor, string $run ): array {
		$tables = $this->admitted( $actor );
		if ( isset( $tables['reason_code'] ) ) {
			return $tables;
		}
		$found = $this->run_row( $tables, $run );
		if ( isset( $found['reason_code'] ) ) {
			return $found;
		}
		$rows = $this->rows( "SELECT state, COUNT(*) AS n FROM {$tables['works']} WHERE run_id = %d GROUP BY state", array( (int) $found['id'] ) );
		if ( null === $rows ) {
			return Free_Library_Source_Check_Format::unavailable();
		}
		$counts = array_fill_keys( array( 'waiting', 'out', 'right', 'changed', 'unsure', 'gone', 'undone' ), 0 );
		foreach ( $rows as $row ) {
			$counts[ $row['state'] ] = (int) $row['n'];
		}
		return Free_Library_Source_Check_Format::success( $this->summary( $found ) + array( 'counts' => $counts ) );
	}

	/**
	 * The last twenty runs of everybody. A run over every source is one of each source it has works of.
	 *
	 * @param int         $actor  Who asks.
	 * @param string|null $source Source uuid, or null for every run.
	 * @return array<string,mixed> With `runs`.
	 */
	public function runs( int $actor, ?string $source = null ): array {
		$tables = $this->admitted( $actor );
		if ( isset( $tables['reason_code'] ) || ( null !== $source && ! self::valid_uuid( $source ) ) ) {
			return $tables['reason_code'] ?? null ? $tables : self::failure( 'invalid_request' );
		}
		$rows = $this->rows(
			"SELECT n.run_key, n.owner_user_id, n.source_uuid, n.filter, n.state, n.created_at, SUM(CASE WHEN k.state IN ( 'right', 'changed', 'unsure', 'undone' ) THEN 1 ELSE 0 END) AS checked, SUM(CASE WHEN k.state IN ( 'changed', 'undone' ) THEN 1 ELSE 0 END) AS changed, SUM(CASE WHEN INSTR(k.answer, '\"unsure\":') > 0 THEN 1 ELSE 0 END) AS unsure, SUM(CASE WHEN k.state IN ( 'waiting', 'out' ) THEN 1 ELSE 0 END) AS waiting, SUM(" . self::TO_UNDO . ") AS to_undo FROM {$tables['runs']} n LEFT JOIN {$tables['works']} k ON k.run_id = n.id LEFT JOIN {$tables['proposals']} p ON p.proposal_uuid = k.proposal_uuid LEFT JOIN {$tables['sources']} s ON s.id = p.source_id WHERE " . ( null === $source ? '1 = %d' : "( n.source_uuid = %s OR ( n.source_uuid IS NULL AND EXISTS (SELECT 1 FROM {$tables['works']} w INNER JOIN {$tables['proposals']} o ON o.proposal_uuid = w.proposal_uuid INNER JOIN {$tables['sources']} q ON q.id = o.source_id WHERE w.run_id = n.id AND q.source_uuid = %s ) ) )" ) . ' GROUP BY n.id ORDER BY n.id DESC LIMIT 20',
			null === $source ? array( 1 ) : array( $source, $source )
		);
		if ( null === $rows ) {
			return Free_Library_Source_Check_Format::unavailable();
		}
		return Free_Library_Source_Check_Format::success(
			array(
				'runs' => array_map(
					fn( array $row ): array => $this->summary( $row ) + array(
						'counts' => array(
							'checked' => (int) $row['checked'],
							'changed' => (int) $row['changed'],
							'unsure'  => (int) $row['unsure'],
							'waiting' => (int) $row['waiting'],
							'to_undo' => (int) $row['to_undo'],
						),
					),
					$rows
				),
			)
		);
	}

	/**
	 * Take back what a run set, where it still stands. Works that have been added
	 * are left. Answers `more` when the same call has more to do.
	 *
	 * @param int    $actor Anybody who may manage sources.
	 * @param string $run   Run uuid.
	 * @return array<string,mixed>
	 */
	public function undo( int $actor, string $run ): array {
		return $this->locked(
			$actor,
			function ( array $tables ) use ( $actor, $run ): array {
				$found = $this->run_row( $tables, $run );
				if ( isset( $found['reason_code'] ) ) {
					return $found;
				}
				$run_id = (int) $found['id'];
				if ( null === $this->write( "UPDATE {$tables['runs']} SET state = 'undone', updated_at = %s WHERE id = %d", array( (string) $this->now(), $run_id ) ) ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
				// Works that nobody answers any more are free for another run.
				if ( null === $this->write( "UPDATE {$tables['works']} SET state = 'waiting', token_hash = NULL, out_until = NULL WHERE run_id = %d AND state = 'out' AND answer IS NULL", array( $run_id ) ) ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
				$deadline = call_user_func( $this->seconds ) + self::UNDO_SECONDS;
				$handled  = 0;
				$after    = 0;
				$more     = false;
				do {
					$works = $this->rows(
						"SELECT k.id, k.proposal_uuid, k.state, k.answer FROM {$tables['works']} k INNER JOIN {$tables['proposals']} p ON p.proposal_uuid = k.proposal_uuid INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE k.run_id = %d AND " . self::TO_UNDO . ' AND k.id > %d ORDER BY k.id ASC LIMIT 100',
						array( $run_id, $after )
					);
					if ( null === $works ) {
						return Free_Library_Source_Check_Format::unavailable();
					}
					foreach ( $works as $work ) {
						$after = (int) $work['id'];
						if ( $handled > 0 && call_user_func( $this->seconds ) >= $deadline ) {
							$more = true;
							break 2;
						}
						$failed = $this->edits->take_back( $tables, $actor, $work );
						if ( null !== $failed ) {
							if ( 0 === $handled ) {
								return $failed;
							}
							$more = true;
							break 2;
						}
						++$handled;
					}
				} while ( 100 === count( $works ) );
				$counts = $this->row(
					"SELECT SUM(CASE WHEN INSTR(k.answer, '\"restored\":true') > 0 THEN 1 ELSE 0 END) AS undone, SUM(CASE WHEN INSTR(k.answer, '\"stayed\":true') > 0 THEN 1 ELSE 0 END) AS left_as_edited, SUM(CASE WHEN k.state = 'changed' AND p.proposal_state IN ( 'accepted', 'applied' ) THEN 1 ELSE 0 END) AS left_added, SUM(" . self::TO_UNDO . ") AS to_undo FROM {$tables['works']} k LEFT JOIN {$tables['proposals']} p ON p.proposal_uuid = k.proposal_uuid LEFT JOIN {$tables['sources']} s ON s.id = p.source_id WHERE k.run_id = %d",
					array( $run_id )
				);
				return is_array( $counts ) ? Free_Library_Source_Check_Format::success( array( 'run' => $run ) + array_map( 'intval', $counts ) + array( 'more' => $more ) ) : Free_Library_Source_Check_Format::unavailable();
			}
		);
	}

	/**
	 * For the review list: see Free_Library_Source_Check_Edits::made_by_agent().
	 *
	 * @param list<array<string,mixed>> $proposals Rows of the review store.
	 * @return array<string,array{fields:list<string>,was:array<string,mixed>,why:string,unsure:string}>
	 */
	public function made_by_agent( array $proposals ): array {
		return $this->edits->made_by_agent( $proposals );
	}

	/**
	 * A person's edit, while no answer is written and none taken back, so that both know whose a
	 * value is. When it cannot be noted the edit answers a failure, and the same edit again notes it.
	 *
	 * @param string            $proposal_uuid Proposal.
	 * @param array<int,string> $fields        Fields the person sets or takes back.
	 * @param callable          $edit          The edit, with the envelope of the review store.
	 * @return array<string,mixed> Its envelope.
	 */
	public function by_person( string $proposal_uuid, array $fields, callable $edit ): array {
		if ( ! $this->tables_exist() ) {
			return $edit();
		}
		return $this->alone(
			function () use ( $proposal_uuid, $fields, $edit ): array {
				$result = $edit();
				return 'ok' !== $result['state'] || $this->edits->settle( $proposal_uuid, $fields ) ? $result : Free_Library_Source_Check_Format::unavailable();
			}
		);
	}

	/** Whether the upgrade has made the run tables. */
	public function tables_exist(): bool {
		$tables = Free_Library_Source_Check_Edits::tables( $this->table_prefix );
		return $this->table_there( $tables['runs'] ) && $this->table_there( $tables['works'] );
	}

	/**
	 * Make a run and its works.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $actor  Owner.
	 * @param string|null          $source Source uuid.
	 * @param string               $filter Filter.
	 * @param bool                 $again  Take answered works too.
	 * @return array<string,mixed> The run's `id` and `run_key`, or a failure.
	 */
	private function create( array $tables, int $actor, ?string $source, string $filter, bool $again ): array {
		$source_id = null;
		if ( null !== $source ) {
			$row = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $source ) );
			if ( ! is_array( $row ) ) {
				return null === $row ? self::failure( 'not_found' ) : Free_Library_Source_Check_Format::unavailable();
			}
			$source_id = (int) $row['id'];
		}
		$hex = bin2hex( random_bytes( 16 ) );
		$key = sprintf( '%s-%s-4%s-8%s-%s', substr( $hex, 0, 8 ), substr( $hex, 8, 4 ), substr( $hex, 13, 3 ), substr( $hex, 17, 3 ), substr( $hex, 20, 12 ) );
		$now = (string) $this->now();
		if ( 1 !== $this->write(
			"INSERT INTO {$tables['runs']} (run_key, owner_user_id, source_uuid, filter, state, created_at, updated_at) VALUES (%s, %d, NULLIF(%s, ''), %s, 'open', %s, %s)",
			array( $key, $actor, (string) $source, $filter, $now, $now )
		) ) {
			return Free_Library_Source_Check_Format::unavailable();
		}
		$run = $this->row( "SELECT id, run_key FROM {$tables['runs']} WHERE run_key = %s", array( $key ) );
		if ( ! is_array( $run ) ) {
			return Free_Library_Source_Check_Format::unavailable();
		}
		list( $where, $args ) = self::selection( $tables, $source_id, $filter, $again );
		// Asked for again, those come first that have not been in a run for longest, so that every run goes on where one ended.
		$first = $again ? "( SELECT COALESCE( MAX( r.id ), 0 ) FROM {$tables['works']} r WHERE r.proposal_uuid = p.proposal_uuid ) ASC, " : '';
		$taken = $this->write(
			"INSERT INTO {$tables['works']} (run_id, proposal_uuid, state, updated_at) SELECT %d, p.proposal_uuid, 'waiting', %s FROM {$tables['proposals']} p WHERE {$where} ORDER BY {$first}p.id ASC LIMIT %d",
			array_merge( array( (int) $run['id'], $now ), $args, array( self::MAX_WORKS ) )
		);
		if ( null === $taken || 0 === $taken ) {
			$this->write( "DELETE FROM {$tables['runs']} WHERE id = %d", array( (int) $run['id'] ) );
			return null === $taken ? Free_Library_Source_Check_Format::unavailable() : self::failure( 'nothing_to_check' );
		}
		return $run;
	}

	/**
	 * The open run that start() goes on with.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $actor  Who checks.
	 * @param string|null          $source Source uuid.
	 * @param string               $filter Filter.
	 * @return array<string,mixed>|false|null False when it cannot be read.
	 */
	private function unfinished( array $tables, int $actor, ?string $source, string $filter ) {
		return $this->row(
			"SELECT id, run_key FROM {$tables['runs']} WHERE owner_user_id = %d AND filter = %s AND state = 'open' AND COALESCE(source_uuid, '') = %s ORDER BY id DESC LIMIT 1",
			array( $actor, $filter, (string) $source )
		);
	}

	/**
	 * Which proposals `p` a new run takes.
	 *
	 * @param array<string,string> $tables    Table names.
	 * @param int|null             $source_id Source, or null for every source.
	 * @param string               $filter    Filter.
	 * @param bool                 $again     Those that were answered before, too.
	 * @return array{0:string,1:list<int>} Condition and its arguments.
	 */
	private static function selection( array $tables, ?int $source_id, string $filter, bool $again ): array {
		$args  = array();
		$where = Free_Library_Source_Review_Store::open_condition( $filter ) . " AND p.first_scan_id > 0 AND NOT EXISTS (SELECT 1 FROM {$tables['sources']} q WHERE q.id = p.source_id AND q.readiness_state = 'quarantined')";
		if ( null !== $source_id ) {
			$where .= ' AND p.source_id = %d';
			$args[] = $source_id;
		}
		if ( ! $again ) {
			$where .= " AND NOT EXISTS (SELECT 1 FROM {$tables['works']} k INNER JOIN {$tables['runs']} n ON n.id = k.run_id WHERE k.proposal_uuid = p.proposal_uuid AND k.state IN ( 'right', 'changed', 'unsure' ) AND n.state <> 'undone')";
		}
		return array( $where, $args );
	}

	/**
	 * Hand out works of a run, with the lock held. A work that is out in another
	 * run stays waiting.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $run_id Run.
	 * @param int                  $size   Most works.
	 * @param string|null          $token  Token of the packet; works that are out under it are handed out again. A new one without.
	 * @return array<string,mixed> `works` and `remaining`, with `token` and `until` when there are works.
	 */
	private function claim_locked( array $tables, int $run_id, int $size, ?string $token = null ): array {
		$now   = (string) $this->now();
		$until = gmdate( 'Y-m-d H:i:s', (int) strtotime( $now . ' UTC' ) + self::LEASE );
		$taken = array();
		$held  = null === $token ? array() : $this->rows( "SELECT id, proposal_uuid, state FROM {$tables['works']} WHERE run_id = %d AND token_hash = %s ORDER BY id ASC", array( $run_id, hash( 'sha256', $token ) ) );
		if ( null === $held ) {
			return Free_Library_Source_Check_Format::unavailable();
		}
		$given = $held && array( 'out' ) === array_values( array_unique( array_column( $held, 'state' ) ) );
		if ( $given ) {
			$size  = 0;
			$taken = array_column( $held, 'proposal_uuid', 'id' );
			if ( null === $this->write( "UPDATE {$tables['works']} SET out_until = %s WHERE run_id = %d AND token_hash = %s", array( $until, $run_id, hash( 'sha256', $token ) ) ) ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
		} elseif ( null === $token || $held ) {
			$token = bin2hex( random_bytes( 24 ) );
		}
		while ( count( $taken ) < $size ) {
			$free = $this->rows(
				"SELECT k.id, k.proposal_uuid FROM {$tables['works']} k WHERE k.run_id = %d AND ( k.state = 'waiting' OR ( k.state = 'out' AND k.out_until < %s ) ) AND NOT EXISTS (SELECT 1 FROM {$tables['works']} o WHERE o.proposal_uuid = k.proposal_uuid AND o.id <> k.id AND o.state = 'out' AND o.out_until >= %s) ORDER BY k.id ASC LIMIT %d",
				array( $run_id, $now, $now, $size - count( $taken ) )
			);
			if ( null === $free ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			if ( ! $free ) {
				break;
			}
			$open = $this->edits->open_proposals( $tables, array_column( $free, 'proposal_uuid' ) );
			if ( null === $open ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			$gone = array();
			$good = array();
			foreach ( $free as $work ) {
				if ( in_array( $work['proposal_uuid'], $open, true ) ) {
					$good[ (int) $work['id'] ]  = (string) $work['proposal_uuid'];
					$taken[ (int) $work['id'] ] = (string) $work['proposal_uuid'];
				} else {
					$gone[] = (int) $work['id'];
				}
			}
			if ( $gone && null === $this->write(
				"UPDATE {$tables['works']} SET state = 'gone', token_hash = NULL, out_until = NULL, updated_at = %s WHERE id IN ( " . Free_Library_Source_Check_Edits::list_of( $gone, '%d' ) . ' )',
				array_merge( array( $now ), $gone )
			) ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			if ( $good && null === $this->write(
				"UPDATE {$tables['works']} SET state = 'out', token_hash = %s, out_until = %s, updated_at = %s WHERE id IN ( " . Free_Library_Source_Check_Edits::list_of( $good, '%d' ) . ' )',
				array_merge( array( hash( 'sha256', $token ), $until, $now ), array_keys( $good ) )
			) ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			// Another run whose time for a work was over gets it back unanswered, so that its late answer cannot undo this one.
			if ( $good && null === $this->write(
				"UPDATE {$tables['works']} SET state = 'waiting', token_hash = NULL, out_until = NULL WHERE state = 'out' AND run_id <> %d AND proposal_uuid IN ( " . Free_Library_Source_Check_Edits::list_of( $good, '%s' ) . ' )',
				array_merge( array( $run_id ), array_values( $good ) )
			) ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
		}
		$remaining = $this->remaining( $tables, $run_id );
		$works     = null === $remaining || ! $taken ? array() : $this->packet( $tables, array_values( $taken ) );
		if ( null === $remaining || null === $works ) {
			// Nobody learns a new token, so the works would be out for nobody until their time is up.
			if ( ! $given ) {
				$this->write( "UPDATE {$tables['works']} SET state = 'waiting', token_hash = NULL, out_until = NULL WHERE run_id = %d AND state = 'out' AND token_hash = %s", array( $run_id, hash( 'sha256', $token ) ) );
			}
			return Free_Library_Source_Check_Format::unavailable();
		}
		if ( ! $taken ) {
			return array(
				'remaining' => $remaining,
				'works'     => array(),
			);
		}
		return array(
			'token'     => $token,
			'until'     => str_replace( ' ', 'T', $until ) . 'Z',
			'remaining' => $remaining,
			'works'     => $works,
		);
	}

	/**
	 * How many works are left to answer; a run with none is done.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $run_id Run.
	 */
	private function remaining( array $tables, int $run_id ): ?int {
		$row = $this->row( "SELECT COUNT(*) AS n FROM {$tables['works']} WHERE run_id = %d AND state IN ( 'waiting', 'out' )", array( $run_id ) );
		if ( ! is_array( $row ) ) {
			return null;
		}
		if ( 0 === (int) $row['n'] ) {
			$this->write( "UPDATE {$tables['runs']} SET state = 'done', updated_at = %s WHERE id = %d AND state = 'open'", array( (string) $this->now(), $run_id ) );
		}
		return (int) $row['n'];
	}

	/**
	 * The works of a packet as the agent reads them.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param list<string>         $uuids  Proposal uuids, in the order of the list.
	 * @return list<array<string,mixed>>|null
	 */
	private function packet( array $tables, array $uuids ): ?array {
		$read = $this->review->read(
			array(
				'schema_version' => 1,
				'proposal_ids'   => $uuids,
			)
		);
		if ( 'ok' !== $read['state'] ) {
			return null;
		}
		$excerpts = $this->excerpts( $tables, $uuids );
		if ( null === $excerpts ) {
			return null;
		}
		$marks  = $this->edits->marks( $tables, array_map( static fn( array $payload ): array => $payload['edits'] ?? array(), array_column( $read['rows'], 'payload', 'proposal_id' ) ) );
		if ( null === $marks ) {
			return null;
		}
		$places = call_user_func( $this->places, array_column( $read['rows'], 'source_id' ) );
		$works  = array();
		foreach ( $read['rows'] as $row ) {
			$uuid    = $row['proposal_id'];
			$payload = $row['payload'];
			$works[] = Free_Library_Source_Check_Format::work( $uuid, $payload, $marks[ $uuid ]['fields'] ?? array(), $marks[ $uuid ]['theirs'] ?? array(), $excerpts[ $uuid ] ?? array(), $places[ $row['source_id'] ]['folder'] ?? null );
		}
		return $works;
	}

	/**
	 * The excerpts that analysis kept of the files of some proposals.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param list<string>         $uuids  Proposal uuids.
	 * @return array<string,array<string,string>>|null By proposal and file uuid.
	 */
	private function excerpts( array $tables, array $uuids ): ?array {
		$rows = $this->rows(
			"SELECT p.proposal_uuid, o.object_uuid, a.metadata FROM {$tables['proposals']} p INNER JOIN {$tables['members']} m ON m.proposal_id = p.id AND m.object_role = 'file' INNER JOIN {$tables['objects']} o ON o.id = m.source_object_id INNER JOIN {$tables['analyses']} a ON a.source_object_id = o.id AND a.observation_revision = o.observation_revision WHERE p.proposal_uuid IN ( " . Free_Library_Source_Check_Edits::list_of( $uuids, '%s' ) . ' )',
			$uuids
		);
		if ( null === $rows ) {
			return null;
		}
		$excerpts = array();
		foreach ( $rows as $row ) {
			$pages = json_decode( (string) $row['metadata'], true )['pages'] ?? null;
			if ( is_string( $pages ) ) {
				$excerpts[ $row['proposal_uuid'] ][ $row['object_uuid'] ] = $pages;
			}
		}
		return $excerpts;
	}

	/**
	 * A run as it is listed.
	 *
	 * @param array<string,mixed> $row Run row.
	 * @return array<string,mixed>
	 */
	private function summary( array $row ): array {
		return array(
			'run'    => (string) $row['run_key'],
			'date'   => str_replace( ' ', 'T', (string) $row['created_at'] ) . 'Z',
			'by'     => (string) call_user_func( $this->name, (int) $row['owner_user_id'] ),
			'source' => $row['source_uuid'],
			'filter' => (string) $row['filter'],
			'state'  => (string) $row['state'],
		);
	}

	/**
	 * Read one run.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param string               $run    Run uuid.
	 * @return array<string,mixed> The row, or a failure.
	 */
	private function run_row( array $tables, string $run ): array {
		$row = self::valid_uuid( $run ) ? $this->row( "SELECT id, run_key, owner_user_id, source_uuid, filter, state, created_at FROM {$tables['runs']} WHERE run_key = %s", array( $run ) ) : null;
		if ( is_array( $row ) ) {
			return $row;
		}
		return null === $row ? self::failure( 'not_found' ) : Free_Library_Source_Check_Format::unavailable();
	}

	/**
	 * A run that this person may work on.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $actor  Who asks.
	 * @param string               $run    Run uuid.
	 * @return array<string,mixed> The row, or a failure.
	 */
	private function owned( array $tables, int $actor, string $run ): array {
		$row = $this->run_row( $tables, $run );
		if ( isset( $row['reason_code'] ) ) {
			return $row;
		}
		if ( (int) $row['owner_user_id'] !== $actor ) {
			return self::failure( 'not_owner' );
		}
		return 'undone' === $row['state'] ? self::failure( 'run_undone', 'conflict' ) : $row;
	}

	/**
	 * The tables, once the person, the source schema and the run tables allow.
	 *
	 * @param int $actor Who asks.
	 * @return array<string,mixed> Table names, or a failure.
	 */
	private function admitted( int $actor ): array {
		if ( $actor < 1 || ! $this->may( $actor ) ) {
			return self::failure( 'forbidden' );
		}
		$failure = $this->schema_ready();
		if ( null !== $failure ) {
			return $failure;
		}
		$tables = Free_Library_Source_Check_Edits::tables( $this->table_prefix );
		return $this->table_there( $tables['works'] ) ? $tables : self::failure( 'checks_not_ready', 'unavailable' );
	}

	/**
	 * Run one operation that changes runs, alone on this site.
	 *
	 * @param int      $actor     Who asks.
	 * @param callable $operation Takes the table names.
	 * @return array<string,mixed>
	 */
	private function locked( int $actor, callable $operation ): array {
		$tables = $this->admitted( $actor );
		if ( isset( $tables['reason_code'] ) ) {
			return $tables;
		}
		return $this->alone( static fn(): array => $operation( $tables ) );
	}

	/**
	 * Run something while no other request changes runs or what they set.
	 *
	 * @param callable $operation Answers an envelope.
	 * @return array<string,mixed>
	 */
	private function alone( callable $operation ): array {
		$lock = 'free_library_checks_' . substr( md5( $this->table_prefix ), 0, 12 );
		$held = $this->row( 'SELECT GET_LOCK(%s, %d) AS held', array( $lock, self::LOCK_SECONDS ) );
		if ( ! is_array( $held ) || '1' !== (string) $held['held'] ) {
			return self::failure( 'busy', 'unavailable' );
		}
		try {
			return $operation();
		} catch ( Throwable $exception ) {
			return Free_Library_Source_Check_Format::unavailable();
		} finally {
			$this->row( 'SELECT RELEASE_LOCK(%s) AS freed', array( $lock ) );
		}
	}

	/** Whether a packet may have this many works. */
	private static function valid_size( int $size ): bool {
		return $size >= 1 && $size <= self::MAX_PACKET;
	}

	/**
	 * A failure envelope, which the store trait answers with too.
	 *
	 * @param string $reason Reason.
	 * @param string $state  State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return Free_Library_Source_Check_Format::failure( $reason, $state );
	}
}
