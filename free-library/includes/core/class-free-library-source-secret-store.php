<?php
/**
 * Protected persistence boundary for source-secret envelopes.
 *
 * The registry owns higher-level source transactions.  This store therefore
 * performs one prepared statement at a time, proves current source-schema
 * readiness
 * without writing, and treats exact raw readback as authoritative after every
 * potentially ambiguous mutation.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persist active and revoked envelopes with their exact source context.
 */
final class Free_Library_Source_Secret_Store {
	const SCHEMA_VERSION        = 12;
	const ACTIVE_STATE          = 'active';
	const REVOKED_STATE         = 'revoked';
	const SECRET_REF_PREFIX     = 'sec_v1_';
	const MAX_SECRET_REF_LENGTH = 64;

	/**
	 * Injected source-secret crypto port.
	 *
	 * @var Free_Library_Source_Secret_Crypto
	 */
	private $crypto;

	/**
	 * Injected opaque-reference generator.
	 *
	 * @var callable
	 */
	private $ref_factory;

	/**
	 * Injected UTC timestamp generator.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Injected read-only schema-readiness probe.
	 *
	 * @var callable|null
	 */
	private $schema_verifier;

	/**
	 * Capture the crypto, reference, clock and readiness ports.
	 *
	 * @param Free_Library_Source_Secret_Crypto $crypto Injected source-secret crypto port.
	 * @param callable|null                     $ref_factory Returns one opaque ref.
	 * @param callable|null                     $clock Returns UTC `Y-m-d H:i:s`.
	 * @param callable|null                     $schema_verifier Testable read-only readiness probe.
	 */
	public function __construct( Free_Library_Source_Secret_Crypto $crypto, $ref_factory = null, $clock = null, $schema_verifier = null ) {
		$this->crypto          = $crypto;
		$this->ref_factory     = is_callable( $ref_factory ) ? $ref_factory : static function () {
			return self::SECRET_REF_PREFIX . self::base64url_encode( random_bytes( 18 ) );
		};
		$this->clock           = is_callable( $clock ) ? $clock : static function () {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->schema_verifier = is_callable( $schema_verifier ) ? $schema_verifier : null;
	}

	/**
	 * Create a bound envelope and verify its authoritative readback.
	 *
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @param string $plaintext Requested plaintext for the protected envelope.
	 * @param int    $actor_user_id Explicit positive actor identifier.
	 * @return array<string,mixed>
	 */
	public function create( string $source_uuid, string $secret_kind, string $plaintext, int $actor_user_id ): array {
		return $this->create_secret( $source_uuid, $secret_kind, $plaintext, $actor_user_id );
	}

	/**
	 * Forward the storage alias through the same create boundary.
	 *
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @param string $plaintext Requested plaintext for the protected envelope.
	 * @param int    $actor_user_id Explicit positive actor identifier.
	 * @return array<string,mixed>
	 */
	public function store( string $source_uuid, string $secret_kind, string $plaintext, int $actor_user_id ): array {
		return $this->create_secret( $source_uuid, $secret_kind, $plaintext, $actor_user_id );
	}

	/**
	 * Validate context, persist the envelope and verify exact readback.
	 *
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @param string $plaintext Requested plaintext for the protected envelope.
	 * @param int    $actor_user_id Explicit positive actor identifier.
	 * @return array<string,mixed>
	 */
	private function create_secret( string $source_uuid, string $secret_kind, string $plaintext, int $actor_user_id ): array {
		$ready = $this->ready( 'create' );
		if ( 'ok' !== $ready['status'] ) {
			return $ready;
		}
		$input = self::validate_input( $source_uuid, $secret_kind, $actor_user_id, null );
		if ( 'ok' !== $input['status'] ) {
			return self::failure( 'create', $input['reason_code'] );
		}
		$scope = self::table_scope();
		$table = self::table_name();
		if ( null === $scope || null === $table ) {
			return self::failure( 'create', 'database_unavailable' );
		}
		try {
			$secret_ref = call_user_func( $this->ref_factory );
		} catch ( Throwable $exception ) {
			return self::failure( 'create', 'secret_ref_generation_failed' );
		}
		if ( ! self::valid_secret_ref( $secret_ref ) ) {
			return self::failure( 'create', 'secret_ref_invalid' );
		}
		$sealed = $this->crypto->encrypt( $plaintext, $scope, $source_uuid, $secret_ref, $secret_kind );
		if ( 'ok' !== ( $sealed['status'] ?? null ) ) {
			return self::failure( 'create', self::crypto_reason( $sealed ) );
		}
		$timestamp = $this->timestamp();
		if ( null === $timestamp ) {
			return self::failure( 'create', 'clock_unavailable' );
		}
		$expected = self::row_from_envelope( $sealed, $secret_ref, $source_uuid, $secret_kind, $actor_user_id, $timestamp, 1, self::ACTIVE_STATE );
		if ( null === $expected ) {
			return self::failure( 'create', 'envelope_invalid' );
		}

		$this->clear_last_error();
		try {
			$query = $this->wpdb()->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table was validated by the source-boundary storage descriptor; values remain placeholders.
				"INSERT INTO {$table} (secret_ref, source_uuid, secret_kind, envelope_schema_version, algorithm, key_id, nonce, ciphertext, state, revision, created_by, updated_by, created_at, updated_at) VALUES (%s, %s, %s, %d, %s, %s, %s, %s, %s, %d, %d, %d, %s, %s)",
				$expected['secret_ref'],
				$expected['source_uuid'],
				$expected['secret_kind'],
				$expected['envelope_schema_version'],
				$expected['algorithm'],
				$expected['key_id'],
				$expected['nonce'],
				$expected['ciphertext'],
				$expected['state'],
				$expected['revision'],
				$expected['created_by'],
				$expected['updated_by'],
				$expected['created_at'],
				$expected['updated_at']
			);
			$this->wpdb()->query( $query );
		} catch ( Throwable $exception ) {
			// Exact row readback resolves this write; transaction completion stays with its owner.
		}
		$read = $this->read_row( $secret_ref );
		if ( 'ok' !== $read['status'] ) {
			return self::failure( 'create', 'missing' === $read['reason_code'] ? 'write_unverified' : $read['reason_code'] );
		}
		if ( ! self::rows_match( $read['row'], $expected ) ) {
			return self::failure( 'create', 'secret_ref_conflict' );
		}
		$decrypted = $this->decrypt_row( $read['row'], $scope );
		if ( 'ok' !== $decrypted['status'] || ! hash_equals( $plaintext, $decrypted['plaintext'] ) ) {
			return self::failure( 'create', 'readback_verification_failed' );
		}
		return self::success( 'create', self::ACTIVE_STATE, $secret_ref, 1 );
	}

	/**
	 * Resolve plaintext from the exact active source and kind binding.
	 *
	 * @param string $secret_ref Versioned opaque secret reference.
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @return array<string,mixed>
	 */
	public function resolve( string $secret_ref, string $source_uuid, string $secret_kind ): array {
		$ready = $this->ready( 'resolve' );
		if ( 'ok' !== $ready['status'] ) {
			return $ready;
		}
		$input = self::validate_ref_context( $secret_ref, $source_uuid, $secret_kind );
		if ( 'ok' !== $input['status'] ) {
			return self::failure( 'resolve', $input['reason_code'] );
		}
		$scope = self::table_scope();
		if ( null === $scope || null === self::table_name() ) {
			return self::failure( 'resolve', 'database_unavailable' );
		}
		$read = $this->read_row( $secret_ref );
		if ( 'ok' !== $read['status'] ) {
			return self::failure( 'resolve', 'missing' === $read['reason_code'] ? 'secret_not_found' : $read['reason_code'] );
		}
		$row = $read['row'];
		if ( $row['source_uuid'] !== $source_uuid || $row['secret_kind'] !== $secret_kind ) {
			return self::failure( 'resolve', 'secret_context_mismatch' );
		}
		if ( self::REVOKED_STATE === $row['state'] ) {
			return self::failure( 'resolve', 'secret_revoked' );
		}
		if ( self::ACTIVE_STATE !== $row['state'] ) {
			return self::failure( 'resolve', 'storage_malformed' );
		}
		$decrypted = $this->decrypt_row( $row, $scope );
		if ( 'ok' !== $decrypted['status'] ) {
			return self::failure( 'resolve', self::crypto_reason( $decrypted ) );
		}
		return array(
			'status'     => 'ok',
			'operation'  => 'resolve',
			'state'      => self::ACTIVE_STATE,
			'secret_ref' => $secret_ref,
			'revision'   => $row['revision'],
			'plaintext'  => $decrypted['plaintext'],
		);
	}

	/**
	 * Inspect only the finite lifecycle metadata needed by an owning registry.
	 *
	 * This operation deliberately does not resolve a key or decrypt plaintext;
	 * it remains usable to revoke or replace a credential after key loss.
	 *
	 * @param string $secret_ref Versioned opaque secret reference.
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @return array<string,mixed>
	 */
	public function inspect( string $secret_ref, string $source_uuid, string $secret_kind ): array {
		$ready = $this->ready( 'inspect' );
		if ( 'ok' !== $ready['status'] ) {
			return $ready;
		}
		$input = self::validate_ref_context( $secret_ref, $source_uuid, $secret_kind );
		if ( 'ok' !== $input['status'] ) {
			return self::failure( 'inspect', $input['reason_code'] );
		}
		if ( null === self::table_name() ) {
			return self::failure( 'inspect', 'database_unavailable' );
		}
		$read = $this->read_row( $secret_ref );
		if ( 'ok' !== $read['status'] ) {
			return self::failure( 'inspect', 'missing' === $read['reason_code'] ? 'secret_not_found' : $read['reason_code'] );
		}
		$row = $read['row'];
		if ( $row['source_uuid'] !== $source_uuid || $row['secret_kind'] !== $secret_kind ) {
			return self::failure( 'inspect', 'secret_context_mismatch' );
		}
		if ( self::REVOKED_STATE === $row['state'] ) {
			return self::failure( 'inspect', 'secret_revoked' );
		}
		if ( self::ACTIVE_STATE !== $row['state'] ) {
			return self::failure( 'inspect', 'storage_malformed' );
		}
		return self::success( 'inspect', self::ACTIVE_STATE, $secret_ref, $row['revision'] );
	}

	/**
	 * Replace an active envelope under exact context and revision guards.
	 *
	 * @param string $secret_ref Versioned opaque secret reference.
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @param string $plaintext Requested plaintext for the protected envelope.
	 * @param int    $expected_revision Exact active revision required by the mutation.
	 * @param int    $actor_user_id Explicit positive actor identifier.
	 * @return array<string,mixed>
	 */
	public function rotate( string $secret_ref, string $source_uuid, string $secret_kind, string $plaintext, int $expected_revision, int $actor_user_id ): array {
		$ready = $this->ready( 'rotate' );
		if ( 'ok' !== $ready['status'] ) {
			return $ready;
		}
		$input = self::validate_input( $source_uuid, $secret_kind, $actor_user_id, $expected_revision );
		if ( 'ok' !== $input['status'] || ! self::valid_secret_ref( $secret_ref ) ) {
			return self::failure( 'rotate', ! self::valid_secret_ref( $secret_ref ) ? 'secret_ref_invalid' : $input['reason_code'] );
		}
		$scope = self::table_scope();
		if ( null === $scope || null === self::table_name() ) {
			return self::failure( 'rotate', 'database_unavailable' );
		}
		$read = $this->read_row( $secret_ref );
		if ( 'ok' !== $read['status'] ) {
			return self::failure( 'rotate', 'missing' === $read['reason_code'] ? 'secret_not_found' : $read['reason_code'] );
		}
		$current = $read['row'];
		$context = self::check_current_row( $current, $source_uuid, $secret_kind, $expected_revision, 'rotate' );
		if ( 'ok' !== $context['status'] ) {
			return $context;
		}
		$sealed = $this->crypto->encrypt( $plaintext, $scope, $source_uuid, $secret_ref, $secret_kind );
		if ( 'ok' !== ( $sealed['status'] ?? null ) ) {
			return self::failure( 'rotate', self::crypto_reason( $sealed ) );
		}
		if ( $sealed['nonce'] === $current['nonce'] ) {
			return self::failure( 'rotate', 'nonce_reuse' );
		}
		$timestamp = $this->timestamp();
		if ( null === $timestamp ) {
			return self::failure( 'rotate', 'clock_unavailable' );
		}
		$expected_row = self::row_from_envelope( $sealed, $secret_ref, $source_uuid, $secret_kind, $current['created_by'], $current['created_at'], $expected_revision + 1, self::ACTIVE_STATE, $actor_user_id, $timestamp );
		if ( null === $expected_row ) {
			return self::failure( 'rotate', 'envelope_invalid' );
		}
		$this->update_row( $current, $expected_row );
		$readback = $this->read_row( $secret_ref );
		if ( 'ok' !== $readback['status'] ) {
			return self::failure( 'rotate', 'missing' === $readback['reason_code'] ? 'write_unverified' : $readback['reason_code'] );
		}
		if ( ! self::rows_match( $readback['row'], $expected_row ) ) {
			return self::revision_after_write( $readback['row'], $expected_revision, 'rotate' );
		}
		$decrypted = $this->decrypt_row( $readback['row'], $scope );
		if ( 'ok' !== $decrypted['status'] || ! hash_equals( $plaintext, $decrypted['plaintext'] ) ) {
			return self::failure( 'rotate', 'readback_verification_failed' );
		}
		return self::success( 'rotate', self::ACTIVE_STATE, $secret_ref, $expected_revision + 1 );
	}

	/**
	 * Mark the active revision revoked through exact readback.
	 *
	 * @param string $secret_ref Versioned opaque secret reference.
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @param int    $expected_revision Exact active revision required by the mutation.
	 * @param int    $actor_user_id Explicit positive actor identifier.
	 * @return array<string,mixed>
	 */
	public function revoke( string $secret_ref, string $source_uuid, string $secret_kind, int $expected_revision, int $actor_user_id ): array {
		$ready = $this->ready( 'revoke' );
		if ( 'ok' !== $ready['status'] ) {
			return $ready;
		}
		$input = self::validate_input( $source_uuid, $secret_kind, $actor_user_id, $expected_revision );
		if ( 'ok' !== $input['status'] || ! self::valid_secret_ref( $secret_ref ) ) {
			return self::failure( 'revoke', ! self::valid_secret_ref( $secret_ref ) ? 'secret_ref_invalid' : $input['reason_code'] );
		}
		if ( null === self::table_name() ) {
			return self::failure( 'revoke', 'database_unavailable' );
		}
		$read = $this->read_row( $secret_ref );
		if ( 'ok' !== $read['status'] ) {
			return self::failure( 'revoke', 'missing' === $read['reason_code'] ? 'secret_not_found' : $read['reason_code'] );
		}
		$current = $read['row'];
		$context = self::check_current_row( $current, $source_uuid, $secret_kind, $expected_revision, 'revoke' );
		if ( 'ok' !== $context['status'] ) {
			return $context;
		}
		$timestamp = $this->timestamp();
		if ( null === $timestamp ) {
			return self::failure( 'revoke', 'clock_unavailable' );
		}
		$expected_row               = $current;
		$expected_row['state']      = self::REVOKED_STATE;
		$expected_row['revision']   = $expected_revision + 1;
		$expected_row['updated_by'] = $actor_user_id;
		$expected_row['updated_at'] = $timestamp;
		$this->update_row( $current, $expected_row );
		$readback = $this->read_row( $secret_ref );
		if ( 'ok' !== $readback['status'] ) {
			return self::failure( 'revoke', 'missing' === $readback['reason_code'] ? 'write_unverified' : $readback['reason_code'] );
		}
		if ( ! self::rows_match( $readback['row'], $expected_row ) ) {
			return self::revision_after_write( $readback['row'], $expected_revision, 'revoke' );
		}
		return self::success( 'revoke', self::REVOKED_STATE, $secret_ref, $expected_revision + 1 );
	}

	/**
	 * Require source-schema-v12 readiness for the named operation.
	 *
	 * @param string $operation Finite lifecycle operation label.
	 * @return array<string,mixed>
	 */
	private function ready( string $operation ): array {
		try {
			$report = null !== $this->schema_verifier
				? call_user_func( $this->schema_verifier )
				: ( class_exists( 'Free_Library_Source_Boundary_Migration' ) ? Free_Library_Source_Boundary_Migration::verify() : null );
		} catch ( Throwable $exception ) {
			return self::failure( $operation, 'schema_unavailable' );
		}
		if ( ! is_array( $report ) || true !== ( $report['verified'] ?? false ) || self::SCHEMA_VERSION !== ( $report['schema_version'] ?? null ) || 'verified' !== ( $report['status'] ?? null ) ) {
			return self::failure( $operation, 'schema_unavailable' );
		}
		return array( 'status' => 'ok' );
	}

	/**
	 * Read and normalize one opaque reference without resolving plaintext.
	 *
	 * @param string $secret_ref Versioned opaque secret reference.
	 * @return array<string,mixed>
	 */
	private function read_row( string $secret_ref ): array {
		global $wpdb;
		$table = self::table_name();
		if ( null === $table || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return self::internal_failure( 'database_unavailable' );
		}
		$this->clear_last_error();
		try {
			$row = $wpdb->get_row(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table was validated; secret_ref remains a placeholder.
				$wpdb->prepare( "SELECT secret_ref, source_uuid, secret_kind, envelope_schema_version, algorithm, key_id, nonce, ciphertext, state, revision, created_by, updated_by, created_at, updated_at FROM {$table} WHERE secret_ref = %s LIMIT 1", $secret_ref ),
				defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A'
			);
		} catch ( Throwable $exception ) {
			return self::internal_failure( 'database_unavailable' );
		}
		if ( $this->last_error() ) {
			return self::internal_failure( 'database_unavailable' );
		}
		if ( null === $row ) {
			return self::internal_failure( 'missing' );
		}
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		$normalized = self::normalize_row( $row );
		return null === $normalized ? self::internal_failure( 'storage_malformed' ) : array(
			'status' => 'ok',
			'row'    => $normalized,
		);
	}

	/**
	 * Attempt the exact CAS update; callers decide the result by raw readback.
	 *
	 * @param array<string,mixed> $current Secret-row CAS preimage.
	 * @param array<string,mixed> $desired Secret-row CAS postcondition.
	 * @return void
	 */
	private function update_row( array $current, array $desired ): void {
		$table = self::table_name();
		$wpdb  = $this->wpdb();
		if ( null === $table || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return;
		}
		$this->clear_last_error();
		try {
			$query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table was validated; all update values and CAS predicates remain placeholders.
				"UPDATE {$table} SET key_id = %s, nonce = %s, ciphertext = %s, state = %s, revision = %d, updated_by = %d, updated_at = %s WHERE secret_ref = %s AND source_uuid = %s AND secret_kind = %s AND state = %s AND revision = %d",
				$desired['key_id'],
				$desired['nonce'],
				$desired['ciphertext'],
				$desired['state'],
				$desired['revision'],
				$desired['updated_by'],
				$desired['updated_at'],
				$current['secret_ref'],
				$current['source_uuid'],
				$current['secret_kind'],
				self::ACTIVE_STATE,
				$current['revision']
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The UPDATE is prepared immediately above with exact CAS predicates.
			$wpdb->query( $query );
		} catch ( Throwable $exception ) {
			// Callers perform exact row readback; transaction completion stays with its owner.
		}
	}

	/**
	 * Pass stored envelope fields and their exact binding to the injected crypto port.
	 *
	 * @param array<string,mixed> $row Normalized secret row.
	 * @param string              $scope Validated database-prefix binding scope.
	 * @return array<string,mixed>
	 */
	private function decrypt_row( array $row, string $scope ): array {
		return $this->crypto->decrypt(
			array(
				'envelope_schema_version' => $row['envelope_schema_version'],
				'algorithm'               => $row['algorithm'],
				'key_id'                  => $row['key_id'],
				'nonce'                   => $row['nonce'],
				'ciphertext'              => $row['ciphertext'],
			),
			$scope,
			$row['source_uuid'],
			$row['secret_ref'],
			$row['secret_kind']
		);
	}

	/**
	 * Build the expected stored row from an accepted encryption envelope.
	 *
	 * @param array<string,mixed> $envelope Authenticated-encryption envelope.
	 * @param string              $secret_ref Versioned opaque secret reference.
	 * @param string              $source_uuid Exact source UUID bound into the envelope.
	 * @param string              $secret_kind Canonical kind bound into the envelope.
	 * @param int|null            $created_by Creating actor identifier, or null.
	 * @param string              $created_at Original creation timestamp.
	 * @param int                 $revision Exact stored envelope revision.
	 * @param string              $state Active or revoked lifecycle state.
	 * @param int|null            $updated_by Updating actor, or null to use the creating actor.
	 * @param string|null         $updated_at Update timestamp, or null to use the creation timestamp.
	 * @return array<string,mixed>|null
	 */
	private static function row_from_envelope( array $envelope, string $secret_ref, string $source_uuid, string $secret_kind, ?int $created_by, string $created_at, int $revision, string $state, ?int $updated_by = null, ?string $updated_at = null ): ?array {
		if ( 'ok' !== ( $envelope['status'] ?? null ) || ! isset( $envelope['envelope_schema_version'], $envelope['algorithm'], $envelope['key_id'], $envelope['nonce'], $envelope['ciphertext'] ) ) {
			return null;
		}
		return array(
			'secret_ref'              => $secret_ref,
			'source_uuid'             => $source_uuid,
			'secret_kind'             => $secret_kind,
			'envelope_schema_version' => (int) $envelope['envelope_schema_version'],
			'algorithm'               => (string) $envelope['algorithm'],
			'key_id'                  => (string) $envelope['key_id'],
			'nonce'                   => (string) $envelope['nonce'],
			'ciphertext'              => (string) $envelope['ciphertext'],
			'state'                   => $state,
			'revision'                => $revision,
			'created_by'              => $created_by,
			'updated_by'              => null === $updated_by ? $created_by : $updated_by,
			'created_at'              => $created_at,
			'updated_at'              => null === $updated_at ? $created_at : $updated_at,
		);
	}

	/**
	 * Validate stored envelope fields and active or revoked row metadata.
	 *
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_row( $row ): ?array {
		$keys = array( 'secret_ref', 'source_uuid', 'secret_kind', 'envelope_schema_version', 'algorithm', 'key_id', 'nonce', 'ciphertext', 'state', 'revision', 'created_by', 'updated_by', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || ! self::exact_keys( $row, $keys ) ) {
			return null;
		}
		foreach ( array( 'secret_ref', 'source_uuid', 'secret_kind', 'algorithm', 'key_id', 'nonce', 'ciphertext', 'state', 'created_at', 'updated_at' ) as $key ) {
			if ( ! is_string( $row[ $key ] ) ) {
				return null;
			}
		}
		if ( ! self::valid_secret_ref( $row['secret_ref'] ) || ! self::valid_uuid( $row['source_uuid'] ) || ! self::valid_kind( $row['secret_kind'] ) || ! self::valid_key_id( $row['key_id'] ) || ! self::valid_datetime( $row['created_at'] ) || ! self::valid_datetime( $row['updated_at'] ) ) {
			return null;
		}
		if ( 1 !== (int) $row['envelope_schema_version'] || (string) (int) $row['envelope_schema_version'] !== (string) $row['envelope_schema_version'] || Free_Library_Source_Secret_Crypto::ALGORITHM !== $row['algorithm'] || ! in_array( $row['state'], array( self::ACTIVE_STATE, self::REVOKED_STATE ), true ) ) {
			return null;
		}
		$nonce      = self::base64url_decode( $row['nonce'], 24 );
		$ciphertext = self::base64url_decode( $row['ciphertext'], Free_Library_Source_Secret_Crypto::MAX_PLAINTEXT_BYTES + Free_Library_Source_Secret_Crypto::TAG_BYTES );
		if ( ! self::positive_integer( $row['revision'] ) || ! self::nullable_positive_integer( $row['created_by'] ) || ! self::nullable_positive_integer( $row['updated_by'] ) || null === $nonce || 24 !== strlen( $nonce ) || null === $ciphertext || strlen( $ciphertext ) < Free_Library_Source_Secret_Crypto::TAG_BYTES ) {
			return null;
		}
		return array(
			'secret_ref'              => $row['secret_ref'],
			'source_uuid'             => $row['source_uuid'],
			'secret_kind'             => $row['secret_kind'],
			'envelope_schema_version' => 1,
			'algorithm'               => $row['algorithm'],
			'key_id'                  => $row['key_id'],
			'nonce'                   => $row['nonce'],
			'ciphertext'              => $row['ciphertext'],
			'state'                   => $row['state'],
			'revision'                => (int) $row['revision'],
			'created_by'              => null === $row['created_by'] ? null : (int) $row['created_by'],
			'updated_by'              => null === $row['updated_by'] ? null : (int) $row['updated_by'],
			'created_at'              => $row['created_at'],
			'updated_at'              => $row['updated_at'],
		);
	}

	/**
	 * Check exact source, kind, active state and expected revision.
	 *
	 * @param array<string,mixed> $current Current secret row.
	 * @param string              $source_uuid Exact source UUID bound into the envelope.
	 * @param string              $secret_kind Canonical kind bound into the envelope.
	 * @param int                 $expected_revision Exact active revision required by the mutation.
	 * @param string              $operation Finite lifecycle operation label.
	 * @return array<string,mixed>
	 */
	private static function check_current_row( array $current, string $source_uuid, string $secret_kind, int $expected_revision, string $operation ): array {
		if ( $current['source_uuid'] !== $source_uuid || $current['secret_kind'] !== $secret_kind ) {
			return self::failure( $operation, 'secret_context_mismatch' );
		}
		if ( $current['revision'] !== $expected_revision ) {
			return self::failure( $operation, 'revision_conflict' );
		}
		if ( self::REVOKED_STATE === $current['state'] ) {
			return self::failure( $operation, 'secret_revoked' );
		}
		return self::ACTIVE_STATE === $current['state'] ? array( 'status' => 'ok' ) : self::failure( $operation, 'storage_malformed' );
	}

	/**
	 * Check every expected persisted field by strict equality.
	 *
	 * @param array<string,mixed> $row Read row.
	 * @param array<string,mixed> $expected Exact postcondition.
	 * @return bool
	 */
	private static function rows_match( array $row, array $expected ): bool {
		return self::exact_keys( $row, array_keys( $expected ) ) && $row === $expected;
	}

	/**
	 * Classify a mismatched readback as revision conflict or an unverified write.
	 *
	 * @param array<string,mixed> $row Read row after a failed exact match.
	 * @param int                 $expected_revision Exact active revision required by the mutation.
	 * @param string              $operation Finite lifecycle operation label.
	 * @return array<string,mixed>
	 */
	private static function revision_after_write( array $row, int $expected_revision, string $operation ): array {
		return $row['revision'] > $expected_revision ? self::failure( $operation, 'revision_conflict' ) : self::failure( $operation, 'write_unverified' );
	}

	/**
	 * Read and validate a UTC timestamp from the injected clock.
	 *
	 * @return string|null
	 */
	private function timestamp(): ?string {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_string( $value ) && self::valid_datetime( $value ) ? $value : null;
	}

	/**
	 * Return the available WordPress database object without constructing a connection.
	 *
	 * @return object|null
	 */
	private function wpdb() {
		global $wpdb;
		return is_object( $wpdb ) ? $wpdb : null;
	}

	/**
	 * Reset the exposed database last-error field.
	 *
	 * @return void
	 */
	private function clear_last_error(): void {
		$wpdb = $this->wpdb();
		if ( is_object( $wpdb ) && isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
	}

	/**
	 * Observe nonempty error text on the available database object.
	 *
	 * @return bool
	 */
	private function last_error(): bool {
		$wpdb = $this->wpdb();
		return is_object( $wpdb ) && isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}

	/**
	 * Resolve a validated secret-table identifier from the storage descriptors.
	 *
	 * @return string|null
	 */
	private static function table_name(): ?string {
		if ( ! class_exists( 'Free_Library_Source_Boundary_Storage' ) ) {
			return null;
		}
		try {
			$tables = Free_Library_Source_Boundary_Storage::table_names();
		} catch ( Throwable $exception ) {
			return null;
		}
		$table = is_array( $tables ) ? ( $tables['source_secrets'] ?? null ) : null;
		return is_string( $table ) && strlen( $table ) <= 191 && 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $table ) ? $table : null;
	}

	/**
	 * Validate the available site prefix used as the crypto binding scope.
	 *
	 * @return string|null
	 */
	private static function table_scope(): ?string {
		global $wpdb;
		$prefix = is_object( $wpdb ) && isset( $wpdb->prefix ) ? $wpdb->prefix : null;
		return is_string( $prefix ) && '' !== $prefix && strlen( $prefix ) <= 191 && 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $prefix ) ? $prefix : null;
	}

	/**
	 * Validate source identity, kind, positive actor and optional revision.
	 *
	 * @param string   $source_uuid Exact source UUID bound into the envelope.
	 * @param string   $secret_kind Canonical kind bound into the envelope.
	 * @param int      $actor_user_id Explicit positive actor identifier.
	 * @param int|null $revision Revision candidate, or null when not required.
	 * @return array<string,mixed>
	 */
	private static function validate_input( string $source_uuid, string $secret_kind, int $actor_user_id, ?int $revision ): array {
		if ( ! self::valid_uuid( $source_uuid ) ) {
			return self::failure_input( 'source_uuid_invalid' );
		}
		if ( ! self::valid_kind( $secret_kind ) ) {
			return self::failure_input( 'secret_kind_invalid' );
		}
		if ( $actor_user_id <= 0 ) {
			return self::failure_input( 'actor_invalid' );
		}
		if ( null !== $revision && $revision <= 0 ) {
			return self::failure_input( 'revision_invalid' );
		}
		return array( 'status' => 'ok' );
	}

	/**
	 * Validate the opaque reference and its source and kind context.
	 *
	 * @param string $secret_ref Versioned opaque secret reference.
	 * @param string $source_uuid Exact source UUID bound into the envelope.
	 * @param string $secret_kind Canonical kind bound into the envelope.
	 * @return array<string,mixed>
	 */
	private static function validate_ref_context( string $secret_ref, string $source_uuid, string $secret_kind ): array {
		if ( ! self::valid_secret_ref( $secret_ref ) ) {
			return self::failure_input( 'secret_ref_invalid' );
		}
		return self::validate_input( $source_uuid, $secret_kind, 1, null );
	}

	/**
	 * Check the accepted lowercase UUID identifier format.
	 *
	 * @param mixed $value UUID candidate.
	 * @return bool
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Check bounded canonical secret-kind labels.
	 *
	 * @param mixed $value Canonical secret-kind candidate.
	 * @return bool
	 */
	private static function valid_kind( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 32 && 1 === preg_match( '/^[a-z][a-z0-9_]*$/D', $value );
	}

	/**
	 * Check bounded nonempty key-provider identifier text.
	 *
	 * @param mixed $value Key-provider identifier candidate.
	 * @return bool
	 */
	private static function valid_key_id( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && '' !== $value && 1 === preg_match( '/^[A-Za-z0-9._-]+$/D', $value );
	}

	/**
	 * Check the bounded versioned opaque-secret reference.
	 *
	 * @param mixed $value Versioned opaque-reference candidate.
	 * @return bool
	 */
	private static function valid_secret_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= self::MAX_SECRET_REF_LENGTH && 1 === preg_match( '/^sec_v1_[A-Za-z0-9_-]+$/D', $value );
	}

	/**
	 * Check UTC SQL datetime syntax and calendar round-trip.
	 *
	 * @param mixed $value UTC SQL datetime candidate.
	 * @return bool
	 */
	private static function valid_datetime( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $date instanceof DateTimeImmutable && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Accept a positive native integer or canonical positive decimal string.
	 *
	 * @param mixed $value Positive integer or canonical decimal candidate.
	 * @return bool
	 */
	private static function positive_integer( $value ): bool {
		return ( is_int( $value ) && $value > 0 ) || ( is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) );
	}

	/**
	 * Accept null or the existing positive-integer representation.
	 *
	 * @param mixed $value Optional positive integer candidate.
	 * @return bool
	 */
	private static function nullable_positive_integer( $value ): bool {
		return null === $value || self::positive_integer( $value );
	}

	/**
	 * Compare sorted stored-field names with the expected key set.
	 *
	 * @param array<string,mixed> $value Candidate envelope or row.
	 * @param array<int,string>   $keys Exact key set.
	 * @return bool
	 */
	private static function exact_keys( array $value, array $keys ): bool {
		$actual = array_keys( $value );
		sort( $actual );
		sort( $keys );
		return $actual === $keys;
	}

	/**
	 * Decode canonical bounded unpadded base64url data.
	 *
	 * @param mixed $value Candidate encoded value.
	 * @param int   $maximum_bytes Maximum permitted decoded byte length.
	 * @return string|null
	 */
	private static function base64url_decode( $value, int $maximum_bytes ) {
		if ( ! is_string( $value ) || '' === $value || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) || 1 === strlen( $value ) % 4 ) {
			return null;
		}
		$decoded = base64_decode( strtr( $value, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 ), true );
		return false !== $decoded && strlen( $decoded ) <= $maximum_bytes && self::base64url_encode( $decoded ) === $value ? $decoded : null;
	}

	/**
	 * Encode bytes as canonical unpadded base64url text.
	 *
	 * @param string $value Bytes to encode.
	 * @return string
	 */
	private static function base64url_encode( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/**
	 * Build the finite lifecycle operation result.
	 *
	 * @param string $operation Finite lifecycle operation label.
	 * @param string $state Active or revoked lifecycle state.
	 * @param string $secret_ref Versioned opaque secret reference.
	 * @param int    $revision Exact stored envelope revision.
	 * @return array<string,mixed>
	 */
	private static function success( string $operation, string $state, string $secret_ref, int $revision ): array {
		return array(
			'status'     => 'ok',
			'operation'  => $operation,
			'state'      => $state,
			'secret_ref' => $secret_ref,
			'revision'   => $revision,
		);
	}

	/**
	 * Build the operation error with a whitelisted reason.
	 *
	 * @param string $operation Finite lifecycle operation label.
	 * @param string $reason_code Operation-specific finite failure reason.
	 * @return array<string,string>
	 */
	private static function failure( string $operation, string $reason_code ): array {
		$allowed = array(
			'actor_invalid',
			'clock_unavailable',
			'database_unavailable',
			'envelope_invalid',
			'key_unavailable',
			'missing',
			'nonce_reuse',
			'readback_verification_failed',
			'revision_conflict',
			'revision_invalid',
			'schema_unavailable',
			'secret_context_mismatch',
			'secret_not_found',
			'secret_ref_conflict',
			'secret_ref_generation_failed',
			'secret_ref_invalid',
			'secret_revoked',
			'secret_kind_invalid',
			'source_uuid_invalid',
			'storage_malformed',
			'write_unverified',
			'primitive_unavailable',
			'provider_unavailable',
			'provider_invalid',
			'key_invalid',
			'key_id_invalid',
			'key_id_mismatch',
			'canonical_json_unavailable',
			'canonical_json_failed',
			'canonical_json_invalid',
			'hkdf_failed',
			'nonce_generation_failed',
			'encryption_failed',
			'encoding_invalid',
			'decryption_failed',
		);
		return array(
			'status'      => 'error',
			'operation'   => $operation,
			'reason_code' => in_array( $reason_code, $allowed, true ) ? $reason_code : 'database_unavailable',
		);
	}

	/**
	 * Build the finite input-admission error.
	 *
	 * @param string $reason_code Operation-specific finite failure reason.
	 * @return array<string,string>
	 */
	private static function failure_input( string $reason_code ): array {
		return array(
			'status'      => 'error',
			'reason_code' => $reason_code,
		);
	}

	/**
	 * Build the finite internal storage-read error.
	 *
	 * @param string $reason_code Operation-specific finite failure reason.
	 * @return array<string,string>
	 */
	private static function internal_failure( string $reason_code ): array {
		return array(
			'status'      => 'error',
			'reason_code' => $reason_code,
		);
	}

	/**
	 * Select the crypto result reason or the existing failure fallback.
	 *
	 * @param array<string,mixed> $result Crypto result.
	 * @return string
	 */
	private static function crypto_reason( array $result ): string {
		return is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'encryption_failed';
	}
}
