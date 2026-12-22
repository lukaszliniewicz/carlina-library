<?php
/**
 * Detached source-schema managed-blob store for private local bytes.
 *
 * This class is intentionally not composed by plugin bootstrap.  It owns a
 * small, server-only filesystem/database boundary and does not know about
 * routes, policy, catalogue bindings, WordPress uploads, or legacy media.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Blob_Store' ) ) {
	require_once __DIR__ . '/interface-free-library-blob-store.php';
}

/**
 * Store private local blobs behind the source-schema managed-blob boundary.
 */
final class Free_Library_Local_Private_Blob_Store implements Free_Library_Blob_Store {
	/**
	 * Schema version declared by this blob-store boundary.
	 */
	const SCHEMA_VERSION = 1;
	/**
	 * Source schema version required by this blob store.
	 */
	const SOURCE_SCHEMA_VERSION = 13;
	/**
	 * Stable store-kind value returned in managed references.
	 */
	const STORE_KIND = 'local_private';
	/**
	 * Maximum blob size accepted by this store in bytes.
	 */
	const MAX_BLOB_BYTES = 2147483648;
	/**
	 * Byte count requested for each blob stream read.
	 */
	const CHUNK_BYTES = 8192;

	/**
	 * WordPress-compatible database port used for managed-blob rows.
	 *
	 * @var object
	 */
	private $wpdb;

	/**
	 * Validated site prefix used to derive the managed-blob table name.
	 *
	 * @var string
	 */
	private $table_prefix;

	/**
	 * Read-only proof provider for the source schema version.
	 *
	 * @var callable|object
	 */
	private $schema_verifier;

	/**
	 * Stable server-only identity for this private blob store.
	 *
	 * @var string
	 */
	private $store_id;

	/**
	 * Bounded label included in the store descriptor.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Configured private directory for managed blob files.
	 *
	 * @var string
	 */
	private $private_root;

	/**
	 * Configured public and web roots checked for unsafe overlap.
	 *
	 * @var array
	 * @phpstan-var array<int,string>
	 */
	private $public_roots;

	/**
	 * Largest blob size accepted by this store.
	 *
	 * @var int
	 */
	private $maximum_blob_bytes;

	/**
	 * Callable that supplies blob UUID values.
	 *
	 * @var callable
	 */
	private $uuid_factory;

	/**
	 * Callable that supplies UTC database timestamps.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Callable that supplies opaque temporary-file tokens.
	 *
	 * @var callable
	 */
	private $temporary_token_factory;

	/**
	 * Configured filesystem operations used by this store.
	 *
	 * @var array
	 * @phpstan-var array<string,callable>
	 */
	private $filesystem;

	/**
	 * Validate only lexical/dependency shape. In particular, this constructor must not call the schema
	 * verifier or inspect either configured root.
	 *
	 * @param object        $wpdb WordPress-compatible database port.
	 * @param string        $table_prefix Site prefix, normally `wp_`.
	 * @param mixed         $schema_verifier Exact read-only source-schema proof.
	 * @param string        $store_id Stable server-only store identity.
	 * @param string        $label Bounded display label.
	 * @param string        $private_root Existing private directory.
	 * @param array         $public_roots Existing public/web roots.
	 * @phpstan-param array<mixed,mixed> $public_roots
	 * @param int           $maximum_blob_bytes Maximum accepted blob size.
	 * @param callable|null $uuid_factory Lowercase RFC-4122 UUID source.
	 * @param callable|null $clock UTC `Y-m-d H:i:s` source.
	 * @param callable|null $temporary_token_factory Opaque filename token source.
	 * @param array         $filesystem Native filesystem seams.
	 * @phpstan-param array<mixed,mixed> $filesystem
	 * @throws InvalidArgumentException When a database port, schema verifier, store setting, or filesystem seam is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier, string $store_id, string $label, string $private_root, array $public_roots, int $maximum_blob_bytes = self::MAX_BLOB_BYTES, $uuid_factory = null, $clock = null, $temporary_token_factory = null, array $filesystem = array() ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) ) {
			throw new InvalidArgumentException( 'Invalid database port.' );
		}
		if ( '' === $table_prefix || strlen( $table_prefix ) > 64 || 1 !== preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) ) {
			throw new InvalidArgumentException( 'Invalid table prefix.' );
		}
		if ( ! is_callable( $schema_verifier ) && ( ! is_object( $schema_verifier ) || ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid schema verifier.' );
		}
		if ( ! self::valid_store_id( $store_id ) || ! self::valid_label( $label ) || ! self::valid_absolute_path( $private_root ) || '/' === $private_root || $maximum_blob_bytes < 1 || $maximum_blob_bytes > self::MAX_BLOB_BYTES ) {
			throw new InvalidArgumentException( 'Invalid local private blob store configuration.' );
		}
		if ( count( $public_roots ) < 1 ) {
			throw new InvalidArgumentException( 'Invalid local private public roots.' );
		}
		foreach ( $public_roots as $public_root ) {
			if ( ! is_string( $public_root ) || ! self::valid_absolute_path( $public_root ) ) {
				throw new InvalidArgumentException( 'Invalid local private public roots.' );
			}
		}

		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'lstat'          => 'lstat',
			'realpath'       => 'realpath',
			'is_readable'    => 'is_readable',
			'is_writable'    => 'is_writable',
			'mkdir'          => 'mkdir',
			'chmod'          => 'chmod',
			'fopen'          => 'fopen',
			'fstat'          => 'fstat',
			'fread'          => 'fread',
			'fwrite'         => 'fwrite',
			'fflush'         => 'fflush',
			'fsync'          => static function ( $handle ) {
				return function_exists( 'fsync' ) ? fsync( $handle ) : true;
			},
			'fclose'         => 'fclose',
			'unlink'         => 'unlink',
			'link'           => 'link',
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid local private filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}

		$this->wpdb                    = $wpdb;
		$this->table_prefix            = substr( $table_prefix, -strlen( 'free_library_' ) ) === 'free_library_' ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier         = $schema_verifier;
		$this->store_id                = $store_id;
		$this->label                   = $label;
		$this->private_root            = $private_root;
		$this->public_roots            = array_values( $public_roots );
		$this->maximum_blob_bytes      = $maximum_blob_bytes;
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
		$this->temporary_token_factory = is_callable( $temporary_token_factory ) ? $temporary_token_factory : static function (): string {
			return bin2hex( random_bytes( 16 ) );
		};
		$this->filesystem              = $defaults;
	}

	/**
	 * Return the stable descriptor for this private blob store.
	 *
	 * @return array The store descriptor fields and schema versions.
	 * @phpstan-return array<string,mixed>
	 */
	public function descriptor(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'store_id'       => $this->store_id,
			'store_kind'     => self::STORE_KIND,
			'label'          => $this->label,
			'capabilities'   => array(
				'schema_version' => self::SCHEMA_VERSION,
				'values'         => array( 'put', 'stat', 'read' ),
			),
			'readiness'      => $this->readiness(),
		);
	}

	/**
	 * Check source-schema readiness and report the store state.
	 *
	 * @return array The schema version, readiness state, and reason code.
	 * @phpstan-return array<string,mixed>
	 */
	public function readiness(): array {
		$checked_at = $this->now();
		$ready      = $this->schema_ready();
		if ( null !== $ready ) {
			return $this->readiness_result( 'unavailable', 'not_ready', $checked_at );
		}
		$roots = $this->validated_roots();
		if ( 'ok' !== ( $roots['state'] ?? null ) ) {
			$state = 'conflict' === ( $roots['state'] ?? null ) ? 'incompatible' : 'unavailable';
			return $this->readiness_result( $state, self::finite_reason( $roots['reason_code'] ?? null, 'not_ready' ), $checked_at );
		}
		return $this->readiness_result( 'ready', 'accepted', $checked_at );
	}

	/**
	 * Import one exact schema-v1 stream request.
	 *
	 * @param array $blob_put_request Validated blob-put request carrying the content handle and declared integrity fields.
	 * @phpstan-param array<string,mixed> $blob_put_request
	 * @return array The finite put result and managed reference when available.
	 * @phpstan-return array<string,mixed>
	 */
	public function put( array $blob_put_request ): array {
		$validated = self::validate_put_request( $blob_put_request, $this->maximum_blob_bytes );
		if ( null === $validated ) {
			return self::result( 'failed', null, 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::result( 'unavailable', null, 'not_ready' );
		}
		$roots = $this->validated_roots();
		if ( 'ok' !== ( $roots['state'] ?? null ) ) {
			return self::result( $roots['state'], null, self::finite_reason( $roots['reason_code'] ?? null, 'not_ready' ) );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}

		$store_fingerprint = hash( 'sha256', $this->store_id );
		$object_ref        = 'put-v1-' . $validated['idempotency_fingerprint'];
		$existing          = $this->read_row( $tables['managed_blobs'], $store_fingerprint, $validated['idempotency_fingerprint'] );
		if ( 'database_error' === ( $existing['state'] ?? null ) ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}
		$row = null;
		if ( 'accepted' === ( $existing['state'] ?? null ) ) {
			$row = $existing['row'];
			if ( ! $this->matches_request( $row, $validated, $store_fingerprint, $object_ref ) ) {
				return self::result( 'conflict', null, 'conflict' );
			}
			if ( 'quarantined' === $row['lifecycle_state'] ) {
				return self::result( 'conflict', $this->managed_ref( $row ), 'quarantined' );
			}
			if ( 'available' === $row['lifecycle_state'] ) {
				$target = $this->validated_object_path( $roots['path'], $validated['idempotency_fingerprint'], $roots['private_stat'] );
				if ( null === $target ) {
					return self::result( 'unavailable', $this->managed_ref( $row ), 'not_ready' );
				}
				$target_state = $this->existing_target_state( $target, $validated['size_bytes'], $validated['integrity'] );
				if ( 'match' === $target_state ) {
					return self::result( 'ok', $this->managed_ref( $row ), 'accepted' );
				}
				return self::result( 'unavailable', $this->managed_ref( $row ), 'transient_failure' );
			}
			if ( 'pending' !== $row['lifecycle_state'] ) {
				return self::result( 'conflict', null, 'conflict' );
			}
		} else {
			$uuid = $this->new_uuid();
			$now  = $this->now();
			if ( null === $uuid || null === $now ) {
				return self::result( 'unavailable', null, 'transient_failure' );
			}
			$insert = $this->insert_pending( $tables['managed_blobs'], $validated, $store_fingerprint, $object_ref, $uuid, $now );
			if ( 'duplicate' === ( $insert['state'] ?? null ) ) {
				$existing = $this->read_row( $tables['managed_blobs'], $store_fingerprint, $validated['idempotency_fingerprint'] );
				if ( 'accepted' !== ( $existing['state'] ?? null ) || ! $this->matches_request( $existing['row'], $validated, $store_fingerprint, $object_ref ) ) {
					return self::result( 'conflict', null, 'conflict' );
				}
				$row = $existing['row'];
			} elseif ( 'inserted' === ( $insert['state'] ?? null ) ) {
				$readback = $this->read_row_by_uuid( $tables['managed_blobs'], $uuid );
				if ( 'accepted' !== ( $readback['state'] ?? null ) || ! $this->matches_initial( $readback['row'], $validated, $store_fingerprint, $object_ref, $uuid, $now ) ) {
					return self::result( 'unavailable', null, 'transient_failure' );
				}
				$row = $readback['row'];
			} else {
				return self::result( 'unavailable', null, 'transient_failure' );
			}
		}

		$layout = $this->ensure_layout( $roots['path'], $validated['idempotency_fingerprint'] );
		if ( 'ok' !== ( $layout['state'] ?? null ) ) {
			return self::result( 'unavailable', $this->managed_ref( $row ), self::finite_reason( $layout['reason_code'] ?? null, 'not_ready' ) );
		}
		$target = $this->validated_object_path( $roots['path'], $validated['idempotency_fingerprint'], $roots['private_stat'] );
		if ( null === $target ) {
			return self::result( 'unavailable', $this->managed_ref( $row ), 'not_ready' );
		}
		$target_state = $this->existing_target_state( $target, $validated['size_bytes'], $validated['integrity'] );
		if ( 'match' === $target_state ) {
			return $this->make_available( $tables['managed_blobs'], $row, $validated, $target );
		}
		if ( 'conflict' === $target_state ) {
			$quarantined = $this->quarantine( $tables['managed_blobs'], $row );
			return null === $quarantined
				? self::result( 'unavailable', $this->managed_ref( $row ), 'transient_failure' )
				: self::result( 'conflict', $this->managed_ref( $quarantined ), 'quarantined' );
		}

		$temp = $this->create_temp( $roots['path'], $roots['private_stat'] );
		if ( null === $temp ) {
			return self::result( 'unavailable', $this->managed_ref( $row ), 'transient_failure' );
		}
		$stream = $this->stream_to_temp( $validated['content_handle'], $temp, $validated['size_bytes'], $validated['integrity'] );
		if ( 'ok' !== ( $stream['state'] ?? null ) ) {
			$this->remove_temp( $temp );
			return self::result( 'failed', $this->managed_ref( $row ), self::finite_reason( $stream['reason_code'] ?? null, 'invalid_request' ) );
		}
		$revalidated_target = $this->validated_object_path( $roots['path'], $validated['idempotency_fingerprint'], $roots['private_stat'] );
		if ( null === $revalidated_target || ! hash_equals( $target, $revalidated_target ) ) {
			$this->remove_temp( $temp );
			return self::result( 'unavailable', $this->managed_ref( $row ), 'not_ready' );
		}
		$target_state = $this->existing_target_state( $target, $validated['size_bytes'], $validated['integrity'] );
		if ( 'match' === $target_state ) {
			$this->remove_temp( $temp );
			return $this->make_available( $tables['managed_blobs'], $row, $validated, $target );
		}
		if ( 'conflict' === $target_state || ! $this->publish( $temp, $target, $roots['path'], $validated['idempotency_fingerprint'], $roots['private_stat'] ) ) {
			$this->remove_temp( $temp );
			if ( 'conflict' === $target_state ) {
				$quarantined = $this->quarantine( $tables['managed_blobs'], $row );
				return null === $quarantined
					? self::result( 'unavailable', $this->managed_ref( $row ), 'transient_failure' )
					: self::result( 'conflict', $this->managed_ref( $quarantined ), 'quarantined' );
			}
			return self::result( 'unavailable', $this->managed_ref( $row ), 'transient_failure' );
		}
		$revalidated_target = $this->validated_object_path( $roots['path'], $validated['idempotency_fingerprint'], $roots['private_stat'] );
		if ( null === $revalidated_target || ! hash_equals( $target, $revalidated_target ) || 'match' !== $this->existing_target_state( $target, $validated['size_bytes'], $validated['integrity'] ) ) {
			$quarantined = $this->quarantine( $tables['managed_blobs'], $row );
			return null === $quarantined
				? self::result( 'unavailable', $this->managed_ref( $row ), 'transient_failure' )
				: self::result( 'conflict', $this->managed_ref( $quarantined ), 'quarantined' );
		}
		return $this->make_available( $tables['managed_blobs'], $row, $validated, $target );
	}

	/**
	 * Inspect one available private blob without repairing it.
	 *
	 * @param array $managed_blob_ref Managed reference whose stored blob is inspected.
	 * @phpstan-param array<string,mixed> $managed_blob_ref
	 * @return array The finite inspection result and metadata when available.
	 * @phpstan-return array<string,mixed>
	 */
	public function stat( array $managed_blob_ref ): array {
		if ( null !== self::validate_ref( $managed_blob_ref ) ) {
			return self::result( 'failed', null, 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::result( 'unavailable', null, 'not_ready' );
		}
		$roots = $this->validated_roots();
		if ( 'ok' !== ( $roots['state'] ?? null ) ) {
			return self::result( $roots['state'], null, self::finite_reason( $roots['reason_code'] ?? null, 'not_ready' ) );
		}
		$read = $this->read_row_by_uuid( $this->tables()['managed_blobs'], $managed_blob_ref['blob_id'] );
		if ( 'not_found' === ( $read['state'] ?? null ) ) {
			return self::result( 'unavailable', null, 'not_found' );
		}
		if ( 'accepted' !== ( $read['state'] ?? null ) || ! $this->matches_ref( $read['row'], $managed_blob_ref ) ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}
		if ( 'available' !== $read['row']['lifecycle_state'] ) {
			return self::result( 'unavailable', $this->managed_ref( $read['row'] ), 'not_ready' );
		}
		$target = $this->validated_object_path( $roots['path'], $read['row']['object_ref_fingerprint'], $roots['private_stat'] );
		if ( null === $target ) {
			return self::result( 'unavailable', $this->managed_ref( $read['row'] ), 'not_ready' );
		}
		if ( 'match' !== $this->existing_target_state( $target, $read['row']['size_bytes'], $read['row']['integrity_fingerprint'] ) ) {
			return self::result( 'unavailable', $this->managed_ref( $read['row'] ), 'transient_failure' );
		}
		return self::result( 'ok', $this->managed_ref( $read['row'] ), 'accepted' );
	}

	/**
	 * Open one delivery-owned handle after validating the exact context.
	 *
	 * @param array $managed_blob_ref Managed reference identifying the requested content.
	 * @phpstan-param array<string,mixed> $managed_blob_ref
	 * @param array $delivery_access_context Operation context supplied by the caller for this read.
	 * @phpstan-param array<string,mixed> $delivery_access_context
	 * @return array The read result and delivery handle when the request succeeds.
	 * @phpstan-return array<string,mixed>
	 */
	public function open_read( array $managed_blob_ref, array $delivery_access_context ): array {
		if ( null !== self::validate_ref( $managed_blob_ref ) || null !== self::validate_context( $delivery_access_context ) ) {
			return self::read_result( 'failed', null, null, null, null, 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::read_result( 'unavailable', null, null, null, null, 'not_ready' );
		}
		$roots = $this->validated_roots();
		if ( 'ok' !== ( $roots['state'] ?? null ) ) {
			return self::read_result( $roots['state'], null, null, null, null, self::finite_reason( $roots['reason_code'] ?? null, 'not_ready' ) );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::read_result( 'unavailable', null, null, null, null, 'transient_failure' );
		}
		$read = $this->read_row_by_uuid( $tables['managed_blobs'], $managed_blob_ref['blob_id'] );
		if ( 'not_found' === ( $read['state'] ?? null ) ) {
			return self::read_result( 'unavailable', null, null, null, null, 'not_found' );
		}
		if ( 'accepted' !== ( $read['state'] ?? null ) || ! $this->matches_ref( $read['row'], $managed_blob_ref ) || 'available' !== $read['row']['lifecycle_state'] ) {
			return self::read_result( 'unavailable', null, null, null, null, 'transient_failure' );
		}
		$target = $this->validated_object_path( $roots['path'], $read['row']['object_ref_fingerprint'], $roots['private_stat'] );
		if ( null === $target ) {
			return self::read_result( 'unavailable', null, null, null, null, 'not_ready' );
		}
		$before = $this->regular_private_stat( $target );
		if ( null === $before || $before['size'] !== $read['row']['size_bytes'] ) {
			return self::read_result( 'unavailable', null, null, null, null, 'transient_failure' );
		}
		$handle = $this->path_call( 'fopen', $target, 'rb' );
		if ( ! is_resource( $handle ) ) {
			return self::read_result( 'unavailable', null, null, null, null, 'transient_failure' );
		}
		$handle_stat = $this->valid_file_stat( $this->call_fs( 'fstat', $handle ) );
		$digest      = null === $handle_stat ? null : $this->hash_handle( $handle, $read['row']['size_bytes'] );
		$rewound     = false;
		try {
			$rewound = rewind( $handle );
		} catch ( Throwable $exception ) {
			$rewound = false;
		}
		$after_target = $this->validated_object_path( $roots['path'], $read['row']['object_ref_fingerprint'], $roots['private_stat'] );
		$after        = null === $after_target || ! hash_equals( $target, $after_target ) ? null : $this->regular_private_stat( $target );
		if ( null === $handle_stat || null === $digest || ! hash_equals( $read['row']['integrity_fingerprint'], $digest ) || ! $rewound || null === $after || ! self::same_identity( $before, $handle_stat, true ) || ! self::same_identity( $handle_stat, $after, true ) ) {
			$this->close_handle( $handle );
			return self::read_result( 'unavailable', null, null, null, null, 'transient_failure' );
		}
		return self::read_result( 'ok', $handle, $read['row']['media_type'], $read['row']['size_bytes'], $read['row']['integrity_fingerprint'], 'accepted' );
	}

	/**
	 * Validate delete intent without performing deletion.
	 *
	 * @param array $managed_blob_ref Managed reference associated with the deletion request.
	 * @phpstan-param array<string,mixed> $managed_blob_ref
	 * @param array $reference_audit Reference-audit result supplied for review.
	 * @phpstan-param array<string,mixed> $reference_audit
	 * @return array The inert request result; no blob bytes are removed.
	 * @phpstan-return array<string,mixed>
	 */
	public function request_delete( array $managed_blob_ref, array $reference_audit ): array {
		if ( null !== self::validate_ref( $managed_blob_ref ) || null === self::validate_audit( $reference_audit ) ) {
			return self::result( 'failed', null, 'invalid_request' );
		}
		return self::result( 'unavailable', $managed_blob_ref, 'not_ready' );
	}

	/**
	 * Verify the configured source schema and return its report.
	 *
	 * @return array|null The verifier report, or null when verification is unavailable.
	 * @phpstan-return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify();
		} catch ( Throwable $exception ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		if ( ! is_array( $report ) || true !== ( $report['verified'] ?? null ) || 'verify' !== ( $report['phase'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $report['schema_version'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $report['target_schema_version'] ?? null ) || 'verified' !== ( $report['status'] ?? null ) || 'verified' !== ( $report['phase_state'] ?? null ) || 'ready' !== ( $report['schema_state'] ?? null ) || 'valid' !== ( $report['marker_state'] ?? null ) || 'ready' !== ( $report['marker_status'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $report['marker_schema_version'] ?? null ) || ! isset( $report['writes']['tables'], $report['writes']['options'], $report['errors'] ) || array() !== $report['writes']['tables'] || array() !== $report['writes']['options'] || array() !== $report['errors'] ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		return null;
	}

	/**
	 * Derive the managed-blob table name from the validated site prefix.
	 *
	 * @return array|null The managed-blob table map, or null for an invalid prefix.
	 * @phpstan-return array<string,string>|null
	 */
	private function tables(): ?array {
		return 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ? array( 'managed_blobs' => $this->table_prefix . 'managed_blobs' ) : null;
	}

	/**
	 * Validate configured private and public roots before use.
	 *
	 * @return array The validated roots or a bounded failure result.
	 * @phpstan-return array<string,mixed>
	 */
	private function validated_roots(): array {
		$private = $this->probe_private_root();
		if ( 'ok' !== ( $private['state'] ?? null ) ) {
			return $private;
		}
		$public_paths = array();
		foreach ( $this->public_roots as $public_root ) {
			$probe = $this->probe_root( $public_root, false );
			if ( 'ok' !== ( $probe['state'] ?? null ) ) {
				return $probe;
			}
			$public_paths[] = $probe['path'];
		}
		foreach ( $public_paths as $public_path ) {
			if ( self::overlap( $private['path'], $public_path ) ) {
				return array(
					'state'       => 'conflict',
					'reason_code' => 'conflict',
				);
			}
		}
		$private['public_paths'] = $public_paths;
		return $private;
	}

	/**
	 * Probe the configured private storage root.
	 *
	 * @return array The private-root probe result.
	 * @phpstan-return array<string,mixed>
	 */
	private function probe_private_root(): array {
		return $this->probe_root( $this->private_root, true );
	}

	/**
	 * Return a bounded probe result for one configured root.
	 *
	 * @param string $root Configured root path to inspect.
	 * @param bool   $private_root Whether this is the private storage root.
	 * @return array The probe result for the supplied root.
	 * @phpstan-return array<string,mixed>
	 */
	private function probe_root( string $root, bool $private_root ): array {
		if ( '/' === $root && $private_root ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		$current = '';
		$parts   = '/' === $root ? array() : explode( '/', substr( $root, 1 ) );
		$initial = null;
		foreach ( $parts as $index => $part ) {
			$current .= '/' . $part;
			$stat     = $this->path_call( 'lstat', $current );
			if ( ! is_array( $stat ) || self::is_link( $stat ) || ! self::is_directory( $stat ) ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'not_ready',
				);
			}
			if ( count( $parts ) - 1 === $index ) {
				$initial = $stat;
			}
		}
		if ( '/' === $root ) {
			$initial = $this->path_call( 'lstat', '/' );
		}
		$canonical      = $this->path_call( 'realpath', $root );
		$canonical_stat = is_string( $canonical ) ? $this->path_call( 'lstat', $canonical ) : false;
		if ( ! is_string( $canonical ) || ! self::valid_absolute_path( $canonical ) || ! is_array( $initial ) || ! is_array( $canonical_stat ) || self::is_link( $canonical_stat ) || ! self::is_directory( $canonical_stat ) || ! self::same_identity( $initial, $canonical_stat, false ) || ! $this->path_call( 'is_readable', $canonical ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		if ( $private_root && ( ! $this->path_call( 'is_writable', $canonical ) || ! self::private_directory_mode( $canonical_stat ) ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		return array(
			'state'        => 'ok',
			'reason_code'  => 'accepted',
			'path'         => $canonical,
			'stat'         => $canonical_stat,
			'private_stat' => $canonical_stat,
		);
	}

	/**
	 * Create and verify the object and temporary directories beneath a root.
	 *
	 * @param string $root Private root whose object and temporary directories are checked.
	 * @param string $fingerprint Store fingerprint used to validate the root layout.
	 * @return array The layout readiness result for the selected root.
	 * @phpstan-return array<string,mixed>
	 */
	private function ensure_layout( string $root, string $fingerprint ): array {
		$objects = $root . '/objects';
		$tmp     = $root . '/tmp';
		foreach ( array( $objects, $tmp ) as $directory ) {
			if ( ! $this->ensure_private_directory( $directory ) ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'not_ready',
				);
			}
		}
		foreach ( array( $objects . '/' . substr( $fingerprint, 0, 2 ), $objects . '/' . substr( $fingerprint, 0, 2 ) . '/' . substr( $fingerprint, 2, 2 ) ) as $directory ) {
			if ( ! $this->ensure_private_directory( $directory ) ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'not_ready',
				);
			}
		}
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
		);
	}

	/**
	 * Create a directory when absent and verify its private mode.
	 *
	 * @param string $directory Directory path to create or verify.
	 * @return bool True when the directory exists with the required private mode.
	 */
	private function ensure_private_directory( string $directory ): bool {
		$stat = $this->path_call( 'lstat', $directory );
		if ( false === $stat ) {
			if ( ! $this->call_fs( 'mkdir', $directory, 0700, false ) ) {
				$stat = $this->path_call( 'lstat', $directory );
			}
		}
		if ( ! is_array( $stat ) ) {
			$stat = $this->path_call( 'lstat', $directory );
		}
		return is_array( $stat ) && self::is_directory( $stat ) && ! self::is_link( $stat ) && self::private_directory_mode( $stat );
	}

	/**
	 * Derive the deterministic object path for a content fingerprint.
	 *
	 * @param string $root Selected private root.
	 * @param string $fingerprint Validated object fingerprint used in the path.
	 * @return string The deterministic private object path.
	 */
	private function target_path( string $root, string $fingerprint ): string {
		return $root . '/objects/' . substr( $fingerprint, 0, 2 ) . '/' . substr( $fingerprint, 2, 2 ) . '/' . $fingerprint . '.blob';
	}

	/**
	 * Revalidate every generated parent component immediately before use. PHP still cannot make the later
	 * path syscall race-free, so private ownership and mode are part of the boundary rather than a
	 * substitute for this walk.
	 *
	 * @param string $root Configured root for the object.
	 * @param string $fingerprint Validated object fingerprint.
	 * @param array  $expected_root_stat Root stat record captured by the caller.
	 * @phpstan-param array<string,mixed> $expected_root_stat
	 */
	private function validated_object_path( string $root, string $fingerprint, array $expected_root_stat ): ?string {
		if ( ! self::valid_fingerprint( $fingerprint ) ) {
			return null;
		}
		$root_probe = $this->probe_private_root();
		if ( 'ok' !== ( $root_probe['state'] ?? null ) || ! self::same_identity( $expected_root_stat, $root_probe['private_stat'] ?? array(), false ) ) {
			return null;
		}
		$objects = $root . '/objects';
		foreach ( array( $objects, $objects . '/' . substr( $fingerprint, 0, 2 ), $objects . '/' . substr( $fingerprint, 0, 2 ) . '/' . substr( $fingerprint, 2, 2 ) ) as $directory ) {
			if ( ! $this->validated_owned_directory( $directory ) ) {
				return null;
			}
		}
		$after_root = $this->probe_private_root();
		return 'ok' === ( $after_root['state'] ?? null ) && self::same_identity( $expected_root_stat, $after_root['private_stat'] ?? array(), false )
			? $this->target_path( $root, $fingerprint )
			: null;
	}

	/**
	 * Check that a directory resolves to itself and has private ownership mode.
	 *
	 * @param string $directory Directory path to resolve and inspect.
	 * @return bool True when the directory passes the ownership and identity checks.
	 */
	private function validated_owned_directory( string $directory ): bool {
		$stat      = $this->path_call( 'lstat', $directory );
		$canonical = $this->path_call( 'realpath', $directory );
		$after     = is_string( $canonical ) && hash_equals( $directory, $canonical ) ? $this->path_call( 'lstat', $canonical ) : false;
		return is_array( $stat ) && is_array( $after ) && ! self::is_link( $stat ) && ! self::is_link( $after ) && self::private_directory_mode( $stat ) && self::private_directory_mode( $after ) && self::same_identity( $stat, $after, false );
	}

	/**
	 * Create a private temporary file beneath the selected root.
	 *
	 * @param string $root Private root for the temporary file.
	 * @param array  $expected_root_stat Expected stat record for the private root.
	 * @phpstan-param array<string,mixed> $expected_root_stat
	 * @return array|null The temporary-file descriptor, or null when creation fails.
	 * @phpstan-return array<string,mixed>|null
	 */
	private function create_temp( string $root, array $expected_root_stat ) {
		$root_probe = $this->probe_private_root();
		if ( 'ok' !== ( $root_probe['state'] ?? null ) || ! self::same_identity( $expected_root_stat, $root_probe['private_stat'] ?? array(), false ) || ! $this->validated_owned_directory( $root . '/tmp' ) ) {
			return null;
		}
		for ( $attempt = 0; $attempt < 3; $attempt++ ) {
			try {
				$token = call_user_func( $this->temporary_token_factory );
			} catch ( Throwable $exception ) {
				return null;
			}
			if ( ! is_string( $token ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{16,128}$/D', $token ) ) {
				return null;
			}
			$path   = $root . '/tmp/' . $token . '.part';
			$handle = $this->path_call( 'fopen', $path, 'x+b' );
			if ( is_resource( $handle ) ) {
				$this->call_fs( 'chmod', $path, 0600 );
				$handle_stat = $this->valid_file_stat( $this->call_fs( 'fstat', $handle ) );
				$path_stat   = $this->regular_private_stat( $path );
				if ( null === $handle_stat || null === $path_stat || ! self::same_identity( $handle_stat, $path_stat, true ) ) {
					$this->close_handle( $handle );
					$this->path_call( 'unlink', $path );
					return null;
				}
				return array(
					'handle' => $handle,
					'path'   => $path,
				);
			}
		}
		return null;
	}

	/**
	 * Copy the expected source bytes to the temporary file while checking the digest.
	 *
	 * @param resource $source Open content source handle.
	 * @param array    $temp Temporary-file handle and path descriptor.
	 * @phpstan-param array<string,mixed> $temp
	 * @param int      $size Declared content size in bytes.
	 * @param string   $integrity Expected SHA-256 integrity fingerprint.
	 * @return array The stream result with byte count and integrity outcome.
	 * @phpstan-return array<string,mixed>
	 */
	private function stream_to_temp( $source, array $temp, int $size, string $integrity ): array {
		$hash  = hash_init( 'sha256' );
		$count = 0;
		while ( true ) {
			$chunk = $this->call_fs( 'fread', $source, self::CHUNK_BYTES );
			if ( false === $chunk ) {
				$this->close_handle( $temp['handle'] );
				return array(
					'state'       => 'failed',
					'reason_code' => 'transient_failure',
				);
			}
			if ( '' === $chunk ) {
				if ( feof( $source ) ) {
					break;
				}
				$this->close_handle( $temp['handle'] );
				return array(
					'state'       => 'failed',
					'reason_code' => 'transient_failure',
				);
			}
			$count += strlen( $chunk );
			if ( $count > $size || $count > $this->maximum_blob_bytes ) {
				$this->close_handle( $temp['handle'] );
				return array(
					'state'       => 'failed',
					'reason_code' => 'invalid_request',
				);
			}
			hash_update( $hash, $chunk );
			$offset = 0;
			while ( $offset < strlen( $chunk ) ) {
				$written = $this->call_fs( 'fwrite', $temp['handle'], substr( $chunk, $offset ) );
				if ( ! is_int( $written ) || $written < 1 ) {
					$this->close_handle( $temp['handle'] );
					return array(
						'state'       => 'failed',
						'reason_code' => 'transient_failure',
					);
				}
				$offset += $written;
			}
		}
		$digest  = hash_final( $hash );
		$flushed = $this->call_fs( 'fflush', $temp['handle'] );
		$synced  = $this->call_fs( 'fsync', $temp['handle'] );
		$this->close_handle( $temp['handle'] );
		if ( ! $flushed || ! $synced || $count !== $size || ! hash_equals( $integrity, $digest ) ) {
			return array(
				'state'       => 'failed',
				'reason_code' => $count !== $size || ! hash_equals( $integrity, $digest ) ? 'invalid_request' : 'transient_failure',
			);
		}
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
		);
	}

	/**
	 * Publish a temporary blob at its validated deterministic target path.
	 *
	 * @param array  $temp Temporary-file descriptor containing the complete content.
	 * @phpstan-param array<string,mixed> $temp
	 * @param string $target Expected deterministic target path.
	 * @param string $root Private root that owns the target.
	 * @param string $fingerprint Object fingerprint used to revalidate the target path.
	 * @param array  $expected_root_stat Root stat record captured before publication.
	 * @phpstan-param array<string,mixed> $expected_root_stat
	 */
	private function publish( array $temp, string $target, string $root, string $fingerprint, array $expected_root_stat ): bool {
		$revalidated_target = $this->validated_object_path( $root, $fingerprint, $expected_root_stat );
		if ( null === $revalidated_target || ! hash_equals( $target, $revalidated_target ) || null === $this->regular_private_stat( $temp['path'] ) ) {
			return false;
		}
		return (bool) $this->path_call( 'link', $temp['path'], $target ) && (bool) $this->path_call( 'unlink', $temp['path'] );
	}

	/**
	 * Close and remove a temporary blob file when it is present.
	 *
	 * @param array $temp Temporary-file record with the path and optional open handle.
	 * @phpstan-param array<string,mixed> $temp
	 */
	private function remove_temp( array $temp ): void {
		if ( is_resource( $temp['handle'] ?? null ) ) {
			$this->close_handle( $temp['handle'] );
		}
		if ( isset( $temp['path'] ) && is_string( $temp['path'] ) ) {
			$this->path_call( 'unlink', $temp['path'] );
		}
	}

	/**
	 * Classify an existing target by its private-file metadata and content digest.
	 *
	 * @param string $target Existing object path to inspect.
	 * @param int    $size Expected content size in bytes.
	 * @param string $integrity Expected SHA-256 integrity fingerprint.
	 * @return string The finite existing-target state returned by the check.
	 */
	private function existing_target_state( string $target, int $size, string $integrity ): string {
		$stat = $this->regular_private_stat( $target );
		if ( null === $stat ) {
			return false === $this->path_call( 'lstat', $target ) ? 'absent' : 'conflict';
		}
		if ( $stat['size'] !== $size ) {
			return 'conflict';
		}
		return $this->hash_path( $target, $size ) === $integrity ? 'match' : 'conflict';
	}

	/**
	 * Return stat fields only for an owner-private regular file.
	 *
	 * @param string $path Filesystem path to inspect.
	 * @return array|null Validated stat fields, or null when the file is not private and regular.
	 * @phpstan-return array<string,int>|null
	 */
	private function regular_private_stat( string $path ): ?array {
		$stat = $this->path_call( 'lstat', $path );
		if ( ! is_array( $stat ) || self::is_link( $stat ) || ! self::is_regular( $stat ) || ! self::private_file_mode( $stat ) ) {
			return null;
		}
		return $this->valid_file_stat( $stat );
	}

	/**
	 * Open a path and compute a digest for the expected byte count.
	 *
	 * @param string $path File path whose bytes are checked.
	 * @param int    $expected_size Expected number of bytes to hash.
	 * @return string|null The digest for the expected bytes, or null when reading fails.
	 */
	private function hash_path( string $path, int $expected_size ): ?string {
		$handle = $this->path_call( 'fopen', $path, 'rb' );
		if ( ! is_resource( $handle ) ) {
			return null;
		}
		$stat   = $this->valid_file_stat( $this->call_fs( 'fstat', $handle ) );
		$digest = null === $stat || $stat['size'] !== $expected_size ? null : $this->hash_handle( $handle, $expected_size );
		$this->close_handle( $handle );
		return $digest;
	}

	/**
	 * Compute a digest while reading the expected byte count from an open handle.
	 *
	 * @param resource $handle Open file handle to read.
	 * @param int      $expected_size Expected number of bytes to hash.
	 */
	private function hash_handle( $handle, int $expected_size ): ?string {
		$hash  = hash_init( 'sha256' );
		$count = 0;
		while ( true ) {
			$chunk = $this->call_fs( 'fread', $handle, self::CHUNK_BYTES );
			if ( false === $chunk ) {
				return null;
			}
			if ( '' === $chunk ) {
				if ( feof( $handle ) ) {
					break;
				}
				return null;
			}
			$count += strlen( $chunk );
			if ( $count > $expected_size || $count > $this->maximum_blob_bytes ) {
				return null;
			}
			hash_update( $hash, $chunk );
		}
		$digest = hash_final( $hash );
		return $count === $expected_size ? $digest : null;
	}

	/**
	 * Return the result of validating and advancing a pending row.
	 *
	 * @param string $table Validated managed-blob table name.
	 * @param array  $row Current pending database row.
	 * @phpstan-param array<string,mixed> $row
	 * @param array  $request Validated put request associated with the row.
	 * @phpstan-param array<string,mixed> $request
	 * @param string $target Private target path for the blob.
	 * @return array The standard operation result for the lifecycle check.
	 * @phpstan-return array<string,mixed>
	 */
	private function make_available( string $table, array $row, array $request, string $target ): array {
		if ( 'available' === $row['lifecycle_state'] ) {
			return self::result( 'ok', $this->managed_ref( $row ), 'accepted' );
		}
		if ( 'pending' !== $row['lifecycle_state'] ) {
			return self::result( 'conflict', $this->managed_ref( $row ), 'conflict' );
		}
		$now = $this->now();
		if ( null === $now ) {
			return self::result( 'unavailable', $this->managed_ref( $row ), 'transient_failure' );
		}
		$updated  = $this->cas_lifecycle( $table, $row, 'available', $now );
		$readback = $this->read_row_by_uuid( $table, $row['blob_uuid'] );
		if ( 'accepted' !== ( $readback['state'] ?? null ) ) {
			return self::result( 'unavailable', null, 'transient_failure' );
		}
		if ( $updated && 'available' === $readback['row']['lifecycle_state'] && $readback['row']['revision'] === $row['revision'] + 1 && $this->matches_request( $readback['row'], $request, hash( 'sha256', $this->store_id ), 'put-v1-' . $request['idempotency_fingerprint'] ) ) {
			return self::result( 'ok', $this->managed_ref( $readback['row'] ), 'accepted' );
		}
		if ( 'available' === $readback['row']['lifecycle_state'] && $this->matches_request( $readback['row'], $request, hash( 'sha256', $this->store_id ), 'put-v1-' . $request['idempotency_fingerprint'] ) && 'match' === $this->existing_target_state( $target, $request['size_bytes'], $request['integrity'] ) ) {
			return self::result( 'ok', $this->managed_ref( $readback['row'] ), 'accepted' );
		}
		return self::result( 'conflict', $this->managed_ref( $readback['row'] ), 'conflict' );
	}

	/**
	 * Mark a matching pending row quarantined when its update succeeds.
	 *
	 * @param string $table Validated managed-blob table name.
	 * @param array  $row Current pending database row.
	 * @phpstan-param array<string,mixed> $row
	 * @return array|null The updated row, or null when the pending-row condition does not match.
	 * @phpstan-return array<string,mixed>|null
	 */
	private function quarantine( string $table, array $row ): ?array {
		if ( 'pending' !== $row['lifecycle_state'] ) {
			return null;
		}
		$now = $this->now();
		if ( null === $now || ! $this->cas_lifecycle( $table, $row, 'quarantined', $now ) ) {
			return null;
		}
		$readback = $this->read_row_by_uuid( $table, $row['blob_uuid'] );
		if ( 'accepted' !== ( $readback['state'] ?? null ) || 'quarantined' !== $readback['row']['lifecycle_state'] || $row['revision'] + 1 !== $readback['row']['revision'] || $now !== $readback['row']['updated_at'] || ! $this->same_immutable_row( $row, $readback['row'] ) ) {
			return null;
		}
		return $readback['row'];
	}

	/**
	 * Compare immutable fields before and after a row update.
	 *
	 * @param array $before Row snapshot before the lifecycle update.
	 * @phpstan-param array<string,mixed> $before
	 * @param array $after Row snapshot after the lifecycle update.
	 * @phpstan-param array<string,mixed> $after
	 */
	private function same_immutable_row( array $before, array $after ): bool {
		foreach ( array( 'id', 'blob_uuid', 'store_kind', 'store_ref', 'store_ref_fingerprint', 'object_ref', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'created_by', 'updated_by', 'created_at' ) as $field ) {
			if ( ! array_key_exists( $field, $before ) || ! array_key_exists( $field, $after ) || $before[ $field ] !== $after[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Update a pending row only when its current lifecycle state still matches.
	 *
	 * @param string $table Validated managed-blob table name.
	 * @param array  $row Current pending database row.
	 * @phpstan-param array<string,mixed> $row
	 * @param string $state Next lifecycle state to store.
	 * @param string $now UTC update timestamp.
	 */
	private function cas_lifecycle( string $table, array $row, string $state, string $now ): bool {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name derives from the constructor-validated site prefix; every row value remains bound.
		$query = $this->wpdb->prepare( "UPDATE {$table} SET lifecycle_state = %s, revision = revision + 1, updated_at = %s WHERE blob_uuid = %s AND lifecycle_state = 'pending' AND revision = %d", $state, $now, $row['blob_uuid'], $row['revision'] );
		if ( ! is_string( $query ) ) {
			return false;
		}
		$this->clear_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The lifecycle CAS is prepared immediately above with exact predicates.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $result && ! $this->has_error() && 1 === (int) $result;
	}

	/**
	 * Insert the initial pending row for a validated blob request.
	 *
	 * @param string $table Validated managed-blob table name.
	 * @param array  $request Validated put request.
	 * @phpstan-param array<string,mixed> $request
	 * @param string $store_fingerprint Fingerprint of this store identity.
	 * @param string $object_ref Deterministic storage reference for the content.
	 * @param string $uuid UUID assigned to the pending row.
	 * @param string $now UTC creation and update timestamp.
	 * @return array The inserted or recovered pending-row result.
	 * @phpstan-return array<string,mixed>
	 */
	private function insert_pending( string $table, array $request, string $store_fingerprint, string $object_ref, string $uuid, string $now ): array {
		$media_placeholder = null === $request['media_type'] ? 'NULL' : '%s';
		$arguments         = array( $uuid, self::STORE_KIND, $this->store_id, $store_fingerprint, $object_ref, substr( $object_ref, 7 ), $request['integrity'], $request['size_bytes'] );
		if ( null !== $request['media_type'] ) {
			$arguments[] = $request['media_type'];
		}
		$arguments[] = $now;
		$arguments[] = $now;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The validated table name and nullable placeholder are composed locally; every row value remains bound exactly once.
		$query = $this->wpdb->prepare( "INSERT INTO {$table} (blob_uuid, store_kind, store_ref, store_ref_fingerprint, object_ref, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, lifecycle_state, revision, created_by, updated_by, created_at, updated_at) VALUES (%s, %s, %s, %s, %s, %s, 'sha256', %s, %d, {$media_placeholder}, 'pending', 1, NULL, NULL, %s, %s)", $arguments );
		if ( ! is_string( $query ) ) {
			return array( 'state' => 'error' );
		}
		$this->clear_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The pending insert is prepared immediately above with exact values.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'error' );
		}
		if ( false !== $result && ! $this->has_error() && 1 === (int) $result ) {
			return array( 'state' => 'inserted' );
		}
		return $this->is_duplicate_error() ? array( 'state' => 'duplicate' ) : array( 'state' => 'error' );
	}

	/**
	 * Read the row matching one store and object fingerprint.
	 *
	 * @param string $table Validated managed-blob table name.
	 * @param string $store_fingerprint Fingerprint of this store identity.
	 * @param string $object_fingerprint Fingerprint used to locate the row.
	 * @return array The matched database row or an empty result.
	 * @phpstan-return array<string,mixed>
	 */
	private function read_row( string $table, string $store_fingerprint, string $object_fingerprint ): array {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name derives from the constructor-validated site prefix; both fingerprints remain bound.
		$query = $this->wpdb->prepare( "SELECT id, blob_uuid, store_kind, store_ref, store_ref_fingerprint, object_ref, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, lifecycle_state, revision, created_by, updated_by, created_at, updated_at FROM {$table} WHERE store_ref_fingerprint = %s AND object_ref_fingerprint = %s LIMIT 1", $store_fingerprint, $object_fingerprint );
		return $this->read_prepared( $query );
	}

	/**
	 * Read the row matching one blob UUID.
	 *
	 * @param string $table Validated managed-blob table name.
	 * @param string $uuid UUID of the row to read.
	 * @return array The matched database row or an empty result.
	 * @phpstan-return array<string,mixed>
	 */
	private function read_row_by_uuid( string $table, string $uuid ): array {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name derives from the constructor-validated site prefix; the UUID remains bound.
		$query = $this->wpdb->prepare( "SELECT id, blob_uuid, store_kind, store_ref, store_ref_fingerprint, object_ref, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, lifecycle_state, revision, created_by, updated_by, created_at, updated_at FROM {$table} WHERE blob_uuid = %s LIMIT 1", $uuid );
		return $this->read_prepared( $query );
	}

	/**
	 * Read rows through the database port after preparing the query.
	 *
	 * @param mixed $query Prepared database query returned by the database port.
	 * @return array The database port result containing the prepared rows.
	 * @phpstan-return array<string,mixed>
	 */
	private function read_prepared( $query ): array {
		if ( ! is_string( $query ) ) {
			return array( 'state' => 'database_error' );
		}
		$this->clear_error();
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The select is prepared by the exact read helper immediately above.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'database_error' );
		}
		if ( $this->has_error() ) {
			return array( 'state' => 'database_error' );
		}
		if ( null === $row || false === $row ) {
			return array( 'state' => 'not_found' );
		}
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		$normalized = self::normalize_row( $row );
		return null === $normalized ? array( 'state' => 'malformed' ) : array(
			'state' => 'accepted',
			'row'   => $normalized,
		);
	}

	/**
	 * Normalize a database row when its required fields are valid.
	 *
	 * @param array $row Database row to validate and normalize.
	 * @phpstan-param array<string,mixed> $row
	 * @return array|null The normalized row, or null when a required field is invalid.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function normalize_row( array $row ): ?array {
		$required = array( 'id', 'blob_uuid', 'store_kind', 'store_ref', 'store_ref_fingerprint', 'object_ref', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'lifecycle_state', 'revision', 'created_by', 'updated_by', 'created_at', 'updated_at' );
		foreach ( $required as $field ) {
			if ( ! array_key_exists( $field, $row ) ) {
				return null;
			}
		}
		foreach ( array( 'id', 'size_bytes', 'revision' ) as $field ) {
			$value = self::database_int( $row[ $field ] );
			if ( null === $value ) {
				return null;
			}
			$row[ $field ] = $value;
		}
		if ( ! self::valid_uuid( $row['blob_uuid'] ) || ! is_string( $row['store_kind'] ) || ! is_string( $row['store_ref'] ) || ! self::valid_fingerprint( $row['store_ref_fingerprint'] ) || ! is_string( $row['object_ref'] ) || ! self::valid_fingerprint( $row['object_ref_fingerprint'] ) || 'sha256' !== $row['integrity_algorithm'] || ! self::valid_fingerprint( $row['integrity_fingerprint'] ) || $row['size_bytes'] < 1 || ! in_array( $row['lifecycle_state'], array( 'pending', 'available', 'quarantined' ), true ) || $row['revision'] < 1 || ( null !== $row['media_type'] && ! self::valid_media_type( $row['media_type'] ) ) || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) ) {
			return null;
		}
		return $row;
	}

	/**
	 * Compare a stored row with the exact request and object identity.
	 *
	 * @param array  $row Stored row being compared.
	 * @phpstan-param array<string,mixed> $row
	 * @param array  $request Validated put request.
	 * @phpstan-param array<string,mixed> $request
	 * @param string $store_fingerprint Fingerprint of this store identity.
	 * @param string $object_ref Deterministic storage reference.
	 */
	private function matches_request( array $row, array $request, string $store_fingerprint, string $object_ref ): bool {
		return self::STORE_KIND === $row['store_kind'] && hash_equals( $this->store_id, $row['store_ref'] ) && hash_equals( $store_fingerprint, $row['store_ref_fingerprint'] ) && $object_ref === $row['object_ref'] && hash_equals( $request['idempotency_fingerprint'], $row['object_ref_fingerprint'] ) && 'sha256' === $row['integrity_algorithm'] && hash_equals( $request['integrity'], $row['integrity_fingerprint'] ) && $request['size_bytes'] === $row['size_bytes'] && $request['media_type'] === $row['media_type'];
	}

	/**
	 * Check that a row matches the initial pending-row values.
	 *
	 * @param array  $row Stored row being compared.
	 * @phpstan-param array<string,mixed> $row
	 * @param array  $request Validated put request.
	 * @phpstan-param array<string,mixed> $request
	 * @param string $store_fingerprint Fingerprint of this store identity.
	 * @param string $object_ref Deterministic storage reference.
	 * @param string $uuid Expected row UUID.
	 * @param string $now Expected UTC creation and update timestamp.
	 */
	private function matches_initial( array $row, array $request, string $store_fingerprint, string $object_ref, string $uuid, string $now ): bool {
		return $this->matches_request( $row, $request, $store_fingerprint, $object_ref ) && $uuid === $row['blob_uuid'] && 'pending' === $row['lifecycle_state'] && 1 === $row['revision'] && $now === $row['created_at'] && $now === $row['updated_at'];
	}

	/**
	 * Check that a row matches an available managed reference.
	 *
	 * @param array $row Stored row being compared.
	 * @phpstan-param array<string,mixed> $row
	 * @param array $ref Managed reference supplied by the caller.
	 * @phpstan-param array<string,mixed> $ref
	 */
	private function matches_ref( array $row, array $ref ): bool {
		return $this->matches_store_identity( $row ) && $row['blob_uuid'] === $ref['blob_id'] && 'available' === $row['lifecycle_state'] && self::valid_integrity( $ref['integrity'] ) && 'sha256' === $ref['integrity']['algorithm'] && hash_equals( $row['integrity_fingerprint'], $ref['integrity']['fingerprint'] );
	}

	/**
	 * Check the row against this store identity and fingerprint.
	 *
	 * @param array $row Stored row being checked against this store.
	 * @phpstan-param array<string,mixed> $row
	 */
	private function matches_store_identity( array $row ): bool {
		$store_fingerprint = hash( 'sha256', $this->store_id );
		return self::STORE_KIND === $row['store_kind']
			&& hash_equals( $this->store_id, $row['store_ref'] )
			&& hash_equals( $store_fingerprint, $row['store_ref_fingerprint'] )
			&& 'put-v1-' . $row['object_ref_fingerprint'] === $row['object_ref'];
	}

	/**
	 * Build a managed-reference record from a stored row.
	 *
	 * @param array       $row Normalized managed-blob database row.
	 * @phpstan-param array<string,mixed> $row
	 * @param string|null $lifecycle Optional lifecycle state to include in the reference.
	 * @return array The managed-reference fields projected from the row.
	 * @phpstan-return array<string,mixed>
	 */
	private function managed_ref( array $row, ?string $lifecycle = null ): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'blob_id'         => $row['blob_uuid'],
			'store_kind'      => self::STORE_KIND,
			'integrity'       => array(
				'algorithm'   => 'sha256',
				'fingerprint' => $row['integrity_fingerprint'],
			),
			'lifecycle_state' => $lifecycle ?? $row['lifecycle_state'],
		);
	}

	/**
	 * Request and validate one UUID from the configured factory.
	 *
	 * @return string|null A validated UUID, or null when the factory fails or returns an invalid value.
	 */
	private function new_uuid(): ?string {
		try {
			$value = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_uuid( $value ) ? $value : null;
	}

	/**
	 * Request and validate one UTC timestamp from the configured clock.
	 *
	 * @return string|null A validated UTC timestamp, or null when the clock fails or returns an invalid value.
	 */
	private function now(): ?string {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_timestamp( $value ) ? $value : null;
	}

	/**
	 * Clear cached path metadata before invoking a filesystem operation.
	 *
	 * @param string $name Filesystem operation name.
	 * @param mixed  ...$arguments Arguments passed to the configured filesystem operation.
	 * @return mixed The filesystem seam result, or false when it throws.
	 */
	private function path_call( string $name, ...$arguments ) {
		$path = isset( $arguments[0] ) && is_string( $arguments[0] ) ? $arguments[0] : '';
		$this->call_fs( 'clearstatcache', true, $path );
		return $this->call_fs( $name, ...$arguments );
	}

	/**
	 * Invoke one configured filesystem operation and normalize thrown failures.
	 *
	 * @param string $name Filesystem operation name.
	 * @param mixed  ...$arguments Arguments passed to the configured filesystem operation.
	 * @return mixed The filesystem seam result, or false when it throws.
	 */
	private function call_fs( string $name, ...$arguments ) {
		try {
			return @call_user_func_array( $this->filesystem[ $name ], $arguments ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Security probes intentionally normalize absent paths to finite results.
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Close an open resource through the configured filesystem seam.
	 *
	 * @param mixed $handle Resource to close when it is open.
	 */
	private function close_handle( $handle ): void {
		if ( is_resource( $handle ) ) {
			$this->call_fs( 'fclose', $handle );
		}
	}

	/**
	 * Build the standard result record for a blob-store operation.
	 *
	 * @param string     $state Finite result state.
	 * @param array|null $ref Managed reference included when one is available.
	 * @phpstan-param array<string,mixed>|null $ref
	 * @param string     $reason Finite result reason code.
	 * @return array The standard blob-store result fields.
	 * @phpstan-return array<string,mixed>
	 */
	private static function result( string $state, ?array $ref, string $reason ): array {
		$states  = array( 'ok', 'unavailable', 'conflict', 'failed' );
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'forbidden', 'transient_failure', 'permanent_failure', 'quarantined' );
		return array(
			'schema_version'   => self::SCHEMA_VERSION,
			'state'            => in_array( $state, $states, true ) ? $state : 'failed',
			'managed_blob_ref' => $ref,
			'reason_code'      => in_array( $reason, $reasons, true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Build the standard read result with its optional handle and metadata.
	 *
	 * @param string      $state Finite read state.
	 * @param mixed       $handle Opened content handle when the read succeeds.
	 * @param string|null $media_type Validated media type, or null when absent.
	 * @param int|null    $size Content byte count, or null when unavailable.
	 * @param string|null $etag ETag value, or null when unavailable.
	 * @param string      $reason Finite read reason code.
	 * @return array The standard read result fields and optional handle.
	 * @phpstan-return array<string,mixed>
	 */
	private static function read_result( string $state, $handle, ?string $media_type, ?int $size, ?string $etag, string $reason ): array {
		return array(
			'schema_version'   => self::SCHEMA_VERSION,
			'state'            => in_array( $state, array( 'ok', 'unavailable', 'conflict', 'failed' ), true ) ? $state : 'failed',
			'read_handle'      => $handle,
			'media_type'       => $media_type,
			'size_bytes'       => $size,
			'etag_fingerprint' => $etag,
			'reason_code'      => in_array( $reason, array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'permanent_failure' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Build the standard schema-readiness result.
	 *
	 * @param string      $state Finite readiness state.
	 * @param string      $reason Finite readiness reason code.
	 * @param string|null $checked_at UTC check timestamp, or null when unavailable.
	 * @return array The standard readiness result fields.
	 * @phpstan-return array<string,mixed>
	 */
	private function readiness_result( string $state, string $reason, ?string $checked_at ): array {
		return array(
			'schema_version'           => self::SCHEMA_VERSION,
			'state'                    => in_array( $state, array( 'ready', 'unavailable', 'incompatible' ), true ) ? $state : 'unavailable',
			'reason_code'              => self::finite_reason( $reason, 'not_ready' ),
			'configuration_generation' => null,
			'checked_at'               => $checked_at,
		);
	}

	/**
	 * Validate the exact managed-reference fields and supported state.
	 *
	 * @param mixed $value Reference value supplied for validation.
	 * @return array|null The validated reference or a failure record.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function validate_ref( $value ): ?array {
		if ( ! is_array( $value ) || array( 'schema_version', 'blob_id', 'store_kind', 'integrity', 'lifecycle_state' ) !== array_keys( $value ) || self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null ) || ! self::valid_uuid( $value['blob_id'] ?? null ) || self::STORE_KIND !== ( $value['store_kind'] ?? null ) || 'available' !== ( $value['lifecycle_state'] ?? null ) || ! self::valid_integrity( $value['integrity'] ?? null ) ) {
			return array(
				'state'       => 'failed',
				'reason_code' => 'invalid_request',
			);
		}
		return null;
	}

	/**
	 * Validate the exact content-delivery context fields.
	 *
	 * @param mixed $value Access-context value supplied for validation.
	 * @return array|null The validated context or a failure record.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function validate_context( $value ): ?array {
		$keys = array( 'schema_version', 'operation', 'subject_kind', 'subject_id', 'asset_binding_fingerprint', 'source_configuration_generation', 'authorization_decision_fingerprint', 'request_id', 'range', 'issued_at' );
		if ( ! is_array( $value ) || array_keys( $value ) !== $keys || self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null ) || ! in_array( $value['operation'] ?? null, array( 'content.read', 'content.download' ), true ) || 'item' !== ( $value['subject_kind'] ?? null ) || ! is_int( $value['subject_id'] ?? null ) || 1 > $value['subject_id'] || ! self::valid_fingerprint( $value['asset_binding_fingerprint'] ?? null ) || null !== ( $value['source_configuration_generation'] ?? null ) || ! self::valid_fingerprint( $value['authorization_decision_fingerprint'] ?? null ) || ! self::valid_opaque_id( $value['request_id'] ?? null ) || null !== ( $value['range'] ?? null ) || ! self::valid_timestamp( $value['issued_at'] ?? null ) ) {
			return array(
				'state'       => 'failed',
				'reason_code' => 'invalid_request',
			);
		}
		return null;
	}

	/**
	 * Validate the exact reference-audit fields and timestamp order.
	 *
	 * @param mixed $value Reference-audit value supplied for validation.
	 * @return array|null The validated audit record, or null when invalid.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function validate_audit( $value ): ?array {
		$keys = array( 'schema_version', 'audit_id', 'asset_fingerprint', 'reference_count', 'checked_at', 'expires_at' );
		if ( ! is_array( $value ) || array_keys( $value ) !== $keys || self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null ) || ! self::valid_opaque_id( $value['audit_id'] ?? null ) || ! self::valid_fingerprint( $value['asset_fingerprint'] ?? null ) || ! is_int( $value['reference_count'] ?? null ) || 0 > $value['reference_count'] || ! self::valid_timestamp( $value['checked_at'] ?? null ) || ! self::valid_timestamp( $value['expires_at'] ?? null ) || 0 > strcmp( $value['expires_at'], $value['checked_at'] ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Validate the versioned put request and its declared content fields.
	 *
	 * @param array $value Put-request value supplied for validation.
	 * @phpstan-param array<string,mixed> $value
	 * @param int   $maximum Configured maximum accepted content size.
	 * @return array|null The validated put request, or null when invalid.
	 * @phpstan-return array<string,mixed>|null
	 */
	private static function validate_put_request( array $value, int $maximum ): ?array {
		$keys = array( 'schema_version', 'content_handle', 'media_type', 'size_bytes', 'integrity', 'idempotency_fingerprint' );
		if ( array_keys( $value ) !== $keys || self::SCHEMA_VERSION !== ( $value['schema_version'] ?? null ) || ! is_resource( $value['content_handle'] ?? null ) || ! is_int( $value['size_bytes'] ?? null ) || 1 > $value['size_bytes'] || $maximum < $value['size_bytes'] || ! self::valid_fingerprint( $value['integrity'] ?? null ) || ! self::valid_fingerprint( $value['idempotency_fingerprint'] ?? null ) || ( null !== $value['media_type'] && ! self::valid_media_type( $value['media_type'] ) ) ) {
			return null;
		}
		$position = ftell( $value['content_handle'] );
		if ( false === $position || 0 !== $position ) {
			return null;
		}
		return $value;
	}

	/**
	 * Validate the exact SHA-256 integrity record.
	 *
	 * @param mixed $value Integrity value to validate.
	 */
	private static function valid_integrity( $value ): bool {
		return is_array( $value ) && array( 'algorithm', 'fingerprint' ) === array_keys( $value ) && 'sha256' === $value['algorithm'] && self::valid_fingerprint( $value['fingerprint'] );
	}

	/**
	 * Validate the bounded media-type token pair or null.
	 *
	 * @param mixed $value Media-type value to validate.
	 */
	private static function valid_media_type( $value ): bool {
		return null === $value || ( is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^[a-z0-9!#$&^_.+~-]+\/[a-z0-9!#$&^_.+~-]+$/D', $value ) );
	}

	/**
	 * Validate the lowercase store-identifier syntax.
	 *
	 * @param mixed $value Store-identifier value to validate.
	 */
	private static function valid_store_id( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value ); }

	/**
	 * Validate a nonempty bounded label without control bytes.
	 *
	 * @param mixed $value Label value to validate.
	 */
	private static function valid_label( $value ): bool {
		return is_string( $value ) && strlen( $value ) > 0 && strlen( $value ) <= 191 && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value ); }

	/**
	 * Check the store-specific lexical rules for an absolute path.
	 *
	 * @param mixed $value Path value to validate.
	 */
	private static function valid_absolute_path( $value ): bool {
		return is_string( $value ) && strlen( $value ) > 0 && strlen( $value ) <= 4096 && '/' === $value[0] && ( '/' === $value || ( '/' !== substr( $value, -1 ) && false === strpos( $value, '//' ) && false === strpos( $value, '\\' ) && false === strpos( $value, "\0" ) && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value ) && self::valid_utf8( $value ) && self::valid_path_parts( substr( $value, 1 ) ) ) );
	}

	/**
	 * Reject empty, dot, and dot-dot path components.
	 *
	 * @param string $path Path components without the leading slash.
	 * @return bool True when every path component passes the lexical checks.
	 */
	private static function valid_path_parts( string $path ): bool {
		foreach ( explode( '/', $path ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether a string contains valid UTF-8 text.
	 *
	 * @param string $value String to check for UTF-8 validity.
	 * @return bool True when the value passes the UTF-8 check.
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value ); }

	/**
	 * Validate a lowercase RFC 4122 UUID value.
	 *
	 * @param mixed $value UUID value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }

	/**
	 * Validate a 64-character lowercase hexadecimal fingerprint.
	 *
	 * @param mixed $value Fingerprint value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }

	/**
	 * Validate the bounded opaque-identifier syntax.
	 *
	 * @param mixed $value Opaque identifier value to validate.
	 */
	private static function valid_opaque_id( $value ): bool {
		return is_string( $value ) && strlen( $value ) >= 16 && strlen( $value ) <= 128 && 1 === preg_match( '/^[A-Za-z0-9_-]+$/D', $value ); }

	/**
	 * Validate the UTC timestamp format and calendar values.
	 *
	 * @param mixed $value UTC timestamp value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false; }
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value && substr( $value, 0, 4 ) >= '1000';
	}

	/**
	 * Accept only canonical nonnegative decimal database integers.
	 *
	 * @param mixed $value Database value to accept as a canonical integer.
	 */
	private static function database_int( $value ): ?int {
		return is_int( $value ) ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 19 ? (int) $value : null ); }

	/**
	 * Check the link type bit in a filesystem stat record.
	 *
	 * @param array $stat Filesystem stat record to inspect.
	 * @phpstan-param array<string,mixed> $stat
	 */
	private static function is_link( array $stat ): bool {
		return isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ( $stat['mode'] & 0170000 ) === 0120000; }

	/**
	 * Check the directory type bit in a filesystem stat record.
	 *
	 * @param array $stat Filesystem stat record to inspect.
	 * @phpstan-param array<string,mixed> $stat
	 */
	private static function is_directory( array $stat ): bool {
		return isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ( $stat['mode'] & 0170000 ) === 0040000; }

	/**
	 * Check the regular-file type bit in a filesystem stat record.
	 *
	 * @param array $stat Filesystem stat record to inspect.
	 * @phpstan-param array<string,mixed> $stat
	 */
	private static function is_regular( array $stat ): bool {
		return isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ( $stat['mode'] & 0170000 ) === 0100000; }

	/**
	 * Check directory type and owner-only mode bits.
	 *
	 * @param array $stat Filesystem stat record for the directory.
	 * @phpstan-param array<string,mixed> $stat
	 */
	private static function private_directory_mode( array $stat ): bool {
		return self::is_directory( $stat ) && 0 === ( $stat['mode'] & 0077 ) && 0700 === ( $stat['mode'] & 0700 ); }

	/**
	 * Check regular-file type and owner-only mode bits.
	 *
	 * @param array $stat Filesystem stat record for the file.
	 * @phpstan-param array<string,mixed> $stat
	 */
	private static function private_file_mode( array $stat ): bool {
		return self::is_regular( $stat ) && 0 === ( $stat['mode'] & 0077 ) && 0600 === ( $stat['mode'] & 0600 ); }

	/**
	 * Validate required integer fields in a private regular-file stat record.
	 *
	 * @param mixed $stat Filesystem stat value to validate.
	 * @return array|null Validated stat fields, or null when invalid.
	 * @phpstan-return array<string,int>|null
	 */
	private function valid_file_stat( $stat ): ?array {
		if ( ! is_array( $stat ) || ! self::is_regular( $stat ) || ! self::private_file_mode( $stat ) ) {
			return null;
		}
		foreach ( array( 'dev', 'ino', 'mode', 'size', 'mtime' ) as $field ) {
			if ( ! array_key_exists( $field, $stat ) || ! is_int( $stat[ $field ] ) || ( 'size' === $field && $stat[ $field ] < 0 ) ) {
				return null;
			}
		}
		return array(
			'dev'   => $stat['dev'],
			'ino'   => $stat['ino'],
			'mode'  => $stat['mode'],
			'size'  => $stat['size'],
			'mtime' => $stat['mtime'],
		);
	}

	/**
	 * Compare the selected filesystem identity fields.
	 *
	 * @param array $left First filesystem stat record.
	 * @phpstan-param array<string,mixed> $left
	 * @param array $right Second filesystem stat record.
	 * @phpstan-param array<string,mixed> $right
	 * @param bool  $file Whether file-specific size and time fields are included.
	 */
	private static function same_identity( array $left, array $right, bool $file ): bool {
		foreach ( $file ? array( 'dev', 'ino', 'mode', 'size', 'mtime' ) : array( 'dev', 'ino', 'mode' ) as $field ) {
			if ( ! array_key_exists( $field, $left ) || ! array_key_exists( $field, $right ) || ! is_int( $left[ $field ] ) || ! is_int( $right[ $field ] ) || $left[ $field ] !== $right[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether either absolute path contains the other by path components.
	 *
	 * @param string $left First absolute path.
	 * @param string $right Second absolute path.
	 * @return bool True when either path is a component-prefix of the other.
	 */
	private static function overlap( string $left, string $right ): bool {
		return '/' === $left || '/' === $right || $left === $right || 0 === strpos( $left, $right . '/' ) || 0 === strpos( $right, $left . '/' ); }

	/**
	 * Return an allowed reason code or the supplied fallback.
	 *
	 * @param mixed  $value Candidate reason value.
	 * @param string $fallback Allowed reason used when the candidate is not recognized.
	 */
	private static function finite_reason( $value, string $fallback ): string {
		return is_string( $value ) && in_array( $value, array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'forbidden', 'transient_failure', 'permanent_failure', 'quarantined' ), true ) ? $value : $fallback; }

	/**
	 * Check whether the database port exposes a nonempty last-error value.
	 *
	 * @return bool True when the database port has a nonempty error value.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error; }

	/**
	 * Clear the database port error field when that property exists.
	 *
	 * @return void No value is returned.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = ''; } }

	/**
	 * Check whether the database error text reports a duplicate key.
	 *
	 * @return bool True when the database error text contains a duplicate-key marker.
	 */
	private function is_duplicate_error(): bool {
		$error = strtolower( (string) ( $this->wpdb->last_error ?? '' ) );
		return false !== strpos( $error, 'duplicate' ) || false !== strpos( $error, '1062' ); }
}
