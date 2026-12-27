<?php
/**
 * The corrections of check runs: written, told apart from a person's, taken back.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! trait_exists( 'Free_Library_Source_Store', false ) ) {
	require_once dirname( __DIR__ ) . '/core/trait-free-library-source-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Check_Format', false ) ) {
	require_once __DIR__ . '/class-free-library-source-check-format.php';
}

/**
 * A correction is an ordinary edit of a proposal. What makes it the agent's is
 * that a work of a run records it, so that an edit counts as a person's unless
 * it is found there.
 */
final class Free_Library_Source_Check_Edits {

	use Free_Library_Source_Store;

	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;
	/** Works with an answer that may stand, those among them that a call which stopped left unfinished. */
	private const ANSWERED = "answer IS NOT NULL AND state <> 'undone'";

	/** @var Free_Library_Source_Review_Store */
	private $review;

	/**
	 * @param object                           $wpdb            Database.
	 * @param string                           $table_prefix    Prefix of the plugin's tables.
	 * @param callable                         $schema_verifier Source schema check.
	 * @param Free_Library_Source_Review_Store $review          Where proposals are read and edited.
	 * @param callable|null                    $clock           UTC time.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier, Free_Library_Source_Review_Store $review, ?callable $clock = null ) {
		$this->set_store_ports( $wpdb, $table_prefix, $schema_verifier, $clock );
		$this->review = $review;
	}

	/**
	 * Names of the tables that check runs read and write.
	 *
	 * @param string $table_prefix Prefix of the plugin's tables.
	 * @return array<string,string>
	 */
	public static function tables( string $table_prefix ): array {
		$names = array(
			'sources'   => 'catalogue_sources',
			'objects'   => 'source_objects',
			'analyses'  => 'source_object_analyses',
			'proposals' => 'source_proposals',
			'members'   => 'source_proposal_objects',
			'runs'      => 'check_runs',
			'works'     => 'check_works',
		);
		return array_map( static fn( string $name ): string => $table_prefix . $name, $names );
	}

	/**
	 * What an agent did to some proposals, for the review list.
	 *
	 * @param list<array<string,mixed>> $proposals Rows of the review store.
	 * @return array<string,array{fields:list<string>,was:array<string,mixed>,back:array<string,mixed>,why:string,unsure:string}>
	 *         By proposal uuid, those where a correction stands or the agent was unsure. `was` is what taking
	 *         the correction back would show, `back` the edits that do it.
	 */
	public function made_by_agent( array $proposals ): array {
		$tables = self::tables( $this->table_prefix );
		if ( ! $proposals || ! $this->table_there( $tables['works'] ) ) {
			return array();
		}
		$payloads = array_column( $proposals, 'payload', 'proposal_id' );
		$marks    = $this->marks( $tables, array_map( static fn( array $payload ): array => $payload['edits'] ?? array(), $payloads ) ) ?? array();
		$made     = array();
		foreach ( $marks as $uuid => $mark ) {
			if ( ! $mark['fields'] && '' === $mark['unsure'] ) {
				continue;
			}
			$was  = array();
			$back = array();
			foreach ( $mark['fields'] as $field => $standing ) {
				$back[ $field ] = null === $standing['before'] ? null : Free_Library_Source_Check_Format::typed( $field, $standing['before'] );
				$was[ $field ]  = Free_Library_Source_Check_Format::shown( $field, $standing['before'] ?? Free_Library_Source_Check_Format::file_value( $payloads[ $uuid ], $field ) );
			}
			$made[ $uuid ] = array(
				'fields' => array_keys( $mark['fields'] ),
				'was'    => $was,
				'back'   => $back,
				'why'    => $mark['why'],
				'unsure' => $mark['unsure'],
			);
		}
		return $made;
	}

	/**
	 * Note, after a person's edit, that its fields are theirs from now on, also
	 * where they type what an agent had set. A work with no field left is `over`,
	 * so that the filter `by_agent` leaves it out.
	 *
	 * @param string            $proposal_uuid Proposal.
	 * @param array<int,string> $fields        Fields the person set or took back.
	 * @return bool Whether it is noted.
	 */
	public function settle( string $proposal_uuid, array $fields ): bool {
		$tables = self::tables( $this->table_prefix );
		$works = $this->rows( "SELECT id, answer FROM {$tables['works']} WHERE proposal_uuid = %s AND " . self::ANSWERED, array( $proposal_uuid ) );
		foreach ( $works ?? array() as $work ) {
			$answer = (array) json_decode( (string) $work['answer'], true );
			$set    = array_keys( (array) ( $answer['set'] ?? array() ) );
			$theirs = array_values( array_unique( array_merge( (array) ( $answer['theirs'] ?? array() ), array_intersect( $set, $fields ) ) ) );
			if ( $theirs ) {
				$answer['theirs'] = $theirs;
				if ( ! array_diff( $set, $theirs ) ) {
					$answer['over'] = true;
				}
				if ( ! $this->save_answer( $tables, (int) $work['id'], $answer ) ) {
					return false;
				}
			}
		}
		return null !== $works;
	}

	/**
	 * What answers that were not undone set and still stands, and what the agent
	 * last said it was unsure of. `theirs` are the fields that a person decided after
	 * an agent had, also by taking its value away, and also when its run was undone.
	 *
	 * @param array<string,string>              $tables Table names.
	 * @param array<string,array<string,mixed>> $edits  Edits by proposal uuid.
	 * @return array<string,array{fields:array<string,array{before:mixed,work:int,after:int}>,theirs:list<string>,why:string,unsure:string}>|null
	 *         `after` is the work whose value an answer replaced, or 0. Null when the answers cannot be read.
	 */
	public function marks( array $tables, array $edits ): ?array {
		$marks = array();
		foreach ( array_chunk( array_keys( $edits ), 500 ) as $uuids ) {
			$rows     = $this->rows(
				"SELECT k.id, k.proposal_uuid, k.state, k.answer, n.state AS run_state FROM {$tables['works']} k INNER JOIN {$tables['runs']} n ON n.id = k.run_id WHERE k.proposal_uuid IN ( " . self::list_of( $uuids, '%s' ) . " ) AND k.answer IS NOT NULL ORDER BY k.updated_at DESC, k.id DESC",
				array_map( 'strval', $uuids )
			);
			if ( null === $rows ) {
				return null;
			}
			$answered = array();
			foreach ( $rows as $row ) {
				$uuid             = (string) $row['proposal_uuid'];
				$answer           = (array) json_decode( (string) $row['answer'], true );
				$marks[ $uuid ] ??= array(
					'fields' => array(),
					'theirs' => array(),
					'why'    => '',
					'unsure' => '',
				);
				$theirs           = array_map( 'strval', (array) ( $answer['theirs'] ?? array() ) );

				$marks[ $uuid ]['theirs'] = array_values( array_unique( array_merge( $marks[ $uuid ]['theirs'], $theirs ) ) );
				if ( 'undone' === $row['state'] ) {
					// Of an answer that was taken back only the person's part goes on.
					continue;
				}
				foreach ( (array) ( $answer['set'] ?? array() ) as $field => $value ) {
					if ( ! isset( $marks[ $uuid ]['fields'][ $field ] ) && ! in_array( $field, $theirs, true ) && array_key_exists( $field, $edits[ $uuid ] ) && $edits[ $uuid ][ $field ] === $value ) {
						$marks[ $uuid ]['fields'][ $field ] = array(
							'before' => $answer['before'][ $field ] ?? null,
							'work'   => (int) $row['id'],
							'after'  => (int) ( $answer['after'][ $field ] ?? 0 ),
						);
						$marks[ $uuid ]['why']              = '' === $marks[ $uuid ]['why'] ? (string) ( $answer['why'] ?? '' ) : $marks[ $uuid ]['why'];
					}
				}
				if ( ! isset( $answered[ $uuid ] ) && 'out' !== $row['state'] && 'undone' !== $row['run_state'] ) {
					$answered[ $uuid ]        = true;
					$marks[ $uuid ]['unsure'] = (string) ( $answer['unsure'] ?? '' );
				}
			}
		}
		return $marks;
	}

	/**
	 * Which of some proposals are still open in a source that stays.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param array<int,mixed>     $uuids  Proposal uuids.
	 * @return list<string>|null
	 */
	public function open_proposals( array $tables, array $uuids ): ?array {
		$rows = $this->rows(
			"SELECT p.proposal_uuid FROM {$tables['proposals']} p INNER JOIN {$tables['sources']} s ON s.id = p.source_id WHERE p.proposal_uuid IN ( " . self::list_of( $uuids, '%s' ) . " ) AND p.proposal_state = 'open' AND s.readiness_state <> 'quarantined'",
			array_values( $uuids )
		);
		return null === $rows ? null : array_map( 'strval', array_column( $rows, 'proposal_uuid' ) );
	}

	/**
	 * Write the answer to one work that is out.
	 *
	 * The answer is recorded before the proposal is edited, so that a call that
	 * stops between the two still knows the edit for its own when sent again.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $actor  Who checks.
	 * @param array<string,mixed>  $work   Work row.
	 * @param array<string,mixed>  $answer Checked answer.
	 * @return array<string,mixed>|null A failure, or null when the work is answered.
	 */
	public function apply( array $tables, int $actor, array $work, array $answer ): ?array {
		$uuid = (string) $work['proposal_uuid'];
		$id   = (int) $work['id'];
		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			$open = $this->open_proposals( $tables, array( $uuid ) );
			$read = $this->read_proposal( $uuid );
			if ( null === $open || null === $read ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			if ( ! $open || ! isset( $read['payload'] ) ) {
				return $this->finish( $tables, $id, 'gone', array() );
			}
			$payload = $read['payload'];
			$edits   = $payload['edits'] ?? array();
			$marks   = $this->marks( $tables, array( $uuid => $edits ) );
			if ( null === $marks ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			$mine   = $marks[ $uuid ]['fields'] ?? array();
			$theirs = $marks[ $uuid ]['theirs'] ?? array();
			$set    = array();
			$before = array();
			$after  = array();
			$write   = array();
			$kept    = false;
			foreach ( $answer['set'] ?? array() as $field => $value ) {
				$same = array_key_exists( $field, $edits ) && Free_Library_Source_Check_Format::same( $field, $edits[ $field ], $value );
				if ( $same && ( $mine[ $field ]['work'] ?? 0 ) === $id ) {
					// Written by this answer before the call stopped.
					$set[ $field ]    = $value;
					$before[ $field ] = $mine[ $field ]['before'];
					$after[ $field ]  = $mine[ $field ]['after'];
				} elseif ( ! isset( $mine[ $field ] ) && ( array_key_exists( $field, $edits ) || in_array( $field, $theirs, true ) ) ) {
					$kept = $kept || ! $same;
				} elseif ( ! Free_Library_Source_Check_Format::same( $field, Free_Library_Source_Check_Format::value( $payload, $field ), $value ) ) {
					$set[ $field ]    = $value;
					$again            = ( $mine[ $field ]['work'] ?? 0 ) === $id;
					$before[ $field ] = $again ? $mine[ $field ]['before'] : $edits[ $field ] ?? null;
					$after[ $field ]  = $again ? $mine[ $field ]['after'] : $mine[ $field ]['work'] ?? 0;
					$write[ $field ]  = Free_Library_Source_Check_Format::typed( $field, $value );
				}
			}
			foreach ( $mine as $field => $standing ) {
				if ( $standing['work'] === $id && ! isset( $answer['set'][ $field ] ) ) {
					// Written before the call stopped, and right in the eyes of this answer.
					$set[ $field ]    = $edits[ $field ];
					$before[ $field ] = $standing['before'];
					$after[ $field ]  = $standing['after'];
				}
			}
			$record = array_filter(
				array(
					'set'    => $set,
					'before' => $before,
					'after'  => array_filter( $after ),
					'why'    => $set ? ( $answer['why'] ?? $marks[ $uuid ]['why'] ?? '' ) : '',
					'unsure' => $answer['unsure'] ?? '',
					'kept'   => $kept,
					// The answer that this one replaces may be the only one that knows them.
					'theirs' => array_values( array_diff( $theirs, array_keys( $set ) ) ),
				)
			);
			$state  = $set ? 'changed' : ( isset( $record['unsure'] ) ? 'unsure' : 'right' );
			if ( $write ) {
				if ( ! $this->save_answer( $tables, $id, $record ) ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
				$edited = $this->edit( $actor, $uuid, $read['revision'], $write );
				if ( 'state_conflict' === $edited ) {
					continue;
				}
				if ( 'payload_too_large' === $edited ) {
					return $this->finish( $tables, $id, 'unsure', array( 'unsure' => 'The correction does not fit this work.' ) );
				}
				if ( 'accepted' !== $edited ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
			}
			if ( ! $this->drop_older_doubts( $tables, $uuid, $id ) ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			return $this->finish( $tables, $id, $state, $record );
		}
		return Free_Library_Source_Check_Format::unavailable();
	}

	/**
	 * A new answer settles what an earlier run was unsure of, or says so again.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param string               $uuid   Proposal.
	 * @param int                  $id     Work of the new answer.
	 * @return bool Whether it is noted.
	 */
	private function drop_older_doubts( array $tables, string $uuid, int $id ): bool {
		$older = $this->rows(
			"SELECT id, answer FROM {$tables['works']} WHERE proposal_uuid = %s AND id <> %d AND INSTR(answer, '\"unsure\":') > 0",
			array( $uuid, $id )
		);
		foreach ( $older ?? array() as $work ) {
			$answer                = (array) json_decode( (string) $work['answer'], true );
			$answer['was_unsure'] = (string) ( $answer['unsure'] ?? '' );
			unset( $answer['unsure'] );
			if ( ! $this->save_answer( $tables, (int) $work['id'], $answer ) ) {
				return false;
			}
		}
		return null !== $older;
	}

	/**
	 * Put back what one work of a run set, where that is still its own.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $actor  Who takes it back.
	 * @param array<string,mixed>  $work   Work row, `changed`, or unfinished with an answer that a call which stopped may have written.
	 * @return array<string,mixed>|null A failure, or null when done.
	 */
	public function take_back( array $tables, int $actor, array $work ): ?array {
		$uuid   = (string) $work['proposal_uuid'];
		$record = (array) json_decode( (string) $work['answer'], true );
		if ( ! $this->relink( $tables, $work, $record ) ) {
			return Free_Library_Source_Check_Format::unavailable();
		}
		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			$read  = $this->read_proposal( $uuid );
			$marks = isset( $read['payload'] ) ? $this->marks( $tables, array( $uuid => $read['payload']['edits'] ?? array() ) ) : null;
			if ( ! isset( $read['payload'] ) || null === $marks ) {
				return Free_Library_Source_Check_Format::unavailable();
			}
			$mine    = $marks[ $uuid ]['fields'] ?? array();
			$restore = array();
			$stayed  = array();
			foreach ( array_keys( (array) ( $record['set'] ?? array() ) ) as $field ) {
				if ( ( $mine[ $field ]['work'] ?? 0 ) === (int) $work['id'] ) {
					$before            = $record['before'][ $field ] ?? null;
					$restore[ $field ] = null === $before ? null : Free_Library_Source_Check_Format::typed( $field, $before );
				} else {
					$stayed[] = $field;
				}
			}
			if ( $restore ) {
				$edited = $this->edit( $actor, $uuid, $read['revision'], $restore );
				if ( 'state_conflict' === $edited ) {
					continue;
				}
				if ( 'accepted' !== $edited ) {
					return Free_Library_Source_Check_Format::unavailable();
				}
			}
			return $this->finish(
				$tables,
				(int) $work['id'],
				'undone',
				array_filter(
					array(
						'restored' => (bool) $restore,
						'stayed'   => $stayed && 'changed' === $work['state'],
					)
				) + $record
			);
		}
		return Free_Library_Source_Check_Format::unavailable();
	}

	/**
	 * An answer that went on from what is being undone would put it back when it
	 * is undone itself. It gets what stood there before both.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param array<string,mixed>  $work   Work that is undone.
	 * @param array<string,mixed>  $record Its answer.
	 * @return bool Whether every such answer is put right.
	 */
	private function relink( array $tables, array $work, array $record ): bool {
		$others = $this->rows(
			"SELECT id, answer FROM {$tables['works']} WHERE proposal_uuid = %s AND id <> %d AND " . self::ANSWERED,
			array( (string) $work['proposal_uuid'], (int) $work['id'] )
		);
		foreach ( $others ?? array() as $row ) {
			$answer = (array) json_decode( (string) $row['answer'], true );
			$linked = array_keys( (array) ( $answer['after'] ?? array() ), (int) $work['id'], true );
			foreach ( $linked as $field ) {
				$answer['before'][ $field ] = $record['before'][ $field ] ?? null;
				$answer['after'][ $field ]  = (int) ( $record['after'][ $field ] ?? 0 );
			}
			if ( $linked && ! $this->save_answer( $tables, (int) $row['id'], $answer ) ) {
				return false;
			}
		}
		return null !== $others;
	}

	/**
	 * Edit a proposal through the review store.
	 *
	 * @param int                 $actor    Who edits.
	 * @param string              $uuid     Proposal.
	 * @param int                 $revision Revision just read.
	 * @param array<string,mixed> $edits    Values as a person types them.
	 * @return string The store's reason code.
	 */
	private function edit( int $actor, string $uuid, int $revision, array $edits ): string {
		return (string) $this->review->edit(
			array(
				'schema_version' => 1,
				'proposal_id'    => $uuid,
				'revision'       => $revision,
				'edits'          => $edits,
				'actor'          => $actor,
			)
		)['reason_code'];
	}

	/**
	 * Read one proposal.
	 *
	 * @param string $uuid Proposal.
	 * @return array<string,mixed>|null Its row, an empty array when it is gone, or null when it cannot be read.
	 */
	private function read_proposal( string $uuid ): ?array {
		$read = $this->review->read(
			array(
				'schema_version' => 1,
				'proposal_ids'   => array( $uuid ),
			)
		);
		if ( 'ok' === $read['state'] ) {
			return $read['rows'][0];
		}
		return 'not_found' === $read['reason_code'] ? array() : null;
	}

	/**
	 * End a work.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $id     Work.
	 * @param string               $state  Its ending.
	 * @param array<string,mixed>  $record What it records.
	 * @return array<string,mixed>|null A failure, or null.
	 */
	private function finish( array $tables, int $id, string $state, array $record ): ?array {
		return null === $this->write(
			"UPDATE {$tables['works']} SET state = %s, answer = NULLIF(%s, ''), updated_at = %s WHERE id = %d",
			array( $state, $record ? self::encoded( $record ) : '', (string) $this->now(), $id )
		) ? Free_Library_Source_Check_Format::unavailable() : null;
	}

	/**
	 * Record an answer without ending the work.
	 *
	 * @param array<string,string> $tables Table names.
	 * @param int                  $id     Work.
	 * @param array<string,mixed>  $record Answer.
	 */
	private function save_answer( array $tables, int $id, array $record ): bool {
		return null !== $this->write( "UPDATE {$tables['works']} SET answer = %s WHERE id = %d", array( self::encoded( $record ), $id ) );
	}

	/**
	 * Encode an answer. The counts search it for keys, so it is written one way.
	 *
	 * @param array<string,mixed> $record Answer.
	 */
	private static function encoded( array $record ): string {
		return (string) json_encode( $record, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Placeholders for a list.
	 *
	 * @param array<array-key,mixed> $values      Values.
	 * @param string                 $placeholder %d or %s.
	 */
	public static function list_of( array $values, string $placeholder ): string {
		return implode( ', ', array_fill( 0, count( $values ), $placeholder ) );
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
