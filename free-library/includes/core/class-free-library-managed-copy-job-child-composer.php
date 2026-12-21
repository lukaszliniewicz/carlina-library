<?php
/**
 * Fixed, require-only production composition for one managed-copy child.
 *
 * The composer is deliberately detached from normal plugin construction.  It
 * validates deployment configuration without I/O, resolves the current local
 * source configuration only after one authenticated child request, and then
 * joins the existing protected managed-copy boundaries in one child process.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Supervised_Php_Child_Protocol', false ) ) {
	require_once __DIR__ . '/class-free-library-supervised-php-child-protocol.php';
}
if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-copy-job-contract.php';
}
if ( ! class_exists( 'Free_Library_Managed_Copy_Job_Child', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-copy-job-child.php';
}
if ( ! class_exists( 'Free_Library_Source_Boundary_Storage', false ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-storage.php';
}
if ( ! class_exists( 'Free_Library_Source_Configuration_Handler_Registry', false ) ) {
	require_once __DIR__ . '/class-free-library-source-configuration-handler-registry.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Configuration_Handler', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-configuration-handler.php';
}
if ( ! class_exists( 'Free_Library_Source_Configuration_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-source-configuration-store.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}
if ( ! class_exists( 'Free_Library_Source_Scan_Analysis_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-analysis-store.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Import_Reader', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-import-reader.php';
}
if ( ! class_exists( 'Free_Library_Local_Private_Blob_Store', false ) ) {
	require_once __DIR__ . '/class-free-library-local-private-blob-store.php';
}
if ( ! class_exists( 'Free_Library_Blob_Store_Registry', false ) ) {
	require_once __DIR__ . '/class-free-library-blob-store-registry.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Review_Journal', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-review-journal.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Application_Journal', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-application-journal.php';
}
if ( ! class_exists( 'Free_Library_Source_Import_Managed_Copy_Handler', false ) ) {
	require_once __DIR__ . '/class-free-library-source-import-managed-copy-handler.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service', false ) ) {
	require_once __DIR__ . '/class-free-library-policy-service.php';
}

/**
 * Compose one authenticated managed-copy child from private admitted inputs.
 */
final class Free_Library_Managed_Copy_Job_Child_Composer {
	const SCHEMA_VERSION  = 1;
	const MAX_ALIAS_BYTES = 63;
	const MAX_LABEL_BYTES = 191;
	const MAX_PATH_BYTES  = 4096;

	/**
	 * Generic database port whose query observations require admission.
	 *
	 * @var object
	 */
	private $wpdb;
	/**
	 * Validated per-site WordPress table prefix.
	 *
	 * @var string
	 */
	private $table_prefix;
	/**
	 * Privately reconstructed deployment configuration.
	 *
	 * @var array<string,mixed>
	 */
	private $configuration;
	/**
	 * Admitted verifier capability whose returned report remains raw.
	 *
	 * @var callable|object
	 */
	private $schema_verifier;

	/**
	 * Validate only trusted composition dependencies and deployment syntax.
	 * No database, filesystem, source, blob, or policy operation is performed.
	 *
	 * @param object                 $wpdb Generic database object; observations are admitted separately.
	 * @param string                 $table_prefix Per-site WordPress table prefix.
	 * @param array<array-key,mixed> $configuration Raw server-only deployment fields, admitted during construction.
	 * @param mixed                  $schema_verifier Required raw verifier dependency; its report is admitted on use.
	 * @throws InvalidArgumentException When a composition dependency or deployment configuration is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, array $configuration, $schema_verifier ) {
		if ( ! self::valid_database( $wpdb ) || ! self::valid_table_prefix( $table_prefix ) || ! self::valid_schema_verifier( $schema_verifier ) ) {
			throw new InvalidArgumentException( 'Invalid managed-copy child composition dependency.' );
		}
		$configuration = self::validate_configuration( $configuration );
		if ( null === $configuration ) {
			throw new InvalidArgumentException( 'Invalid managed-copy child configuration.' );
		}

		$this->wpdb            = $wpdb;
		$this->table_prefix    = $table_prefix;
		$this->configuration   = $configuration;
		$this->schema_verifier = $schema_verifier;
	}

	/**
	 * Describe the fixed require-only composition and its prohibited inputs.
	 *
	 * @return array<string,mixed>
	 */
	public static function schema(): array {
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'posture'             => 'require_only_fixed_managed_copy_child_composition',
			'transport_safe'      => false,
			'normal_construction' => false,
			'configuration'       => array( 'schema_version', 'mount_roots', 'blob_stores' ),
			'flow'                => array( 'protocol', 'job_envelope', 'source_configuration', 'composition', 'child' ),
			'forbidden'           => array( 'argv_configuration', 'environment_configuration', 'upward_bootstrap_search', 'path_output', 'source_before_preflight', 'runtime_registration' ),
		);
	}

	/**
	 * Authenticate one request, resolve the current source/configuration, and
	 * invoke the existing child exactly once after trusted composition.
	 *
	 * @param string $request_payload Raw child-protocol request bytes, authenticated inside this boundary.
	 * @return string|null
	 */
	public function respond( string $request_payload ): ?string {
		try {
			$accepted = Free_Library_Supervised_Php_Child_Protocol::accept_request( $request_payload );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( 'accepted' !== ( $accepted['state'] ?? null ) || 'accepted' !== ( $accepted['reason_code'] ?? null ) || ! is_array( $accepted['job_envelope'] ?? null ) || ! self::valid_fingerprint( $accepted['request_fingerprint'] ?? null ) ) {
			return null;
		}

		try {
			$envelope = Free_Library_Managed_Copy_Job_Contract::validate_job_envelope( $accepted['job_envelope'] );
		} catch ( Throwable $exception ) {
			$envelope = null;
		}
		if ( null === $envelope ) {
			return null;
		}

		$resolved = $this->resolve_source_configuration( $envelope );
		if ( 'accepted' !== ( $resolved['state'] ?? null ) ) {
			return $this->response_for_authority( $accepted['request_fingerprint'], self::authority_failure( $resolved['reason'] ?? 'transient_failure' ) );
		}

		try {
			$allowlist = new Free_Library_Local_Mount_Allowlist( $this->configuration['mount_roots'] );
			$analysis  = new Free_Library_Source_Scan_Analysis_Store( $this->wpdb, $this->table_prefix, $this->schema_verifier );
			$readers   = array(
				$resolved['source_uuid'] . ':' . $resolved['configuration_generation'] => new Free_Library_Local_Mount_Import_Reader(
					$resolved['source_uuid'],
					$resolved['configuration_generation'],
					$resolved['mount_alias'],
					$allowlist,
					$analysis
				),
			);

			$stores = array();
			foreach ( $this->configuration['blob_stores'] as $alias => $store_config ) {
				$stores[ $alias ] = new Free_Library_Local_Private_Blob_Store(
					$this->wpdb,
					$this->table_prefix,
					$this->schema_verifier,
					$store_config['store_id'],
					$store_config['label'],
					$store_config['private_root'],
					$store_config['public_roots'],
					$store_config['maximum_blob_bytes']
				);
			}
			$blob_registry = new Free_Library_Blob_Store_Registry( $stores );
			$review        = new Free_Library_Source_Import_Review_Journal( $this->wpdb, $this->table_prefix, $this->schema_verifier );
			$application   = new Free_Library_Source_Import_Application_Journal(
				$this->wpdb,
				$this->table_prefix,
				$this->schema_verifier,
				$review,
				$blob_registry,
				array( 'Free_Library_Policy_Service', 'decide_catalogue_import_apply' )
			);
			$managed_copy  = new Free_Library_Source_Import_Managed_Copy_Handler( $application, $readers );
			$child         = new Free_Library_Managed_Copy_Job_Child( $application, $managed_copy );
		} catch ( Throwable $exception ) {
			return $this->response_for_authority( $accepted['request_fingerprint'], self::authority_failure( 'transient_failure' ) );
		}

		try {
			$response = $child->respond( $request_payload );
		} catch ( Throwable $exception ) {
			$response = null;
		}
		return is_string( $response ) ? $response : $this->response_for_authority( $accepted['request_fingerprint'], self::authority_failure( 'transient_failure' ) );
	}

	/**
	 * Read one exact source row and immutable typed configuration.  This method
	 * intentionally returns only the private mount alias needed for composition.
	 *
	 * @param array<string,mixed> $envelope Previously admitted managed-copy job envelope.
	 * @return array<string,mixed>
	 */
	private function resolve_source_configuration( array $envelope ): array {
		$schema = $this->verify_schema();
		if ( 'accepted' !== $schema['state'] ) {
			return $schema;
		}
		global $wpdb;
		if ( $wpdb !== $this->wpdb || ! isset( $wpdb->prefix ) || $wpdb->prefix !== $this->table_prefix ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'transient_failure',
			);
		}

		$command     = $envelope['command'];
		$source_uuid = $command['source_id'] ?? null;
		$generation  = $command['source_configuration_generation'] ?? null;
		if ( ! self::valid_uuid( $source_uuid ) || ! self::valid_positive_int( $generation ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'invalid_request',
			);
		}
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( ! is_array( $tables ) || ! isset( $tables['catalogue_sources'] ) || ! isset( $tables['source_configurations'] ) || ! self::valid_identifier( $tables['catalogue_sources'] ) || ! self::valid_identifier( $tables['source_configurations'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'not_ready',
			);
		}

		try {
			if ( property_exists( $this->wpdb, 'last_error' ) ) {
				$this->wpdb->last_error = '';
			}
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes from the validated source-boundary descriptor; the UUID remains prepared.
				$query = $this->wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes from the validated source-boundary descriptor; the UUID remains prepared.
					"SELECT source_uuid, source_type, label, enabled, configuration_ref, credential_ref, configuration_generation, readiness_state, readiness_code, cursor_ref, cursor_fingerprint, revision, created_by, updated_by, created_at, updated_at FROM {$tables['catalogue_sources']} WHERE source_uuid = %s LIMIT 1",
					$source_uuid
				);
			if ( ! is_string( $query ) || '' === $query ) {
				return array(
					'state'  => 'rejected',
					'reason' => 'transient_failure',
				);
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SELECT is prepared immediately above with a validated table and bound UUID.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'transient_failure',
			);
		}
		if ( isset( $this->wpdb->last_error ) && '' !== (string) $this->wpdb->last_error ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'transient_failure',
			);
		}
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		$source = self::normalize_source_row( $row );
		if ( null === $source || $source['source_uuid'] !== $source_uuid || 'local_mount' !== $source['source_type'] || 1 !== $source['enabled'] || null !== $source['credential_ref'] || $source['configuration_generation'] !== $generation || 'ready' !== $source['readiness_state'] || ( null !== $source['readiness_code'] && 'accepted' !== $source['readiness_code'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'not_ready',
			);
		}

		try {
			$registry      = new Free_Library_Source_Configuration_Handler_Registry( array( new Free_Library_Local_Mount_Configuration_Handler() ) );
			$store         = new Free_Library_Source_Configuration_Store( $registry );
			$configuration = $store->read(
				array(
					'configuration_generation'     => $source['configuration_generation'],
					'configuration_ref'            => $source['configuration_ref'],
					'configuration_schema_version' => 1,
					'source_type'                  => $source['source_type'],
					'source_uuid'                  => $source['source_uuid'],
				)
			);
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'transient_failure',
			);
		}
		if ( 'accepted' !== ( $configuration['state'] ?? null ) || ! is_string( $configuration['payload'] ?? null ) ) {
			$configuration_reason = $configuration['reason'] ?? null;
			return array(
				'state'  => 'rejected',
				'reason' => in_array( $configuration_reason, array( 'database_unavailable', 'schema_unavailable', 'transient_failure' ), true ) ? 'transient_failure' : 'not_ready',
			);
		}
		try {
			$payload = json_decode( $configuration['payload'], true, 32, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'not_ready',
			);
		}
		if ( ! is_array( $payload ) || array( 'mount_alias' ) !== array_keys( $payload ) || ! self::valid_alias( $payload['mount_alias'] ) || ! array_key_exists( $payload['mount_alias'], $this->configuration['mount_roots'] ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'not_ready',
			);
		}

		return array(
			'state'                    => 'accepted',
			'reason'                   => 'accepted',
			'source_uuid'              => $source['source_uuid'],
			'configuration_generation' => $source['configuration_generation'],
			'mount_alias'              => $payload['mount_alias'],
		);
	}

	/**
	 * Admit the raw verifier report and construct its finite readiness result.
	 *
	 * @return array{state:'accepted'|'rejected',reason:'accepted'|'not_ready'|'transient_failure'}
	 */
	private function verify_schema(): array {
		try {
			$report = is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify();
		} catch ( Throwable $exception ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'transient_failure',
			);
		}
		if ( ! is_array( $report ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'not_ready',
			);
		}
		if ( 'verified' !== ( $report['status'] ?? null ) || 12 !== ( $report['schema_version'] ?? null ) || 12 !== ( $report['target_schema_version'] ?? null ) || true !== ( $report['verified'] ?? null ) ) {
			return array(
				'state'  => 'rejected',
				'reason' => 'not_ready',
			);
		}
		return array(
			'state'  => 'accepted',
			'reason' => 'accepted',
		);
	}

	/**
	 * Admit raw database cells and construct the source fields used by composition.
	 *
	 * @param mixed $row Raw database-port observation to admit.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_source_row( $row ): ?array {
		$keys = array( 'source_uuid', 'source_type', 'label', 'enabled', 'configuration_ref', 'credential_ref', 'configuration_generation', 'readiness_state', 'readiness_code', 'cursor_ref', 'cursor_fingerprint', 'revision', 'created_by', 'updated_by', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || ! self::valid_uuid( $row['source_uuid'] ?? null ) || 'local_mount' !== ( $row['source_type'] ?? null ) || ! self::valid_label( $row['label'] ?? null ) || ! is_string( $row['configuration_ref'] ?? null ) || ! self::valid_configuration_ref( $row['configuration_ref'] ) || null !== ( $row['credential_ref'] ?? null ) || ! is_string( $row['readiness_state'] ?? null ) || ! in_array( $row['readiness_state'], array( 'ready', 'disabled', 'unavailable', 'quarantined', 'incompatible' ), true ) || ( null !== ( $row['readiness_code'] ?? null ) && ! is_string( $row['readiness_code'] ) ) || ( null !== ( $row['cursor_ref'] ?? null ) && ( ! is_string( $row['cursor_ref'] ) || '' === $row['cursor_ref'] || strlen( $row['cursor_ref'] ) > 191 ) ) || ( null !== ( $row['cursor_fingerprint'] ?? null ) && ( ! is_string( $row['cursor_fingerprint'] ) || ! self::valid_fingerprint( $row['cursor_fingerprint'] ) ) ) || ! self::valid_timestamp( $row['created_at'] ?? null ) || ! self::valid_timestamp( $row['updated_at'] ?? null ) ) {
			return null;
		}
		$enabled    = self::database_int( $row['enabled'] ?? null );
		$generation = self::database_int( $row['configuration_generation'] ?? null );
		$revision   = self::database_int( $row['revision'] ?? null );
		$created_by = self::database_int( $row['created_by'] ?? null );
		$updated_by = self::database_int( $row['updated_by'] ?? null );
		if ( null === $enabled || ! in_array( $enabled, array( 0, 1 ), true ) || null === $generation || ! self::valid_positive_int( $generation ) || null === $revision || ! self::valid_positive_int( $revision ) || null === $created_by || ! self::valid_positive_int( $created_by ) || null === $updated_by || ! self::valid_positive_int( $updated_by ) ) {
			return null;
		}
		return array(
			'source_uuid'              => $row['source_uuid'],
			'source_type'              => $row['source_type'],
			'enabled'                  => $enabled,
			'configuration_ref'        => $row['configuration_ref'],
			'credential_ref'           => null,
			'configuration_generation' => $generation,
			'readiness_state'          => $row['readiness_state'],
			'readiness_code'           => $row['readiness_code'],
		);
	}

	/**
	 * Prepare a protocol response from the supplied raw authority result.
	 *
	 * @param string $request_fingerprint Previously admitted protocol request fingerprint.
	 * @param mixed  $result Raw authority result consumed by the existing job contract.
	 */
	private function response_for_authority( string $request_fingerprint, $result ): ?string {
		try {
			$handler_result = Free_Library_Managed_Copy_Job_Contract::from_authority_result( $result );
			$response       = Free_Library_Supervised_Php_Child_Protocol::prepare_response( $request_fingerprint, $handler_result );
		} catch ( Throwable $exception ) {
			return null;
		}
		return 'accepted' === ( $response['state'] ?? null ) && 'accepted' === ( $response['reason_code'] ?? null ) && is_string( $response['payload'] ?? null ) ? $response['payload'] : null;
	}

	/**
	 * Construct the finite authority refusal without source/application payloads.
	 *
	 * @param string $reason Selected finite refusal reason.
	 * @return array{schema_version:int,state:'failed'|'unavailable'|'conflict',application:null,source_id:null,source_configuration_generation:null,reason_code:string}
	 */
	private static function authority_failure( string $reason ): array {
		$reason = in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		return array(
			'schema_version'                  => 1,
			'state'                           => 'conflict' === $reason ? 'conflict' : ( in_array( $reason, array( 'invalid_request', 'not_found', 'forbidden' ), true ) ? 'failed' : 'unavailable' ),
			'application'                     => null,
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'reason_code'                     => $reason,
		);
	}

	/**
	 * Check the raw database dependency for the required capabilities.
	 *
	 * @param mixed $wpdb Generic database object; observations are admitted separately.
	 */
	private static function valid_database( $wpdb ): bool {
		return is_object( $wpdb ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'get_row' ) && method_exists( $wpdb, 'get_results' ) && method_exists( $wpdb, 'get_var' ) && method_exists( $wpdb, 'suppress_errors' );
	}

	/**
	 * Check the supplied string against the permitted site-prefix syntax.
	 *
	 * @param string $value Raw value to validate.
	 */
	private static function valid_table_prefix( string $value ): bool {
		return '' !== $value && strlen( $value ) <= 64 && 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $value );
	}

	/**
	 * Admit a callable or object with the required verification method.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_schema_verifier( $value ): bool {
		return is_callable( $value ) || ( is_object( $value ) && method_exists( $value, 'verify' ) );
	}

	/**
	 * Validate the raw bounded server-side alias.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= self::MAX_ALIAS_BYTES && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value );
	}

	/**
	 * Validate the raw blob-store identifier using the alias syntax.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_store_id( $value ): bool {
		return self::valid_alias( $value );
	}

	/**
	 * Validate the raw bounded label without control characters.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_label( $value ): bool {
		return is_string( $value ) && strlen( $value ) > 0 && strlen( $value ) <= self::MAX_LABEL_BYTES && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/**
	 * Validate the raw absolute path syntax without filesystem I/O.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_absolute_path( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > self::MAX_PATH_BYTES || '/' !== $value[0] || ( strlen( $value ) > 1 && '/' === $value[1] ) || false !== strpos( $value, '\\' ) || false !== strpos( $value, '://' ) || false !== strpos( $value, "\0" ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return false;
		}
		if ( '/' === $value ) {
			return true;
		}
		if ( '/' === substr( $value, -1 ) || false !== strpos( $value, '//' ) ) {
			return false;
		}
		foreach ( explode( '/', substr( $value, 1 ) ) as $component ) {
			if ( '' === $component || '.' === $component || '..' === $component ) {
				return false;
			}
		}
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value );
	}

	/**
	 * Admit raw deployment fields and reconstruct the private child configuration.
	 *
	 * @param mixed $configuration Raw server-only deployment fields, admitted during construction.
	 * @return array<string,mixed>|null
	 */
	private static function validate_configuration( $configuration ): ?array {
		if ( ! is_array( $configuration ) || array( 'schema_version', 'mount_roots', 'blob_stores' ) !== array_keys( $configuration ) || self::SCHEMA_VERSION !== ( $configuration['schema_version'] ?? null ) || ! is_array( $configuration['mount_roots'] ) || ! is_array( $configuration['blob_stores'] ) || count( $configuration['mount_roots'] ) < 1 || count( $configuration['blob_stores'] ) < 1 ) {
			return null;
		}

		$mount_roots = array();
		foreach ( $configuration['mount_roots'] as $alias => $root ) {
			if ( ! is_string( $alias ) || ! self::valid_alias( $alias ) || isset( $mount_roots[ $alias ] ) || ! self::valid_absolute_path( $root ) ) {
				return null;
			}
			$mount_roots[ $alias ] = $root;
		}

		$blob_stores = array();
		foreach ( $configuration['blob_stores'] as $alias => $store ) {
			if ( ! is_string( $alias ) || ! self::valid_alias( $alias ) || isset( $blob_stores[ $alias ] ) || ! is_array( $store ) || array( 'store_id', 'label', 'private_root', 'public_roots', 'maximum_blob_bytes' ) !== array_keys( $store ) || ! self::valid_store_id( $store['store_id'] ) || ! self::valid_label( $store['label'] ) || ! self::valid_absolute_path( $store['private_root'] ) || '/' === $store['private_root'] || ! is_array( $store['public_roots'] ) || count( $store['public_roots'] ) < 1 || ! is_int( $store['maximum_blob_bytes'] ) || $store['maximum_blob_bytes'] < 1 || $store['maximum_blob_bytes'] > Free_Library_Local_Private_Blob_Store::MAX_BLOB_BYTES ) {
				return null;
			}
			$public_roots = array();
			foreach ( $store['public_roots'] as $public_root ) {
				if ( ! self::valid_absolute_path( $public_root ) || in_array( $public_root, $public_roots, true ) ) {
					return null;
				}
				$public_roots[] = $public_root;
			}
			$blob_stores[ $alias ] = array(
				'store_id'           => $store['store_id'],
				'label'              => $store['label'],
				'private_root'       => $store['private_root'],
				'public_roots'       => $public_roots,
				'maximum_blob_bytes' => $store['maximum_blob_bytes'],
			);
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'mount_roots'    => $mount_roots,
			'blob_stores'    => $blob_stores,
		);
	}

	/**
	 * Validate the raw immutable configuration reference.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_configuration_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && 1 === preg_match( '/^cfg_v1_[A-Za-z0-9_-]+$/D', $value );
	}

	/**
	 * Validate the raw canonical SQL identifier.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_identifier( $value ): bool {
		return is_string( $value ) && '' !== $value && 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $value );
	}

	/**
	 * Admit a raw database integer or canonical decimal representation.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function database_int( $value ): ?int {
		return is_int( $value ) ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 19 ? (int) $value : null );
	}

	/**
	 * Validate the raw positive safe integer.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_positive_int( $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= 9007199254740991;
	}

	/**
	 * Validate the raw UTC SQL timestamp without normalization.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value && substr( $value, 0, 4 ) >= '1000';
	}

	/**
	 * Validate the raw lowercase RFC-4122 source UUID.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate the raw SHA-256 fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}
}
