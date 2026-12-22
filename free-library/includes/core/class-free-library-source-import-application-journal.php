<?php
/**
 * Protected, transport-free lifecycle journal for reviewed imports.
 *
 * This is a database authority boundary. It never opens source bytes, calls a
 * blob operation, or exposes its private rows. Its final transition creates one
 * canonical catalogue binding and terminalizes the application atomically.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Execution_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-execution-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Reconciliation_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-reconciliation-contract.php';
}
if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-copy-job-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Review_Authority_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-authority-contract.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Import_Policy_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-import-policy-contract.php';
}
if ( ! class_exists( 'Free_Library_Blob_Store_Registry', false ) ) {
	require_once __DIR__ . '/class-free-library-blob-store-registry.php';
}
if ( ! class_exists( 'Free_Library_Managed_Blob_Stat_Probe', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-blob-stat-probe.php';
}
if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier', false ) ) {
	require_once __DIR__ . '/class-free-library-lms-projection-classifier.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Asset_Binding_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-catalogue-asset-binding-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Import_Application_Execution_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-import-application-execution-contract.php';
}
if ( ! class_exists( 'Free_Library_Direct_Source_Delivery_Proof_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-direct-source-delivery-proof-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Direct_Probe_Authority_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-direct-probe-authority-contract.php';
}

/**
 * Journal reviewed import applications and their canonical binding transitions.
 */
final class Free_Library_Source_Import_Application_Journal {

	public const SOURCE_SCHEMA_VERSION = 13;
	public const MAX_COUNT             = 9007199254740991;
	/**
	 * Shared database port.
	 *
	 * @var object
	 */
	private $wpdb;
	/**
	 * Validated Library table prefix.
	 *
	 * @var string
	 */
	private $prefix;
	/**
	 * Read-only schema readiness probe.
	 *
	 * @var callable|object|null
	 */
	private $schema_verifier;
	/**
	 * Review authority sharing this database identity.
	 *
	 * @var Free_Library_Source_Import_Review_Journal
	 */
	private $review_journal;
	/**
	 * Injected managed-store registry.
	 *
	 * @var Free_Library_Blob_Store_Registry
	 */
	private $blob_registry;
	/**
	 * Explicit-principal policy decision producer.
	 *
	 * @var callable
	 */
	private $policy;
	/**
	 * Injected application UUID generator.
	 *
	 * @var callable
	 */
	private $uuid_factory;
	/**
	 * Injected UTC timestamp generator.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Local journal transaction tracking.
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
	 * Locally held application advisory-lock name.
	 *
	 * @var string|null
	 */
	private $lock_name = null;
	/**
	 * Optional direct-source proof store.
	 *
	 * @var Free_Library_Direct_Source_Delivery_Proof_Store|null
	 */
	private $direct_proof_store;

	/**
	 * Capture journal ports and require one shared database identity.
	 *
	 * @param object                                               $wpdb Database port shared by the journal dependencies.
	 * @param string                                               $table_prefix Site table prefix or complete Library prefix.
	 * @param callable|object|null                                 $schema_verifier Read-only schema readiness probe.
	 * @param Free_Library_Source_Import_Review_Journal            $review_journal Review journal sharing the database identity.
	 * @param Free_Library_Blob_Store_Registry                     $blob_registry Injected managed-store registry.
	 * @param callable                                             $policy Explicit-principal policy decision producer.
	 * @param mixed                                                $uuid_factory Optional UUID factory.
	 * @param mixed                                                $clock Optional UTC clock.
	 * @param Free_Library_Direct_Source_Delivery_Proof_Store|null $direct_proof_store Optional proof store sharing the database identity.
	 * @throws InvalidArgumentException If a dependency is invalid or a journal port has another database identity.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier, Free_Library_Source_Import_Review_Journal $review_journal, Free_Library_Blob_Store_Registry $blob_registry, callable $policy, $uuid_factory = null, $clock = null, ?Free_Library_Direct_Source_Delivery_Proof_Store $direct_proof_store = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'suppress_errors' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source import application journal dependency.' );
		}
		$prefix   = 'free_library_' === substr( $table_prefix, -13 ) ? $table_prefix : $table_prefix . 'free_library_';
		$identity = $review_journal->composition_identity();
		if ( $wpdb !== $identity['wpdb'] || $prefix !== $identity['table_prefix'] ) {
			throw new InvalidArgumentException( 'Review journal must share database identity.' );
		}
		if ( null !== $direct_proof_store ) {
			$proof_identity = $direct_proof_store->composition_identity();
			if ( $wpdb !== $proof_identity['wpdb'] || $prefix !== $proof_identity['table_prefix'] ) {
				throw new InvalidArgumentException( 'Direct-source proof store must share database identity.' );
			}
		}
		$this->wpdb               = $wpdb;
		$this->prefix             = $prefix;
		$this->schema_verifier    = $schema_verifier;
		$this->review_journal     = $review_journal;
		$this->blob_registry      = $blob_registry;
		$this->policy             = $policy;
		$this->uuid_factory       = is_callable( $uuid_factory ) ? $uuid_factory : static function (): string {
			$b    = random_bytes( 16 );
			$b[6] = chr( ( ord( $b[6] ) & 15 ) | 64 );
			$b[8] = chr( ( ord( $b[8] ) & 63 ) | 128 );
			$h    = bin2hex( $b );
			return substr( $h, 0, 8 ) . '-' . substr( $h, 8, 4 ) . '-' . substr( $h, 12, 4 ) . '-' . substr( $h, 16, 4 ) . '-' . substr( $h, 20 );
		};
		$this->clock              = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->direct_proof_store = $direct_proof_store;
	}

	/**
	 * Persist a prepared application after current review and target reproof.
	 *
	 * @param array<string,mixed> $intent Application intent.
	 * @param mixed               $authenticated_actor Authenticated actor.
	 * @return array<string,mixed>
	 */
	public function prepare( array $intent, $authenticated_actor ): array {
		$intent      = Free_Library_Source_Import_Application_Contract::validate_intent( $intent );
		$fingerprint = null === $intent ? null : Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent );
		if ( null === $intent || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authenticated_actor ) || $authenticated_actor !== $intent['actor'] || ! is_string( $fingerprint ) ) {
			return self::failure( null !== $intent && ( $intent['actor'] ?? null ) !== $authenticated_actor ? 'forbidden' : 'invalid_request' );
		}
		if ( Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT === $intent['strategy'] ) {
			return self::failure( 'unsupported' );
		}
		$store = $this->resolve_store( $intent['blob_store_alias'] );
		if ( ! is_array( $store ) ) {
			return self::failure( 'not_ready', 'unavailable' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		$time   = $this->now();
		if ( null !== $ready || null === $tables || null === $time ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}
		if ( ! $this->acquire_lock( $fingerprint ) ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$fresh_store = $this->resolve_store( $intent['blob_store_alias'] );
		if ( ! is_array( $fresh_store ) ) {
			$this->release_lock();
			return self::failure( 'not_ready', 'unavailable' );
		}
		if ( ! $this->same_resolved_store( $store, $fresh_store ) ) {
			$this->release_lock();
			return self::failure( 'conflict', 'conflict' );
		}
		$store = $fresh_store;
		if ( ! $this->begin() ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$existing = $this->application_by_fingerprint( $tables, $fingerprint, true );
			if ( false === $existing ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$binding_expectation = is_array( $existing ) && 'applied' === $existing['lifecycle_state'] ? 'present' : 'absent';
			$authority           = $this->reprove_authority( $tables, $intent, $store, $binding_expectation );
			if ( ! is_array( $authority ) ) {
				$reason = 'forbidden' === $authority ? 'forbidden' : ( 'conflict' === $authority ? 'conflict' : ( 'not_found' === $authority ? 'not_found' : 'transient_failure' ) );
				$state  = 'conflict' === $authority ? 'conflict' : ( 'forbidden' === $authority ? 'failed' : 'unavailable' );
				return $this->abort( $reason, $state );
			}
			if ( is_array( $existing ) ) {
				if ( ! $this->same_application( $existing, $intent, $authority, $store ) ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( 'applied' === $existing['lifecycle_state'] && ( ! is_array( $authority['binding'] ) || ! $this->same_applied_binding( $authority['binding'], $existing, $existing['actor_id'] ) ) ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( ! $this->commit() ) {
					return $this->replay_after_ambiguous( $intent, $fingerprint );
				}
				return self::success( $this->descriptor( $existing ) );
			}
			$uuid = $this->new_uuid();
			if ( null === $uuid ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$row = $this->application_row( $uuid, $fingerprint, $intent, $authority, $store, $time );
			if ( ! $this->insert_application( $tables, $row ) ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $this->replay_after_ambiguous( $intent, $fingerprint );
			}
			$stored = $this->application_by_uuid( $tables, $uuid, true );
			if ( ! is_array( $stored ) || ! $this->same_row( $stored, $row ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->commit() ) {
				return $this->replay_after_ambiguous( $intent, $fingerprint );
			}
			return self::success( $this->descriptor( $stored ) );
		} catch ( Throwable $e ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Persist one reviewed direct-source application. The caller supplies a
	 * complete admission already derived by trusted composition; this journal
	 * verifies it against the current reviewed local-mount authority but never
	 * resolves a registry descriptor or performs source I/O itself.
	 *
	 * @param array<string,mixed> $command Lifecycle command and expected revision.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function prepare_direct( array $command, $authenticated_actor ): array {
		$command = Free_Library_Direct_Source_Import_Application_Execution_Contract::validate_prepare( $command );
		$intent  = is_array( $command ) ? $command['intent'] : null;
		if ( null === $this->direct_proof_store ) {
			return self::failure( 'not_ready', 'unavailable' );
		}
		if ( ! is_array( $command ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authenticated_actor ) || $authenticated_actor !== $intent['actor'] ) {
			return self::failure( is_array( $intent ) && ( $intent['actor'] ?? null ) !== $authenticated_actor ? 'forbidden' : 'invalid_request' );
		}
		$fingerprint = Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent );
		$ready       = $this->schema_ready();
		$tables      = $this->tables();
		$time        = $this->now();
		if ( ! is_string( $fingerprint ) || null !== $ready || null === $tables || null === $time ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}
		if ( ! $this->acquire_lock( $fingerprint ) ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( ! $this->begin() ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$existing = $this->application_by_fingerprint( $tables, $fingerprint, true );
			if ( false === $existing ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$expectation = is_array( $existing ) && 'applied' === $existing['lifecycle_state'] ? 'present' : 'absent';
			$authority   = $this->reprove_direct_authority( $tables, $intent, $command['admission'], $expectation );
			if ( ! is_array( $authority ) ) {
				return $this->abort( $this->direct_authority_reason( $authority ), $this->direct_authority_state( $authority ) );
			}
			if ( is_array( $existing ) ) {
				if ( ! $this->same_direct_application( $existing, $intent, $authority ) || ( 'applied' === $existing['lifecycle_state'] && ( ! is_array( $authority['binding'] ) || ! $this->same_direct_applied_binding( $authority['binding'], $existing, $existing['actor_id'], $authority ) ) ) ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( 'applied' === $existing['lifecycle_state'] ) {
					$proof = $this->direct_proof_authenticate_authority( $authority['binding'], $authority, $command['admission'], $existing['actor_id'] );
					if ( true !== $proof ) {
						return $this->abort( 'conflict' === $proof ? 'conflict' : 'transient_failure', 'conflict' === $proof ? 'conflict' : 'unavailable' );
					}
				}
				if ( ! $this->commit() ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				return self::success( $this->descriptor( $existing ) );
			}
			$uuid = $this->new_uuid();
			if ( null === $uuid ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$row = $this->direct_application_row( $uuid, $fingerprint, $intent, $authority, $time );
			if ( ! $this->insert_direct_application( $tables, $row ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$stored = $this->application_by_uuid( $tables, $uuid, true );
			if ( ! is_array( $stored ) || ! $this->same_row( $stored, $row ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->commit() ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			return self::success( $this->descriptor( $stored ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Return a trusted-process probe target after a short complete reproof.
	 * The locator is deliberately not a public journal descriptor.
	 *
	 * @param array<string,mixed> $command Lifecycle command and expected revision.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function load_direct_probe_authority( array $command, $authenticated_actor ): array {
		$command = Free_Library_Direct_Source_Import_Application_Execution_Contract::validate_probe_authority( $command );
		if ( null === $this->direct_proof_store ) {
			return self::direct_probe_failure( 'not_ready' );
		}
		if ( ! is_array( $command ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authenticated_actor ) ) {
			return self::direct_probe_failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return self::direct_probe_failure( 'not_ready' );
		}
		$preliminary = $this->application_by_ref( $tables, $command['application_ref'], false );
		if ( false === $preliminary ) {
			return self::direct_probe_failure( 'transient_failure' );
		}
		if ( null === $preliminary || $preliminary['actor_id'] !== $authenticated_actor ) {
			return self::direct_probe_failure( 'not_found' );
		}
		if ( ! $this->acquire_lock( $preliminary['application_fingerprint'] ) ) {
			$this->release_lock();
			return self::direct_probe_failure( 'transient_failure' );
		}
		try {
			if ( ! $this->begin() ) {
				return self::direct_probe_failure( 'transient_failure' );
			}
			$current = $this->application_by_ref( $tables, $command['application_ref'], true );
			if ( false === $current ) {
				return self::direct_probe_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			if ( null === $current || $current['actor_id'] !== $authenticated_actor ) {
				return self::direct_probe_failure( $this->rollback_reason( 'not_found' ) );
			}
			$prepared = 'prepared' === $current['lifecycle_state'] && 1 === $current['revision'];
			$replay   = 'applied' === $current['lifecycle_state'] && 2 === $current['revision'];
			if ( Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT !== $current['strategy'] || 1 !== $command['expected_revision'] || ( ! $prepared && ! $replay ) ) {
				return self::direct_probe_failure( $this->rollback_reason( 'conflict' ) );
			}
			$authority = $this->reprove_direct_stored_authority( $tables, $current, $replay ? 'present' : 'absent', $command['admission'] );
			if ( ! is_array( $authority ) ) {
				return self::direct_probe_failure( $this->rollback_reason( $this->direct_authority_reason( $authority ) ) );
			}
			if ( $replay && ( ! is_array( $authority['binding'] ) || ! $this->same_direct_applied_binding( $authority['binding'], $current, $authenticated_actor, $authority ) ) ) {
				return self::direct_probe_failure( $this->rollback_reason( 'conflict' ) );
			}
			if ( $replay ) {
				$proof = $this->direct_proof_authenticate_authority( $authority['binding'], $authority, $command['admission'], $authenticated_actor );
				if ( true !== $proof ) {
					return self::direct_probe_failure( $this->rollback_reason( 'conflict' === $proof ? 'conflict' : 'transient_failure' ) );
				}
			}
			$review_row = $this->row( "SELECT review_uuid, scan_ref FROM {$tables['reviews']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $current['review_id'] ) );
			if ( ! is_array( $review_row ) || array_keys( $review_row ) !== array( 'review_uuid', 'scan_ref' ) || ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $review_row['review_uuid'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $review_row['scan_ref'] ?? null ) ) {
				return self::direct_probe_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			if ( ! $this->commit() ) {
				return self::direct_probe_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			return array(
				'schema_version' => 1,
				'state'          => 'ok',
				'authority'      => array(
					'application'                        => $this->descriptor( $current ),
					'application_fingerprint'            => $current['application_fingerprint'],
					'scan_ref'                           => $review_row['scan_ref'],
					'entry_fingerprint'                  => $authority['review']['entry_fingerprint'],
					'source_uuid'                        => $authority['review']['source_uuid'],
					'source_object_id'                   => $authority['review']['source_object_uuid'],
					'source_configuration_generation'    => $authority['review']['source_configuration_generation'],
					'source_object_observation_revision' => $authority['review']['source_object_observation_revision'],
					'expected_size_bytes'                => $authority['review']['expected_size_bytes'],
					'expected_etag_fingerprint'          => $authority['review']['expected_etag_fingerprint'],
					'locator_ref'                        => $authority['review']['locator_ref'],
					'locator_fingerprint'                => $authority['review']['locator_fingerprint'],
				),
				'reason_code'    => 'accepted',
			);
		} catch ( Throwable $exception ) {
			return self::direct_probe_failure( $this->rollback_reason( 'transient_failure' ) );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Atomically materialize the v1 source-object binding, its immutable direct
	 * delivery proof, and the direct application terminal checkpoint.
	 *
	 * @param array<string,mixed> $command Lifecycle command and expected revision.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function finalize_direct_binding( array $command, $authenticated_actor ): array {
		$command = Free_Library_Direct_Source_Import_Application_Execution_Contract::validate_finalization_receipt( $command );
		if ( null === $this->direct_proof_store ) {
			return self::failure( 'not_ready', 'unavailable' );
		}
		if ( ! is_array( $command ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authenticated_actor ) ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}
		$preliminary = $this->application_by_ref( $tables, $command['application_ref'], false );
		if ( false === $preliminary ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( null === $preliminary || $preliminary['actor_id'] !== $authenticated_actor ) {
			return self::failure( 'not_found' );
		}
		if ( ! $this->acquire_lock( $preliminary['application_fingerprint'] ) ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			if ( ! $this->begin() ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$current = $this->application_by_ref( $tables, $command['application_ref'], true );
			if ( false === $current ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $current || $current['actor_id'] !== $authenticated_actor ) {
				return $this->abort( 'not_found' );
			}
			$replay = 'applied' === $current['lifecycle_state'] && 2 === $current['revision'] && 1 === $command['expected_revision'];
			if ( ( ! $replay && ( 'prepared' !== $current['lifecycle_state'] || 1 !== $current['revision'] || 1 !== $command['expected_revision'] ) ) || Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT !== $current['strategy'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$expectation = $replay ? 'present' : 'absent';
			$authority   = $this->reprove_direct_stored_authority( $tables, $current, $expectation, $command['admission'] );
			if ( ! is_array( $authority ) || ! $this->direct_receipt_matches_authority( $command, $authority ) ) {
				return $this->abort( is_array( $authority ) ? 'conflict' : $this->direct_authority_reason( $authority ), is_array( $authority ) ? 'conflict' : $this->direct_authority_state( $authority ) );
			}
			$time = $this->now();
			if ( null === $time ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( $replay ) {
				$proof = is_array( $authority['binding'] ) && $this->same_direct_applied_binding( $authority['binding'], $current, $authenticated_actor, $authority ) ? $this->direct_proof_authenticate( $authority['binding'], $command, $authenticated_actor ) : 'conflict';
				if ( true !== $proof ) {
					return $this->abort( 'conflict' === $proof ? 'conflict' : 'transient_failure', 'conflict' === $proof ? 'conflict' : 'unavailable' );
				}
				if ( ! $this->commit() ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				return self::success( $this->descriptor( $current ) );
			}
			$binding_uuid = $this->new_uuid();
			if ( null === $binding_uuid ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
				array(
					'schema_version'                  => 1,
					'binding_id'                      => $binding_uuid,
					'binding_revision'                => 1,
					'item_id'                         => $current['target_item_id'],
					'item_version_id'                 => $current['target_item_version_id'],
					'asset_kind'                      => 'source_object',
					'source_object_id'                => $command['source_object_id'],
					'managed_blob_id'                 => null,
					'source_configuration_generation' => $command['source_configuration_generation'],
					'state'                           => 'active',
				)
			);
			if ( ! is_array( $binding ) || ! $this->insert_direct_binding( $tables, $binding, $authenticated_actor, $time ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$stored_binding = $this->bindings( $tables, $current['target_item_id'], $current['target_item_version_id'] );
			$proof          = is_array( $stored_binding ) && $this->same_materialized_binding( $stored_binding, $binding, $authenticated_actor, $time ) ? $this->direct_proof_record( $stored_binding, $command, $authenticated_actor ) : 'transient';
			if ( true !== $proof ) {
				return $this->abort( 'conflict' === $proof ? 'conflict' : 'transient_failure', 'conflict' === $proof ? 'conflict' : 'unavailable' );
			}
			if ( ! $this->cas_application( $tables, $current, 'applied', 2, null, $binding_uuid, $time, null, $time ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$after = $this->application_by_uuid( $tables, $current['application_uuid'], true );
			if ( ! is_array( $after ) || ! $this->same_transition( $current, $after, 'applied', 2, null, $binding_uuid, $time, null, $time ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->commit() ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			return self::success( $this->descriptor( $after ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Read the current application descriptor without advancing its lifecycle.
	 *
	 * @param array<string,mixed> $request Inspection request.
	 * @param mixed               $authenticated_actor Authenticated actor.
	 * @return array<string,mixed>
	 */
	public function inspect( array $request, $authenticated_actor ): array {
		return $this->read( $request, $authenticated_actor, false );
	}
	/**
	 * Read and reprove the stored application for a resumed operation.
	 *
	 * @param array<string,mixed> $request Resume request.
	 * @param mixed               $authenticated_actor Authenticated actor.
	 * @return array<string,mixed>
	 */
	public function resume( array $request, $authenticated_actor ): array {
		return $this->read( $request, $authenticated_actor, true );
	}

	/**
	 * Durably claim one prepared application for later trusted byte work.
	 * The caller supplies its explicit authenticated actor out-of-band.
	 *
	 * @param array<string,mixed> $command Internal execution command.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function begin_copy( array $command, $authenticated_actor ): array {
		$command = Free_Library_Source_Import_Application_Execution_Contract::validate_begin_copy( $command );
		return is_array( $command ) ? $this->execute_transition( 'begin_copy', $command, $authenticated_actor ) : self::failure( 'invalid_request' );
	}

	/**
	 * Record an exact available managed-blob database relation without calling
	 * the provider. The future handler owns physical proof outside this method.
	 *
	 * @param array<string,mixed> $command Internal execution command.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function record_blob_ready( array $command, $authenticated_actor ): array {
		$command = Free_Library_Source_Import_Application_Execution_Contract::validate_record_blob_ready( $command );
		return is_array( $command ) ? $this->execute_transition( 'record_blob_ready', $command, $authenticated_actor ) : self::failure( 'invalid_request' );
	}

	/**
	 * Atomically materialize one canonical managed-blob binding and terminalize
	 * the already blob-ready application. No blob operation occurs here.
	 *
	 * @param array<string,mixed> $command Internal execution command.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function finalize_binding( array $command, $authenticated_actor ): array {
		$command = Free_Library_Source_Import_Application_Execution_Contract::validate_finalize_binding( $command );
		return is_array( $command ) ? $this->execute_transition( 'finalize_binding', $command, $authenticated_actor ) : self::failure( 'invalid_request' );
	}

	/**
	 * Retain one exact, application-keyed available managed blob when the
	 * ordinary managed-copy authority is currently unavailable. This is a
	 * database-only recovery marker: callers may not choose its reason, and it
	 * never reads a source, calls a provider, or finalizes a binding.
	 *
	 * @param array<string,mixed> $receipt Trusted stat-verified blob receipt.
	 * @param mixed               $authenticated_actor Original authenticated application actor.
	 * @return array<string,mixed>
	 */
	public function record_known_blob( array $receipt, $authenticated_actor ): array {
		$receipt = Free_Library_Source_Import_Application_Reconciliation_Contract::validate_marker_receipt( $receipt );
		if ( null === $receipt || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authenticated_actor ) ) {
			return self::reconciliation_failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return self::reconciliation_failure( 'not_ready' );
		}
		$preliminary = $this->application_by_ref( $tables, $receipt['application_ref'], false );
		if ( false === $preliminary ) {
			return self::reconciliation_failure( 'transient_failure' );
		}
		if ( null === $preliminary || $preliminary['actor_id'] !== $authenticated_actor ) {
			return self::reconciliation_failure( 'not_found' );
		}
		if ( Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB !== $preliminary['strategy']
			|| $receipt['expected_revision'] !== $preliminary['revision']
			|| ! ( ( 2 === $preliminary['revision'] && 'copying' === $preliminary['lifecycle_state'] ) || ( 3 === $preliminary['revision'] && 'blob_ready' === $preliminary['lifecycle_state'] ) ) ) {
			return self::reconciliation_failure( 'conflict' );
		}
		$store = $this->resolve_store( $preliminary['blob_store_alias'] );
		if ( ! is_array( $store ) ) {
			return self::reconciliation_failure( 'not_ready' );
		}
		if ( ! $this->acquire_lock( $preliminary['application_fingerprint'] ) ) {
			$this->release_lock();
			return self::reconciliation_failure( 'transient_failure' );
		}
		try {
			$fresh_store = $this->resolve_store( $preliminary['blob_store_alias'] );
			if ( ! is_array( $fresh_store ) ) {
				return self::reconciliation_failure( 'not_ready' );
			}
			if ( ! $this->same_resolved_store( $store, $fresh_store ) ) {
				return self::reconciliation_failure( 'conflict' );
			}
			$ready  = $this->schema_ready();
			$tables = $this->tables();
			if ( null !== $ready || null === $tables ) {
				return self::reconciliation_failure( 'not_ready' );
			}
			if ( ! $this->begin() ) {
				return self::reconciliation_failure( 'transient_failure' );
			}
			$current = $this->application_by_ref( $tables, $receipt['application_ref'], true );
			if ( false === $current ) {
				return $this->reconciliation_abort( 'transient_failure' );
			}
			if ( null === $current || $current['actor_id'] !== $authenticated_actor ) {
				return $this->reconciliation_abort( 'not_found' );
			}
			if ( Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB !== $current['strategy']
				|| $receipt['expected_revision'] !== $current['revision']
				|| ! ( ( 2 === $current['revision'] && 'copying' === $current['lifecycle_state'] ) || ( 3 === $current['revision'] && 'blob_ready' === $current['lifecycle_state'] ) )
				|| ! $this->same_store( $current, $fresh_store ) ) {
				return $this->reconciliation_abort( 'conflict' );
			}
			$blob = $this->managed_blob( $tables, $receipt['managed_blob_ref'], $fresh_store, $current['application_fingerprint'] );
			if ( ! is_array( $blob ) ) {
				return $this->reconciliation_abort( 'conflict' === $blob ? 'conflict' : 'transient_failure' );
			}
			$proved = $this->reprove_stored( $tables, $current, $fresh_store, 'absent' );
			if ( true === $proved ) {
				if ( ! $this->commit() ) {
					return $this->reconciliation_abort( 'transient_failure' );
				}
				return self::reconciliation_result( 'resume_required', $this->descriptor( $current ), 'accepted' );
			}
			$reason = 'forbidden' === $proved ? 'forbidden' : ( 'transient' === $proved ? 'transient_failure' : 'conflict' );
			if ( 'known_blob' === $current['recovery_state'] ) {
				if ( $current['reason_code'] !== $reason ) {
					return $this->reconciliation_abort( 'conflict' );
				}
				if ( ! $this->commit() ) {
					return $this->reconciliation_abort( 'transient_failure' );
				}
				return self::reconciliation_result( 'recovery_required', $this->descriptor( $current ), $reason );
			}
			$time = $this->now();
			if ( null === $time || ! $this->cas_recovery_marker( $tables, $current, 'known_blob', $reason, $time ) ) {
				return $this->reconciliation_abort( 'transient_failure' );
			}
			$after = $this->application_by_uuid( $tables, $current['application_uuid'], true );
			if ( ! is_array( $after ) || ! $this->same_recovery_marker( $current, $after, 'known_blob', $reason, $time ) ) {
				return $this->reconciliation_abort( 'transient_failure' );
			}
			if ( ! $this->commit() ) {
				return $this->reconciliation_abort( 'transient_failure' );
			}
			return self::reconciliation_result( 'recovery_required', $this->descriptor( $after ), $reason );
		} catch ( Throwable $e ) {
			return $this->reconciliation_abort( 'transient_failure' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Load the path-free, in-process authority needed by the managed-copy
	 * composer. This deliberately owns a short SQL transaction only; callers
	 * must complete it before source or blob I/O.
	 *
	 * @param array<string,mixed> $command Lifecycle command and expected revision.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function load_copy_authority( array $command, $authenticated_actor ): array {
		$command = Free_Library_Source_Import_Application_Execution_Contract::validate_begin_copy( $command );
		if ( null === $command || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authenticated_actor ) ) {
			return self::copy_authority_failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return self::copy_authority_failure( 'not_ready' );
		}
		$preliminary = $this->application_by_ref( $tables, $command['application_ref'], false );
		if ( false === $preliminary ) {
			return self::copy_authority_failure( 'transient_failure' );
		}
		if ( null === $preliminary || $preliminary['actor_id'] !== $authenticated_actor ) {
			return self::copy_authority_failure( 'not_found' );
		}
		$resolved = $this->blob_registry->resolve( $preliminary['blob_store_alias'] );
		if ( 'accepted' !== ( $resolved['state'] ?? null ) || ! ( $resolved['store'] ?? null ) instanceof Free_Library_Blob_Store ) {
			return self::copy_authority_failure( 'not_ready' );
		}
		$store = $this->resolve_store( $preliminary['blob_store_alias'] );
		if ( ! is_array( $store ) || ! $this->acquire_lock( $preliminary['application_fingerprint'] ) ) {
			$this->release_lock();
			return self::copy_authority_failure( 'transient_failure' );
		}
		try {
			if ( ! $this->begin() ) {
				return self::copy_authority_failure( 'transient_failure' );
			}
			$fresh_resolved = $this->blob_registry->resolve( $preliminary['blob_store_alias'] );
			if ( 'accepted' !== ( $fresh_resolved['state'] ?? null ) || ! ( $fresh_resolved['store'] ?? null ) instanceof Free_Library_Blob_Store || ( $fresh_resolved['alias'] ?? null ) !== $store['alias'] || ( $fresh_resolved['store_kind'] ?? null ) !== $store['store_kind'] || ! is_string( $fresh_resolved['identity_fingerprint'] ?? null ) || ! is_string( $fresh_resolved['store_ref_fingerprint'] ?? null ) || ! hash_equals( $store['identity_fingerprint'], $fresh_resolved['identity_fingerprint'] ) || ! hash_equals( $store['store_ref_fingerprint'], $fresh_resolved['store_ref_fingerprint'] ) ) {
				return self::copy_authority_failure( $this->rollback_reason( 'conflict' ) );
			}
			$current = $this->application_by_ref( $tables, $command['application_ref'], true );
			if ( false === $current ) {
				return self::copy_authority_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			if ( null === $current || $current['actor_id'] !== $authenticated_actor || $command['expected_revision'] !== $current['revision'] || ! in_array( $current['lifecycle_state'], array( 'copying', 'blob_ready', 'applied' ), true ) || ! $this->same_store( $current, $store ) ) {
				return self::copy_authority_failure( $this->rollback_reason( 'conflict' ) );
			}
			$blob = $this->copy_authority_blob( $tables, $current, $store );
			if ( false === $blob ) {
				return self::copy_authority_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			$expect = 'applied' === $current['lifecycle_state'] ? 'present' : 'absent';
			$proved = $this->reprove_stored( $tables, $current, $store, $expect );
			if ( true !== $proved ) {
				if ( is_array( $blob ) ) {
					$reason = 'forbidden' === $proved ? 'forbidden' : ( 'transient' === $proved ? 'transient_failure' : 'conflict' );
					if ( ! $this->commit() ) {
						return self::copy_authority_failure( $this->rollback_reason( 'transient_failure' ) );
					}
					return self::copy_authority_recovery( $this->descriptor( $current ), $fresh_resolved['store'], $blob, $reason );
				}
				return self::copy_authority_failure( $this->rollback_reason( 'forbidden' === $proved ? 'forbidden' : ( 'transient' === $proved ? 'transient_failure' : 'conflict' ) ) );
			}
			$review_row = $this->row( "SELECT review_uuid, scan_ref FROM {$tables['reviews']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $current['review_id'] ) );
			$entry_row  = $this->row( "SELECT entry_fingerprint FROM {$tables['review_entries']} WHERE id = %d AND review_id = %d LIMIT 1 FOR UPDATE", array( $current['review_entry_id'], $current['review_id'] ) );
			if ( ! is_array( $review_row ) || array_keys( $review_row ) !== array( 'review_uuid', 'scan_ref' ) || ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $review_row['review_uuid'] ?? null ) || ! Free_Library_Source_Analysis_Evidence_Contract::valid_scan_ref( $review_row['scan_ref'] ?? null ) || ! is_array( $entry_row ) || array_keys( $entry_row ) !== array( 'entry_fingerprint' ) || ! is_string( $entry_row['entry_fingerprint'] ?? null ) ) {
				return self::copy_authority_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			$review = $this->review_journal->load_for_application(
				array(
					'schema_version'    => 1,
					'review_ref'        => Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review_row['review_uuid'] ),
					'review_revision'   => 1,
					'entry_fingerprint' => $entry_row['entry_fingerprint'],
					'import_strategy'   => $current['strategy'],
				)
			);
			if ( ! Free_Library_Source_Import_Review_Authority_Contract::valid_result( $review ) || 'ok' !== $review['state'] || $review['authority']['review_id'] !== $current['review_id'] || $review['authority']['review_entry_id'] !== $current['review_entry_id'] ) {
				return self::copy_authority_failure( $this->rollback_reason( 'conflict' ) );
			}
			if ( ! $this->commit() ) {
				return self::copy_authority_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			return array(
				'schema_version' => 1,
				'state'          => 'ok',
				'authority'      => array(
					'application'                     => $this->descriptor( $current ),
					'application_fingerprint'         => $current['application_fingerprint'],
					'scan_ref'                        => $review_row['scan_ref'],
					'entry_fingerprint'               => $review['authority']['entry_fingerprint'],
					'source_uuid'                     => $review['authority']['source_uuid'],
					'source_configuration_generation' => $review['authority']['source_configuration_generation'],
					'store'                           => $fresh_resolved['store'],
					'managed_blob_ref'                => $blob,
				),
				'reason_code'    => 'accepted',
			);
		} catch ( Throwable $e ) {
			return self::copy_authority_failure( $this->rollback_reason( 'transient_failure' ) );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Load the exact application authority required by a managed-copy job.
	 *
	 * This is a read-only, lock-scoped database operation. It owns a short
	 * transaction only long enough to reprove the application, its reviewed
	 * source/object/observation evidence, current import policy, configured
	 * managed-copy store identity, and the expected binding state. It never
	 * performs source/blob/provider byte work or advances application state.
	 *
	 * @param array<string,mixed> $request Application lookup request.
	 * @param mixed               $authenticated_actor Explicit authenticated actor candidate.
	 * @return array<string,mixed>
	 */
	public function load_managed_copy_job_authority( array $request, $authenticated_actor ): array {
		$request = Free_Library_Managed_Copy_Job_Contract::validate_authority_request( $request );
		if ( null === $request || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $authenticated_actor ) ) {
			return self::managed_copy_job_failure( 'invalid_request' );
		}

		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return self::managed_copy_job_failure( null !== $ready ? 'not_ready' : 'transient_failure' );
		}

		/*
		 * The preliminary read supplies only the opaque alias and lock key. The
		 * final transaction below locks and reproves the complete current row.
		 */
		$preliminary = $this->application_by_ref( $tables, $request['application_ref'], false );
		if ( false === $preliminary ) {
			return self::managed_copy_job_failure( 'transient_failure' );
		}
		if ( null === $preliminary || $preliminary['actor_id'] !== $authenticated_actor ) {
			return self::managed_copy_job_failure( 'not_found' );
		}
		if ( Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB !== $preliminary['strategy'] ) {
			return self::managed_copy_job_failure( 'conflict' );
		}

		$store = $this->resolve_store( $preliminary['blob_store_alias'] );
		if ( ! is_array( $store ) ) {
			return self::managed_copy_job_failure( 'not_ready' );
		}
		if ( ! $this->acquire_lock( $preliminary['application_fingerprint'] ) ) {
			$this->release_lock();
			return self::managed_copy_job_failure( 'transient_failure' );
		}

		try {
			$fresh_store = $this->resolve_store( $preliminary['blob_store_alias'] );
			if ( ! is_array( $fresh_store ) ) {
				return self::managed_copy_job_failure( 'not_ready' );
			}
			if ( ! $this->same_resolved_store( $store, $fresh_store ) ) {
				return self::managed_copy_job_failure( 'conflict' );
			}

			$ready  = $this->schema_ready();
			$tables = $this->tables();
			if ( null !== $ready || null === $tables || ! $this->begin() ) {
				return self::managed_copy_job_failure( null !== $ready ? 'not_ready' : 'transient_failure' );
			}

			$current = $this->application_by_ref( $tables, $request['application_ref'], true );
			if ( false === $current ) {
				return self::managed_copy_job_failure( 'transient_failure' );
			}
			if ( null === $current || $current['actor_id'] !== $authenticated_actor ) {
				return self::managed_copy_job_failure( 'not_found' );
			}
			if ( Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB !== $current['strategy']
				|| ! in_array( $current['lifecycle_state'], array( 'prepared', 'copying', 'blob_ready', 'applied' ), true )
				|| ! in_array( $current['revision'], array( 1, 2, 3, 4 ), true )
				|| ! $this->same_store( $current, $fresh_store )
			) {
				return self::managed_copy_job_failure( 'conflict' );
			}

			/*
			 * Reconstruct the immutable application intent from locked rows and run
			 * the existing complete review/target/policy/binding proof.
			 */
			$binding_expectation = 'applied' === $current['lifecycle_state'] ? 'present' : 'absent';
			$authority           = $this->reprove_managed_copy_job_authority( $tables, $current, $fresh_store, $binding_expectation );
			if ( ! is_array( $authority ) ) {
				$reason = 'forbidden' === $authority ? 'forbidden' : ( 'not_found' === $authority ? 'not_found' : ( 'conflict' === $authority ? 'conflict' : 'transient_failure' ) );
				return self::managed_copy_job_failure( $reason );
			}

			$result           = array(
				'schema_version'                  => 1,
				'state'                           => 'ok',
				'application'                     => $this->descriptor( $current ),
				'source_id'                       => $authority['review']['source_uuid'],
				'source_configuration_generation' => $authority['review']['source_configuration_generation'],
				'reason_code'                     => 'accepted',
			);
			$validated_result = Free_Library_Managed_Copy_Job_Contract::validate_authority_result( $result );
			if ( null === $validated_result ) {
				return self::managed_copy_job_failure( 'transient_failure' );
			}
			$result = $validated_result;
			if ( ! $this->commit() ) {
				/*
				 * COMMIT ambiguity is infrastructure uncertainty. The descriptor is
				 * never returned as accepted when durable commit is not confirmed.
				 */
				return self::managed_copy_job_failure( $this->rollback_reason( 'transient_failure' ) );
			}
			return $result;
		} catch ( Throwable $exception ) {
			return self::managed_copy_job_failure( $this->rollback_reason( 'transient_failure' ) );
		} finally {
			$this->rollback();
			$this->release_lock();
		}
	}

	/**
	 * Apply one guarded lifecycle transition under the application lock.
	 *
	 * @param string              $operation Requested lifecycle transition.
	 * @param array<string,mixed> $command Lifecycle command and expected revision.
	 * @param mixed               $actor Explicit actor identifier.
	 * @return array<string,mixed>
	 */
	private function execute_transition( string $operation, array $command, $actor ): array {
		if ( ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $actor ) ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}
		$preliminary = $this->application_by_ref( $tables, $command['application_ref'], false );
		if ( false === $preliminary ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( null === $preliminary || $preliminary['actor_id'] !== $actor ) {
			return self::failure( 'not_found' );
		}
		$store = $this->resolve_store( $preliminary['blob_store_alias'] );
		if ( ! is_array( $store ) ) {
			return self::failure( 'not_ready', 'unavailable' );
		}
		if ( ! $this->acquire_lock( $preliminary['application_fingerprint'] ) ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$fresh_store = $this->resolve_store( $preliminary['blob_store_alias'] );
			if ( ! is_array( $fresh_store ) ) {
				return self::failure( 'not_ready', 'unavailable' );
			}
			if ( ! $this->same_resolved_store( $store, $fresh_store ) ) {
				return self::failure( 'conflict', 'conflict' );
			}
			$store  = $fresh_store;
			$ready  = $this->schema_ready();
			$tables = $this->tables();
			if ( null !== $ready || null === $tables || ! $this->begin() ) {
				return $ready ?? self::failure( 'transient_failure', 'unavailable' );
			}
			$current = $this->application_by_ref( $tables, $command['application_ref'], true );
			if ( false === $current ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $current || $current['actor_id'] !== $actor ) {
				return $this->abort( 'not_found' );
			}
			$replay = ( 'begin_copy' === $operation && 1 === $command['expected_revision'] && 'copying' === $current['lifecycle_state'] && 2 === $current['revision'] )
				|| ( 'record_blob_ready' === $operation && 2 === $command['expected_revision'] && 'blob_ready' === $current['lifecycle_state'] && 3 === $current['revision'] )
				|| ( 'finalize_binding' === $operation && 3 === $command['expected_revision'] && 'applied' === $current['lifecycle_state'] && 4 === $current['revision'] );
			if ( $command['expected_revision'] !== $current['revision'] && ! $replay ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( ! $this->same_store( $current, $store ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$expected = 'finalize_binding' === $operation && 'applied' === $current['lifecycle_state'] ? 'present' : 'absent';
			$proved   = $this->reprove_stored( $tables, $current, $store, $expected );
			if ( true !== $proved ) {
				return $this->abort( 'forbidden' === $proved ? 'forbidden' : ( 'transient' === $proved ? 'transient_failure' : 'conflict' ), 'forbidden' === $proved ? 'failed' : ( 'transient' === $proved ? 'unavailable' : 'conflict' ) );
			}
			$time = $this->now();
			if ( null === $time ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( 'begin_copy' === $operation ) {
				if ( $replay ) {
					if ( $this->commit() ) {
						return self::success( $this->descriptor( $current ) );
					}
					if ( $this->rollback_unconfirmed ) {
						return $this->abort( 'rollback_unconfirmed', 'unavailable' );
					}
				}
				if ( 'prepared' !== $current['lifecycle_state'] || 1 !== $current['revision'] || null !== $current['managed_blob_uuid'] || null !== $current['binding_uuid'] ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( ! $this->cas_application( $tables, $current, 'copying', 2, null, null, $time, null, null ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$after = $this->application_by_uuid( $tables, $current['application_uuid'], true );
				if ( ! is_array( $after ) || ! $this->same_transition( $current, $after, 'copying', 2, null, null, $time, null, null ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				if ( ! $this->commit() ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				return self::success( $this->descriptor( $after ) );
			}

			$blob = $this->managed_blob( $tables, $command['managed_blob_ref'], $store, $current['application_fingerprint'] );
			if ( ! is_array( $blob ) ) {
				return $this->abort( 'conflict' === $blob ? 'conflict' : 'transient_failure', 'conflict' === $blob ? 'conflict' : 'unavailable' );
			}
			if ( 'record_blob_ready' === $operation ) {
				if ( $replay && $current['managed_blob_uuid'] === $blob['blob_uuid'] ) {
					if ( $this->commit() ) {
						return self::success( $this->descriptor( $current ) );
					}
					if ( $this->rollback_unconfirmed ) {
						return $this->abort( 'rollback_unconfirmed', 'unavailable' );
					}
				}
				if ( 'copying' !== $current['lifecycle_state'] || 2 !== $current['revision'] || null !== $current['managed_blob_uuid'] || null !== $current['binding_uuid'] ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( ! $this->cas_application( $tables, $current, 'blob_ready', 3, $blob['blob_uuid'], null, $time, $time, null ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$after = $this->application_by_uuid( $tables, $current['application_uuid'], true );
				if ( ! is_array( $after ) || ! $this->same_transition( $current, $after, 'blob_ready', 3, $blob['blob_uuid'], null, $time, $time, null ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				if ( ! $this->commit() ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				return self::success( $this->descriptor( $after ) );
			}

			if ( 'applied' === $current['lifecycle_state'] && 4 === $current['revision'] && $current['managed_blob_uuid'] === $blob['blob_uuid'] && null !== $current['binding_uuid'] ) {
				$binding = $this->bindings( $tables, $current['target_item_id'], $current['target_item_version_id'] );
				if ( is_array( $binding ) && $this->same_applied_binding( $binding, $current, $actor ) ) {
					if ( $this->commit() ) {
						return self::success( $this->descriptor( $current ) );
					}
					if ( $this->rollback_unconfirmed ) {
						return $this->abort( 'rollback_unconfirmed', 'unavailable' );
					}
				}
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( 'blob_ready' !== $current['lifecycle_state'] || 3 !== $current['revision'] || $current['managed_blob_uuid'] !== $blob['blob_uuid'] || null !== $current['binding_uuid'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$binding_uuid = $this->new_uuid();
			if ( null === $binding_uuid ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
				array(
					'schema_version'                  => 1,
					'binding_id'                      => $binding_uuid,
					'binding_revision'                => 1,
					'item_id'                         => $current['target_item_id'],
					'item_version_id'                 => $current['target_item_version_id'],
					'asset_kind'                      => 'managed_blob',
					'source_object_id'                => null,
					'managed_blob_id'                 => $blob['blob_uuid'],
					'source_configuration_generation' => null,
					'state'                           => 'active',
				)
			);
			if ( ! is_array( $binding ) || ! $this->insert_binding( $tables, $binding, $actor, $time ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$stored_binding = $this->bindings( $tables, $current['target_item_id'], $current['target_item_version_id'] );
			if ( ! is_array( $stored_binding ) || ! $this->same_materialized_binding( $stored_binding, $binding, $actor, $time ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->cas_application( $tables, $current, 'applied', 4, $blob['blob_uuid'], $binding_uuid, $time, $current['blob_ready_at'], $time ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$after = $this->application_by_uuid( $tables, $current['application_uuid'], true );
			if ( ! is_array( $after ) || ! $this->same_transition( $current, $after, 'applied', 4, $blob['blob_uuid'], $binding_uuid, $time, $current['blob_ready_at'], $time ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->commit() ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			return self::success( $this->descriptor( $after ) );
		} catch ( Throwable $e ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Reprove an application before returning its finite descriptor.
	 *
	 * @param array<string,mixed> $request Read request.
	 * @param mixed               $actor Authenticated actor.
	 * @param bool                $resume Whether this read is a resumed application inspection.
	 * @return array<string,mixed>
	 */
	private function read( array $request, $actor, bool $resume ): array {
		$request = $resume ? Free_Library_Source_Import_Application_Journal_Contract::validate_resume_request( $request ) : Free_Library_Source_Import_Application_Journal_Contract::validate_inspect_request( $request );
		if ( null === $request || ! Free_Library_Source_Import_Application_Journal_Contract::valid_positive_int( $actor ) ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}

		/*
		 * This untrusted preliminary lookup is deliberately autocommit-only. It
		 * supplies the opaque alias for a descriptor probe; the final transaction
		 * re-locks and reproves the whole row, so it grants no authority itself.
		 */
		$stored = $this->application_by_ref( $tables, $request['application_ref'], false );
		if ( false === $stored ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( null === $stored ) {
			return self::failure( 'not_found' );
		}
		if ( $stored['actor_id'] !== $actor ) {
			return self::failure( 'not_found' );
		}
		if ( $resume && $request['expected_revision'] !== $stored['revision'] ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$store = $this->resolve_store( $stored['blob_store_alias'] );
		if ( ! is_array( $store ) ) {
			return self::failure( 'not_ready', 'unavailable' );
		}
		if ( ! $this->acquire_lock( $stored['application_fingerprint'] ) ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$fresh_store = $this->resolve_store( $stored['blob_store_alias'] );
		if ( ! is_array( $fresh_store ) ) {
			$this->release_lock();
			return self::failure( 'not_ready', 'unavailable' );
		}
		if ( ! $this->same_resolved_store( $store, $fresh_store ) ) {
			$this->release_lock();
			return self::failure( 'conflict', 'conflict' );
		}
		$store = $fresh_store;

		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->begin() ) {
			$this->release_lock();
			return $ready ?? self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$current = $this->application_by_ref( $tables, $request['application_ref'], true );
			if ( false === $current ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			if ( null === $current ) {
				return self::failure( 'not_found' );
			}
			if ( $current['actor_id'] !== $actor ) {
				return self::failure( 'not_found' );
			}
			if ( ! $this->same_store( $current, $store ) ) {
				return self::failure( 'conflict', 'conflict' );
			}
			$binding_expectation = 'applied' === $current['lifecycle_state'] ? 'present' : 'absent';
			$proved              = $this->reprove_stored( $tables, $current, $store, $binding_expectation );
			if ( true !== $proved ) {
				return self::failure( 'forbidden' === $proved ? 'forbidden' : ( 'transient' === $proved ? 'transient_failure' : 'conflict' ), 'forbidden' === $proved ? 'failed' : ( 'transient' === $proved ? 'unavailable' : 'conflict' ) );
			}
			if ( $resume && $request['expected_revision'] !== $current['revision'] ) {
				return self::failure( 'conflict', 'conflict' );
			}
			return self::success( $this->descriptor( $current ) );
		} catch ( Throwable $e ) {
			return self::failure( 'transient_failure', 'unavailable' );
		} finally {
			$this->rollback();
			$this->release_lock();
		}
	}

	/**
	 * Lock and reprove review, target, policy and managed-store authority.
	 *
	 * @param array<string,string> $tables Table map.
	 * @param array<string,mixed>  $intent Application intent.
	 * @param array<string,mixed>  $store Resolved store identity.
	 * @param string               $binding_expectation Whether the canonical binding must be present or absent.
	 * @return array<string,mixed>|string
	 */
	private function reprove_authority( array $tables, array $intent, array $store, string $binding_expectation = 'absent' ) {
		$review = $this->review_journal->load_for_application(
			array(
				'schema_version'    => 1,
				'review_ref'        => $intent['review_ref'],
				'review_revision'   => 1,
				'entry_fingerprint' => $intent['entry_fingerprint'],
				'import_strategy'   => $intent['strategy'],
			)
		);
		if ( ! Free_Library_Source_Import_Review_Authority_Contract::valid_result( $review ) || 'ok' !== $review['state'] ) {
			return 'not_found' === ( $review['reason_code'] ?? null ) ? 'not_found' : ( 'conflict' === ( $review['reason_code'] ?? null ) ? 'conflict' : 'transient' );
		}
		$target = $this->target( $tables, $intent['target_item_id'], $intent['target_item_version_id'] );
		if ( false === $target ) {
			return 'transient';
		}
		if ( null === $target ) {
			return 'not_found';
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $target['item'] );
		$kind       = $projection['kind'];
		if ( ! in_array( $kind, array( 'standalone', 'linked' ), true ) ) {
			return 'forbidden';
		}
		$decision = call_user_func(
			$this->policy,
			$intent['actor'],
			array(
				'item_id'         => $target['item']['id'],
				'item_version_id' => $target['version']['id'],
				'projection_kind' => $kind,
			)
		);
		if ( ! is_array( $decision ) || ! Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ) ) {
			return 'transient';
		}
		if ( $decision['principal']['user_id'] !== $intent['actor'] || $decision['subject']['item_id'] !== $target['item']['id'] || $decision['subject']['item_version_id'] !== $target['version']['id'] || $decision['factors']['projection_kind'] !== $kind ) {
			return 'transient';
		}
		if ( ! $decision['allowed'] ) {
			return 'forbidden';
		}
		$binding = $this->bindings( $tables, $target['item']['id'], $target['version']['id'] );
		if ( false === $binding ) {
			return 'transient';
		}
		if ( ! in_array( $binding_expectation, array( 'absent', 'present' ), true ) ) {
			return 'transient';
		}
		if ( 'absent' === $binding_expectation && null !== $binding ) {
			return is_array( $binding ) ? 'conflict' : 'transient';
		}
		if ( 'present' === $binding_expectation && ! is_array( $binding ) ) {
			return null === $binding ? 'conflict' : 'transient';
		}
		return array(
			'review'          => $review['authority'],
			'target'          => $target,
			'projection_kind' => $kind,
			'binding'         => $binding,
		);
	}

	/**
	 * Reprove a direct application from the reviewed direct-probe seam. This
	 * class intentionally does not query source/configuration/object relations
	 * itself: that relation, including the locator, belongs to the review seam.
	 *
	 * @param array<string,string>     $tables Validated journal table map.
	 * @param array<string,mixed>      $intent Validated application intent.
	 * @param array<string,mixed>|null $admission Current direct-source admission result.
	 * @param string                   $binding_expectation Whether the canonical binding must be present or absent.
	 * @return array<string,mixed>|string
	 */
	private function reprove_direct_authority( array $tables, array $intent, $admission, string $binding_expectation = 'absent' ) {
		$review = $this->review_journal->load_direct_probe_authority(
			array(
				'schema_version'    => 1,
				'review_ref'        => $intent['review_ref'],
				'review_revision'   => 1,
				'entry_fingerprint' => $intent['entry_fingerprint'],
				'import_strategy'   => Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT,
			)
		);
		if ( ! Free_Library_Source_Import_Direct_Probe_Authority_Contract::valid_result( $review ) || 'ok' !== $review['state'] ) {
			return 'not_found' === ( $review['reason_code'] ?? null ) ? 'not_found' : ( 'conflict' === ( $review['reason_code'] ?? null ) ? 'conflict' : ( 'invalid_request' === ( $review['reason_code'] ?? null ) ? 'conflict' : 'transient' ) );
		}
		if ( null !== $admission ) {
			$admission = Free_Library_Direct_Source_Admission_Contract::validate_complete_admission( $admission );
			if ( ! is_array( $admission ) || $admission['source_uuid'] !== $review['authority']['source_uuid'] || $admission['source_configuration_generation'] !== $review['authority']['source_configuration_generation'] || Free_Library_Direct_Source_Admission_Contract::SOURCE_TYPE !== $admission['source_type'] ) {
				return 'conflict';
			}
		}
		$target = $this->target( $tables, $intent['target_item_id'], $intent['target_item_version_id'] );
		if ( false === $target ) {
			return 'transient';
		}
		if ( null === $target ) {
			return 'not_found';
		}
		$projection = Free_Library_LMS_Projection_Classifier::classify( $target['item'] );
		$kind       = $projection['kind'];
		if ( ! in_array( $kind, array( 'standalone', 'linked' ), true ) ) {
			return 'forbidden';
		}
		$decision = call_user_func(
			$this->policy,
			$intent['actor'],
			array(
				'item_id'         => $target['item']['id'],
				'item_version_id' => $target['version']['id'],
				'projection_kind' => $kind,
			)
		);
		if ( ! is_array( $decision ) || ! Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ) || $decision['principal']['user_id'] !== $intent['actor'] || $decision['subject']['item_id'] !== $target['item']['id'] || $decision['subject']['item_version_id'] !== $target['version']['id'] || $decision['factors']['projection_kind'] !== $kind ) {
			return 'transient';
		}
		if ( ! $decision['allowed'] ) {
			return 'forbidden';
		}
		$binding = $this->bindings( $tables, $target['item']['id'], $target['version']['id'] );
		if ( false === $binding || ! in_array( $binding_expectation, array( 'absent', 'present' ), true ) ) {
			return 'transient';
		}
		if ( 'absent' === $binding_expectation && null !== $binding ) {
			return is_array( $binding ) ? 'conflict' : 'transient';
		}
		if ( 'present' === $binding_expectation && ! is_array( $binding ) ) {
			return null === $binding ? 'conflict' : 'transient';
		}
		return array(
			'review'          => $review['authority'],
			'target'          => $target,
			'projection_kind' => $kind,
			'binding'         => $binding,
		);
	}

	/**
	 * Reconstruct and reprove a stored direct application from locked review rows.
	 *
	 * @param array<string,string>     $tables Validated journal table map.
	 * @param array<string,mixed>      $row Stored application row.
	 * @param string                   $binding_expectation Whether the canonical binding must be present or absent.
	 * @param array<string,mixed>|null $admission Current direct-source admission result.
	 * @return array<string,mixed>|string
	 */
	private function reprove_direct_stored_authority( array $tables, array $row, string $binding_expectation, $admission = null ) {
		if ( Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT !== $row['strategy'] || null !== $row['blob_store_alias'] || null !== $row['store_kind'] || null !== $row['store_identity_fingerprint'] ) {
			return 'conflict';
		}
		$review = $this->row( "SELECT id, review_uuid FROM {$tables['reviews']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $row['review_id'] ) );
		$entry  = $this->row( "SELECT id, review_id, entry_fingerprint, disposition, import_strategy FROM {$tables['review_entries']} WHERE id = %d AND review_id = %d LIMIT 1 FOR UPDATE", array( $row['review_entry_id'], $row['review_id'] ) );
		if ( false === $review || false === $entry ) {
			return 'transient';
		}
		if ( ! is_array( $review ) || array_keys( $review ) !== array( 'id', 'review_uuid' ) || $this->positive( $review['id'] ) !== $row['review_id'] || ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $review['review_uuid'] ) || ! is_array( $entry ) || array_keys( $entry ) !== array( 'id', 'review_id', 'entry_fingerprint', 'disposition', 'import_strategy' ) || $this->positive( $entry['id'] ) !== $row['review_entry_id'] || $this->positive( $entry['review_id'] ) !== $row['review_id'] || ! is_string( $entry['entry_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $entry['entry_fingerprint'] ) || 'eligible_for_import' !== $entry['disposition'] || Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT !== $entry['import_strategy'] ) {
			return 'conflict';
		}
		$intent = array(
			'schema_version'         => 1,
			'review_ref'             => Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review['review_uuid'] ),
			'review_revision'        => 1,
			'entry_fingerprint'      => $entry['entry_fingerprint'],
			'target_item_id'         => $row['target_item_id'],
			'target_item_version_id' => $row['target_item_version_id'],
			'strategy'               => Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT,
			'blob_store_alias'       => null,
			'actor'                  => $row['actor_id'],
		);
		if ( null === Free_Library_Source_Import_Application_Contract::validate_intent( $intent ) || ! is_string( Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent ) ) || ! hash_equals( $row['application_fingerprint'], Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent ) ) ) {
			return 'conflict';
		}
		$authority = $this->reprove_direct_authority( $tables, $intent, $admission, $binding_expectation );
		if ( ! is_array( $authority ) ) {
			return $authority;
		}
		return $row['review_id'] === $authority['review']['review_id'] && $row['review_entry_id'] === $authority['review']['review_entry_id'] ? $authority : 'conflict';
	}

	/**
	 * Map direct-authority outcomes to finite failure reasons.
	 *
	 * @param mixed $authority Current reproof result.
	 * @return string
	 */
	private function direct_authority_reason( $authority ): string {
		return 'forbidden' === $authority ? 'forbidden' : ( 'not_found' === $authority ? 'not_found' : ( 'conflict' === $authority ? 'conflict' : 'transient_failure' ) );
	}
	/**
	 * Map direct-authority outcomes to lifecycle result states.
	 *
	 * @param mixed $authority Current reproof result.
	 * @return string
	 */
	private function direct_authority_state( $authority ): string {
		return 'forbidden' === $authority ? 'failed' : ( 'conflict' === $authority ? 'conflict' : 'unavailable' );
	}
	/**
	 * Reconstruct and reprove a managed application from its stored row.
	 *
	 * @param array<string,string> $tables Table map.
	 * @param array<string,mixed>  $row Stored application row.
	 * @param array<string,mixed>  $store Resolved store identity.
	 * @param string               $binding_expectation Whether the canonical binding must be present or absent.
	 * @return bool|string
	 */
	private function reprove_stored( array $tables, array $row, array $store, string $binding_expectation = 'absent' ) {
		if ( ! $this->same_store( $row, $store ) ) {
			return 'conflict';
		}
		$review = $this->row( "SELECT id, review_uuid FROM {$tables['reviews']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $row['review_id'] ) );
		$entry  = $this->row( "SELECT id, review_id, entry_fingerprint, disposition, import_strategy FROM {$tables['review_entries']} WHERE id = %d AND review_id = %d LIMIT 1 FOR UPDATE", array( $row['review_entry_id'], $row['review_id'] ) );
		if ( false === $review || false === $entry ) {
			return 'transient';
		}
		if ( ! is_array( $review ) || array_keys( $review ) !== array( 'id', 'review_uuid' ) || $this->positive( $review['id'] ) !== $row['review_id'] || ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $review['review_uuid'] ) || ! is_array( $entry ) || array_keys( $entry ) !== array( 'id', 'review_id', 'entry_fingerprint', 'disposition', 'import_strategy' ) || $this->positive( $entry['id'] ) !== $row['review_entry_id'] || $this->positive( $entry['review_id'] ) !== $row['review_id'] || ! is_string( $entry['entry_fingerprint'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $entry['entry_fingerprint'] ) || 'eligible_for_import' !== $entry['disposition'] || $row['strategy'] !== $entry['import_strategy'] ) {
			return 'conflict';
		}
		$intent = array(
			'schema_version'         => 1,
			'review_ref'             => Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review['review_uuid'] ),
			'review_revision'        => 1,
			'entry_fingerprint'      => $entry['entry_fingerprint'],
			'target_item_id'         => $row['target_item_id'],
			'target_item_version_id' => $row['target_item_version_id'],
			'strategy'               => $row['strategy'],
			'blob_store_alias'       => $row['blob_store_alias'],
			'actor'                  => $row['actor_id'],
		);
		if ( null === Free_Library_Source_Import_Application_Contract::validate_intent( $intent ) ) {
			return 'transient';
		}
		$fingerprint = Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent );
		if ( ! is_string( $fingerprint ) || ! hash_equals( $row['application_fingerprint'], $fingerprint ) ) {
			return 'conflict';
		}
		$authority = $this->reprove_authority( $tables, $intent, $store, $binding_expectation );
		if ( ! is_array( $authority ) ) {
			return 'forbidden' === $authority ? 'forbidden' : ( 'transient' === $authority ? 'transient' : 'conflict' );
		}
		if ( $row['review_id'] !== $authority['review']['review_id'] || $row['review_entry_id'] !== $authority['review']['review_entry_id'] ) {
			return false;
		}
		if ( 'present' === $binding_expectation ) {
			return is_array( $authority['binding'] ) && $this->same_applied_binding( $authority['binding'], $row, $row['actor_id'] );
		}
		return true;
	}

	/**
	 * Reprove one stored managed-copy application and return its complete
	 * in-process review authority. The returned value never leaves this class;
	 * the public job result projects only the source UUID and generation.
	 *
	 * @param array<string,string> $tables Validated journal table map.
	 * @param array<string,mixed>  $row Stored application row.
	 * @param array<string,mixed>  $store Resolved managed-store identity.
	 * @param string               $binding_expectation Whether the canonical binding must be present or absent.
	 * @return array<string,mixed>|string
	 */
	private function reprove_managed_copy_job_authority( array $tables, array $row, array $store, string $binding_expectation ) {
		if ( Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB !== $row['strategy'] || ! $this->same_store( $row, $store ) ) {
			return 'conflict';
		}

		$review = $this->row( "SELECT id, review_uuid FROM {$tables['reviews']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $row['review_id'] ) );
		$entry  = $this->row( "SELECT id, review_id, entry_fingerprint, disposition, import_strategy FROM {$tables['review_entries']} WHERE id = %d AND review_id = %d LIMIT 1 FOR UPDATE", array( $row['review_entry_id'], $row['review_id'] ) );
		if ( false === $review || false === $entry ) {
			return 'transient';
		}
		if ( ! is_array( $review ) || array_keys( $review ) !== array( 'id', 'review_uuid' ) || $this->positive( $review['id'] ) !== $row['review_id'] || ! Free_Library_Source_Import_Review_Journal_Contract::valid_uuid( $review['review_uuid'] ) || ! is_array( $entry ) || array_keys( $entry ) !== array( 'id', 'review_id', 'entry_fingerprint', 'disposition', 'import_strategy' ) || $this->positive( $entry['id'] ) !== $row['review_entry_id'] || $this->positive( $entry['review_id'] ) !== $row['review_id'] || ! is_string( $entry['entry_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $entry['entry_fingerprint'] ) || 'eligible_for_import' !== $entry['disposition'] || Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB !== $entry['import_strategy'] ) {
			return 'conflict';
		}

		$intent           = array(
			'schema_version'         => 1,
			'review_ref'             => Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( $review['review_uuid'] ),
			'review_revision'        => 1,
			'entry_fingerprint'      => $entry['entry_fingerprint'],
			'target_item_id'         => $row['target_item_id'],
			'target_item_version_id' => $row['target_item_version_id'],
			'strategy'               => Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB,
			'blob_store_alias'       => $row['blob_store_alias'],
			'actor'                  => $row['actor_id'],
		);
		$validated_intent = Free_Library_Source_Import_Application_Contract::validate_intent( $intent );
		$fingerprint      = is_array( $validated_intent ) ? Free_Library_Source_Import_Application_Contract::intent_fingerprint( $validated_intent ) : null;
		if ( ! is_array( $validated_intent ) || ! is_string( $fingerprint ) || ! hash_equals( $row['application_fingerprint'], $fingerprint ) ) {
			return 'conflict';
		}

		$authority = $this->reprove_authority( $tables, $validated_intent, $store, $binding_expectation );
		if ( ! is_array( $authority ) ) {
			return $authority;
		}
		if ( $row['review_id'] !== $authority['review']['review_id'] || $row['review_entry_id'] !== $authority['review']['review_entry_id'] ) {
			return 'conflict';
		}
		if ( 'present' === $binding_expectation && ( ! is_array( $authority['binding'] ) || ! $this->same_applied_binding( $authority['binding'], $row, $row['actor_id'] ) ) ) {
			return 'conflict';
		}
		return $authority;
	}

	/**
	 * Project an accepted local store identity from the injected registry.
	 *
	 * @param mixed $alias Store alias.
	 * @return array<string,mixed>|null
	 */
	private function resolve_store( $alias ): ?array {
		$resolved = $this->blob_registry->resolve( $alias );
		return 'accepted' === ( $resolved['state'] ?? null ) && ( $resolved['alias'] ?? null ) === $alias && Free_Library_Blob_Store_Registry::STORE_KIND_LOCAL === ( $resolved['store_kind'] ?? null ) && is_string( $resolved['identity_fingerprint'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $resolved['identity_fingerprint'] ) && is_string( $resolved['store_ref_fingerprint'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $resolved['store_ref_fingerprint'] ) ? array(
			'alias'                 => $resolved['alias'],
			'store_kind'            => $resolved['store_kind'],
			'identity_fingerprint'  => $resolved['identity_fingerprint'],
			'store_ref_fingerprint' => $resolved['store_ref_fingerprint'],
		) : null;
	}
	/**
	 * Build and validate the journal table identifiers.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		$t = array(
			'applications'   => $this->prefix . 'source_import_application',
			'bindings'       => $this->prefix . 'catalogue_asset_bindings',
			'managed_blobs'  => $this->prefix . 'managed_blobs',
			'reviews'        => $this->prefix . 'source_import_reviews',
			'review_entries' => $this->prefix . 'source_import_entries',
			'items'          => $this->prefix . 'items',
			'versions'       => $this->prefix . 'item_versions',
		);
		foreach ( $t as $v ) {
			if ( strlen( $v ) > 64 || ! preg_match( '/^[A-Za-z0-9_]+$/D', $v ) ) {
				return null;
			}
		}
		return $t;
	}
	/**
	 * Require the exact clean source-schema verification result.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$r = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $e ) {
			$r = null;
		}
		return is_array( $r ) && true === ( $r['verified'] ?? null ) && 'verify' === ( $r['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $r['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $r['target_schema_version'] ?? null ) && 'verified' === ( $r['status'] ?? null ) && 'verified' === ( $r['phase_state'] ?? null ) && 'ready' === ( $r['schema_state'] ?? null ) && 'valid' === ( $r['marker_state'] ?? null ) && 'ready' === ( $r['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $r['marker_schema_version'] ?? null ) && array() === ( $r['writes']['tables'] ?? null ) && array() === ( $r['writes']['options'] ?? null ) && array() === ( $r['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}
	/**
	 * Lock and validate the target item and working version.
	 *
	 * @param array<string,string> $t Table map.
	 * @param int                  $item Target item identifier.
	 * @param int                  $version Target working-version identifier.
	 * @return array<string,mixed>|null|false
	 */
	private function target( array $t, int $item, int $version ) {
		$sql = "SELECT i.id AS item_id, i.lms_mode, i.extra_data, v.id AS version_id, v.item_id AS version_item_id FROM {$t['items']} i INNER JOIN {$t['versions']} v ON v.item_id = i.id WHERE i.id = %d AND v.id = %d LIMIT 1 FOR UPDATE";
		$r   = $this->row( $sql, array( $item, $version ) );
		if ( false === $r || null === $r ) {
			return $r;
		}
		if ( array_keys( $r ) !== array( 'item_id', 'lms_mode', 'extra_data', 'version_id', 'version_item_id' ) || $this->positive( $r['item_id'] ) !== $item || $this->positive( $r['version_id'] ) !== $version || $this->positive( $r['version_item_id'] ) !== $item ) {
			return false;
		}
		return array(
			'item'    => array(
				'id'         => $item,
				'lms_mode'   => $r['lms_mode'],
				'extra_data' => $r['extra_data'],
			),
			'version' => array(
				'id'      => $version,
				'item_id' => $item,
			),
		);
	}
	/**
	 * Lock the target binding rows and validate their finite representation.
	 *
	 * @param array<string,string> $t Table map.
	 * @param int                  $item Target item identifier.
	 * @param int                  $version Target working-version identifier.
	 * @return array<string,mixed>|null|false|string
	 */
	private function bindings( array $t, int $item, int $version ) {
		$rows = $this->rows( "SELECT id, binding_uuid, item_id, item_version_id, asset_kind, source_object_uuid, managed_blob_uuid, source_configuration_generation, binding_revision, binding_fingerprint, state, created_by, updated_by, created_at, updated_at FROM {$t['bindings']} WHERE item_version_id = %d ORDER BY id ASC LIMIT 2 FOR UPDATE", array( $version ) );
		if ( false === $rows ) {
			return false;
		}
		if ( 0 === count( $rows ) ) {
			return null;
		}
		if ( 1 !== count( $rows ) ) {
			return 'malformed';
		}

		$r             = $rows[0];
		$keys          = array( 'id', 'binding_uuid', 'item_id', 'item_version_id', 'asset_kind', 'source_object_uuid', 'managed_blob_uuid', 'source_configuration_generation', 'binding_revision', 'binding_fingerprint', 'state', 'created_by', 'updated_by', 'created_at', 'updated_at' );
		$source_object = null !== ( $r['source_object_uuid'] ?? null );
		$managed_blob  = null !== ( $r['managed_blob_uuid'] ?? null );
		if ( ! is_array( $r )
			|| array_keys( $r ) !== $keys
			|| null === $this->positive( $r['id'] ?? null )
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['binding_uuid'] ?? null )
			|| $this->positive( $r['item_id'] ?? null ) !== $item
			|| $this->positive( $r['item_version_id'] ?? null ) !== $version
			|| null === $this->positive( $r['binding_revision'] ?? null )
			|| ! is_string( $r['binding_fingerprint'] ?? null )
			|| 1 !== preg_match( '/^[a-f0-9]{64}$/D', $r['binding_fingerprint'] )
			|| ! in_array( $r['asset_kind'] ?? null, array( 'source_object', 'managed_blob' ), true )
			|| ( 'source_object' === $r['asset_kind'] && ( ! $source_object || $managed_blob ) )
			|| ( 'managed_blob' === $r['asset_kind'] && ( $source_object || ! $managed_blob ) )
			|| ( $source_object && ! Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['source_object_uuid'] ) )
			|| ( $managed_blob && ! Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['managed_blob_uuid'] ) )
			|| ( $source_object && null === $this->positive( $r['source_configuration_generation'] ?? null ) )
			|| ( ! $source_object && null !== ( $r['source_configuration_generation'] ?? null ) )
			|| 'active' !== ( $r['state'] ?? null )
			|| ( null !== ( $r['created_by'] ?? null ) && null === $this->positive( $r['created_by'] ) )
			|| ( null !== ( $r['updated_by'] ?? null ) && null === $this->positive( $r['updated_by'] ) )
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['created_at'] ?? null )
			|| ! Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['updated_at'] ?? null ) ) {
			return 'malformed';
		}
		foreach ( array( 'id', 'item_id', 'item_version_id', 'source_configuration_generation', 'binding_revision', 'created_by', 'updated_by' ) as $integer_key ) {
			if ( null !== $r[ $integer_key ] ) {
				$r[ $integer_key ] = (int) $r[ $integer_key ];
			}
		}
		return $r;
	}
	/**
	 * Read an application by its intent fingerprint with optional row locking.
	 *
	 * @param array<string,string> $t Table map.
	 * @param string               $f Application intent fingerprint.
	 * @param bool                 $lock Whether to lock the selected row.
	 * @return array<string,mixed>|null|false
	 */
	private function application_by_fingerprint( array $t, string $f, bool $lock ) {
		return $this->normalize_application( $this->row( "SELECT id, application_uuid, application_fingerprint, review_id, review_entry_id, target_item_id, target_item_version_id, actor_id, strategy, blob_store_alias, store_kind, store_identity_fingerprint, lifecycle_state, revision, managed_blob_uuid, binding_uuid, recovery_state, reason_code, created_at, updated_at, prepared_at, blob_ready_at, applied_at FROM {$t['applications']} WHERE application_fingerprint = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $f ) ) );
	}
	/**
	 * Read an application by UUID with optional row locking.
	 *
	 * @param array<string,string> $t Table map.
	 * @param string               $u Application UUID.
	 * @param bool                 $lock Whether to lock the selected row.
	 * @return array<string,mixed>|null|false
	 */
	private function application_by_uuid( array $t, string $u, bool $lock ) {
		return $this->normalize_application( $this->row( "SELECT id, application_uuid, application_fingerprint, review_id, review_entry_id, target_item_id, target_item_version_id, actor_id, strategy, blob_store_alias, store_kind, store_identity_fingerprint, lifecycle_state, revision, managed_blob_uuid, binding_uuid, recovery_state, reason_code, created_at, updated_at, prepared_at, blob_ready_at, applied_at FROM {$t['applications']} WHERE application_uuid = %s LIMIT 1" . ( $lock ? ' FOR UPDATE' : '' ), array( $u ) ) );
	}
	/**
	 * Resolve an opaque application reference before reading its row.
	 *
	 * @param array<string,string> $t Table map.
	 * @param string               $ref Opaque application reference.
	 * @param bool                 $lock Whether to lock the selected row.
	 * @return array<string,mixed>|null|false
	 */
	private function application_by_ref( array $t, string $ref, bool $lock ) {
		$u = Free_Library_Source_Import_Application_Journal_Contract::uuid_from_ref( $ref );
		return null === $u ? false : $this->application_by_uuid( $t, $u, $lock );
	}
	/**
	 * Validate database application fields and normalize canonical integer cells.
	 *
	 * @param mixed $r Raw application row.
	 * @return array<string,mixed>|null|false
	 */
	private function normalize_application( $r ) {
		if ( null === $r || false === $r ) {
			return $r;
		}
		$keys = array( 'id', 'application_uuid', 'application_fingerprint', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'strategy', 'blob_store_alias', 'store_kind', 'store_identity_fingerprint', 'lifecycle_state', 'revision', 'managed_blob_uuid', 'binding_uuid', 'recovery_state', 'reason_code', 'created_at', 'updated_at', 'prepared_at', 'blob_ready_at', 'applied_at' );
		if ( ! is_array( $r ) || array_keys( $r ) !== $keys || null === $this->positive( $r['id'] ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['application_uuid'] ) || ! is_string( $r['application_fingerprint'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $r['application_fingerprint'] ) || null === $this->positive( $r['review_id'] ) || null === $this->positive( $r['review_entry_id'] ) || null === $this->positive( $r['target_item_id'] ) || null === $this->positive( $r['target_item_version_id'] ) || null === $this->positive( $r['actor_id'] ) || ! in_array( $r['strategy'], array( Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB, Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT ), true ) || null === $this->positive( $r['revision'] ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['created_at'] ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['updated_at'] ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['prepared_at'] ) ) {
			return false;
		}

		/*
		 * WPDB returns integer database columns as decimal strings. Normalize the
		 * already-validated bounded values before exact replay/readback compares so
		 * real MySQL and MariaDB rows have the same canonical in-process shape as a
		 * newly derived application command.
		 */
		foreach ( array( 'id', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'revision' ) as $integer_key ) {
			$r[ $integer_key ] = (int) $r[ $integer_key ];
		}
		$known_blob = 'known_blob' === $r['recovery_state'] && in_array( $r['reason_code'], array( 'forbidden', 'conflict', 'transient_failure' ), true );
		if ( ! ( ( 'none' === $r['recovery_state'] && null === $r['reason_code'] ) || $known_blob ) ) {
			return false;
		}
		if ( Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT === $r['strategy'] ) {
			if ( $known_blob ) {
				return false;
			}
			if ( null !== $r['blob_store_alias'] || null !== $r['store_kind'] || null !== $r['store_identity_fingerprint'] || null !== $r['managed_blob_uuid'] ) {
				return false;
			}
			if ( 'prepared' === $r['lifecycle_state'] ) {
				return 1 === $r['revision'] && null === $r['binding_uuid'] && $r['created_at'] === $r['updated_at'] && $r['created_at'] === $r['prepared_at'] && null === $r['blob_ready_at'] && null === $r['applied_at'] ? $r : false;
			}
			return 'applied' === $r['lifecycle_state'] && 2 === $r['revision'] && Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['binding_uuid'] ) && null === $r['blob_ready_at'] && Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['applied_at'] ) && $r['updated_at'] === $r['applied_at'] ? $r : false;
		}
		if ( ! is_string( $r['blob_store_alias'] ) || ! is_string( $r['store_kind'] ) || Free_Library_Blob_Store_Registry::STORE_KIND_LOCAL !== $r['store_kind'] || ! is_string( $r['store_identity_fingerprint'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $r['store_identity_fingerprint'] ) ) {
			return false;
		}
		if ( 'prepared' === $r['lifecycle_state'] ) {
			return ! $known_blob && 1 === $r['revision'] && null === $r['managed_blob_uuid'] && null === $r['binding_uuid'] && $r['created_at'] === $r['updated_at'] && $r['created_at'] === $r['prepared_at'] && null === $r['blob_ready_at'] && null === $r['applied_at'] ? $r : false;
		}
		if ( 'copying' === $r['lifecycle_state'] ) {
			return 2 === $r['revision'] && null === $r['managed_blob_uuid'] && null === $r['binding_uuid'] && $r['created_at'] === $r['prepared_at'] && null === $r['blob_ready_at'] && null === $r['applied_at'] ? $r : false;
		}
		if ( 'blob_ready' === $r['lifecycle_state'] ) {
			return 3 === $r['revision'] && Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['managed_blob_uuid'] ) && null === $r['binding_uuid'] && Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['blob_ready_at'] ) && ( ( $known_blob && $r['updated_at'] >= $r['blob_ready_at'] ) || ( ! $known_blob && $r['updated_at'] === $r['blob_ready_at'] ) ) && null === $r['applied_at'] ? $r : false;
		}
		if ( 'applied' === $r['lifecycle_state'] ) {
			return ! $known_blob && 4 === $r['revision'] && Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['managed_blob_uuid'] ) && Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $r['binding_uuid'] ) && Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['blob_ready_at'] ) && Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $r['applied_at'] ) && $r['updated_at'] === $r['applied_at'] ? $r : false;
		}
		return false;
	}
	/**
	 * Build the prepared managed-application database row.
	 *
	 * @param string              $uuid Application UUID.
	 * @param string              $fingerprint Application intent fingerprint.
	 * @param array<string,mixed> $intent Application intent.
	 * @param array<string,mixed> $authority Reproved authority.
	 * @param array<string,mixed> $store Resolved store identity.
	 * @param string              $time UTC transition timestamp.
	 * @return array<string,mixed>
	 */
	private function application_row( string $uuid, string $fingerprint, array $intent, array $authority, array $store, string $time ): array {
		return array(
			'application_uuid'           => $uuid,
			'application_fingerprint'    => $fingerprint,
			'review_id'                  => $authority['review']['review_id'],
			'review_entry_id'            => $authority['review']['review_entry_id'],
			'target_item_id'             => $intent['target_item_id'],
			'target_item_version_id'     => $intent['target_item_version_id'],
			'actor_id'                   => $intent['actor'],
			'strategy'                   => $intent['strategy'],
			'blob_store_alias'           => $store['alias'],
			'store_kind'                 => $store['store_kind'],
			'store_identity_fingerprint' => $store['identity_fingerprint'],
			'lifecycle_state'            => 'prepared',
			'revision'                   => 1,
			'managed_blob_uuid'          => null,
			'binding_uuid'               => null,
			'recovery_state'             => 'none',
			'reason_code'                => null,
			'created_at'                 => $time,
			'updated_at'                 => $time,
			'prepared_at'                => $time,
			'blob_ready_at'              => null,
			'applied_at'                 => null,
		);
	}

	/**
	 * Build the prepared direct-application database row.
	 *
	 * @param string              $uuid Application UUID.
	 * @param string              $fingerprint Application intent fingerprint.
	 * @param array<string,mixed> $intent Validated direct application intent.
	 * @param array<string,mixed> $authority Reproved application authority.
	 * @param string              $time UTC transition timestamp.
	 * @return array<string,mixed>
	 */
	private function direct_application_row( string $uuid, string $fingerprint, array $intent, array $authority, string $time ): array {
		return array(
			'application_uuid'           => $uuid,
			'application_fingerprint'    => $fingerprint,
			'review_id'                  => $authority['review']['review_id'],
			'review_entry_id'            => $authority['review']['review_entry_id'],
			'target_item_id'             => $intent['target_item_id'],
			'target_item_version_id'     => $intent['target_item_version_id'],
			'actor_id'                   => $intent['actor'],
			'strategy'                   => Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT,
			'blob_store_alias'           => null,
			'store_kind'                 => null,
			'store_identity_fingerprint' => null,
			'lifecycle_state'            => 'prepared',
			'revision'                   => 1,
			'managed_blob_uuid'          => null,
			'binding_uuid'               => null,
			'recovery_state'             => 'none',
			'reason_code'                => null,
			'created_at'                 => $time,
			'updated_at'                 => $time,
			'prepared_at'                => $time,
			'blob_ready_at'              => null,
			'applied_at'                 => null,
		);
	}
	/**
	 * Insert the complete managed-application row.
	 *
	 * @param array<string,string> $t Table map.
	 * @param array<string,mixed>  $r Canonical row.
	 * @return bool
	 */
	private function insert_application( array $t, array $r ): bool {
		return $this->write(
			"INSERT INTO {$t['applications']} (application_uuid, application_fingerprint, review_id, review_entry_id, target_item_id, target_item_version_id, actor_id, strategy, blob_store_alias, store_kind, store_identity_fingerprint, lifecycle_state, revision, managed_blob_uuid, binding_uuid, recovery_state, reason_code, created_at, updated_at, prepared_at, blob_ready_at, applied_at) VALUES (%s,%s,%d,%d,%d,%d,%d,%s,%s,%s,%s,%s,%d,NULL,NULL,%s,NULL,%s,%s,%s,NULL,NULL)",
			array(
				$r['application_uuid'],
				$r['application_fingerprint'],
				$r['review_id'],
				$r['review_entry_id'],
				$r['target_item_id'],
				$r['target_item_version_id'],
				$r['actor_id'],
				$r['strategy'],
				$r['blob_store_alias'],
				$r['store_kind'],
				$r['store_identity_fingerprint'],
				$r['lifecycle_state'],
				$r['revision'],
				$r['recovery_state'],
				$r['created_at'],
				$r['updated_at'],
				$r['prepared_at'],
			)
		);
	}

	/**
	 * Insert the complete direct-application row.
	 *
	 * @param array<string,string> $t Table map.
	 * @param array<string,mixed>  $r Canonical direct application row.
	 * @return bool
	 */
	private function insert_direct_application( array $t, array $r ): bool {
		return $this->write(
			"INSERT INTO {$t['applications']} (application_uuid, application_fingerprint, review_id, review_entry_id, target_item_id, target_item_version_id, actor_id, strategy, blob_store_alias, store_kind, store_identity_fingerprint, lifecycle_state, revision, managed_blob_uuid, binding_uuid, recovery_state, reason_code, created_at, updated_at, prepared_at, blob_ready_at, applied_at) VALUES (%s,%s,%d,%d,%d,%d,%d,%s,NULL,NULL,NULL,%s,%d,NULL,NULL,%s,NULL,%s,%s,%s,NULL,NULL)",
			array( $r['application_uuid'], $r['application_fingerprint'], $r['review_id'], $r['review_entry_id'], $r['target_item_id'], $r['target_item_version_id'], $r['actor_id'], $r['strategy'], $r['lifecycle_state'], $r['revision'], $r['recovery_state'], $r['created_at'], $r['updated_at'], $r['prepared_at'] )
		);
	}
	/**
	 * Compare stored managed-application fields with the admitted authority.
	 *
	 * @param array<string,mixed> $a Stored row.
	 * @param array<string,mixed> $intent Application intent.
	 * @param array<string,mixed> $auth Reproved authority.
	 * @param array<string,mixed> $store Resolved store identity.
	 * @return bool
	 */
	private function same_application( array $a, array $intent, array $auth, array $store ): bool {
		return Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent ) === $a['application_fingerprint'] && $auth['review']['review_id'] === $a['review_id'] && $auth['review']['review_entry_id'] === $a['review_entry_id'] && $intent['target_item_id'] === $a['target_item_id'] && $intent['target_item_version_id'] === $a['target_item_version_id'] && $intent['actor'] === $a['actor_id'] && $this->same_store( $a, $store );
	}
	/**
	 * Compare stored direct-application fields with the admitted authority.
	 *
	 * @param array<string,mixed> $a Stored application row.
	 * @param array<string,mixed> $intent Validated direct application intent.
	 * @param array<string,mixed> $auth Reproved application authority.
	 * @return bool
	 */
	private function same_direct_application( array $a, array $intent, array $auth ): bool {
		return Free_Library_Source_Import_Application_Contract::BIND_SOURCE_OBJECT === $a['strategy']
			&& null === $a['blob_store_alias'] && null === $a['store_kind'] && null === $a['store_identity_fingerprint']
			&& Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent ) === $a['application_fingerprint']
			&& $auth['review']['review_id'] === $a['review_id'] && $auth['review']['review_entry_id'] === $a['review_entry_id']
			&& $intent['target_item_id'] === $a['target_item_id'] && $intent['target_item_version_id'] === $a['target_item_version_id'] && $intent['actor'] === $a['actor_id'];
	}
	/**
	 * Compare every expected application field by strict equality.
	 *
	 * @param array<string,mixed> $a Stored row.
	 * @param array<string,mixed> $b Expected row.
	 * @return bool
	 */
	private function same_row( array $a, array $b ): bool {
		foreach ( $b as $k => $v ) {
			if ( ! array_key_exists( $k, $a ) || $a[ $k ] !== $v ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Compare the persisted store identity with the resolved store.
	 *
	 * @param array<string,mixed> $a Stored row.
	 * @param array<string,mixed> $s Resolved store identity.
	 * @return bool
	 */
	private function same_store( array $a, array $s ): bool {
		return $a['blob_store_alias'] === $s['alias'] && $a['store_kind'] === $s['store_kind'] && hash_equals( $a['store_identity_fingerprint'], $s['identity_fingerprint'] ) && is_string( $s['store_ref_fingerprint'] ?? null );
	}
	/**
	 * Compare the complete resolved store identities.
	 *
	 * @param array<string,mixed> $left First store identity.
	 * @param array<string,mixed> $right Second store identity.
	 * @return bool
	 */
	private function same_resolved_store( array $left, array $right ): bool {
		return $left['alias'] === $right['alias'] && $left['store_kind'] === $right['store_kind'] && hash_equals( $left['identity_fingerprint'], $right['identity_fingerprint'] ) && hash_equals( $left['store_ref_fingerprint'], $right['store_ref_fingerprint'] );
	}
	/**
	 * Project the finite public application descriptor.
	 *
	 * @param array<string,mixed> $r Stored application row.
	 * @return array<string,mixed>
	 */
	private function descriptor( array $r ): array {
		return array(
			'application_ref' => Free_Library_Source_Import_Application_Journal_Contract::ref_from_uuid( $r['application_uuid'] ),
			'revision'        => $r['revision'],
			'lifecycle_state' => $r['lifecycle_state'],
			'recovery_state'  => $r['recovery_state'],
			'strategy'        => $r['strategy'],
			'created_at'      => $r['created_at'],
			'updated_at'      => $r['updated_at'],
			'prepared_at'     => $r['prepared_at'],
			'blob_ready_at'   => $r['blob_ready_at'],
			'applied_at'      => $r['applied_at'],
		);
	}

	/**
	 * Lock and validate the application-keyed available managed-blob relation.
	 *
	 * @param array<string,string> $tables Validated journal table map.
	 * @param array<string,mixed>  $application Stored application row.
	 * @param array<string,mixed>  $store Resolved managed-store identity.
	 * @return array<string,mixed>|null|false
	 */
	private function copy_authority_blob( array $tables, array $application, array $store ) {
		if ( null !== $application['managed_blob_uuid'] ) {
			$rows = $this->rows( "SELECT blob_uuid, store_kind, store_ref_fingerprint, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, lifecycle_state FROM {$tables['managed_blobs']} WHERE blob_uuid = %s LIMIT 2 FOR UPDATE", array( $application['managed_blob_uuid'] ) );
		} else {
			$rows = $this->rows( "SELECT blob_uuid, store_kind, store_ref_fingerprint, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, lifecycle_state FROM {$tables['managed_blobs']} WHERE store_kind = %s AND store_ref_fingerprint = %s AND object_ref_fingerprint = %s AND lifecycle_state = %s LIMIT 2 FOR UPDATE", array( $store['store_kind'], $store['store_ref_fingerprint'], $application['application_fingerprint'], 'available' ) );
		}
		if ( false === $rows ) {
			return false;
		}
		if ( 0 === count( $rows ) ) {
			return null;
		}
		if ( 1 !== count( $rows ) || ! is_array( $rows[0] ) ) {
			return false;
		}
		$row = $rows[0];
		if ( array( 'blob_uuid', 'store_kind', 'store_ref_fingerprint', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'lifecycle_state' ) !== array_keys( $row ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $row['blob_uuid'] ?? null ) || ( $row['store_kind'] ?? null ) !== $store['store_kind'] || ! is_string( $row['store_ref_fingerprint'] ?? null ) || ! hash_equals( $store['store_ref_fingerprint'], $row['store_ref_fingerprint'] ) || ! is_string( $row['object_ref_fingerprint'] ?? null ) || ! hash_equals( $application['application_fingerprint'], $row['object_ref_fingerprint'] ) || 'sha256' !== ( $row['integrity_algorithm'] ?? null ) || ! is_string( $row['integrity_fingerprint'] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $row['integrity_fingerprint'] ) || 'available' !== ( $row['lifecycle_state'] ?? null ) ) {
			return false;
		}
		return array(
			'schema_version'  => 1,
			'blob_id'         => $row['blob_uuid'],
			'store_kind'      => $row['store_kind'],
			'integrity'       => array(
				'algorithm'   => 'sha256',
				'fingerprint' => $row['integrity_fingerprint'],
			),
			'lifecycle_state' => 'available',
		);
	}

	/**
	 * Build the finite managed-copy authority failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @return array<string,mixed>
	 */
	private static function copy_authority_failure( string $reason ): array {
		$reason = in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => 1,
			'state'          => 'conflict' === $reason ? 'conflict' : ( in_array( $reason, array( 'invalid_request', 'forbidden' ), true ) ? 'failed' : 'unavailable' ),
			'authority'      => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Build the finite managed-copy job authority failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @return array<string,mixed>
	 */
	private static function managed_copy_job_failure( string $reason ): array {
		$reason = in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version'                  => 1,
			'state'                           => 'conflict' === $reason ? 'conflict' : ( in_array( $reason, array( 'invalid_request', 'forbidden', 'not_found' ), true ) ? 'failed' : 'unavailable' ),
			'application'                     => null,
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'reason_code'                     => $reason,
		);
	}

	/**
	 * Build the finite direct-probe authority failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @return array<string,mixed>
	 */
	private static function direct_probe_failure( string $reason ): array {
		$reason = in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => 1,
			'state'          => 'conflict' === $reason ? 'conflict' : ( in_array( $reason, array( 'invalid_request', 'forbidden' ), true ) ? 'failed' : 'unavailable' ),
			'authority'      => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Return only the exact durable application/store/blob relation needed to
	 * rediscover published bytes after current import authority has drifted. It
	 * grants no source read, lifecycle transition, or binding authority.
	 *
	 * @param array<string,mixed>     $application Stored application row.
	 * @param Free_Library_Blob_Store $store Resolved managed-store identity.
	 * @param array<string,mixed>     $blob Exact managed-blob reference.
	 * @param string                  $reason Finite operation failure reason.
	 * @return array<string,mixed>
	 */
	private static function copy_authority_recovery( array $application, Free_Library_Blob_Store $store, array $blob, string $reason ): array {
		return array(
			'schema_version' => 1,
			'state'          => 'recovery_required',
			'authority'      => array(
				'application'      => $application,
				'stat_probe'       => new Free_Library_Managed_Blob_Stat_Probe( $store ),
				'managed_blob_ref' => $blob,
			),
			'reason_code'    => in_array( $reason, array( 'forbidden', 'conflict', 'transient_failure' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Lock and validate the exact available managed-blob database fact. This is
	 * intentionally DB-only: physical store `stat()` is future handler work.
	 *
	 * @param array<string,string> $tables Validated journal table map.
	 * @param array<string,mixed>  $reference Managed-blob reference to validate.
	 * @param array<string,mixed>  $store Resolved managed-store identity.
	 * @param string               $application_fingerprint Exact application intent fingerprint.
	 * @return array<string,mixed>|string|false
	 */
	private function managed_blob( array $tables, array $reference, array $store, string $application_fingerprint ) {
		$rows = $this->rows( "SELECT id, blob_uuid, store_kind, store_ref_fingerprint, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, lifecycle_state, revision FROM {$tables['managed_blobs']} WHERE blob_uuid = %s LIMIT 2 FOR UPDATE", array( $reference['blob_id'] ) );
		if ( false === $rows ) {
			return false;
		}
		if ( 1 !== count( $rows ) || ! is_array( $rows[0] ) ) {
			return 'conflict';
		}
		$row  = $rows[0];
		$keys = array( 'id', 'blob_uuid', 'store_kind', 'store_ref_fingerprint', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'lifecycle_state', 'revision' );
		if ( array_keys( $row ) !== $keys || null === $this->positive( $row['id'] ) || ! Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $row['blob_uuid'] ) || Free_Library_Blob_Store_Registry::STORE_KIND_LOCAL !== $row['store_kind'] || ! is_string( $row['store_ref_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $row['store_ref_fingerprint'] ) || ! is_string( $row['object_ref_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $row['object_ref_fingerprint'] ) || 'sha256' !== $row['integrity_algorithm'] || ! is_string( $row['integrity_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $row['integrity_fingerprint'] ) || null === $this->positive( $row['size_bytes'] ) || 'available' !== $row['lifecycle_state'] || null === $this->positive( $row['revision'] ) || $row['blob_uuid'] !== $reference['blob_id'] || $row['store_kind'] !== $reference['store_kind'] || ! hash_equals( $row['store_ref_fingerprint'], $store['store_ref_fingerprint'] ) || ! hash_equals( $row['object_ref_fingerprint'], $application_fingerprint ) || ! hash_equals( $row['integrity_fingerprint'], $reference['integrity']['fingerprint'] ) ) {
			return 'conflict';
		}
		$row['id']         = (int) $row['id'];
		$row['size_bytes'] = (int) $row['size_bytes'];
		$row['revision']   = (int) $row['revision'];
		return $row;
	}

	/**
	 * Attempt the lifecycle update with the complete application preimage.
	 *
	 * @param array<string,string> $tables Table map.
	 * @param array<string,mixed>  $before Previous application row.
	 * @param string               $state Expected lifecycle state.
	 * @param int                  $revision Expected application revision.
	 * @param string|null          $blob_uuid Expected managed-blob UUID, or null.
	 * @param string|null          $binding_uuid Expected canonical-binding UUID, or null.
	 * @param string               $updated_at UTC update timestamp.
	 * @param string|null          $blob_ready_at UTC blob-ready timestamp, or null.
	 * @param string|null          $applied_at UTC application timestamp, or null.
	 * @return bool
	 */
	private function cas_application( array $tables, array $before, string $state, int $revision, ?string $blob_uuid, ?string $binding_uuid, string $updated_at, ?string $blob_ready_at, ?string $applied_at ): bool {
		$assignments = array(
			'lifecycle_state = %s',
			'revision = %d',
			'managed_blob_uuid = ' . ( null === $blob_uuid ? 'NULL' : '%s' ),
			'binding_uuid = ' . ( null === $binding_uuid ? 'NULL' : '%s' ),
			'updated_at = %s',
			'blob_ready_at = ' . ( null === $blob_ready_at ? 'NULL' : '%s' ),
			'applied_at = ' . ( null === $applied_at ? 'NULL' : '%s' ),
			'recovery_state = %s',
			'reason_code = NULL',
		);
		$arguments   = array( $state, $revision );
		if ( null !== $blob_uuid ) {
			$arguments[] = $blob_uuid;
		}
		if ( null !== $binding_uuid ) {
			$arguments[] = $binding_uuid;
		}
		$arguments[] = $updated_at;
		if ( null !== $blob_ready_at ) {
			$arguments[] = $blob_ready_at;
		}
		if ( null !== $applied_at ) {
			$arguments[] = $applied_at;
		}
		$arguments[] = 'none';
		$arguments[] = $before['id'];
		$arguments[] = $before['lifecycle_state'];
		$arguments[] = $before['revision'];
		if ( null !== $before['managed_blob_uuid'] ) {
			$arguments[] = $before['managed_blob_uuid'];
		}
		if ( null !== $before['binding_uuid'] ) {
			$arguments[] = $before['binding_uuid'];
		}
		$arguments[] = $before['recovery_state'];
		if ( null !== $before['reason_code'] ) {
			$arguments[] = $before['reason_code'];
		}
		return $this->write(
			"UPDATE {$tables['applications']} SET " . implode( ', ', $assignments ) . ' WHERE id = %d AND lifecycle_state = %s AND revision = %d AND managed_blob_uuid ' . ( null === $before['managed_blob_uuid'] ? 'IS NULL' : '= %s' ) . ' AND binding_uuid ' . ( null === $before['binding_uuid'] ? 'IS NULL' : '= %s' ) . ' AND recovery_state = %s AND reason_code ' . ( null === $before['reason_code'] ? 'IS NULL' : '= %s' ),
			$arguments
		);
	}

	/**
	 * Write one recovery marker with the complete preimage retained in the CAS.
	 *
	 * @param array<string,string> $tables Validated journal table map.
	 * @param array<string,mixed>  $before Complete application preimage.
	 * @param string               $recovery_state Expected recovery marker state.
	 * @param string               $reason_code Finite recovery marker reason.
	 * @param string               $updated_at UTC update timestamp.
	 * @return bool
	 */
	private function cas_recovery_marker( array $tables, array $before, string $recovery_state, string $reason_code, string $updated_at ): bool {
		if ( 'none' !== $before['recovery_state'] || null !== $before['reason_code'] || 'known_blob' !== $recovery_state || ! in_array( $reason_code, array( 'forbidden', 'conflict', 'transient_failure' ), true ) ) {
			return false;
		}
		return $this->write(
			"UPDATE {$tables['applications']} SET recovery_state = %s, reason_code = %s, updated_at = %s WHERE id = %d AND lifecycle_state = %s AND revision = %d AND managed_blob_uuid " . ( null === $before['managed_blob_uuid'] ? 'IS NULL' : '= %s' ) . ' AND binding_uuid ' . ( null === $before['binding_uuid'] ? 'IS NULL' : '= %s' ) . ' AND recovery_state = %s AND reason_code IS NULL AND updated_at = %s',
			array_merge(
				array( $recovery_state, $reason_code, $updated_at, $before['id'], $before['lifecycle_state'], $before['revision'] ),
				null === $before['managed_blob_uuid'] ? array() : array( $before['managed_blob_uuid'] ),
				null === $before['binding_uuid'] ? array() : array( $before['binding_uuid'] ),
				array( $before['recovery_state'], $before['updated_at'] )
			)
		);
	}

	/**
	 * Compare the readback with the complete expected lifecycle transition.
	 *
	 * @param array<string,mixed> $before Previous application row.
	 * @param array<string,mixed> $after Updated application row.
	 * @param string              $state Expected lifecycle state.
	 * @param int                 $revision Expected application revision.
	 * @param string|null         $blob_uuid Expected managed-blob UUID, or null.
	 * @param string|null         $binding_uuid Expected canonical-binding UUID, or null.
	 * @param string              $updated_at UTC update timestamp.
	 * @param string|null         $blob_ready_at UTC blob-ready timestamp, or null.
	 * @param string|null         $applied_at UTC application timestamp, or null.
	 * @return bool
	 */
	private function same_transition( array $before, array $after, string $state, int $revision, ?string $blob_uuid, ?string $binding_uuid, string $updated_at, ?string $blob_ready_at, ?string $applied_at ): bool {
		foreach ( array( 'id', 'application_uuid', 'application_fingerprint', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'strategy', 'blob_store_alias', 'store_kind', 'store_identity_fingerprint', 'created_at', 'prepared_at' ) as $field ) {
			if ( $before[ $field ] !== $after[ $field ] ) {
				return false;
			}
		}
		return $state === $after['lifecycle_state'] && $revision === $after['revision'] && $blob_uuid === $after['managed_blob_uuid'] && $binding_uuid === $after['binding_uuid'] && $updated_at === $after['updated_at'] && $blob_ready_at === $after['blob_ready_at'] && $applied_at === $after['applied_at'] && 'none' === $after['recovery_state'] && null === $after['reason_code'];
	}

	/**
	 * Compare the readback with the exact expected recovery marker.
	 *
	 * @param array<string,mixed> $before Complete application preimage.
	 * @param array<string,mixed> $after Application readback.
	 * @param string              $recovery_state Expected recovery marker state.
	 * @param string              $reason_code Finite recovery marker reason.
	 * @param string              $updated_at UTC update timestamp.
	 * @return bool
	 */
	private function same_recovery_marker( array $before, array $after, string $recovery_state, string $reason_code, string $updated_at ): bool {
		foreach ( array( 'id', 'application_uuid', 'application_fingerprint', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'strategy', 'blob_store_alias', 'store_kind', 'store_identity_fingerprint', 'lifecycle_state', 'revision', 'managed_blob_uuid', 'binding_uuid', 'created_at', 'prepared_at', 'blob_ready_at', 'applied_at' ) as $field ) {
			if ( $before[ $field ] !== $after[ $field ] ) {
				return false;
			}
		}
		return $recovery_state === $after['recovery_state'] && $reason_code === $after['reason_code'] && $updated_at === $after['updated_at'];
	}

	/**
	 * Insert the admitted canonical managed-blob binding.
	 *
	 * @param array<string,string> $tables Table map.
	 * @param array<string,mixed>  $binding Canonical binding.
	 * @param int                  $actor Explicit actor identifier.
	 * @param string               $time UTC transition timestamp.
	 * @return bool
	 */
	private function insert_binding( array $tables, array $binding, int $actor, string $time ): bool {
		return $this->write(
			"INSERT INTO {$tables['bindings']} (binding_uuid, item_id, item_version_id, asset_kind, source_object_uuid, managed_blob_uuid, source_configuration_generation, binding_revision, binding_fingerprint, state, created_by, updated_by, created_at, updated_at) VALUES (%s,%d,%d,%s,NULL,%s,NULL,%d,%s,%s,%d,%d,%s,%s)",
			array( $binding['binding_id'], $binding['item_id'], $binding['item_version_id'], $binding['asset_kind'], $binding['managed_blob_id'], $binding['binding_revision'], $binding['binding_fingerprint'], $binding['state'], $actor, $actor, $time, $time )
		);
	}

	/**
	 * Insert the admitted canonical direct-source binding.
	 *
	 * @param array<string,string> $tables Table map.
	 * @param array<string,mixed>  $binding Canonical direct binding.
	 * @param int                  $actor Explicit actor identifier.
	 * @param string               $time UTC transition timestamp.
	 * @return bool
	 */
	private function insert_direct_binding( array $tables, array $binding, int $actor, string $time ): bool {
		return $this->write(
			"INSERT INTO {$tables['bindings']} (binding_uuid, item_id, item_version_id, asset_kind, source_object_uuid, managed_blob_uuid, source_configuration_generation, binding_revision, binding_fingerprint, state, created_by, updated_by, created_at, updated_at) VALUES (%s,%d,%d,%s,%s,NULL,%d,%d,%s,%s,%d,%d,%s,%s)",
			array( $binding['binding_id'], $binding['item_id'], $binding['item_version_id'], $binding['asset_kind'], $binding['source_object_id'], $binding['source_configuration_generation'], $binding['binding_revision'], $binding['binding_fingerprint'], $binding['state'], $actor, $actor, $time, $time )
		);
	}

	/**
	 * Compare the stored binding with its complete materialized expectation.
	 *
	 * @param array<string,mixed> $stored Stored binding row.
	 * @param array<string,mixed> $binding Canonical binding.
	 * @param int                 $actor Explicit actor identifier.
	 * @param string              $time UTC transition timestamp.
	 * @return bool
	 */
	private function same_materialized_binding( array $stored, array $binding, int $actor, string $time ): bool {
		$persisted = Free_Library_Catalogue_Asset_Binding_Contract::validate_persisted_binding(
			array(
				'schema_version'                  => 1,
				'binding_id'                      => $stored['binding_uuid'],
				'binding_revision'                => $stored['binding_revision'],
				'item_id'                         => $stored['item_id'],
				'item_version_id'                 => $stored['item_version_id'],
				'asset_kind'                      => $stored['asset_kind'],
				'source_object_id'                => $stored['source_object_uuid'],
				'managed_blob_id'                 => $stored['managed_blob_uuid'],
				'source_configuration_generation' => $stored['source_configuration_generation'],
				'state'                           => $stored['state'],
				'binding_fingerprint'             => $stored['binding_fingerprint'],
			)
		);
		return is_array( $persisted ) && $persisted === $binding && $this->positive( $stored['created_by'] ) === $actor && $this->positive( $stored['updated_by'] ) === $actor && $stored['created_at'] === $time && $stored['updated_at'] === $time;
	}

	/**
	 * Verify that the binding matches the applied managed application.
	 *
	 * @param array<string,mixed> $binding Stored binding row.
	 * @param array<string,mixed> $application Stored application row.
	 * @param int                 $actor Explicit actor identifier.
	 * @return bool
	 */
	private function same_applied_binding( array $binding, array $application, int $actor ): bool {
		$persisted = Free_Library_Catalogue_Asset_Binding_Contract::validate_persisted_binding(
			array(
				'schema_version'                  => 1,
				'binding_id'                      => $binding['binding_uuid'],
				'binding_revision'                => $binding['binding_revision'],
				'item_id'                         => $binding['item_id'],
				'item_version_id'                 => $binding['item_version_id'],
				'asset_kind'                      => $binding['asset_kind'],
				'source_object_id'                => $binding['source_object_uuid'],
				'managed_blob_id'                 => $binding['managed_blob_uuid'],
				'source_configuration_generation' => $binding['source_configuration_generation'],
				'state'                           => $binding['state'],
				'binding_fingerprint'             => $binding['binding_fingerprint'],
			)
		);
		return is_array( $persisted ) && $binding['binding_uuid'] === $application['binding_uuid'] && $binding['item_id'] === $application['target_item_id'] && $binding['item_version_id'] === $application['target_item_version_id'] && 'managed_blob' === $binding['asset_kind'] && null === $binding['source_object_uuid'] && $binding['managed_blob_uuid'] === $application['managed_blob_uuid'] && null === $binding['source_configuration_generation'] && 1 === $this->positive( $binding['binding_revision'] ) && 'active' === $binding['state'] && $this->positive( $binding['created_by'] ) === $actor && $this->positive( $binding['updated_by'] ) === $actor;
	}

	/**
	 * Verify that the binding matches the applied direct application and authority.
	 *
	 * @param array<string,mixed> $binding Stored binding row.
	 * @param array<string,mixed> $application Stored application row.
	 * @param int                 $actor Explicit actor identifier.
	 * @param array<string,mixed> $authority Reproved direct application authority.
	 * @return bool
	 */
	private function same_direct_applied_binding( array $binding, array $application, int $actor, array $authority ): bool {
		$persisted = Free_Library_Catalogue_Asset_Binding_Contract::validate_persisted_binding(
			array(
				'schema_version'                  => 1,
				'binding_id'                      => $binding['binding_uuid'],
				'binding_revision'                => $binding['binding_revision'],
				'item_id'                         => $binding['item_id'],
				'item_version_id'                 => $binding['item_version_id'],
				'asset_kind'                      => $binding['asset_kind'],
				'source_object_id'                => $binding['source_object_uuid'],
				'managed_blob_id'                 => $binding['managed_blob_uuid'],
				'source_configuration_generation' => $binding['source_configuration_generation'],
				'state'                           => $binding['state'],
				'binding_fingerprint'             => $binding['binding_fingerprint'],
			)
		);
		return is_array( $persisted )
			&& $binding['binding_uuid'] === $application['binding_uuid']
			&& $binding['item_id'] === $application['target_item_id'] && $binding['item_version_id'] === $application['target_item_version_id']
			&& 'source_object' === $binding['asset_kind'] && null === $binding['managed_blob_uuid']
			&& $binding['source_object_uuid'] === $authority['review']['source_object_uuid']
			&& $binding['source_configuration_generation'] === $authority['review']['source_configuration_generation']
			&& 1 === $this->positive( $binding['binding_revision'] ) && 'active' === $binding['state']
			&& $this->positive( $binding['created_by'] ) === $actor && $this->positive( $binding['updated_by'] ) === $actor;
	}

	/**
	 * Compare the probe receipt with the admitted direct-source authority.
	 *
	 * @param array<string,mixed> $command Validated finalization receipt.
	 * @param array<string,mixed> $authority Reproved direct application authority.
	 * @return bool
	 */
	private function direct_receipt_matches_authority( array $command, array $authority ): bool {
		return $command['source_uuid'] === $authority['review']['source_uuid']
			&& $command['source_object_id'] === $authority['review']['source_object_uuid']
			&& $command['source_configuration_generation'] === $authority['review']['source_configuration_generation']
			&& $command['source_object_observation_revision'] === $authority['review']['source_object_observation_revision']
			&& $command['expected_size_bytes'] === $authority['review']['expected_size_bytes']
			&& hash_equals( $command['expected_etag_fingerprint'], $authority['review']['expected_etag_fingerprint'] );
	}

	/**
	 * Authenticate the proof for an already-applied direct application using
	 * fresh review authority and the current trusted admission.
	 *
	 * @param array<string,mixed> $binding Canonical binding fields.
	 * @param array<string,mixed> $authority Current reproof result.
	 * @param array<string,mixed> $admission Current direct-source admission result.
	 * @param int                 $actor Explicit actor identifier.
	 * @return bool|string
	 */
	private function direct_proof_authenticate_authority( array $binding, array $authority, array $admission, int $actor ) {
		$review = $authority['review'] ?? null;
		if ( ! is_array( $review ) ) {
			return 'transient';
		}
		return $this->direct_proof_authenticate(
			$binding,
			array(
				'source_object_id'                   => $review['source_object_uuid'] ?? null,
				'source_configuration_generation'    => $review['source_configuration_generation'] ?? null,
				'source_object_observation_revision' => $review['source_object_observation_revision'] ?? null,
				'expected_size_bytes'                => $review['expected_size_bytes'] ?? null,
				'expected_etag_fingerprint'          => $review['expected_etag_fingerprint'] ?? null,
				'admission'                          => $admission,
			),
			$actor
		);
	}

	/**
	 * Authenticate the direct proof under the supplied command and actor.
	 *
	 * @param array<string,mixed> $binding Stored binding row.
	 * @param array<string,mixed> $command Exact proof authentication material.
	 * @param int                 $actor Explicit actor identifier.
	 * @return bool|string
	 */
	private function direct_proof_authenticate( array $binding, array $command, int $actor ) {
		if ( null === $this->direct_proof_store ) {
			return 'transient';
		}
		$result = $this->direct_proof_store->authenticate(
			array(
				'schema_version'                     => 1,
				'binding_id'                         => $binding['binding_uuid'],
				'binding_revision'                   => $binding['binding_revision'],
				'binding_fingerprint'                => $binding['binding_fingerprint'],
				'source_object_id'                   => $command['source_object_id'] ?? null,
				'source_configuration_generation'    => $command['source_configuration_generation'] ?? null,
				'source_object_observation_revision' => $command['source_object_observation_revision'] ?? null,
				'expected_size_bytes'                => $command['expected_size_bytes'] ?? null,
				'expected_etag_fingerprint'          => $command['expected_etag_fingerprint'] ?? null,
				'admission'                          => $command['admission'] ?? null,
				'actor_id'                           => $actor,
			)
		);
		if ( 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return true;
		}
		return 'conflict' === ( $result['state'] ?? null ) || 'conflict' === ( $result['reason_code'] ?? null ) || 'not_found' === ( $result['reason_code'] ?? null ) ? 'conflict' : 'transient';
	}

	/**
	 * Record the direct proof for the exact materialized binding.
	 *
	 * @param array<string,mixed> $binding Stored binding row.
	 * @param array<string,mixed> $command Exact proof creation material.
	 * @param int                 $actor Explicit actor identifier.
	 * @return bool|string
	 */
	private function direct_proof_record( array $binding, array $command, int $actor ) {
		if ( null === $this->direct_proof_store ) {
			return 'transient';
		}
		$result = $this->direct_proof_store->record(
			array(
				'schema_version'                     => 1,
				'binding_id'                         => $binding['binding_uuid'],
				'binding_revision'                   => $binding['binding_revision'],
				'binding_fingerprint'                => $binding['binding_fingerprint'],
				'source_object_id'                   => $command['source_object_id'],
				'source_configuration_generation'    => $command['source_configuration_generation'],
				'source_object_observation_revision' => $command['source_object_observation_revision'],
				'expected_size_bytes'                => $command['expected_size_bytes'],
				'expected_etag_fingerprint'          => $command['expected_etag_fingerprint'],
				'admission'                          => $command['admission'],
				'actor_id'                           => $actor,
			)
		);
		if ( 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return true;
		}
		return 'conflict' === ( $result['state'] ?? null ) || 'conflict' === ( $result['reason_code'] ?? null ) ? 'conflict' : 'transient';
	}
	/**
	 * Reprove the stored application after an ambiguous transaction outcome.
	 *
	 * A replay exception falls through to a rollback attempt and an unavailable
	 * result; it never establishes a successful durable transition.
	 *
	 * @param array<string,mixed> $intent Application intent.
	 * @param string              $fingerprint Application intent fingerprint.
	 * @return array<string,mixed>
	 */
	private function replay_after_ambiguous( array $intent, string $fingerprint ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}

		/*
		 * A storage descriptor is provider work, not transaction work. Re-resolve
		 * it before the fresh transaction so a durable ambiguous commit cannot
		 * be accepted under a stale server-side store identity.
		 */
		$store        = $this->resolve_store( $intent['blob_store_alias'] );
		$ready        = $this->schema_ready();
		$fresh_tables = $this->tables();
		if ( ! is_array( $store ) || null !== $ready || null === $fresh_tables || ! $this->begin() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$row         = $this->application_by_fingerprint( $fresh_tables, $fingerprint, true );
			$expectation = is_array( $row ) && 'applied' === $row['lifecycle_state'] ? 'present' : 'absent';
			$auth        = $this->reprove_authority( $fresh_tables, $intent, $store, $expectation );
			if ( is_array( $auth ) && is_array( $row ) && $this->same_application( $row, $intent, $auth, $store ) && ( 'present' !== $expectation || ( is_array( $auth['binding'] ) && $this->same_applied_binding( $auth['binding'], $row, $row['actor_id'] ) ) ) && $this->commit() ) {
				return self::success( $this->descriptor( $row ) );
			}
		} catch ( Throwable $e ) {
			// An unconfirmed replay falls through to rollback and the finite unavailable result.
		}
		if ( ! $this->rollback() || $this->rollback_unconfirmed ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( 'transient_failure', 'unavailable' );
	}
	/**
	 * Attempt the application advisory lock without waiting.
	 *
	 * @param string $f Application intent fingerprint.
	 * @return bool
	 */
	private function acquire_lock( string $f ): bool {
		$n = 'flia1_' . substr( hash( 'sha256', $this->prefix . "\0" . $f ), 0, 52 );
		$v = $this->var( 'SELECT GET_LOCK(%s, 0)', array( $n ) );
		if ( 1 !== $v && '1' !== $v ) {
			return false;
		}
		$this->lock_name = $n;
		return true;
	}
	/**
	 * Attempt advisory-lock release and clear the local lock name.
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
	 * Begin a journal transaction only when no transaction is already active.
	 *
	 * @return bool
	 */
	private function begin(): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}

		try {
			$this->clear();
			$v                    = $this->wpdb->query( 'START TRANSACTION' );
			$this->in_transaction = false !== $v && ! $this->error();
			return $this->in_transaction;
		} catch ( Throwable $e ) {
			return false;
		}
	}
	/**
	 * Attempt commit and retain failure when its outcome is uncertain.
	 *
	 * @return bool
	 */
	private function commit(): bool {
		try {
			$this->clear();
			$v = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $e ) {
			$v = false;
		}
		if ( false === $v || $this->error() ) {
			$this->rollback();
			return false;
		}
		$this->in_transaction = false;
		return true;
	}
	/**
	 * Attempt rollback and clear local transaction tracking without asserting acknowledgement.
	 *
	 * @phpstan-impure
	 *
	 * @return bool Whether rollback completed or no owned transaction remained.
	 */
	private function rollback(): bool {
		if ( ! $this->in_transaction ) {
			return true;
		}
		$result = false;
		try {
			$this->clear();
			$result = $this->wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $e ) {
			$this->in_transaction        = false;
			$this->rollback_unconfirmed = true;
			return false;
		}
		$this->in_transaction = false;
		if ( false === $result || $this->error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}
	/**
	 * Attempt rollback before returning the finite lifecycle failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Expected lifecycle state.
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
	 * Attempt rollback before returning a recovery reconciliation failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @return array<string,mixed>
	 */
	private function reconciliation_abort( string $reason ): array {
		return self::reconciliation_failure( $this->rollback_reason( $reason ) );
	}
	/**
	 * Prepare and execute a journal write under suppressed database errors.
	 *
	 * @param string           $sql SQL with constructor-validated identifiers and value placeholders.
	 * @param array<int,mixed> $args Prepared arguments.
	 * @return bool
	 */
	private function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers; values are prepared directly below.
			$q = $this->wpdb->prepare( $sql, $args );
			$this->clear();
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$r = $this->wpdb->query( $q );
		} catch ( Throwable $e ) {
			return false;
		}
		return 1 === $r && ! $this->error();
	}
	/**
	 * Prepare and read one database row with finite failure handling.
	 *
	 * @param string           $sql SQL with constructor-validated identifiers and value placeholders.
	 * @param array<int,mixed> $args Prepared arguments.
	 * @return mixed
	 */
	private function row( string $sql, array $args ) {
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers; values are prepared directly below.
			$q = $this->wpdb->prepare( $sql, $args );
			$this->clear();
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$r = $this->wpdb->get_row( $q, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $e ) {
			return false;
		}
		return $this->error() ? false : ( null === $r ? null : ( is_array( $r ) ? $r : false ) );
	}
	/**
	 * Prepare and read database rows with finite failure handling.
	 *
	 * @param string           $sql SQL with constructor-validated identifiers and value placeholders.
	 * @param array<int,mixed> $args Prepared arguments.
	 * @return mixed
	 */
	private function rows( string $sql, array $args ) {
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers; values are prepared directly below.
			$q = $this->wpdb->prepare( $sql, $args );
			$this->clear();
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$r = $this->wpdb->get_results( $q, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $e ) {
			return false;
		}
		return $this->error() ? false : ( is_array( $r ) ? $r : false );
	}
	/**
	 * Prepare and read a scalar database value with finite failure handling.
	 *
	 * @param string           $sql SQL with constructor-validated identifiers and value placeholders.
	 * @param array<int,mixed> $args Prepared arguments.
	 * @return mixed
	 */
	private function var( string $sql, array $args ) {
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Constructor-validated table identifiers; values are prepared directly below.
			$q = $this->wpdb->prepare( $sql, $args );
			$this->clear();
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$r = $this->wpdb->get_var( $q );
		} catch ( Throwable $e ) {
			return null;
		}
		return $this->error() ? null : $r;
	}
	/**
	 * Reset the exposed database last-error field.
	 *
	 * @return void
	 */
	private function clear(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}
	/**
	 * Observe whether the database exposes nonempty error text.
	 *
	 * @return bool
	 */
	private function error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}
	/**
	 * Accept a positive canonical integer within the journal count limit.
	 *
	 * @param mixed $v Candidate positive identifier.
	 * @return int|null
	 */
	private function positive( $v ): ?int {
		return ( ( is_int( $v ) && 0 < $v ) || ( is_string( $v ) && preg_match( '/^[1-9][0-9]*$/D', $v ) ) ) && (int) $v <= self::MAX_COUNT ? (int) $v : null;
	}
	/**
	 * Read and validate a UUID from the injected factory.
	 *
	 * @return string|null
	 */
	private function new_uuid(): ?string {
		try {
			$u = call_user_func( $this->uuid_factory );
		} catch ( Throwable $e ) {
			return null;
		}
		return Free_Library_Source_Import_Application_Journal_Contract::valid_uuid( $u ) ? $u : null;
	}
	/**
	 * Read and validate a UTC timestamp from the injected clock.
	 *
	 * @return string|null
	 */
	private function now(): ?string {
		try {
			$t = call_user_func( $this->clock );
		} catch ( Throwable $e ) {
			return null;
		}
		return Free_Library_Source_Import_Application_Journal_Contract::valid_timestamp( $t ) ? $t : null;
	}
	/**
	 * Build the finite successful application result.
	 *
	 * @param array<string,mixed> $descriptor Redacted descriptor.
	 * @return array<string,mixed>
	 */
	private static function success( array $descriptor ): array {
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'application'    => $descriptor,
			'reason_code'    => 'accepted',
		);
	}
	/**
	 * Build the finite recovery reconciliation result.
	 *
	 * @param string              $state Expected lifecycle state.
	 * @param array<string,mixed> $descriptor Finite application descriptor.
	 * @param string              $reason Finite operation failure reason.
	 * @return array<string,mixed>
	 */
	private static function reconciliation_result( string $state, array $descriptor, string $reason ): array {
		$result = array(
			'schema_version' => 1,
			'state'          => $state,
			'application'    => $descriptor,
			'reason_code'    => $reason,
		);
		return Free_Library_Source_Import_Application_Reconciliation_Contract::valid_result( $result ) ? $result : self::reconciliation_failure( 'transient_failure' );
	}
	/**
	 * Build a whitelisted recovery reconciliation failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @return array<string,mixed>
	 */
	private static function reconciliation_failure( string $reason ): array {
		if ( in_array( $reason, array( 'invalid_request', 'forbidden', 'unsupported' ), true ) ) {
			$state = 'failed';
		} elseif ( 'conflict' === $reason ) {
			$state = 'conflict';
		} else {
			$state = 'unavailable';
		}
		$reason = in_array( $reason, Free_Library_Source_Import_Application_Reconciliation_Contract::FAILURE_REASONS[ $state ], true ) ? $reason : 'transient_failure';
		return array(
			'schema_version' => 1,
			'state'          => $state,
			'application'    => null,
			'reason_code'    => $reason,
		);
	}
	/**
	 * Build a whitelisted application lifecycle failure.
	 *
	 * @param string $reason Finite operation failure reason.
	 * @param string $state Expected lifecycle state.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		$reason = in_array( $reason, Free_Library_Source_Import_Application_Journal_Contract::REASONS, true ) ? $reason : 'transient_failure';
		$state  = in_array( $state, array( 'failed', 'conflict', 'unavailable' ), true ) ? $state : 'failed';
		return array(
			'schema_version' => 1,
			'state'          => $state,
			'application'    => null,
			'reason_code'    => $reason,
		);
	}
}
