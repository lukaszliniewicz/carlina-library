<?php
/**
 * Locked journal for trusted source-retention facts and reviewed intent.
 *
 * This is intentionally require-only. It performs no source/provider I/O and
 * exposes no runtime caller. Its only action is the separately authorized,
 * reversible quarantine transition for one exact reviewed source binding.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}


if ( ! class_exists( 'Free_Library_Source_Retention_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-journal-contract.php';
}

if ( ! class_exists( 'Free_Library_Direct_Source_Delivery_Proof_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-delivery-proof-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Configuration_Handler_Registry', false ) ) {
	require_once __DIR__ . '/class-free-library-source-configuration-handler-registry.php';
}

if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

if ( ! class_exists( 'Free_Library_Source_Retention_Local_Stat_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-local-stat-contract.php';
}

if ( ! class_exists( 'Free_Library_Source_Retention_Quarantine_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-retention-quarantine-contract.php';
}

/**
 * Database journal for retention evidence and separately reviewed quarantine transitions.
 */
final class Free_Library_Source_Retention_Journal {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 13;
	const MAX_IDENTIFIER        = 9007199254740991;

	/**
	 * Database port for acknowledged journal operations.
	 *
	 * @var object
	 */
	private $wpdb;

	/**
	 * Validated per-site table namespace.
	 *
	 * @var string
	 */
	private $table_prefix;

	/**
	 * Read-only readiness verifier; absence remains unavailable.
	 *
	 * @var callable|object|null
	 */
	private $schema_verifier;

	/**
	 * UUID factory whose result must pass canonical admission.
	 *
	 * @var callable
	 */
	private $uuid_factory;

	/**
	 * UTC SQL clock whose result must pass timestamp admission.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Trusted explicit-principal quarantine policy producer.
	 *
	 * @var callable|null
	 */
	private $quarantine_policy;

	/**
	 * Separate trusted quarantine confirmation producer.
	 *
	 * @var callable|null
	 */
	private $quarantine_confirmation;

	/**
	 * Whether this journal believes it owns an active transaction.
	 *
	 * @var bool
	 */
	private $in_transaction = false;

	/**
	 * Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;

	/**
	 * Remembered advisory lock name, or null when none is retained.
	 *
	 * @var string|null
	 */
	private $lock_name = null;

	/**
	 * Configure the database journal and optional proof/time factories.
	 *
	 * @param object               $wpdb WPDB-like database port.
	 * @param string               $table_prefix Site prefix, with or without free_library_.
	 * @param callable|object|null $schema_verifier Exact read-only schema verifier.
	 * @param callable|null        $uuid_factory Lowercase RFC-4122 v4 UUID factory.
	 * @param callable|null        $clock UTC SQL datetime factory.
	 * @param mixed                $quarantine_policy Trusted explicit-principal policy producer or null.
	 * @param mixed                $quarantine_confirmation Trusted separate confirmation producer or null.
	 * @throws InvalidArgumentException When a dependency or table prefix fails admission.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $uuid_factory = null, $clock = null, $quarantine_policy = null, $quarantine_confirmation = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'suppress_errors' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) || ( null !== $quarantine_policy && ! is_callable( $quarantine_policy ) ) || ( null !== $quarantine_confirmation && ! is_callable( $quarantine_confirmation ) ) ) {
			throw new InvalidArgumentException( 'Invalid source retention journal dependency.' );
		}

		$this->wpdb                    = $wpdb;
		$this->table_prefix            = 'free_library_' === substr( $table_prefix, -strlen( 'free_library_' ) ) ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier         = $schema_verifier;
		$this->uuid_factory            = is_callable( $uuid_factory ) ? $uuid_factory : static function (): string {
			$bytes    = random_bytes( 16 );
			$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
			$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
			$hex      = bin2hex( $bytes );
			return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
		};
		$this->clock                   = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->quarantine_policy       = $quarantine_policy;
		$this->quarantine_confirmation = $quarantine_confirmation;
	}

	/**
	 * Derive and append one database-established immutable fact for one exact
	 * active direct binding. The caller cannot select a fact or evidence.
	 *
	 * @param array<string,mixed> $request Requested identity and current reproof context.
	 * @return array<string,mixed>
	 */
	public function record_database_fact( array $request ): array {
		$input = Free_Library_Source_Retention_Journal_Contract::validate_request( $request );
		return null === $input ? self::failure( 'invalid_request' ) : $this->record( $input, true );
	}

	/**
	 * Append one immutable, actor-bound reviewed retention intent for exact
	 * already-journaled evidence.  Review is deliberately separate from fact
	 * classification and grants no policy, confirmation, or action authority.
	 *
	 * @param array<string,mixed> $intent Admitted request facts bound to this immutable review.
	 * @return array<string,mixed>
	 */
	public function append_review_intent( array $intent ): array {
		$input = Free_Library_Source_Retention_Review_Contract::validate_review_intent( $intent );
		return null === $input ? self::review_failure( 'invalid_request' ) : $this->append_review( $input, true );
	}

	/**
	 * Load the current, action-bound quarantine authority. This operation is
	 * deliberately read-only and never invokes policy or confirmation.
	 *
	 * @param array<string,mixed> $command Reviewed action intent to reprove against current journal facts.
	 * @return array<string,mixed>
	 */
	public function load_quarantine_authority( array $command ): array {
		$input = Free_Library_Source_Retention_Quarantine_Contract::validate_command( $command );
		if ( null === $input ) {
			return self::quarantine_authority_failure( 'invalid_request' );
		}

		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->acquire_lock( $input['binding_ref']['binding_id'] ) || ! $this->begin_transaction() ) {
			$this->release_lock();
			return self::quarantine_authority_failure( null !== $ready ? 'not_ready' : 'transient_failure', 'unavailable' );
		}

		try {
			$proof = $this->quarantine_open_proof( $tables, $input );
			if ( ! is_array( $proof ) ) {
				return $this->abort_quarantine_authority( 'conflict', 'conflict' );
			}

			if ( ! is_callable( $this->quarantine_policy ) || ! is_callable( $this->quarantine_confirmation ) ) {
				return $this->abort_quarantine_authority( 'not_ready', 'unavailable' );
			}

			$fact = $this->derive_fact( $proof['relation'] );
			if ( 'conflict' === $fact || ( null !== $fact && $fact !== $proof['evidence']['fact_kind'] ) ) {
				return $this->abort_quarantine_authority( 'conflict', 'conflict' );
			}

			if ( null !== $fact ) {
				if ( ! $this->rollback() ) {
					return self::quarantine_authority_failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return self::quarantine_authority_database();
			}

			if ( ! in_array( $proof['evidence']['fact_kind'], Free_Library_Source_Retention_Quarantine_Contract::PROVIDER_FACTS, true ) ) {
				return $this->abort_quarantine_authority( 'conflict', 'conflict' );
			}

			$authority = $this->quarantine_authority_from_proof( $proof, $input );
			if ( null === $authority ) {
				return $this->abort_quarantine_authority( 'conflict', 'conflict' );
			}

			if ( ! $this->rollback() ) {
				return self::quarantine_authority_failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'state'          => 'ok',
				'mode'           => 'local_stat',
				'authority'      => $authority,
				'reason_code'    => 'accepted',
			);
		} catch ( Throwable $exception ) {
			return $this->abort_quarantine_authority( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Reuse the current quarantine authority read without adding a separate policy path.
	 *
	 * @param array<string,mixed> $command Reviewed action intent to reprove against current journal facts.
	 * @return array<string,mixed>
	 */
	public function load_quarantine_local_stat_authority( array $command ): array {
		return $this->load_quarantine_authority( $command );
	}

	/**
	 * Reprove one reviewed fact, authorize it, and atomically quarantine the
	 * exact active binding and its lifelong retention case.
	 *
	 * @param array<string,mixed> $command Reviewed action intent to reprove against current journal facts.
	 * @param mixed               $receipt Detached observation supplied for current authority reproof.
	 * @return array<string,mixed>
	 */
	public function finalize_quarantine( array $command, $receipt = null ): array {
		$input = Free_Library_Source_Retention_Quarantine_Contract::validate_command( $command );
		if ( null === $input || ( null !== $receipt && ! is_array( $receipt ) ) ) {
			return self::quarantine_failure( 'invalid_request' );
		}

		return $this->finalize_quarantine_inner( $input, $receipt, true );
	}

	/**
	 * Reuse finalization for the database-established quarantine path.
	 *
	 * @param array<string,mixed> $command Reviewed action intent to reprove against current journal facts.
	 * @return array<string,mixed>
	 */
	public function quarantine_binding( array $command ): array {
		return $this->finalize_quarantine( $command, null );
	}

	/**
	 * Reprove and persist the reviewed quarantine transition with at most the allowed replay.
	 *
	 * @param array<string,mixed> $input Validated operation input retained for exact persistence or replay.
	 * @param mixed               $receipt Detached observation supplied for current authority reproof.
	 * @param bool                $may_replay Whether this call may replay the exact operation after an ambiguous write.
	 * @return array<string,mixed>
	 */
	private function finalize_quarantine_inner( array $input, $receipt, bool $may_replay ): array {
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->acquire_lock( $input['binding_ref']['binding_id'] ) || ! $this->begin_transaction() ) {
			$this->release_lock();
			return self::quarantine_failure( null !== $ready ? 'not_ready' : 'transient_failure', 'unavailable' );
		}

		try {
			$replay = $this->quarantine_completed_replay( $tables, $input );
			if ( null !== $replay ) {
				if ( ! $this->rollback() ) {
					return self::quarantine_failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $replay;
			}

			$proof = $this->quarantine_open_proof( $tables, $input );
			if ( ! is_array( $proof ) ) {
				return $this->abort_quarantine( 'conflict', 'conflict' );
			}

			if ( ! is_callable( $this->quarantine_policy ) || ! is_callable( $this->quarantine_confirmation ) ) {
				return $this->abort_quarantine( 'not_ready', 'unavailable' );
			}

			$fact = $this->derive_fact( $proof['relation'] );
			if ( 'conflict' === $fact || ( null !== $fact && $fact !== $proof['evidence']['fact_kind'] ) ) {
				return $this->abort_quarantine( 'conflict', 'conflict' );
			}

			if ( null !== $fact ) {
				if ( null !== $receipt ) {
					return $this->abort_quarantine( 'conflict', 'conflict' );
				}
			} else {
				if ( ! in_array( $proof['evidence']['fact_kind'], Free_Library_Source_Retention_Quarantine_Contract::PROVIDER_FACTS, true ) || ! is_array( $receipt ) ) {
					return $this->abort_quarantine( 'conflict', 'conflict' );
				}

				$authority         = $this->quarantine_authority_from_proof( $proof, $input );
				$validated_receipt = null === $authority ? null : Free_Library_Source_Retention_Quarantine_Contract::validate_complete_receipt( $receipt );
				if ( null === $authority || null === $validated_receipt || ! $this->quarantine_receipt_matches( $validated_receipt, $authority ) ) {
					return $this->abort_quarantine( 'conflict', 'conflict' );
				}

				$provider_fact = $this->quarantine_receipt_fact( $validated_receipt, $authority );
				if ( $provider_fact !== $proof['evidence']['fact_kind'] ) {
					return $this->abort_quarantine( 'conflict', 'conflict' );
				}
			}

			$timestamp = $this->now();
			if ( null === $timestamp ) {
				return $this->abort_quarantine( 'transient_failure', 'unavailable' );
			}

			if ( $timestamp < $proof['relation']['raw']['binding_updated_at'] || $timestamp < $proof['case']['updated_at'] ) {
				return $this->abort_quarantine( 'conflict', 'conflict' );
			}

			$resulting_binding        = $this->quarantine_result_binding( $proof['relation']['binding'] );
			$action_audit_fingerprint = null === $resulting_binding ? null : $this->quarantine_action_audit_fingerprint( $input, $resulting_binding, $proof['relation']['raw']['binding_created_by'], $proof['relation']['raw']['binding_created_at'], $input['actor'], $timestamp );
			if ( null === $resulting_binding || null === $action_audit_fingerprint ) {
				return $this->abort_quarantine( 'conflict', 'conflict' );
			}

			$context                             = $proof['context'];
			$context['action_audit_fingerprint'] = $action_audit_fingerprint;
			$policy                              = $this->invoke_quarantine_policy( $input['actor'], $context );
			$expected_policy                     = null === $policy ? null : Free_Library_Source_Retention_Quarantine_Contract::expected_policy( $context, $input['actor'], $policy['allowed'] );
			if ( null === $policy || null === $expected_policy || ! $this->same_quarantine_decision( $policy, $expected_policy ) ) {
				return $this->abort_quarantine( 'transient_failure', 'unavailable' );
			}

			if ( ! $policy['allowed'] ) {
				return $this->abort_quarantine( 'forbidden' );
			}

			$policy_fingerprint    = $policy['factors']['policy_fingerprint'];
			$confirmation          = $this->invoke_quarantine_confirmation( $input['confirmation_ref'], $input['actor'], $context, $policy_fingerprint );
			$expected_confirmation = null === $confirmation ? null : Free_Library_Source_Retention_Quarantine_Contract::expected_confirmation( $context, $input['actor'], $input['confirmation_ref'], $policy_fingerprint, $confirmation['reason']['code'] );
			if ( null === $confirmation || null === $expected_confirmation || ! $this->same_quarantine_decision( $confirmation, $expected_confirmation ) ) {
				return $this->abort_quarantine( 'transient_failure', 'unavailable' );
			}

			if ( ! $confirmation['confirmed'] ) {
				return $this->abort_quarantine( 'forbidden' );
			}

			$result = $this->transition_quarantine( $tables, $proof, $input, $resulting_binding, $policy_fingerprint, $confirmation['factors']['confirmation_fingerprint'], $timestamp );
			if ( null === $result ) {
				return $this->abort_quarantine( 'conflict', 'conflict' );
			}

			if ( ! $this->commit() ) {
				if ( $this->rollback_unconfirmed ) {
					return self::quarantine_failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $may_replay ? $this->retry_after_quarantine_ambiguity( $input, $receipt ) : self::quarantine_failure( 'transient_failure', 'unavailable' );
			}

			return $result;
		} catch ( Throwable $exception ) {
			return $this->abort_quarantine( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Load one trusted local-stat authority after database precedence produces
	 * no fact.  The authority arm is rolled back before it is returned; only
	 * the detached composer may use its locator.
	 *
	 * @param array<string,mixed> $request Requested identity and current reproof context.
	 * @return array<string,mixed>
	 */
	public function load_local_stat_authority( array $request ): array {
		$input = Free_Library_Source_Retention_Local_Stat_Contract::validate_request( $request );
		if ( null === $input ) {
			return self::authority_failure( 'invalid_request' );
		}

		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->acquire_lock( $input['binding_ref']['binding_id'] ) || ! $this->begin_transaction() ) {
			$this->release_lock();
			return self::authority_from_standard( $ready ?? self::failure( 'transient_failure', 'unavailable' ) );
		}

		try {
			$relation = $this->relation( $tables, $input['binding_ref'] );
			if ( false === $relation ) {
				return self::authority_from_standard( $this->abort( 'transient_failure', 'unavailable' ) );
			}

			if ( null === $relation ) {
				return self::authority_from_standard( $this->abort( 'not_found' ) );
			}

			if ( ! isset( $relation['binding'], $relation['object'], $relation['raw'] ) ) {
				return self::authority_from_standard( $this->abort( 'conflict', 'conflict' ) );
			}

			$fact = $this->derive_fact( $relation );
			if ( 'conflict' === $fact ) {
				return self::authority_from_standard( $this->abort( 'conflict', 'conflict' ) );
			}

			if ( null !== $fact ) {
				$standard = $this->persist_fact( $tables, $relation, $input, $fact, true, 'database', $input );
				return self::authority_from_standard( $standard, true );
			}

			$authority = $this->authority_from_relation( $relation, $input['binding_ref'] );
			if ( null === $authority ) {
				return self::authority_from_standard( $this->abort( 'conflict', 'conflict' ) );
			}

			if ( ! $this->rollback() ) {
				return self::authority_from_standard( $this->abort( 'rollback_unconfirmed', 'unavailable' ) );
			}
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'state'          => 'ok',
				'authority'      => $authority,
				'fact'           => null,
				'reason_code'    => 'accepted',
			);
		} catch ( Throwable $exception ) {
			return self::authority_from_standard( $this->abort( 'transient_failure', 'unavailable' ) );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Finalize one detached local stat receipt after rerunning all database
	 * precedence and relation proof inside a fresh transaction.
	 *
	 * @param array<string,mixed> $receipt Detached observation supplied for current authority reproof.
	 * @return array<string,mixed>
	 */
	public function finalize_local_stat_fact( array $receipt ): array {
		$input = Free_Library_Source_Retention_Local_Stat_Contract::validate_complete_receipt( $receipt );
		return null === $input ? self::failure( 'invalid_request' ) : $this->finalize_local_stat( $input, true );
	}

	/**
	 * Reprove detached stat evidence and persist the resulting fact through the shared path.
	 *
	 * @param array<string,mixed> $receipt Validated complete stat receipt.
	 * @param bool                $may_replay Whether this call may replay the exact operation after an ambiguous write.
	 * @return array<string,mixed>
	 */
	private function finalize_local_stat( array $receipt, bool $may_replay ): array {
		$binding_ref = $receipt['binding_ref'];
		$ready       = $this->schema_ready();
		$tables      = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->acquire_lock( $binding_ref['binding_id'] ) || ! $this->begin_transaction() ) {
			$this->release_lock();
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}

		try {
			$relation = $this->relation( $tables, $binding_ref );
			if ( false === $relation ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			if ( null === $relation ) {
				return $this->abort( 'not_found' );
			}

			if ( ! isset( $relation['binding'], $relation['object'], $relation['raw'] ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			$fact = $this->derive_fact( $relation );
			if ( 'conflict' === $fact ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			$journal_request = array(
				'schema_version' => self::SCHEMA_VERSION,
				'binding_ref'    => $binding_ref,
			);
			if ( null !== $fact ) {
				/*
				* Any database fact that appears after authority load is drift. A fresh load may persist it, but this stale provider receipt may not.
				*/

				return $this->abort( 'conflict', 'conflict' );
			}

			$authority = $this->authority_from_relation( $relation, $binding_ref );
			if ( null === $authority || ! self::receipt_matches_authority( $receipt, $authority ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			$provider_fact = null;
			if ( 'not_found' === $receipt['stat_outcome'] ) {
				$provider_fact = 'object_not_found';
			} elseif ( 'unavailable' === $receipt['stat_outcome'] ) {
				$provider_fact = 'connector_unavailable';
			} elseif ( 'observed' === $receipt['stat_outcome'] ) {
				if ( $receipt['observed_size_bytes'] !== $authority['expected_size_bytes'] || ! hash_equals( $receipt['observed_etag_fingerprint'], $authority['expected_etag_fingerprint'] ) ) {
					$provider_fact = 'observation_conflict';
				}
			}

			if ( null === $provider_fact ) {
				if ( ! $this->rollback() ) {
					return $this->abort( 'rollback_unconfirmed', 'unavailable' );
				}
				return self::no_fact();
			}

			return $this->persist_fact( $tables, $relation, $journal_request, $provider_fact, $may_replay, 'provider', $receipt );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Derive database precedence facts before appending durable retention evidence.
	 *
	 * @param array<string,mixed> $input Validated database-fact request.
	 * @param bool                $may_replay Whether this call may replay the exact operation after an ambiguous write.
	 * @return array<string,mixed>
	 */
	private function record( array $input, bool $may_replay ): array {
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->acquire_lock( $input['binding_ref']['binding_id'] ) || ! $this->begin_transaction() ) {
			$this->release_lock();
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}

		try {
			$relation = $this->relation( $tables, $input['binding_ref'] );
			if ( false === $relation ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			if ( null === $relation ) {
				return $this->abort( 'not_found' );
			}

			if ( ! isset( $relation['binding'], $relation['object'], $relation['raw'] ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			$fact = $this->derive_fact( $relation );
			if ( 'conflict' === $fact ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			if ( null === $fact ) {
				if ( ! $this->rollback() ) {
					return $this->abort( 'rollback_unconfirmed', 'unavailable' );
				}
				return self::no_fact();
			}

			return $this->persist_fact( $tables, $relation, $input, $fact, $may_replay, 'database', $input );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Append one server-derived fact through the shared case/evidence path.
	 * The current transaction and binding lock are owned by the caller.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $relation Reproved binding/object/source relation.
	 * @param array<string,mixed>  $input Validated journal request.
	 * @param string               $fact Server-derived retention fact selected by precedence.
	 * @param bool                 $may_replay Whether this call may replay the exact operation after an ambiguous write.
	 * @param string               $mode Fact-producer arm retained for the exact replay path.
	 * @param array<string,mixed>  $retry_input Validated request or stat receipt.
	 * @return array<string,mixed>
	 */
	private function persist_fact( array $tables, array $relation, array $input, string $fact, bool $may_replay, string $mode, array $retry_input ): array {
		if ( ! in_array( $fact, Free_Library_Source_Retention_Journal_Contract::all_fact_kinds(), true ) ) {
			return $this->abort( 'conflict', 'conflict' );
		}

		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}

		$evidence         = array(
			'schema_version'                     => 1,
			'binding_ref'                        => $input['binding_ref'],
			'source_configuration_generation'    => $relation['binding']['source_configuration_generation'],
			'source_object_observation_revision' => $relation['object']['observation_revision'],
			'fact_kind'                          => $fact,
		);
		$fingerprint      = Free_Library_Source_Retention_Review_Contract::evidence_fingerprint( $evidence );
		$case_material    = array(
			'domain'                          => Free_Library_Source_Retention_Journal_Contract::CASE_DOMAIN,
			'binding_uuid'                    => $relation['binding']['binding_id'],
			'binding_revision'                => $relation['binding']['binding_revision'],
			'binding_fingerprint'             => $relation['binding']['binding_fingerprint'],
			'source_object_uuid'              => $relation['object']['object_uuid'],
			'source_configuration_generation' => $relation['binding']['source_configuration_generation'],
		);
		$case_fingerprint = Free_Library_Source_Retention_Journal_Contract::case_fingerprint( $case_material );
		if ( ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $fingerprint ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $case_fingerprint ) ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}

		$case = $this->case_by_binding( $tables, $relation['binding']['binding_id'] );
		if ( false === $case ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}

		if ( null === $case ) {
			$uuid = $this->new_uuid();
			if ( null === $uuid ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			$row = array(
				'case_uuid'                           => $uuid,
				'case_fingerprint'                    => $case_fingerprint,
				'binding_uuid'                        => $relation['binding']['binding_id'],
				'source_object_uuid'                  => $relation['object']['object_uuid'],
				'source_configuration_generation'     => $relation['binding']['source_configuration_generation'],
				'opening_binding_revision'            => $relation['binding']['binding_revision'],
				'opening_binding_fingerprint'         => $relation['binding']['binding_fingerprint'],
				'lifecycle_state'                     => 'open',
				'revision'                            => 1,
				'quarantine_review_fingerprint'       => null,
				'quarantine_policy_fingerprint'       => null,
				'quarantine_confirmation_fingerprint' => null,
				'quarantined_binding_revision'        => null,
				'quarantined_binding_fingerprint'     => null,
				'created_at'                          => $timestamp,
				'updated_at'                          => $timestamp,
				'quarantined_at'                      => null,
			);
			if ( ! $this->insert_case( $tables, $row ) ) {
				return $may_replay ? $this->retry_after_fact_ambiguity( $mode, $retry_input ) : $this->abort( 'transient_failure', 'unavailable' );
			}

			$case = $this->case_by_binding( $tables, $relation['binding']['binding_id'] );
			if ( ! is_array( $case ) || ! $this->same_case( $case, $row ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}
		}

		/*
		* A case's opening snapshot is immutable. Later evidence may bind a newer authentic binding revision to that same lifelong case, so only authenticate the stored opening snapshot here.
		*/

		if ( ! $this->case_integrity( $case ) ) {
			return $this->abort( 'conflict', 'conflict' );
		}

		$existing = $this->evidence_by_fingerprint( $tables, $fingerprint );
		if ( false === $existing ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}

		if ( is_array( $existing ) ) {
			if ( ! $this->same_evidence( $existing, $case, $evidence, $fingerprint ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			if ( ! $this->commit() ) {
				if ( $this->rollback_unconfirmed ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $may_replay ? $this->retry_after_fact_ambiguity( $mode, $retry_input ) : self::failure( 'transient_failure', 'unavailable' );
			}

			return self::accepted( $case, $fact, $fingerprint );
		}

		if ( ! $this->insert_evidence( $tables, $case, $relation, $evidence, $fingerprint, $timestamp ) ) {
			return $may_replay ? $this->retry_after_fact_ambiguity( $mode, $retry_input ) : $this->abort( 'transient_failure', 'unavailable' );
		}

		$stored = $this->evidence_by_fingerprint( $tables, $fingerprint );
		if ( ! is_array( $stored ) || ! $this->same_evidence( $stored, $case, $evidence, $fingerprint ) ) {
			return $this->abort( 'conflict', 'conflict' );
		}

		if ( ! $this->commit() ) {
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return $may_replay ? $this->retry_after_fact_ambiguity( $mode, $retry_input ) : self::failure( 'transient_failure', 'unavailable' );
		}

		return self::accepted( $case, $fact, $fingerprint );
	}

	/**
	 * Append one validated review intent while the binding-scoped transaction
	 * and advisory lock remain held.  This path intentionally does not derive a
	 * fact or inspect any provider/source state beyond the locked relation
	 * proof needed to authenticate the persisted evidence snapshot.
	 *
	 * @param array<string,mixed> $input Validated review intent.
	 * @param bool                $may_replay Whether this call may replay the exact operation after an ambiguous write.
	 * @return array<string,mixed>
	 */
	private function append_review( array $input, bool $may_replay ): array {
		$ready      = $this->schema_ready();
		$tables     = $this->tables();
		$binding_id = $input['binding_ref']['binding_id'];
		if ( null !== $ready || null === $tables || ! $this->acquire_lock( $binding_id ) || ! $this->begin_transaction() ) {
			$this->release_lock();
			return null !== $ready ? self::review_failure( 'not_ready', 'unavailable' ) : self::review_failure( 'transient_failure', 'unavailable' );
		}

		try {
			$relation = $this->relation( $tables, $input['binding_ref'] );
			if ( false === $relation ) {
				return $this->abort_review( 'transient_failure', 'unavailable' );
			}

			if ( null === $relation ) {
				return $this->abort_review( 'not_found' );
			}

			if ( ! isset( $relation['binding'], $relation['object'], $relation['raw'] ) ) {
				return $this->abort_review( 'conflict', 'conflict' );
			}

			$case_row = $this->review_case_row( $tables, $binding_id );
			if ( false === $case_row ) {
				return $this->abort_review( 'transient_failure', 'unavailable' );
			}

			if ( null === $case_row ) {
				return $this->abort_review( 'not_found' );
			}

			$case = $this->normalize_case( $case_row );
			if ( false === $case || ! is_array( $case ) || 'open' !== $case['lifecycle_state'] || ! $this->case_integrity( $case ) ) {
				return $this->abort_review( 'conflict', 'conflict' );
			}

			$evidence_row = $this->review_evidence_row( $tables, $input['evidence_fingerprint'] );
			if ( false === $evidence_row ) {
				return $this->abort_review( 'transient_failure', 'unavailable' );
			}

			if ( null === $evidence_row ) {
				return $this->abort_review( 'not_found' );
			}

			$evidence = $this->normalize_evidence( $evidence_row );
			if ( false === $evidence || ! is_array( $evidence ) || ! $this->review_evidence_matches( $evidence, $case, $relation, $input ) ) {
				return $this->abort_review( 'conflict', 'conflict' );
			}

			$intent_fingerprint = Free_Library_Source_Retention_Review_Contract::review_intent_fingerprint( $input );
			if ( ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $intent_fingerprint ) ) {
				return $this->abort_review( 'transient_failure', 'unavailable' );
			}

			$existing_row = $this->review_by_fingerprint( $tables, $intent_fingerprint );
			if ( false === $existing_row ) {
				return $this->abort_review( 'transient_failure', 'unavailable' );
			}

			if ( null !== $existing_row ) {
				$existing = $this->normalize_review( $existing_row );
				if ( false === $existing || ! is_array( $existing ) || ! $this->same_review( $existing, $case, $evidence, $relation, $input, $intent_fingerprint ) ) {
					return $this->abort_review( 'conflict', 'conflict' );
				}

				if ( ! $this->commit() ) {
					if ( $this->rollback_unconfirmed ) {
						return self::review_failure( 'rollback_unconfirmed', 'unavailable' );
					}
					return $may_replay ? $this->retry_after_review_ambiguity( $input ) : self::review_failure( 'transient_failure', 'unavailable' );
				}

				return self::accepted_review( $case, $evidence, $input['disposition'], $intent_fingerprint );
			}

			$timestamp = $this->now();
			if ( null === $timestamp ) {
				return $this->abort_review( 'transient_failure', 'unavailable' );
			}

			if ( ! $this->insert_review( $tables, $case, $evidence, $relation, $input, $intent_fingerprint, $timestamp ) ) {
				return $may_replay ? $this->retry_after_review_ambiguity( $input ) : $this->abort_review( 'transient_failure', 'unavailable' );
			}

			$stored_row = $this->review_by_fingerprint( $tables, $intent_fingerprint );
			if ( false === $stored_row ) {
				return $this->abort_review( 'transient_failure', 'unavailable' );
			}

			if ( null === $stored_row ) {
				return $this->abort_review( 'conflict', 'conflict' );
			}

			$stored = $this->normalize_review( $stored_row );
			if ( false === $stored || ! is_array( $stored ) || ! $this->same_review( $stored, $case, $evidence, $relation, $input, $intent_fingerprint ) ) {
				return $this->abort_review( 'conflict', 'conflict' );
			}

			if ( ! $this->commit() ) {
				if ( $this->rollback_unconfirmed ) {
					return self::review_failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $may_replay ? $this->retry_after_review_ambiguity( $input ) : self::review_failure( 'transient_failure', 'unavailable' );
			}

			return self::accepted_review( $case, $evidence, $input['disposition'], $intent_fingerprint );
		} catch ( Throwable $exception ) {
			return $this->abort_review( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Reprove the reviewed case, evidence and active binding under the current transaction.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $command Reviewed action intent to reprove against current journal facts.
	 * @return array<string,mixed>|null
	 */
	private function quarantine_open_proof( array $tables, array $command ): ?array {
		$relation = $this->relation( $tables, $command['binding_ref'] );
		if ( ! is_array( $relation ) || ! isset( $relation['binding'], $relation['object'], $relation['raw'] ) ) {
			return null;
		}

		$direct_proof = $this->quarantine_direct_proof( $relation );
		if ( null === $direct_proof ) {
			return null;
		}

		$case   = $this->case_by_binding( $tables, $command['binding_ref']['binding_id'] );
		$review = $this->normalize_review( $this->review_by_fingerprint( $tables, $command['review_intent_fingerprint'] ) );
		if ( ! is_array( $case ) || 'open' !== $case['lifecycle_state'] || ! $this->case_integrity( $case ) || ! is_array( $review ) || 'quarantine_binding' !== $review['disposition'] || ! hash_equals( $review['review_intent_fingerprint'], $command['review_intent_fingerprint'] ) ) {
			return null;
		}

		/*
		* The review fingerprint selects its evidence; fetch the exact row after the review so an unrelated fingerprint can never become authority.
		*/

		$evidence     = $this->evidence_by_fingerprint( $tables, $review['evidence_fingerprint'] );
		$review_input = array(
			'schema_version'       => 1,
			'binding_ref'          => $command['binding_ref'],
			'evidence_fingerprint' => $review['evidence_fingerprint'],
			'disposition'          => 'quarantine_binding',
			'actor'                => $review['actor_id'],
		);
		if ( ! is_array( $evidence ) || ! $this->review_evidence_matches( $evidence, $case, $relation, $review_input ) || ! $this->same_review( $review, $case, $evidence, $relation, $review_input, $command['review_intent_fingerprint'] ) ) {
			return null;
		}

		$context = array(
			'binding_ref'               => $command['binding_ref'],
			'item_id'                   => $relation['binding']['item_id'],
			'item_version_id'           => $relation['binding']['item_version_id'],
			'case_ref'                  => Free_Library_Source_Retention_Journal_Contract::case_ref_from_uuid( $case['case_uuid'] ),
			'evidence_fingerprint'      => $evidence['evidence_fingerprint'],
			'fact_kind'                 => $evidence['fact_kind'],
			'review_intent_fingerprint' => $review['review_intent_fingerprint'],
			'review'                    => $review,
		);
		return array(
			'relation'     => $relation,
			'direct_proof' => $direct_proof,
			'case'         => $case,
			'evidence'     => $evidence,
			'review'       => $review,
			'context'      => $context,
		);
	}

	/**
	 * Extract exact direct-delivery proof from the authenticated relation.
	 *
	 * @param array<string,mixed> $relation Reproved binding/object/source relation.
	 * @return array<string,mixed>|null
	 */
	private function quarantine_direct_proof( array $relation ): ?array {
		$raw     = $relation['raw'];
		$binding = $relation['binding'];
		$object  = $relation['object'];
		$proof   = null === $this->positive( $raw['proof_id'] ) || ! $this->timestamp( $raw['proof_created_at'] ) ? null : $this->proof( $raw );
		if ( null === $proof || $proof['binding_id'] !== $binding['binding_id'] || $proof['binding_revision'] !== $binding['binding_revision'] || $proof['binding_fingerprint'] !== $binding['binding_fingerprint'] || $proof['source_object_id'] !== $object['object_uuid'] || $proof['source_configuration_generation'] !== $binding['source_configuration_generation'] ) {
			return null;
		}

		return $proof;
	}

	/**
	 * Bind the trusted quarantine command to its proved relation and locator.
	 *
	 * @param array<string,mixed> $proof Current authenticated relation and evidence tuple.
	 * @param array<string,mixed> $command Reviewed action intent to reprove against current journal facts.
	 * @return array<string,mixed>|null
	 */
	private function quarantine_authority_from_proof( array $proof, array $command ): ?array {
		$relation = $proof['relation'];
		$raw      = $relation['raw'];
		$binding  = $relation['binding'];
		$object   = $relation['object'];
		$direct   = $proof['direct_proof'];
		if ( 'local_mount' !== ( $raw['source_type'] ?? null ) || null === $relation['source'] || ! $this->valid_source_configuration( $raw, $object ) || $binding['source_configuration_generation'] !== $object['generation'] || $direct['source_object_observation_revision'] !== $object['observation_revision'] || null === $object['size_bytes'] || $direct['expected_size_bytes'] !== $object['size_bytes'] || $direct['expected_etag_fingerprint'] !== $object['etag_fingerprint'] || 'available' !== $object['observation_state'] ) {
			return null;
		}

		return Free_Library_Source_Retention_Quarantine_Contract::materialize_authority(
			array(
				'schema_version'                     => 1,
				'binding_ref'                        => $command['binding_ref'],
				'case_ref'                           => $proof['context']['case_ref'],
				'evidence_fingerprint'               => $proof['evidence']['evidence_fingerprint'],
				'review_intent_fingerprint'          => $command['review_intent_fingerprint'],
				'fact_kind'                          => $proof['evidence']['fact_kind'],
				'actor'                              => $command['actor'],
				'confirmation_ref'                   => $command['confirmation_ref'],
				'source_uuid'                        => $raw['source_uuid'],
				'source_type'                        => 'local_mount',
				'source_configuration_generation'    => $binding['source_configuration_generation'],
				'source_object_id'                   => $object['object_uuid'],
				'source_object_observation_revision' => $object['observation_revision'],
				'locator_ref'                        => $raw['locator_ref'],
				'locator_fingerprint'                => $raw['locator_fingerprint'],
				'expected_size_bytes'                => $direct['expected_size_bytes'],
				'expected_etag_fingerprint'          => $direct['expected_etag_fingerprint'],
				'admission_fingerprint'              => $direct['admission_fingerprint'],
			)
		);
	}

	/**
	 * Compare detached receipt claims with the exact issued quarantine authority.
	 *
	 * @param array<string,mixed> $receipt Detached observation supplied for current authority reproof.
	 * @param array<string,mixed> $authority Exact issued authority that the detached receipt must match.
	 * @return bool
	 */
	private function quarantine_receipt_matches( array $receipt, array $authority ): bool {
		foreach ( array( 'binding_ref', 'case_ref', 'evidence_fingerprint', 'review_intent_fingerprint', 'fact_kind', 'actor', 'confirmation_ref', 'authority_fingerprint', 'source_uuid', 'source_type', 'source_configuration_generation', 'source_object_id', 'source_object_observation_revision', 'admission_fingerprint' ) as $key ) {
			if ( ! array_key_exists( $key, $receipt ) || ! array_key_exists( $key, $authority ) || $receipt[ $key ] !== $authority[ $key ] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Derive the permitted fact only from a matching detached receipt.
	 *
	 * @param array<string,mixed> $receipt Detached observation supplied for current authority reproof.
	 * @param array<string,mixed> $authority Exact issued authority that the detached receipt must match.
	 * @return string|null
	 */
	private function quarantine_receipt_fact( array $receipt, array $authority ): ?string {
		if ( 'not_found' === $receipt['stat_outcome'] ) {
			return 'object_not_found';
		}

		if ( 'unavailable' === $receipt['stat_outcome'] ) {
			return 'connector_unavailable';
		}

		if ( 'observed' !== $receipt['stat_outcome'] ) {
			return null;
		}

		return $receipt['observed_size_bytes'] === $authority['expected_size_bytes'] && hash_equals( $receipt['observed_etag_fingerprint'], $authority['expected_etag_fingerprint'] ) ? null : 'observation_conflict';
	}

	/**
	 * Invoke the trusted explicit-principal policy producer and validate its decision.
	 *
	 * @param int                 $actor Explicit principal for the reviewed quarantine decision.
	 * @param array<string,mixed> $context Exact actor/action facts passed to the trusted producer.
	 * @return array<string,mixed>|null
	 */
	private function invoke_quarantine_policy( int $actor, array $context ): ?array {
		try {
			$value = call_user_func( $this->quarantine_policy, $actor, $context );
		} catch ( Throwable $e ) {
			return null;
		}
		return is_array( $value ) ? Free_Library_Source_Retention_Quarantine_Contract::validate_policy_decision( $value ) : null;
	}

	/**
	 * Invoke the separate confirmation producer for the same actor and action context.
	 *
	 * @param string              $ref Separate confirmation reference presented to the trusted producer.
	 * @param int                 $actor Explicit principal for the reviewed quarantine decision.
	 * @param array<string,mixed> $context Exact actor/action facts passed to the trusted producer.
	 * @param string              $policy Policy fingerprint or decision reference bound to this operation.
	 * @return array<string,mixed>|null
	 */
	private function invoke_quarantine_confirmation( string $ref, int $actor, array $context, string $policy ): ?array {
		try {
			$value = call_user_func( $this->quarantine_confirmation, $ref, $actor, $context, $policy );
		} catch ( Throwable $e ) {
			return null;
		}
		return is_array( $value ) ? Free_Library_Source_Retention_Quarantine_Contract::validate_confirmation_decision( $value ) : null;
	}

	/**
	 * Compare the decision identity required to preserve current quarantine authority.
	 *
	 * @param array<string,mixed> $left First authenticated evidence record.
	 * @param array<string,mixed> $right Second authenticated evidence record.
	 * @return bool
	 */
	private function same_quarantine_decision( array $left, array $right ): bool {
		return $left === $right;
	}

	/**
	 * Materialize the next quarantined binding revision without persisting it.
	 *
	 * @param array<string,mixed> $binding Canonical active binding.
	 * @return array<string,mixed>|null
	 */
	private function quarantine_result_binding( array $binding ): ?array {
		return Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
			array(
				'schema_version'                  => 1,
				'binding_id'                      => $binding['binding_id'],
				'binding_revision'                => $binding['binding_revision'] + 1,
				'item_id'                         => $binding['item_id'],
				'item_version_id'                 => $binding['item_version_id'],
				'asset_kind'                      => 'source_object',
				'source_object_id'                => $binding['source_object_id'],
				'managed_blob_id'                 => null,
				'source_configuration_generation' => $binding['source_configuration_generation'],
				'state'                           => 'quarantined',
			)
		);
	}

	/**
	 * Fingerprint the exact opening/resulting binding and retained audit identity.
	 *
	 * @param array<string,mixed> $command Reviewed action intent to reprove against current journal facts.
	 * @param array<string,mixed> $resulting_binding Canonical resulting binding included in the audit fingerprint.
	 * @param int                 $created_by Recorded creation principal included in the audit identity.
	 * @param string              $created_at Recorded creation time included in the audit identity.
	 * @param int                 $updated_by Recorded update principal included in the audit identity.
	 * @param string              $updated_at Recorded update time included in the audit identity.
	 * @return string|null
	 */
	private function quarantine_action_audit_fingerprint( array $command, array $resulting_binding, int $created_by, string $created_at, int $updated_by, string $updated_at ): ?string {
		return Free_Library_Source_Retention_Quarantine_Contract::action_audit_fingerprint(
			array(
				'schema_version'        => 1,
				'opening_binding_ref'   => $command['binding_ref'],
				'resulting_binding_ref' => array(
					'schema_version'      => 1,
					'binding_id'          => $resulting_binding['binding_id'],
					'binding_revision'    => $resulting_binding['binding_revision'],
					'binding_fingerprint' => $resulting_binding['binding_fingerprint'],
				),
				'created_by'            => $created_by,
				'created_at'            => $created_at,
				'updated_by'            => $updated_by,
				'updated_at'            => $updated_at,
			)
		);
	}

	/**
	 * Write and reprove the reviewed binding/case transition inside the held transaction.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $proof Current authenticated relation and evidence tuple.
	 * @param array<string,mixed>  $command Reviewed action intent to reprove against current journal facts.
	 * @param array<string,mixed>  $new Canonical resulting binding.
	 * @param string               $policy Policy fingerprint or decision reference bound to this operation.
	 * @param string               $confirmation Accepted separate confirmation reference retained by the action.
	 * @param string               $timestamp UTC SQL timestamp recorded with the transition.
	 * @return array<string,mixed>|null
	 */
	private function transition_quarantine( array $tables, array $proof, array $command, array $new, string $policy, string $confirmation, string $timestamp ): ?array {
		$binding = $proof['relation']['binding'];
		$raw     = $proof['relation']['raw'];
		$case    = $proof['case'];
		if ( $timestamp < $raw['binding_updated_at'] || $timestamp < $case['updated_at'] ) {
			return null;
		}

		if ( $new !== $this->quarantine_result_binding( $binding ) || ! $this->write(
			"UPDATE {$tables['bindings']} SET binding_revision=%d,binding_fingerprint=%s,state='quarantined',updated_by=%d,updated_at=%s WHERE binding_uuid=%s AND binding_revision=%d AND binding_fingerprint=%s AND item_id=%d AND item_version_id=%d AND asset_kind='source_object' AND state='active' AND source_object_uuid=%s AND managed_blob_uuid IS NULL AND source_configuration_generation=%d AND created_by=%d AND updated_by=%d AND created_at=%s AND updated_at=%s",
			array( $new['binding_revision'], $new['binding_fingerprint'], $command['actor'], $timestamp, $binding['binding_id'], $binding['binding_revision'], $binding['binding_fingerprint'], $binding['item_id'], $binding['item_version_id'], $binding['source_object_id'], $binding['source_configuration_generation'], $raw['binding_created_by'], $raw['binding_updated_by'], $raw['binding_created_at'], $raw['binding_updated_at'] )
		) ) {
			return null;
		}

		if ( ! $this->write(
			"UPDATE {$tables['cases']} SET lifecycle_state='quarantined',revision=2,quarantine_review_fingerprint=%s,quarantine_policy_fingerprint=%s,quarantine_confirmation_fingerprint=%s,quarantined_binding_revision=%d,quarantined_binding_fingerprint=%s,updated_at=%s,quarantined_at=%s WHERE id=%d AND case_uuid=%s AND case_fingerprint=%s AND binding_uuid=%s AND source_object_uuid=%s AND source_configuration_generation=%d AND opening_binding_revision=%d AND opening_binding_fingerprint=%s AND lifecycle_state='open' AND revision=1 AND quarantine_review_fingerprint IS NULL AND quarantine_policy_fingerprint IS NULL AND quarantine_confirmation_fingerprint IS NULL AND quarantined_binding_revision IS NULL AND quarantined_binding_fingerprint IS NULL AND created_at=%s AND updated_at=%s AND quarantined_at IS NULL",
			array( $command['review_intent_fingerprint'], $policy, $confirmation, $new['binding_revision'], $new['binding_fingerprint'], $timestamp, $timestamp, $case['id'], $case['case_uuid'], $case['case_fingerprint'], $case['binding_uuid'], $case['source_object_uuid'], $case['source_configuration_generation'], $case['opening_binding_revision'], $case['opening_binding_fingerprint'], $case['created_at'], $case['updated_at'] )
		) ) {
			return null;
		}

		$stored_case     = $this->case_by_binding( $tables, $binding['binding_id'] );
		$stored_relation = $this->relation(
			$tables,
			array(
				'schema_version'      => 1,
				'binding_id'          => $new['binding_id'],
				'binding_revision'    => $new['binding_revision'],
				'binding_fingerprint' => $new['binding_fingerprint'],
			),
			'quarantined'
		);
		if ( ! is_array( $stored_case ) || ! is_array( $stored_relation ) || 'quarantined' !== $stored_case['lifecycle_state'] || 2 !== $stored_case['revision'] || $stored_case['quarantine_review_fingerprint'] !== $command['review_intent_fingerprint'] || $stored_case['quarantine_policy_fingerprint'] !== $policy || $stored_case['quarantine_confirmation_fingerprint'] !== $confirmation || $stored_case['quarantined_binding_revision'] !== $new['binding_revision'] || $stored_case['quarantined_binding_fingerprint'] !== $new['binding_fingerprint'] || $stored_case['updated_at'] !== $timestamp || $stored_case['quarantined_at'] !== $timestamp || $stored_relation['binding'] !== $new || $stored_relation['raw']['binding_created_by'] !== $raw['binding_created_by'] || $stored_relation['raw']['binding_created_at'] !== $raw['binding_created_at'] || $stored_relation['raw']['binding_updated_by'] !== $command['actor'] || $stored_relation['raw']['binding_updated_at'] !== $timestamp ) {
			return null;
		}

		return self::quarantine_success( $stored_case, $new, $command['review_intent_fingerprint'], $policy, $confirmation );
	}

	/**
	 * Recognize an already completed exact quarantine without repeating its transition.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $command Reviewed action intent to reprove against current journal facts.
	 * @return array<string,mixed>|null
	 */
	private function quarantine_completed_replay( array $tables, array $command ): ?array {
		$relation = $this->relation( $tables, $command['binding_ref'], 'quarantined', false );
		$case     = $this->case_by_binding( $tables, $command['binding_ref']['binding_id'] );
		if ( ! is_array( $relation ) || ! is_array( $case ) || 'quarantined' !== $case['lifecycle_state'] || 2 !== $case['revision'] || $case['opening_binding_revision'] !== $command['binding_ref']['binding_revision'] || ! hash_equals( $case['opening_binding_fingerprint'], $command['binding_ref']['binding_fingerprint'] ) || $case['quarantine_review_fingerprint'] !== $command['review_intent_fingerprint'] || $case['quarantined_binding_revision'] !== $relation['binding']['binding_revision'] || $case['quarantined_binding_fingerprint'] !== $relation['binding']['binding_fingerprint'] || $relation['raw']['binding_updated_by'] !== $command['actor'] || $relation['raw']['binding_updated_at'] !== $case['quarantined_at'] || ! $this->case_integrity( $case ) ) {
			return null;
		}

		$raw    = $relation['raw'];
		$direct = null === $this->positive( $raw['proof_id'] ) || ! $this->timestamp( $raw['proof_created_at'] ) ? null : $this->proof( $raw );
		if ( null === $direct || $direct['binding_id'] !== $command['binding_ref']['binding_id'] || $direct['binding_revision'] !== $command['binding_ref']['binding_revision'] || $direct['binding_fingerprint'] !== $command['binding_ref']['binding_fingerprint'] || $direct['source_object_id'] !== $case['source_object_uuid'] || $direct['source_configuration_generation'] !== $case['source_configuration_generation'] ) {
			return null;
		}

		$review            = $this->normalize_review( $this->review_by_fingerprint( $tables, $command['review_intent_fingerprint'] ) );
		$evidence          = is_array( $review ) ? $this->evidence_by_fingerprint( $tables, $review['evidence_fingerprint'] ) : null;
		$expected_evidence = Free_Library_Source_Retention_Review_Contract::evidence_fingerprint(
			array(
				'schema_version'                     => 1,
				'binding_ref'                        => $command['binding_ref'],
				'source_configuration_generation'    => $case['source_configuration_generation'],
				'source_object_observation_revision' => is_array( $evidence ) ? $evidence['source_object_observation_revision'] : null,
				'fact_kind'                          => is_array( $evidence ) ? $evidence['fact_kind'] : null,
			)
		);
		if ( ! is_array( $review ) || ! is_array( $evidence ) || 'quarantine_binding' !== $review['disposition'] || $review['case_id'] !== $case['id'] || $review['evidence_id'] !== $evidence['id'] || $review['binding_uuid'] !== $command['binding_ref']['binding_id'] || $review['binding_revision'] !== $command['binding_ref']['binding_revision'] || ! hash_equals( $review['binding_fingerprint'], $command['binding_ref']['binding_fingerprint'] ) || $evidence['case_id'] !== $case['id'] || $evidence['binding_uuid'] !== $command['binding_ref']['binding_id'] || $evidence['source_object_uuid'] !== $case['source_object_uuid'] || $evidence['binding_revision'] !== $command['binding_ref']['binding_revision'] || ! hash_equals( $evidence['binding_fingerprint'], $command['binding_ref']['binding_fingerprint'] ) || $evidence['source_configuration_generation'] !== $case['source_configuration_generation'] || ! is_string( $expected_evidence ) || ! hash_equals( $evidence['evidence_fingerprint'], $expected_evidence ) ) {
			return null;
		}

		$action_audit_fingerprint = $this->quarantine_action_audit_fingerprint( $command, $relation['binding'], $relation['raw']['binding_created_by'], $relation['raw']['binding_created_at'], $relation['raw']['binding_updated_by'], $relation['raw']['binding_updated_at'] );
		if ( null === $action_audit_fingerprint ) {
			return null;
		}

		$context = array(
			'binding_ref'               => $command['binding_ref'],
			'item_id'                   => $relation['binding']['item_id'],
			'item_version_id'           => $relation['binding']['item_version_id'],
			'case_ref'                  => Free_Library_Source_Retention_Journal_Contract::case_ref_from_uuid( $case['case_uuid'] ),
			'evidence_fingerprint'      => $evidence['evidence_fingerprint'],
			'fact_kind'                 => $evidence['fact_kind'],
			'review_intent_fingerprint' => $review['review_intent_fingerprint'],
			'review'                    => $review,
			'action_audit_fingerprint'  => $action_audit_fingerprint,
		);
		$policy  = Free_Library_Source_Retention_Quarantine_Contract::expected_policy( $context, $command['actor'], true );
		if ( null === $policy || ! hash_equals( $policy['factors']['policy_fingerprint'], $case['quarantine_policy_fingerprint'] ) ) {
			return null;
		}

		$confirmation = Free_Library_Source_Retention_Quarantine_Contract::expected_confirmation( $context, $command['actor'], $command['confirmation_ref'], $case['quarantine_policy_fingerprint'] );
		if ( null === $confirmation || ! hash_equals( $confirmation['factors']['confirmation_fingerprint'], $case['quarantine_confirmation_fingerprint'] ) ) {
			return null;
		}

		return self::quarantine_success( $case, $relation['binding'], $command['review_intent_fingerprint'], $case['quarantine_policy_fingerprint'], $case['quarantine_confirmation_fingerprint'] );
	}

	/**
	 * Resolve and validate the per-site table identifiers used by this journal.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		$tables = array(
			'bindings'       => $this->table_prefix . 'catalogue_asset_bindings',
			'objects'        => $this->table_prefix . 'source_objects',
			'sources'        => $this->table_prefix . 'catalogue_sources',
			'configurations' => $this->table_prefix . 'source_configurations',
			'proofs'         => $this->table_prefix . 'direct_source_proof',
			'cases'          => $this->table_prefix . 'source_retention_cases',
			'evidence'       => $this->table_prefix . 'source_retention_evidence',
			'reviews'        => $this->table_prefix . 'source_retention_reviews',
		);
		foreach ( $tables as $table ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) || strlen( $table ) > 64 ) {
				return null;
			}
		}
		return $tables;
	}

	/**
	 * Read and authenticate the selected binding, source object and direct proof.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param array<string,mixed>  $ref Exact binding reference.
	 * @param string               $expected_state Required current binding state.
	 * @param bool                 $exact_reference Whether binding revision and fingerprint must match the supplied reference.
	 * @return array<string,mixed>|null|false
	 */
	private function relation( array $tables, array $ref, string $expected_state = 'active', bool $exact_reference = true ) {
		$sql = "SELECT b.binding_uuid,b.item_id,b.item_version_id,b.asset_kind,b.source_object_uuid,b.managed_blob_uuid,b.source_configuration_generation,b.binding_revision,b.binding_fingerprint,b.state,b.created_by AS binding_created_by,b.updated_by AS binding_updated_by,b.created_at AS binding_created_at,b.updated_at AS binding_updated_at, o.id AS object_id,o.object_uuid,o.source_id,o.source_configuration_generation AS object_generation,o.identity_kind,o.identity_fingerprint,o.locator_ref,o.locator_fingerprint,o.observation_revision,o.observation_state,o.display_name,o.media_type,o.size_bytes,o.modified_at,o.etag_fingerprint,o.checksum_algorithm,o.checksum_fingerprint,o.first_observed_at,o.last_observed_at,o.created_at AS object_created_at,o.updated_at AS object_updated_at,s.id AS source_id_row,s.source_uuid,s.source_type,s.enabled,s.configuration_ref,s.configuration_generation AS source_generation,s.readiness_state,c.configuration_ref AS config_ref,c.source_uuid AS config_source_uuid,c.source_type AS config_source_type,c.configuration_schema_version,c.configuration_generation AS config_generation,c.payload,c.payload_fingerprint,p.id AS proof_id,p.binding_uuid AS proof_binding_uuid,p.proof_contract_version,p.binding_revision AS proof_binding_revision,p.binding_fingerprint AS proof_binding_fingerprint,p.source_object_uuid AS proof_source_object_uuid,p.source_configuration_generation AS proof_generation,p.source_object_observation_revision AS proof_observation_revision,p.expected_size_bytes,p.expected_etag_fingerprint,p.admission_fingerprint,p.proof_fingerprint,p.created_by,p.created_at AS proof_created_at FROM {$tables['bindings']} b LEFT JOIN {$tables['objects']} o ON o.object_uuid=b.source_object_uuid LEFT JOIN {$tables['sources']} s ON s.id=o.source_id LEFT JOIN {$tables['configurations']} c ON c.configuration_ref=s.configuration_ref LEFT JOIN {$tables['proofs']} p ON p.binding_uuid=b.binding_uuid WHERE b.binding_uuid=%s LIMIT 1 FOR UPDATE";
		$row = $this->row( $sql, array( $ref['binding_id'] ) );
		if ( false === $row || null === $row ) {
			return $row;
		}

		$keys = array( 'binding_uuid', 'item_id', 'item_version_id', 'asset_kind', 'source_object_uuid', 'managed_blob_uuid', 'source_configuration_generation', 'binding_revision', 'binding_fingerprint', 'state', 'binding_created_by', 'binding_updated_by', 'binding_created_at', 'binding_updated_at', 'object_id', 'object_uuid', 'source_id', 'object_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision', 'observation_state', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_algorithm', 'checksum_fingerprint', 'first_observed_at', 'last_observed_at', 'object_created_at', 'object_updated_at', 'source_id_row', 'source_uuid', 'source_type', 'enabled', 'configuration_ref', 'source_generation', 'readiness_state', 'config_ref', 'config_source_uuid', 'config_source_type', 'configuration_schema_version', 'config_generation', 'payload', 'payload_fingerprint', 'proof_id', 'proof_binding_uuid', 'proof_contract_version', 'proof_binding_revision', 'proof_binding_fingerprint', 'proof_source_object_uuid', 'proof_generation', 'proof_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission_fingerprint', 'proof_fingerprint', 'created_by', 'proof_created_at' );
		if ( array_keys( $row ) !== $keys ) {
			return array();
		}

		$binding = Free_Library_Catalogue_Asset_Binding_Contract::validate_persisted_binding(
			array(
				'schema_version'                  => 1,
				'binding_id'                      => $row['binding_uuid'],
				'binding_revision'                => $this->positive( $row['binding_revision'] ),
				'item_id'                         => $this->positive( $row['item_id'] ),
				'item_version_id'                 => $this->positive( $row['item_version_id'] ),
				'asset_kind'                      => $row['asset_kind'],
				'source_object_id'                => $row['source_object_uuid'],
				'managed_blob_id'                 => $row['managed_blob_uuid'],
				'source_configuration_generation' => null === $row['source_configuration_generation'] ? null : $this->positive( $row['source_configuration_generation'] ),
				'state'                           => $row['state'],
				'binding_fingerprint'             => $row['binding_fingerprint'],
			)
		);
		if ( null === $binding || $expected_state !== $binding['state'] || 'source_object' !== $binding['asset_kind'] || null !== $binding['managed_blob_id'] || ( $exact_reference && ( $binding['binding_revision'] !== $ref['binding_revision'] || $binding['binding_fingerprint'] !== $ref['binding_fingerprint'] ) ) ) {
			return array();
		}

		$binding_created_by = $this->positive( $row['binding_created_by'] );
		$binding_updated_by = $this->positive( $row['binding_updated_by'] );
		if ( ! $this->valid_source_object( $row, $binding ) || null === $binding_created_by || null === $binding_updated_by || ! $this->timestamp( $row['binding_created_at'] ) || ! $this->timestamp( $row['binding_updated_at'] ) || $row['binding_created_at'] > $row['binding_updated_at'] ) {
			return array();
		}

		/*
		* Wpdb returns numeric columns as strings on the supported MySQL and MariaDB images. Keep the authenticated raw audit tuple canonical so strict transition/readback comparisons do not reject durable writes.
		*/

		$row['binding_created_by'] = $binding_created_by;
		$row['binding_updated_by'] = $binding_updated_by;
		$object                    = array(
			'object_uuid'          => $row['object_uuid'],
			'source_id'            => $this->positive( $row['source_id'] ),
			'generation'           => $this->positive( $row['object_generation'] ),
			'observation_revision' => $this->positive( $row['observation_revision'] ),
			'observation_state'    => $row['observation_state'],
			'size_bytes'           => $this->nonnegative( $row['size_bytes'] ),
			'etag_fingerprint'     => $row['etag_fingerprint'],
		);
		return array(
			'binding' => $binding,
			'object'  => $object,
			'source'  => $row['source_id_row'],
			'raw'     => $row,
		);
	}

	/**
	 * Authenticate the complete current source-object persistence shape before
	 * any durable fact can use it as an observation anchor.
	 *
	 * @param array<string,mixed> $row Joined persistence row.
	 * @param array<string,mixed> $binding Authenticated binding.
	 * @return bool
	 */
	private function valid_source_object( array $row, array $binding ): bool {
		if ( ! Free_Library_Source_Retention_Journal_Contract::valid_entity_uuid( $row['object_uuid'] )
			|| $row['object_uuid'] !== $binding['source_object_id']
			|| null === $this->positive( $row['object_id'] )
			|| null === $this->positive( $row['source_id'] )
			|| null === $this->positive( $row['object_generation'] )
			|| 'source_locator' !== $row['identity_kind']
			|| ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['identity_fingerprint'] )
			|| ! Free_Library_Local_Mount_Allowlist::valid_locator( $row['locator_ref'] )
			|| ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['locator_fingerprint'] )
			|| ! hash_equals( hash( 'sha256', $row['locator_ref'] ), $row['locator_fingerprint'] )
			|| null === $this->positive( $row['observation_revision'] )
			|| ! in_array( $row['observation_state'], array( 'available', 'unavailable' ), true )
			|| ! is_string( $row['display_name'] )
			|| '' === $row['display_name']
			|| strlen( $row['display_name'] ) > 255
			|| basename( $row['locator_ref'] ) !== $row['display_name']
			|| ! $this->valid_nullable_text( $row['media_type'], 191 )
			|| ! $this->valid_nullable_nonnegative( $row['size_bytes'] )
			|| ! $this->valid_nullable_timestamp( $row['modified_at'] )
			|| ! $this->valid_nullable_fingerprint( $row['etag_fingerprint'] )
			|| ! $this->valid_nullable_algorithm( $row['checksum_algorithm'] )
			|| ! $this->valid_nullable_fingerprint( $row['checksum_fingerprint'] )
			|| ( null === $row['checksum_algorithm'] ) !== ( null === $row['checksum_fingerprint'] )
			|| ! $this->timestamp( $row['first_observed_at'] )
			|| ! $this->timestamp( $row['last_observed_at'] )
			|| ! $this->timestamp( $row['object_created_at'] )
			|| ! $this->timestamp( $row['object_updated_at'] ) ) {
			return false;
		}

		if ( null !== $row['source_id_row'] ) {
			$identity = Free_Library_Source_Canonical_JSON::encode(
				array(
					'identity_kind'  => 'source_locator',
					'locator_ref'    => $row['locator_ref'],
					'schema_version' => 1,
					'source_id'      => $row['source_uuid'],
				)
			);
			if ( 'accepted' !== ( $identity['state'] ?? null )
				|| ! hash_equals( (string) ( $identity['fingerprint'] ?? '' ), $row['identity_fingerprint'] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Apply database precedence without inferring provider observations from absence.
	 *
	 * @param array<string,mixed> $relation Reproved binding/object/source relation.
	 * @return string|null
	 */
	private function derive_fact( array $relation ): ?string {
		$raw     = $relation['raw'];
		$binding = $relation['binding'];
		$object  = $relation['object'];
		if ( null === $relation['source'] ) {
			return $binding['source_configuration_generation'] === $object['generation'] ? 'source_registration_absent' : 'conflict';
		}

		if ( ! $this->valid_source_configuration( $raw, $object ) ) {
			return 'conflict';
		}

		$enabled = $this->boolean( $raw['enabled'] );
		if ( ( 0 === $enabled ) !== ( 'disabled' === $raw['readiness_state'] ) ) {
			return 'conflict';
		}

		if ( 0 === $enabled ) {
			return 'source_disabled';
		}

		if ( $binding['source_configuration_generation'] !== $object['generation'] || $binding['source_configuration_generation'] !== $this->positive( $raw['source_generation'] ) || $binding['source_configuration_generation'] !== $this->positive( $raw['config_generation'] ) ) {
			return 'stale_generation';
		}

		if ( 'unavailable' === $raw['readiness_state'] ) {
			return 'connector_unavailable';
		}

		if ( null !== $raw['proof_id'] ) {
			$proof = $this->proof( $raw );
			if ( null === $this->positive( $raw['proof_id'] ) || ! $this->timestamp( $raw['proof_created_at'] ) || null === $proof || 'available' !== $object['observation_state'] || null === $object['size_bytes'] || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $object['etag_fingerprint'] ) ) {
				return 'conflict';
			}

			if ( $proof['binding_id'] !== $binding['binding_id'] || $proof['binding_revision'] !== $binding['binding_revision'] || $proof['binding_fingerprint'] !== $binding['binding_fingerprint'] || $proof['source_object_id'] !== $object['object_uuid'] || $proof['source_configuration_generation'] !== $binding['source_configuration_generation'] ) {
				return 'conflict';
			}

			if ( $proof['source_object_observation_revision'] !== $object['observation_revision'] || $proof['expected_size_bytes'] !== $object['size_bytes'] || $proof['expected_etag_fingerprint'] !== $object['etag_fingerprint'] ) {
				return 'observation_conflict';
			}
		}

		return null;
	}

	/**
	 * Compare the joined registration facts with the normalized object configuration.
	 *
	 * @param array<string,mixed> $raw Joined source/configuration row.
	 * @param array<string,mixed> $object Normalized object snapshot.
	 * @return bool
	 */
	private function valid_source_configuration( array $raw, array $object ): bool {
		if ( ! Free_Library_Source_Retention_Journal_Contract::valid_entity_uuid( $raw['source_uuid'] ) || ! is_string( $raw['source_type'] ) || ! in_array( $raw['source_type'], Free_Library_Source_Configuration_Handler_Registry::source_types(), true ) || ! is_string( $raw['configuration_ref'] ) || ! preg_match( '/^cfg_v1_[A-Za-z0-9_-]+$/D', $raw['configuration_ref'] ) || strlen( $raw['configuration_ref'] ) > 64 || null === $this->boolean( $raw['enabled'] ) || null === $this->positive( $raw['source_generation'] ) || ! in_array( $raw['readiness_state'], array( 'ready', 'unavailable', 'disabled' ), true ) || $raw['config_ref'] !== $raw['configuration_ref'] || $raw['config_source_uuid'] !== $raw['source_uuid'] || $raw['config_source_type'] !== $raw['source_type'] || Free_Library_Source_Configuration_Handler_Registry::CONFIGURATION_SCHEMA_VERSION !== $this->positive( $raw['configuration_schema_version'] ) || null === $this->positive( $raw['config_generation'] ) || $object['source_id'] !== $this->positive( $raw['source_id_row'] ) ) {
			return false;
		}

		$payload = is_string( $raw['payload'] ) && Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $raw['payload_fingerprint'] ) ? Free_Library_Source_Canonical_JSON::verify_payload( $raw['payload'], $raw['payload_fingerprint'] ) : null;
		return is_array( $payload ) && 'accepted' === ( $payload['state'] ?? null ) && ( $payload['fingerprint'] ?? null ) === $raw['payload_fingerprint'];
	}

	/**
	 * Admit the joined direct-delivery proof before it can support retention authority.
	 *
	 * @param array<string,mixed> $raw Joined direct-proof row.
	 * @return array<string,mixed>|null
	 */
	private function proof( array $raw ): ?array {
		$proof = array(
			'proof_contract_version'             => $this->positive( $raw['proof_contract_version'] ),
			'binding_id'                         => $raw['proof_binding_uuid'],
			'binding_revision'                   => $this->positive( $raw['proof_binding_revision'] ),
			'binding_fingerprint'                => $raw['proof_binding_fingerprint'],
			'source_object_id'                   => $raw['proof_source_object_uuid'],
			'source_configuration_generation'    => $this->positive( $raw['proof_generation'] ),
			'source_object_observation_revision' => $this->positive( $raw['proof_observation_revision'] ),
			'expected_size_bytes'                => $this->nonnegative( $raw['expected_size_bytes'] ),
			'expected_etag_fingerprint'          => $raw['expected_etag_fingerprint'],
			'admission_fingerprint'              => $raw['admission_fingerprint'],
			'created_by'                         => $this->positive( $raw['created_by'] ),
			'proof_fingerprint'                  => $raw['proof_fingerprint'],
		);
		return Free_Library_Direct_Source_Delivery_Proof_Contract::validate_complete_proof( $proof );
	}

	/**
	 * Read the retention case associated with the exact binding UUID.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param string               $uuid Immutable UUID used by the journal identity.
	 * @return array<string,mixed>|null|false
	 */
	private function case_by_binding( array $tables, string $uuid ) {
		return $this->normalize_case( $this->row( "SELECT id,case_uuid,case_fingerprint,binding_uuid,source_object_uuid,source_configuration_generation,opening_binding_revision,opening_binding_fingerprint,lifecycle_state,revision,quarantine_review_fingerprint,quarantine_policy_fingerprint,quarantine_confirmation_fingerprint,quarantined_binding_revision,quarantined_binding_fingerprint,created_at,updated_at,quarantined_at FROM {$tables['cases']} WHERE binding_uuid=%s LIMIT 1 FOR UPDATE", array( $uuid ) ) );
	}

	/**
	 * Read immutable retention evidence by its canonical fingerprint.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param string               $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @return array<string,mixed>|null|false
	 */
	private function evidence_by_fingerprint( array $tables, string $fingerprint ) {
		return $this->normalize_evidence( $this->row( "SELECT id,case_id,binding_uuid,source_object_uuid,binding_revision,binding_fingerprint,source_configuration_generation,source_object_observation_revision,fact_kind,evidence_fingerprint,created_at FROM {$tables['evidence']} WHERE evidence_fingerprint=%s LIMIT 1 FOR UPDATE", array( $fingerprint ) ) );
	}

	/**
	 * Read the case fields required to reprove a retention review.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param string               $binding_uuid Immutable UUID selecting the retention case.
	 * @return array<string,mixed>|null|false
	 */
	private function review_case_row( array $tables, string $binding_uuid ) {
		return $this->row( "SELECT id,case_uuid,case_fingerprint,binding_uuid,source_object_uuid,source_configuration_generation,opening_binding_revision,opening_binding_fingerprint,lifecycle_state,revision,quarantine_review_fingerprint,quarantine_policy_fingerprint,quarantine_confirmation_fingerprint,quarantined_binding_revision,quarantined_binding_fingerprint,created_at,updated_at,quarantined_at FROM {$tables['cases']} WHERE binding_uuid=%s LIMIT 1 FOR UPDATE", array( $binding_uuid ) );
	}

	/**
	 * Read the evidence fields required to reprove a retention review.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param string               $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @return array<string,mixed>|null|false
	 */
	private function review_evidence_row( array $tables, string $fingerprint ) {
		return $this->row( "SELECT id,case_id,binding_uuid,source_object_uuid,binding_revision,binding_fingerprint,source_configuration_generation,source_object_observation_revision,fact_kind,evidence_fingerprint,created_at FROM {$tables['evidence']} WHERE evidence_fingerprint=%s LIMIT 1 FOR UPDATE", array( $fingerprint ) );
	}

	/**
	 * Read the exact persisted review selected by its intent fingerprint.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param string               $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @return array<string,mixed>|null|false
	 */
	private function review_by_fingerprint( array $tables, string $fingerprint ) {
		return $this->row( "SELECT id,case_id,evidence_id,binding_uuid,binding_revision,binding_fingerprint,evidence_fingerprint,disposition,actor_id,review_intent_fingerprint,created_at FROM {$tables['reviews']} WHERE review_intent_fingerprint=%s LIMIT 1 FOR UPDATE", array( $fingerprint ) );
	}

	/**
	 * Insert the opening case material through the acknowledged write path.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param array<string,mixed>  $row Exact new case row.
	 * @return bool
	 */
	private function insert_case( array $tables, array $row ): bool {
		return $this->write( "INSERT INTO {$tables['cases']} (case_uuid,case_fingerprint,binding_uuid,source_object_uuid,source_configuration_generation,opening_binding_revision,opening_binding_fingerprint,lifecycle_state,revision,created_at,updated_at) VALUES (%s,%s,%s,%s,%d,%d,%s,%s,%d,%s,%s)", array( $row['case_uuid'], $row['case_fingerprint'], $row['binding_uuid'], $row['source_object_uuid'], $row['source_configuration_generation'], $row['opening_binding_revision'], $row['opening_binding_fingerprint'], $row['lifecycle_state'], $row['revision'], $row['created_at'], $row['updated_at'] ) );
	}

	/**
	 * Append canonical evidence bound to the current case and relation.
	 *
	 * @param array<string,string> $tables Validated table map.
	 * @param array<string,mixed>  $case Authenticated case row.
	 * @param array<string,mixed>  $relation Authenticated binding relation.
	 * @param array<string,mixed>  $evidence Canonical evidence envelope.
	 * @param string               $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @param string               $timestamp UTC SQL timestamp recorded with the transition.
	 * @return bool
	 */
	private function insert_evidence( array $tables, array $case, array $relation, array $evidence, string $fingerprint, string $timestamp ): bool {
		return $this->write( "INSERT INTO {$tables['evidence']} (case_id,binding_uuid,source_object_uuid,binding_revision,binding_fingerprint,source_configuration_generation,source_object_observation_revision,fact_kind,evidence_fingerprint,created_at) VALUES (%d,%s,%s,%d,%s,%d,%d,%s,%s,%s)", array( $case['id'], $relation['binding']['binding_id'], $relation['object']['object_uuid'], $relation['binding']['binding_revision'], $relation['binding']['binding_fingerprint'], $relation['binding']['source_configuration_generation'], $relation['object']['observation_revision'], $evidence['fact_kind'], $fingerprint, $timestamp ) );
	}

	/**
	 * Append the admitted review while retaining its case and evidence identities.
	 *
	 * @param array<string,string> $tables Validated per-site table identifier map.
	 * @param array<string,mixed>  $case Authenticated retention case row.
	 * @param array<string,mixed>  $evidence Canonical immutable retention evidence.
	 * @param array<string,mixed>  $relation Reproved binding/object/source relation.
	 * @param array<string,mixed>  $input Validated operation input retained for exact persistence or replay.
	 * @param string               $intent_fingerprint Canonical fingerprint of the admitted intent.
	 * @param string               $timestamp UTC SQL timestamp recorded with the transition.
	 * @return bool
	 */
	private function insert_review( array $tables, array $case, array $evidence, array $relation, array $input, string $intent_fingerprint, string $timestamp ): bool {
		return $this->write( "INSERT INTO {$tables['reviews']} (case_id,evidence_id,binding_uuid,binding_revision,binding_fingerprint,evidence_fingerprint,disposition,actor_id,review_intent_fingerprint,created_at) VALUES (%d,%d,%s,%d,%s,%s,%s,%d,%s,%s)", array( $case['id'], $evidence['id'], $relation['binding']['binding_id'], $relation['binding']['binding_revision'], $relation['binding']['binding_fingerprint'], $input['evidence_fingerprint'], $input['disposition'], $input['actor'], $intent_fingerprint, $timestamp ) );
	}

	/**
	 * Admit the persisted case while preserving missing and malformed outcomes.
	 *
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_case( $row ) {
		if ( null === $row || false === $row ) {
			return $row;
		}

		$keys = array( 'id', 'case_uuid', 'case_fingerprint', 'binding_uuid', 'source_object_uuid', 'source_configuration_generation', 'opening_binding_revision', 'opening_binding_fingerprint', 'lifecycle_state', 'revision', 'quarantine_review_fingerprint', 'quarantine_policy_fingerprint', 'quarantine_confirmation_fingerprint', 'quarantined_binding_revision', 'quarantined_binding_fingerprint', 'created_at', 'updated_at', 'quarantined_at' );
		if ( array_keys( $row ) !== $keys || null === $this->positive( $row['id'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_uuid( $row['case_uuid'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['case_fingerprint'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_entity_uuid( $row['binding_uuid'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_entity_uuid( $row['source_object_uuid'] ) || null === $this->positive( $row['source_configuration_generation'] ) || null === $this->positive( $row['opening_binding_revision'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['opening_binding_fingerprint'] ) || ! $this->timestamp( $row['created_at'] ) || ! $this->timestamp( $row['updated_at'] ) ) {
			return false;
		}

		$base = array(
			'id'                              => $this->positive( $row['id'] ),
			'case_uuid'                       => $row['case_uuid'],
			'case_fingerprint'                => $row['case_fingerprint'],
			'binding_uuid'                    => $row['binding_uuid'],
			'source_object_uuid'              => $row['source_object_uuid'],
			'source_configuration_generation' => $this->positive( $row['source_configuration_generation'] ),
			'opening_binding_revision'        => $this->positive( $row['opening_binding_revision'] ),
			'opening_binding_fingerprint'     => $row['opening_binding_fingerprint'],
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
		);
		if ( 'open' === $row['lifecycle_state'] && 1 === $this->positive( $row['revision'] ) && null === $row['quarantine_review_fingerprint'] && null === $row['quarantine_policy_fingerprint'] && null === $row['quarantine_confirmation_fingerprint'] && null === $row['quarantined_binding_revision'] && null === $row['quarantined_binding_fingerprint'] && null === $row['quarantined_at'] && $row['created_at'] === $row['updated_at'] ) {
			return $base + array(
				'lifecycle_state'                     => 'open',
				'revision'                            => 1,
				'quarantine_review_fingerprint'       => null,
				'quarantine_policy_fingerprint'       => null,
				'quarantine_confirmation_fingerprint' => null,
				'quarantined_binding_revision'        => null,
				'quarantined_binding_fingerprint'     => null,
				'quarantined_at'                      => null,
			);
		}

		if ( 'quarantined' === $row['lifecycle_state'] && 2 === $this->positive( $row['revision'] ) && Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['quarantine_review_fingerprint'] ) && Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['quarantine_policy_fingerprint'] ) && Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['quarantine_confirmation_fingerprint'] ) && $this->positive( $row['opening_binding_revision'] ) + 1 === $this->positive( $row['quarantined_binding_revision'] ) && Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['quarantined_binding_fingerprint'] ) && $this->timestamp( $row['quarantined_at'] ) && $row['updated_at'] === $row['quarantined_at'] && $row['created_at'] <= $row['updated_at'] ) {
			return $base + array(
				'lifecycle_state'                     => 'quarantined',
				'revision'                            => 2,
				'quarantine_review_fingerprint'       => $row['quarantine_review_fingerprint'],
				'quarantine_policy_fingerprint'       => $row['quarantine_policy_fingerprint'],
				'quarantine_confirmation_fingerprint' => $row['quarantine_confirmation_fingerprint'],
				'quarantined_binding_revision'        => $this->positive( $row['quarantined_binding_revision'] ),
				'quarantined_binding_fingerprint'     => $row['quarantined_binding_fingerprint'],
				'quarantined_at'                      => $row['quarantined_at'],
			);
		}

		return false;
	}

	/**
	 * Admit immutable evidence without promoting a malformed row into authority.
	 *
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_evidence( $row ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'case_id', 'binding_uuid', 'source_object_uuid', 'binding_revision', 'binding_fingerprint', 'source_configuration_generation', 'source_object_observation_revision', 'fact_kind', 'evidence_fingerprint', 'created_at' );
		if ( array_keys( $row ) !== $keys || null === $this->positive( $row['id'] ) || null === $this->positive( $row['case_id'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_entity_uuid( $row['binding_uuid'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_entity_uuid( $row['source_object_uuid'] ) || null === $this->positive( $row['binding_revision'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['binding_fingerprint'] ) || null === $this->positive( $row['source_configuration_generation'] ) || null === $this->positive( $row['source_object_observation_revision'] ) || ! in_array( $row['fact_kind'], Free_Library_Source_Retention_Journal_Contract::all_fact_kinds(), true ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || ! $this->timestamp( $row['created_at'] ) ) {
			return false;
		}
		return array(
			'id'                                 => $this->positive( $row['id'] ),
			'case_id'                            => $this->positive( $row['case_id'] ),
			'binding_uuid'                       => $row['binding_uuid'],
			'source_object_uuid'                 => $row['source_object_uuid'],
			'binding_revision'                   => $this->positive( $row['binding_revision'] ),
			'binding_fingerprint'                => $row['binding_fingerprint'],
			'source_configuration_generation'    => $this->positive( $row['source_configuration_generation'] ),
			'source_object_observation_revision' => $this->positive( $row['source_object_observation_revision'] ),
			'fact_kind'                          => $row['fact_kind'],
			'evidence_fingerprint'               => $row['evidence_fingerprint'],
			'created_at'                         => $row['created_at'],
		);
	}

	/**
	 * Admit a persisted review and its exact stored identity fields.
	 *
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_review( $row ) {
		if ( null === $row || false === $row ) {
			return $row;
		}
		$keys = array( 'id', 'case_id', 'evidence_id', 'binding_uuid', 'binding_revision', 'binding_fingerprint', 'evidence_fingerprint', 'disposition', 'actor_id', 'review_intent_fingerprint', 'created_at' );
		if ( array_keys( $row ) !== $keys || null === $this->positive( $row['id'] ) || null === $this->positive( $row['case_id'] ) || null === $this->positive( $row['evidence_id'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_entity_uuid( $row['binding_uuid'] ) || null === $this->positive( $row['binding_revision'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['binding_fingerprint'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['evidence_fingerprint'] ) || ! in_array( $row['disposition'], Free_Library_Source_Retention_Review_Contract::DISPOSITIONS, true ) || null === $this->positive( $row['actor_id'] ) || ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $row['review_intent_fingerprint'] ) || ! $this->timestamp( $row['created_at'] ) ) {
			return false;
		}
		return array(
			'id'                        => $this->positive( $row['id'] ),
			'case_id'                   => $this->positive( $row['case_id'] ),
			'evidence_id'               => $this->positive( $row['evidence_id'] ),
			'binding_uuid'              => $row['binding_uuid'],
			'binding_revision'          => $this->positive( $row['binding_revision'] ),
			'binding_fingerprint'       => $row['binding_fingerprint'],
			'evidence_fingerprint'      => $row['evidence_fingerprint'],
			'disposition'               => $row['disposition'],
			'actor_id'                  => $this->positive( $row['actor_id'] ),
			'review_intent_fingerprint' => $row['review_intent_fingerprint'],
			'created_at'                => $row['created_at'],
		);
	}

	/**
	 * Bind reviewed evidence to the case, relation and requested opening facts.
	 *
	 * @param array<string,mixed> $evidence Canonical immutable retention evidence.
	 * @param array<string,mixed> $case Authenticated retention case row.
	 * @param array<string,mixed> $relation Reproved binding/object/source relation.
	 * @param array<string,mixed> $input Validated operation input retained for exact persistence or replay.
	 * @return bool
	 */
	private function review_evidence_matches( array $evidence, array $case, array $relation, array $input ): bool {
		$binding = $relation['binding'];
		$object  = $relation['object'];
		return $evidence['case_id'] === $case['id'] && $evidence['binding_uuid'] === $binding['binding_id'] && $evidence['source_object_uuid'] === $object['object_uuid'] && $evidence['source_object_uuid'] === $case['source_object_uuid'] && $evidence['binding_revision'] === $binding['binding_revision'] && $evidence['binding_fingerprint'] === $binding['binding_fingerprint'] && $evidence['source_configuration_generation'] === $binding['source_configuration_generation'] && $evidence['source_object_observation_revision'] === $object['observation_revision'] && hash_equals( $evidence['evidence_fingerprint'], $input['evidence_fingerprint'] ) && hash_equals(
			$evidence['evidence_fingerprint'],
			(string) Free_Library_Source_Retention_Review_Contract::evidence_fingerprint(
				array(
					'schema_version'                     => 1,
					'binding_ref'                        => $input['binding_ref'],
					'source_configuration_generation'    => $evidence['source_configuration_generation'],
					'source_object_observation_revision' => $evidence['source_object_observation_revision'],
					'fact_kind'                          => $evidence['fact_kind'],
				)
			)
		);
	}

	/**
	 * Compare persisted review facts with the exact admitted intent and evidence.
	 *
	 * @param array<string,mixed> $review Authenticated persisted review header.
	 * @param array<string,mixed> $case Authenticated retention case row.
	 * @param array<string,mixed> $evidence Canonical immutable retention evidence.
	 * @param array<string,mixed> $relation Reproved binding/object/source relation.
	 * @param array<string,mixed> $input Validated operation input retained for exact persistence or replay.
	 * @param string              $intent_fingerprint Canonical fingerprint of the admitted intent.
	 * @return bool
	 */
	private function same_review( array $review, array $case, array $evidence, array $relation, array $input, string $intent_fingerprint ): bool {
		$binding = $relation['binding'];
		return $review['case_id'] === $case['id'] && $review['evidence_id'] === $evidence['id'] && $review['binding_uuid'] === $binding['binding_id'] && $review['binding_revision'] === $binding['binding_revision'] && $review['binding_fingerprint'] === $binding['binding_fingerprint'] && $review['evidence_fingerprint'] === $input['evidence_fingerprint'] && $review['disposition'] === $input['disposition'] && $review['actor_id'] === $input['actor'] && hash_equals( $review['review_intent_fingerprint'], $intent_fingerprint ) && $this->timestamp( $review['created_at'] );
	}

	/**
	 * Compare the case opening material with its canonical reconstruction.
	 *
	 * @param array<string,mixed> $case Normalized case row.
	 * @param array<string,mixed> $material Canonical opening material.
	 * @return bool
	 */
	private function same_case_material( array $case, array $material ): bool {
		return $case['binding_uuid'] === $material['binding_uuid'] && $case['source_object_uuid'] === $material['source_object_uuid'] && $case['source_configuration_generation'] === $material['source_configuration_generation'] && $case['opening_binding_revision'] === $material['binding_revision'] && $case['opening_binding_fingerprint'] === $material['binding_fingerprint'] && hash_equals( $case['case_fingerprint'], (string) Free_Library_Source_Retention_Journal_Contract::case_fingerprint( $material ) );
	}

	/**
	 * Recompute the case opening fingerprint before trusting persisted case facts.
	 *
	 * @param array<string,mixed> $case Authenticated retention case row.
	 * @return bool
	 */
	private function case_integrity( array $case ): bool {
		return $this->same_case_material(
			$case,
			array(
				'domain'                          => Free_Library_Source_Retention_Journal_Contract::CASE_DOMAIN,
				'binding_uuid'                    => $case['binding_uuid'],
				'binding_revision'                => $case['opening_binding_revision'],
				'binding_fingerprint'             => $case['opening_binding_fingerprint'],
				'source_object_uuid'              => $case['source_object_uuid'],
				'source_configuration_generation' => $case['source_configuration_generation'],
			)
		);
	}

	/**
	 * Compare the stored case with the exact inserted opening row.
	 *
	 * @param array<string,mixed> $case Normalized case row.
	 * @param array<string,mixed> $row Exact inserted case material.
	 * @return bool
	 */
	private function same_case( array $case, array $row ): bool {
		return $case['case_uuid'] === $row['case_uuid'] && $case['case_fingerprint'] === $row['case_fingerprint'] && $this->same_case_material(
			$case,
			array(
				'domain'                          => Free_Library_Source_Retention_Journal_Contract::CASE_DOMAIN,
				'binding_uuid'                    => $row['binding_uuid'],
				'binding_revision'                => $row['opening_binding_revision'],
				'binding_fingerprint'             => $row['opening_binding_fingerprint'],
				'source_object_uuid'              => $row['source_object_uuid'],
				'source_configuration_generation' => $row['source_configuration_generation'],
			)
		) && $case['created_at'] === $row['created_at'];
	}

	/**
	 * Compare stored evidence with its authenticated case and canonical envelope.
	 *
	 * @param array<string,mixed> $stored Normalized stored evidence.
	 * @param array<string,mixed> $case Authenticated case row.
	 * @param array<string,mixed> $evidence Canonical evidence envelope.
	 * @param string              $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @return bool
	 */
	private function same_evidence( array $stored, array $case, array $evidence, string $fingerprint ): bool {
		return $stored['case_id'] === $case['id'] && $stored['binding_uuid'] === $evidence['binding_ref']['binding_id'] && $stored['source_object_uuid'] === $case['source_object_uuid'] && $stored['binding_revision'] === $evidence['binding_ref']['binding_revision'] && $stored['binding_fingerprint'] === $evidence['binding_ref']['binding_fingerprint'] && $stored['source_configuration_generation'] === $evidence['source_configuration_generation'] && $stored['source_object_observation_revision'] === $evidence['source_object_observation_revision'] && $stored['fact_kind'] === $evidence['fact_kind'] && hash_equals( $stored['evidence_fingerprint'], $fingerprint ) && hash_equals( $fingerprint, (string) Free_Library_Source_Retention_Review_Contract::evidence_fingerprint( $evidence ) );
	}

	/**
	 * Require the exact read-only schema verification report before journal work.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $e ) {
			$report = null;
		}
		return is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}

	/**
	 * Acquire the operation-specific advisory lock on this database connection.
	 *
	 * @param string $binding Binding UUID used to scope the advisory lock name.
	 * @return bool
	 */
	private function acquire_lock( string $binding ): bool {
		$name  = 'flsr1_' . substr( hash( 'sha256', $this->table_prefix . "\0" . $binding ), 0, 52 );
		$value = $this->var( 'SELECT GET_LOCK(%s, 0)', array( $name ) );
		if ( '1' !== (string) $value && 1 !== $value ) {
			return false;
		}
		$this->lock_name = $name;
		return true;
	}

	/**
	 * Release the remembered advisory lock without asserting acknowledgement.
	 *
	 * @return void
	 */
	private function release_lock(): void {
		if ( null !== $this->lock_name ) {
			$this->var( 'SELECT RELEASE_LOCK(%s)', array( $this->lock_name ) );
			$this->lock_name = null;
		}
	}

	/**
	 * Start a journal transaction only after proving the connection is not already active.
	 *
	 * @return bool
	 */
	private function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $e ) {
			return false;
		}
		$this->in_transaction = false !== $result && ! $this->has_error();
		return $this->in_transaction;
	}

	/**
	 * Check the commit result and preserve ambiguity when completion cannot be proved.
	 *
	 * @return bool
	 */
	private function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $e ) {
			$result = false;
		}
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			return false;
		}
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Attempt owned rollback without replacing the primary failure on uncertainty.
	 *
	 * @return bool Whether rollback completed or no owned transaction remained.
	 */
	private function rollback(): bool {
		if ( ! $this->in_transaction ) {
			return true;
		}
		$result = false;
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $e ) {
			$this->in_transaction        = false;
			$this->rollback_unconfirmed = true;
			return false;
		}
		$this->in_transaction = false;
		if ( false === $result || $this->has_error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}

	/**
	 * Attempt rollback and retain the primary operation failure.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		$reason = $this->rollback_reason( $reason );
		return self::failure( $reason, 'rollback_unconfirmed' === $reason ? 'unavailable' : $state );
	}

	/**
	 * Attempt rollback and substitute the unconfirmed reason when it cannot be proved.
	 *
	 * @param string $reason Primary operation failure reason.
	 * @return string The primary reason, or rollback_unconfirmed.
	 */
	private function rollback_reason( string $reason ): string {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return 'rollback_unconfirmed';
		}
		return $reason;
	}

	/**
	 * Retry the exact operation after an ambiguous shared-path write. Provider
	 * facts must return through finalization so a committed row is discovered;
	 * they may never fall through to the database-only recorder.
	 *
	 * @param string              $mode Fact-producer arm retained for the exact replay path.
	 * @param array<string,mixed> $input Validated operation input retained for exact persistence or replay.
	 * @return array<string,mixed>
	 */
	private function retry_after_fact_ambiguity( string $mode, array $input ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			$this->release_lock();
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		$this->release_lock();
		if ( 'provider' === $mode ) {
			return $this->finalize_local_stat( $input, false );
		}

		return $this->record( $input, false );
	}

	/**
	 * Release owned state before one exact review replay after an ambiguous write.
	 *
	 * @param array<string,mixed> $input Validated review intent.
	 * @return array<string,mixed>
	 */
	private function retry_after_review_ambiguity( array $input ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			$this->release_lock();
			return self::review_failure( 'rollback_unconfirmed', 'unavailable' );
		}
		$this->release_lock();
		return $this->append_review( $input, false );
	}

	/**
	 * Build a complete locator-bearing authority from the locked relation and
	 * its exact direct-delivery proof.
	 *
	 * @param array<string,mixed> $relation Reproved binding/object/source relation.
	 * @param array<string,mixed> $binding_ref Exact binding revision/fingerprint reference.
	 * @return array<string,mixed>|null
	 */
	private function authority_from_relation( array $relation, array $binding_ref ): ?array {
		if ( ! isset( $relation['binding'], $relation['object'], $relation['raw'] ) ) {
			return null;
		}

		$binding = $relation['binding'];
		$object  = $relation['object'];
		$raw     = $relation['raw'];
		if ( $binding_ref['binding_id'] !== $binding['binding_id']
			|| $binding_ref['binding_revision'] !== $binding['binding_revision']
			|| $binding_ref['binding_fingerprint'] !== $binding['binding_fingerprint']
			|| 'local_mount' !== ( $raw['source_type'] ?? null )
			|| null === $relation['source']
			|| 'active' !== $binding['state']
			|| 'source_object' !== $binding['asset_kind']
			|| null !== $binding['managed_blob_id'] ) {
			return null;
		}

		if ( ! $this->valid_source_configuration( $raw, $object ) || $binding['source_configuration_generation'] !== $object['generation'] ) {
			return null;
		}

		$proof = null === $raw['proof_id'] ? null : $this->proof( $raw );
		if ( null === $proof
			|| $proof['binding_id'] !== $binding['binding_id']
			|| $proof['binding_revision'] !== $binding['binding_revision']
			|| $proof['binding_fingerprint'] !== $binding['binding_fingerprint']
			|| $proof['source_object_id'] !== $object['object_uuid']
			|| $proof['source_configuration_generation'] !== $binding['source_configuration_generation']
			|| $proof['source_object_observation_revision'] !== $object['observation_revision']
			|| null === $object['size_bytes']
			|| $proof['expected_size_bytes'] !== $object['size_bytes']
			|| $proof['expected_etag_fingerprint'] !== $object['etag_fingerprint']
			|| 'available' !== $object['observation_state']
			|| ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $object['etag_fingerprint'] )
			|| ! Free_Library_Local_Mount_Allowlist::valid_locator( $raw['locator_ref'] )
			|| ! Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $raw['locator_fingerprint'] )
			|| ! hash_equals( hash( 'sha256', $raw['locator_ref'] ), $raw['locator_fingerprint'] ) ) {
			return null;
		}

		$authority = array(
			'schema_version'                     => self::SCHEMA_VERSION,
			'binding_ref'                        => $binding_ref,
			'source_uuid'                        => $raw['source_uuid'],
			'source_type'                        => $raw['source_type'],
			'source_configuration_generation'    => $binding['source_configuration_generation'],
			'source_object_id'                   => $object['object_uuid'],
			'source_object_observation_revision' => $object['observation_revision'],
			'locator_ref'                        => $raw['locator_ref'],
			'locator_fingerprint'                => $raw['locator_fingerprint'],
			'expected_size_bytes'                => $proof['expected_size_bytes'],
			'expected_etag_fingerprint'          => $proof['expected_etag_fingerprint'],
			'admission_fingerprint'              => $proof['admission_fingerprint'],
		);
		return Free_Library_Source_Retention_Local_Stat_Contract::materialize_authority( $authority );
	}

	/**
	 * Wrap a standard journal result in the authority result envelope.  Only an
	 * accepted database descriptor may use the fact arm.
	 *
	 * @param array<string,mixed> $result Standard journal outcome to wrap without adding authority.
	 * @param bool                $fact_arm Whether the standard result may expose its accepted database fact descriptor.
	 * @return array<string,mixed>
	 */
	private static function authority_from_standard( array $result, bool $fact_arm = false ): array {
		if ( $fact_arm
			&& Free_Library_Source_Retention_Journal_Contract::valid_result( $result )
			&& 'ok' === $result['state']
			&& 'accepted' === $result['reason_code']
			&& is_array( $result['case'] ?? null )
			&& in_array( $result['case']['fact_kind'] ?? null, Free_Library_Source_Retention_Journal_Contract::DATABASE_FACT_KINDS, true ) ) {
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'state'          => 'ok',
				'authority'      => null,
				'fact'           => $result,
				'reason_code'    => 'accepted',
			);
		}

		if ( ! Free_Library_Source_Retention_Journal_Contract::valid_result( $result ) || 'ok' === $result['state'] ) {
			$result = self::failure( 'transient_failure', 'unavailable' );
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $result['state'],
			'authority'      => null,
			'fact'           => null,
			'reason_code'    => $result['reason_code'],
		);
	}

	/**
	 * Build an unavailable or refused authority envelope without granting authority.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private static function authority_failure( string $reason, string $state = 'failed' ): array {
		$standard = self::failure( $reason, $state );
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $standard['state'],
			'authority'      => null,
			'fact'           => null,
			'reason_code'    => $standard['reason_code'],
		);
	}

	/**
	 * Require the detached receipt to match every authority claim used for finalization.
	 *
	 * @param array<string,mixed> $receipt Detached observation supplied for current authority reproof.
	 * @param array<string,mixed> $authority Exact issued authority that the detached receipt must match.
	 * @return bool
	 */
	private static function receipt_matches_authority( array $receipt, array $authority ): bool {
		return $receipt['binding_ref'] === $authority['binding_ref']
			&& hash_equals( $receipt['authority_fingerprint'], $authority['authority_fingerprint'] )
			&& $receipt['source_uuid'] === $authority['source_uuid']
			&& $receipt['source_type'] === $authority['source_type']
			&& $receipt['source_configuration_generation'] === $authority['source_configuration_generation']
			&& $receipt['source_object_id'] === $authority['source_object_id']
			&& $receipt['source_object_observation_revision'] === $authority['source_object_observation_revision']
			&& $receipt['admission_fingerprint'] === $authority['admission_fingerprint'];
	}

	/**
	 * Prepare and execute one journal write, requiring its exact acknowledged row count.
	 *
	 * @param string           $sql Fixed journal statement with typed placeholders.
	 * @param array<int,mixed> $args Values bound to the fixed statement.
	 * @return bool
	 */
	private function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Callers provide fixed statements whose identifiers come only from the validated table map; every value is bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}

			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}

		return 1 === $result && ! $this->has_error();
	}

	/**
	 * Read one associative row while keeping absence distinct from failure.
	 *
	 * @param string           $sql Fixed journal statement with typed placeholders.
	 * @param array<int,mixed> $args Bound values.
	 * @return array<string,mixed>|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Callers provide fixed statements whose identifiers come only from the validated table map; every value is bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}

			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement was prepared immediately above.
			$result = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}

		return $this->has_error() ? false : ( null === $result ? null : ( is_array( $result ) ? $result : false ) );
	}

	/**
	 * Read a scalar value while preserving an uncertain result as null.
	 *
	 * @param string           $sql Fixed journal statement with typed placeholders.
	 * @param array<int,mixed> $args Bound values.
	 * @return mixed
	 */
	private function var( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The two fixed advisory-lock statements bind their only value here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}

			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The statement was prepared immediately above.
			$result = $this->wpdb->get_var( $query );
		} catch ( Throwable $exception ) {
			return null;
		}

		return $this->has_error() ? null : $result;
	}

	/**
	 * Clear the available native diagnostic before the next acknowledged operation.
	 *
	 * @return void
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Observe whether the database port currently carries a nonempty diagnostic.
	 *
	 * @return bool
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}

	/**
	 * Call the configured UUID factory and admit only its canonical result.
	 *
	 * @return string|null
	 */
	private function new_uuid(): ?string {
		try {
			$uuid = call_user_func( $this->uuid_factory );
		} catch ( Throwable $e ) {
				return null;
		}
		return Free_Library_Source_Retention_Journal_Contract::valid_uuid( $uuid ) ? $uuid : null;
	}

	/**
	 * Call the configured clock and admit only its UTC SQL timestamp.
	 *
	 * @return string|null
	 */
	private function now(): ?string {
		try {
			$time = call_user_func( $this->clock );
		} catch ( Throwable $e ) {
				return null;
		}
		return $this->timestamp( $time ) ? $time : null;
	}

	/**
	 * Admit a bounded canonical positive native identity.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return int|null
	 */
	private function positive( $value ): ?int {
			return is_int( $value ) && $value > 0 && $value <= self::MAX_IDENTIFIER ? $value : ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) && strlen( $value ) < 17 && (int) $value <= self::MAX_IDENTIFIER ? (int) $value : null );
	}

	/**
	 * Admit a bounded canonical nonnegative native count.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return int|null
	 */
	private function nonnegative( $value ): ?int {
			return is_int( $value ) && $value >= 0 && $value <= self::MAX_IDENTIFIER ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 && (int) $value <= self::MAX_IDENTIFIER ? (int) $value : null );
	}

	/**
	 * Admit only canonical native zero/one markers.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return int|null
	 */
	private function boolean( $value ): ?int {
			return 0 === $value || 1 === $value ? $value : ( is_string( $value ) && ( '0' === $value || '1' === $value ) ? (int) $value : null );
	}

	/**
	 * Require an exact UTC SQL datetime without parser warnings or repair.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return bool
	 */
	private function timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
				$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $e ) {
				return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
			return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Accept absence or a bounded canonical nonnegative native value.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return bool
	 */
	private function valid_nullable_nonnegative( $value ): bool {
			return null === $value || null !== $this->nonnegative( $value );
	}

	/**
	 * Accept absence or an exact UTC SQL timestamp.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return bool
	 */
	private function valid_nullable_timestamp( $value ): bool {
			return null === $value || $this->timestamp( $value );
	}

	/**
	 * Accept absence or a canonical evidence fingerprint.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return bool
	 */
	private function valid_nullable_fingerprint( $value ): bool {
			return null === $value || Free_Library_Source_Retention_Journal_Contract::valid_fingerprint( $value );
	}

	/**
	 * Accept absence or the bounded canonical algorithm identifier.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @return bool
	 */
	private function valid_nullable_algorithm( $value ): bool {
			return null === $value || ( is_string( $value ) && 1 === preg_match( '/^[a-z0-9][a-z0-9._-]{0,31}$/D', $value ) );
	}

	/**
	 * Validate the present text value against the byte bound, allowing absence.
	 *
	 * @param mixed $value Raw native value admitted without lossy coercion.
	 * @param int   $max Maximum accepted byte length.
	 * @return bool
	 */
	private function valid_nullable_text( $value, int $max ): bool {
			return null === $value || ( is_string( $value ) && '' !== $value && strlen( $value ) <= $max && 1 === preg_match( '//u', $value ) && false === strpos( $value, "\0" ) && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $value ) );
	}

	/**
	 * Project the accepted case/fact descriptor without adding action authority.
	 *
	 * @param array<string,mixed> $case Authenticated case row.
	 * @param string              $fact Server-derived retention fact selected by precedence.
	 * @param string              $fingerprint Canonical fingerprint selecting or authenticating the stored material.
	 * @return array<string,mixed>
	 */
	private static function accepted( array $case, string $fact, string $fingerprint ): array {
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'case'           => array(
				'case_ref'             => Free_Library_Source_Retention_Journal_Contract::case_ref_from_uuid( $case['case_uuid'] ),
				'revision'             => 1,
				'lifecycle_state'      => 'open',
				'fact_kind'            => $fact,
				'evidence_fingerprint' => $fingerprint,
			),
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Return the explicit absence of a database-established retention fact.
	 *
	 * @return array<string,mixed>
	 */
	private static function no_fact(): array {
			return array(
				'schema_version' => 1,
				'state'          => 'ok',
				'case'           => null,
				'reason_code'    => 'no_fact',
			);
	}

	/**
	 * Build the journal failure envelope without claiming a completed transition.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
			$reason = in_array( $reason, Free_Library_Source_Retention_Journal_Contract::REASONS, true ) ? $reason : 'transient_failure';
			$state  = in_array( $state, array( 'failed', 'conflict', 'unavailable' ), true ) ? $state : 'failed';
			return array(
				'schema_version' => 1,
				'state'          => $state,
				'case'           => null,
				'reason_code'    => $reason,
			);
	}

	/**
	 * Return a quarantine failure without claiming that the transition completed.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private static function quarantine_failure( string $reason, string $state = 'failed' ): array {
		$allowed = array( 'invalid_request', 'not_found', 'forbidden' );
		if ( 'conflict' === $state ) {
			$allowed = array( 'conflict' );
		}
		if ( 'unavailable' === $state ) {
				$allowed = array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' );
		}
		if ( ! in_array( $reason, $allowed, true ) ) {
				$reason = 'transient_failure';
				$state  = 'unavailable';
		}
		return array(
			'schema_version' => 1,
			'state'          => $state,
			'quarantine'     => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Return a refused quarantine authority envelope without granting an action.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private static function quarantine_authority_failure( string $reason, string $state = 'failed' ): array {
		$result = self::quarantine_failure( $reason, $state );
		return array(
			'schema_version' => 1,
			'state'          => $result['state'],
			'mode'           => null,
			'authority'      => null,
			'reason_code'    => $result['reason_code'],
		);
	}

	/**
	 * Report database precedence without issuing detached provider authority.
	 *
	 * @return array<string,mixed>
	 */
	private static function quarantine_authority_database(): array {
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'mode'           => 'database',
			'authority'      => null,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Attempt owned rollback and preserve the quarantine failure result.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private function abort_quarantine( string $reason, string $state = 'failed' ): array {
		$reason = $this->rollback_reason( $reason );
		return self::quarantine_failure( $reason, 'rollback_unconfirmed' === $reason ? 'unavailable' : $state );
	}

	/**
	 * Attempt owned rollback and preserve the authority-read failure.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private function abort_quarantine_authority( string $reason, string $state = 'failed' ): array {
		$reason = $this->rollback_reason( $reason );
		return self::quarantine_authority_failure( $reason, 'rollback_unconfirmed' === $reason ? 'unavailable' : $state );
	}

	/**
	 * Release owned state before the one permitted exact quarantine replay.
	 *
	 * @param array<string,mixed> $input Validated operation input retained for exact persistence or replay.
	 * @param mixed               $receipt Detached observation supplied for current authority reproof.
	 * @return array<string,mixed>
	 */
	private function retry_after_quarantine_ambiguity( array $input, $receipt ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			$this->release_lock();
			return self::quarantine_failure( 'rollback_unconfirmed', 'unavailable' );
		}
		$this->release_lock();
		return $this->finalize_quarantine_inner( $input, $receipt, false );
	}

	/**
	 * Project the verified quarantine transition and its retained decision references.
	 *
	 * @param array<string,mixed> $case Authenticated retention case row.
	 * @param array<string,mixed> $binding Canonical binding facts used by this transition.
	 * @param string              $review Persisted retention-review reference retained in the result.
	 * @param string              $policy Policy fingerprint or decision reference bound to this operation.
	 * @param string              $confirmation Accepted separate confirmation reference retained by the action.
	 * @return array<string,mixed>
	 */
	private static function quarantine_success( array $case, array $binding, string $review, string $policy, string $confirmation ): array {
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'quarantine'     => array(
				'case_ref'                  => Free_Library_Source_Retention_Journal_Contract::case_ref_from_uuid( $case['case_uuid'] ),
				'revision'                  => 2,
				'lifecycle_state'           => 'quarantined',
				'binding_ref'               => array(
					'schema_version'      => 1,
					'binding_id'          => $binding['binding_id'],
					'binding_revision'    => $binding['binding_revision'],
					'binding_fingerprint' => $binding['binding_fingerprint'],
				),
				'review_intent_fingerprint' => $review,
				'policy_fingerprint'        => $policy,
				'confirmation_fingerprint'  => $confirmation,
			),
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Project the persisted review bound to its immutable case and evidence.
	 *
	 * @param array<string,mixed> $case Authenticated case row.
	 * @param array<string,mixed> $evidence Authenticated evidence row.
	 * @param string              $disposition Admitted reviewed retention choice.
	 * @param string              $intent_fingerprint Canonical fingerprint of the admitted intent.
	 * @return array<string,mixed>
	 */
	private static function accepted_review( array $case, array $evidence, string $disposition, string $intent_fingerprint ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'review'         => array(
				'case_ref'                  => Free_Library_Source_Retention_Journal_Contract::case_ref_from_uuid( $case['case_uuid'] ),
				'revision'                  => Free_Library_Source_Retention_Journal_Contract::REVISION,
				'lifecycle_state'           => 'open',
				'evidence_fingerprint'      => $evidence['evidence_fingerprint'],
				'disposition'               => $disposition,
				'review_intent_fingerprint' => $intent_fingerprint,
			),
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Return the finite review failure without claiming durable completion.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private static function review_failure( string $reason, string $state = 'failed' ): array {
		$allowed = array( 'invalid_request', 'not_found' );
		if ( 'conflict' === $state ) {
			$allowed = array( 'conflict' );
		} elseif ( 'unavailable' === $state ) {
				$allowed = array( 'not_ready', 'transient_failure', 'rollback_unconfirmed' );
		}

		if ( ! in_array( $reason, $allowed, true ) ) {
			$reason = 'transient_failure';
			$state  = 'unavailable';
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => $state,
			'review'         => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Attempt owned rollback and retain the review failure reason.
	 *
	 * @param string $reason Primary operation failure reason retained in the result envelope.
	 * @param string $state Result state emitted with the failure reason.
	 * @return array<string,mixed>
	 */
	private function abort_review( string $reason, string $state = 'failed' ): array {
		$reason = $this->rollback_reason( $reason );
		return self::review_failure( $reason, 'rollback_unconfirmed' === $reason ? 'unavailable' : $state );
	}
}
