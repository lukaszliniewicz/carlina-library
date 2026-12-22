<?php
/**
 * Detached read-only catalogue-source primitive for one allowlisted mount.
 *
 * This class is loaded but never composed by normal plugin bootstrap. It does
 * not evaluate policy, resolve catalogue bindings, persist readiness, discover
 * files, or expose its deployment alias/root in a result.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Catalogue_Source' ) ) {
	require_once __DIR__ . '/interface-free-library-catalogue-source.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Provides detached stat and read access for one allowlisted local mount.
 */
final class Free_Library_Local_Mount_Source implements Free_Library_Catalogue_Source {
	/**
	 * Schema version emitted in source envelopes.
	 */
	const SCHEMA_VERSION = 1;
	/**
	 * Catalogue source type identifier for local mounts.
	 */
	const SOURCE_TYPE = 'local_mount';

	/**
	 * Configured UUID identifying this catalogue source.
	 *
	 * @var string
	 */
	private $source_id;

	/**
	 * Source label included in the descriptor.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Whether source operations are enabled.
	 *
	 * @var bool
	 */
	private $enabled;

	/**
	 * Configuration generation bound into source references.
	 *
	 * @var int
	 */
	private $configuration_generation;

	/**
	 * Deployment alias used to resolve the configured root.
	 *
	 * @var string
	 */
	private $mount_alias;

	/**
	 * Optional folder locator beneath the root, or null for the whole root.
	 *
	 * @var string|null
	 */
	private $folder;

	/**
	 * Allowlist used to probe and resolve the mount root.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;

	/**
	 * UTC clock used for readiness timestamps.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Injected native filesystem callables.
	 *
	 * @var array<string,callable>
	 */
	private $filesystem;

	/**
	 * Construction validates only supplied state and performs no filesystem I/O.
	 *
	 * @param string                             $source_id UUID assigned to this catalogue source.
	 * @param string                             $label Display label included in the source descriptor.
	 * @param bool                               $enabled Whether this source is enabled.
	 * @param int                                $configuration_generation Positive generation of the source configuration.
	 * @param string                             $mount_alias Server-configured alias for the local mount root.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Allowlist that resolves the configured mount alias.
	 * @param mixed                              $clock Returns UTC `Y-m-d H:i:s` when callable.
	 * @param array<mixed,mixed>                 $filesystem Optional native-call seams for tests.
	 * @param string|null                        $folder Optional folder locator beneath the mount root.
	 * @throws InvalidArgumentException The descriptor, clock, or filesystem callables are invalid.
	 */
	public function __construct( string $source_id, string $label, bool $enabled, int $configuration_generation, string $mount_alias, Free_Library_Local_Mount_Allowlist $allowlist, $clock = null, array $filesystem = array(), ?string $folder = null ) {
		if ( ! self::valid_uuid( $source_id ) || ! self::valid_label( $label ) || $configuration_generation < 1 || 1 !== preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $mount_alias ) || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) ) {
			throw new InvalidArgumentException( 'Invalid local mount source descriptor.' );
		}
		if ( null !== $clock && ! is_callable( $clock ) ) {
			throw new InvalidArgumentException( 'Invalid local mount source clock.' );
		}
		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'fopen'          => 'fopen',
			'fstat'          => 'fstat',
			'fclose'         => 'fclose',
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid local mount source filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}

		$this->source_id                = $source_id;
		$this->label                    = $label;
		$this->enabled                  = $enabled;
		$this->configuration_generation = $configuration_generation;
		$this->mount_alias              = $mount_alias;
		$this->folder                   = $folder;
		$this->allowlist                = $allowlist;
		$this->clock                    = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->filesystem               = $defaults;
	}

	/**
	 * Returns source metadata, supported capabilities, and current readiness.
	 *
	 * @return array<string,mixed>
	 */
	public function descriptor(): array {
		$capabilities = $this->capabilities();
		return array(
			'schema_version'           => self::SCHEMA_VERSION,
			'source_id'                => $this->source_id,
			'source_type'              => self::SOURCE_TYPE,
			'label'                    => $this->label,
			'enabled'                  => $this->enabled,
			'configuration_generation' => $this->configuration_generation,
			'capabilities'             => $capabilities['values'],
			'readiness'                => $this->readiness(),
		);
	}

	/**
	 * Returns the stat and read capabilities supported by this source.
	 *
	 * @return array<string,mixed>
	 */
	public function capabilities(): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'values'         => array( 'stat', 'read' ),
		);
	}

	/**
	 * Reports whether this enabled source can currently use its configured mount.
	 *
	 * @return array<string,mixed>
	 */
	public function readiness(): array {
		$checked_at = $this->now();
		if ( null === $checked_at ) {
			return $this->readiness_result( 'unavailable', 'transient_failure', null );
		}
		if ( ! $this->enabled ) {
			return $this->readiness_result( 'disabled', null, $checked_at );
		}

		$probe = null === $this->folder ? $this->allowlist->probe( $this->mount_alias ) : $this->allowlist->resolve_directory( $this->mount_alias, $this->folder );
		if ( 'ok' === ( $probe['state'] ?? null ) && 'accepted' === ( $probe['reason_code'] ?? null ) ) {
			if ( $this->allowlist->in_nextcloud_data_directory( $this->mount_alias, $this->folder ) ) {
				return $this->readiness_result( 'incompatible', 'forbidden', $checked_at );
			}
			return $this->readiness_result( 'ready', 'accepted', $checked_at );
		}
		if ( 'conflict' === ( $probe['state'] ?? null ) ) {
			return $this->readiness_result( 'incompatible', 'conflict', $checked_at );
		}
		$reason = self::finite_reason( $probe['reason_code'] ?? null, 'not_ready' );
		return $this->readiness_result( 'unavailable', $reason, $checked_at );
	}

	/**
	 * Discovery remains inert; detached scan enumerators own resumable traversal.
	 *
	 * @param array<string,mixed> $discovery_cursor Cursor envelope supplied for discovery.
	 * @param int                 $bounded_limit Maximum observation count requested by the caller.
	 * @return array<string,mixed>
	 * @throws InvalidArgumentException The cursor or requested limit is outside the supported initial-discovery shape.
	 */
	public function discover( array $discovery_cursor, int $bounded_limit ): array {
		if ( $bounded_limit < 1 || $bounded_limit > 100 || ! self::exact_keys( $discovery_cursor, array( 'schema_version', 'cursor_ref', 'cursor_fingerprint' ) ) || self::SCHEMA_VERSION !== ( $discovery_cursor['schema_version'] ?? null ) || null !== ( $discovery_cursor['cursor_ref'] ?? null ) || null !== ( $discovery_cursor['cursor_fingerprint'] ?? null ) ) {
			throw new InvalidArgumentException( 'Local mount discovery is unavailable.' );
		}
		return array(
			'schema_version'          => self::SCHEMA_VERSION,
			'observations'            => array(),
			'next_cursor_ref'         => null,
			'next_cursor_fingerprint' => null,
			'complete'                => false,
			'observed_at'             => null,
		);
	}

	/**
	 * Returns observation metadata for the referenced allowlisted file.
	 *
	 * @param array<string,mixed> $source_object_ref Protected source-object reference to inspect.
	 * @return array<string,mixed>
	 */
	public function stat( array $source_object_ref ): array {
		$reference = $this->validate_reference( $source_object_ref );
		if ( null !== $reference ) {
			return self::observation_failure( $reference['state'], $reference['reason_code'] );
		}
		if ( ! $this->enabled ) {
			return self::observation_failure( 'unavailable', 'not_ready' );
		}
		if ( ! $this->locator_allowed( $source_object_ref['locator_ref'] ) ) {
			return self::observation_failure( 'denied', 'forbidden' );
		}

		$resolved = $this->allowlist->resolve_file( $this->mount_alias, $source_object_ref['locator_ref'] );
		if ( 'ok' !== ( $resolved['state'] ?? null ) ) {
			return self::observation_failure(
				self::finite_state( $resolved['state'] ?? null, 'unavailable' ),
				self::finite_reason( $resolved['reason_code'] ?? null, 'not_ready' )
			);
		}
		$leaf = self::validated_file_stat( $resolved['leaf_stat'] ?? null );
		if ( null === $leaf ) {
			return self::observation_failure( 'conflict', 'conflict' );
		}
		$etag        = self::stat_fingerprint( $leaf );
		$modified_at = gmdate( 'Y-m-d H:i:s', $leaf['mtime'] );
		if ( null === $etag || ! self::valid_timestamp( $modified_at ) ) {
			return self::observation_failure( 'unavailable', 'transient_failure' );
		}

		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'observation'    => array(
				'schema_version'       => self::SCHEMA_VERSION,
				'source_object_ref'    => $source_object_ref,
				'display_name'         => basename( $source_object_ref['locator_ref'] ),
				'media_type'           => 'application/octet-stream',
				'size_bytes'           => $leaf['size'],
				'modified_at'          => $modified_at,
				'etag_fingerprint'     => $etag,
				'checksum_fingerprint' => null,
			),
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Returns a rechecked read handle for a valid source reference and delivery context.
	 *
	 * @param array<string,mixed> $source_object_ref Protected source-object reference to open.
	 * @param array<string,mixed> $delivery_access_context Request context required for the read.
	 * @return array<string,mixed>
	 */
	public function open_read( array $source_object_ref, array $delivery_access_context ): array {
		$reference = $this->validate_reference( $source_object_ref );
		if ( null !== $reference ) {
			return self::read_failure( $reference['state'], $reference['reason_code'] );
		}
		$context = $this->validate_delivery_context( $delivery_access_context );
		if ( null !== $context ) {
			return self::read_failure( $context['state'], $context['reason_code'] );
		}
		if ( ! $this->enabled ) {
			return self::read_failure( 'unavailable', 'not_ready' );
		}
		if ( ! $this->locator_allowed( $source_object_ref['locator_ref'] ) ) {
			return self::read_failure( 'denied', 'forbidden' );
		}

		$resolved = $this->allowlist->resolve_file( $this->mount_alias, $source_object_ref['locator_ref'] );
		if ( 'ok' !== ( $resolved['state'] ?? null ) || ! is_string( $resolved['path'] ?? null ) ) {
			return self::read_failure(
				self::finite_state( $resolved['state'] ?? null, 'unavailable' ),
				self::finite_reason( $resolved['reason_code'] ?? null, 'not_ready' )
			);
		}
		$before = self::validated_file_stat( $resolved['leaf_stat'] ?? null );
		if ( null === $before ) {
			return self::read_failure( 'conflict', 'conflict' );
		}

		$this->call_filesystem( 'clearstatcache', true, $resolved['path'] );
		$handle = $this->call_filesystem( 'fopen', $resolved['path'], 'rb' );
		if ( ! is_resource( $handle ) ) {
			return self::read_failure( 'unavailable', 'transient_failure' );
		}
		$handle_stat = self::validated_file_stat( $this->call_filesystem( 'fstat', $handle ) );
		$post        = $this->allowlist->resolve_file( $this->mount_alias, $source_object_ref['locator_ref'] );
		if ( null === $handle_stat || 'ok' !== ( $post['state'] ?? null ) || ! is_string( $post['path'] ?? null ) || $resolved['path'] !== $post['path'] || ! self::same_file_identity( $before, $handle_stat ) || ! self::same_file_identity( $handle_stat, $post['leaf_stat'] ?? array() ) ) {
			$this->close_handle( $handle );
			return self::read_failure( 'conflict', 'conflict' );
		}
		$etag = self::stat_fingerprint( $handle_stat );
		if ( null === $etag ) {
			$this->close_handle( $handle );
			return self::read_failure( 'unavailable', 'transient_failure' );
		}

		return array(
			'schema_version'   => self::SCHEMA_VERSION,
			'state'            => 'ok',
			'read_handle'      => $handle,
			'media_type'       => 'application/octet-stream',
			'size_bytes'       => $handle_stat['size'],
			'etag_fingerprint' => $etag,
			'reason_code'      => 'accepted',
		);
	}

	/**
	 * Check that a locator belongs to this source's folder and that no directory
	 * above the file is a Nextcloud data directory, which may have become one
	 * since the file was scanned.
	 *
	 * @param string $locator Root-relative source locator.
	 * @return bool
	 */
	private function locator_allowed( string $locator ): bool {
		if ( null !== $this->folder && 0 !== strpos( $locator, $this->folder . '/' ) ) {
			return false;
		}
		$slash = strrpos( $locator, '/' );
		return ! $this->allowlist->in_nextcloud_data_directory( $this->mount_alias, false === $slash ? null : substr( $locator, 0, $slash ) );
	}

	/**
	 * Checks source identity, configuration generation, locator, and fingerprints.
	 *
	 * @param array<string,mixed> $reference Candidate protected source-object reference.
	 * @return array<string,string>|null
	 */
	private function validate_reference( array $reference ): ?array {
		$expected = array( 'schema_version', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision' );
		if ( ! self::exact_keys( $reference, $expected ) || self::SCHEMA_VERSION !== ( $reference['schema_version'] ?? null ) || 'source_locator' !== ( $reference['identity_kind'] ?? null ) || ! is_int( $reference['observation_revision'] ?? null ) || $reference['observation_revision'] < 1 || ! Free_Library_Local_Mount_Allowlist::valid_locator( $reference['locator_ref'] ?? null ) || ! self::valid_fingerprint( $reference['locator_fingerprint'] ?? null ) || ! self::valid_fingerprint( $reference['identity_fingerprint'] ?? null ) ) {
			return array(
				'state'       => 'failed',
				'reason_code' => 'invalid_request',
			);
		}
		if ( ! is_string( $reference['source_id'] ) || ! hash_equals( $this->source_id, $reference['source_id'] ) ) {
			return array(
				'state'       => 'denied',
				'reason_code' => 'forbidden',
			);
		}
		if ( ! is_int( $reference['source_configuration_generation'] ) || $this->configuration_generation !== $reference['source_configuration_generation'] ) {
			return array(
				'state'       => 'conflict',
				'reason_code' => 'stale_generation',
			);
		}
		if ( ! hash_equals( hash( 'sha256', $reference['locator_ref'] ), $reference['locator_fingerprint'] ) ) {
			return array(
				'state'       => 'denied',
				'reason_code' => 'forbidden',
			);
		}
		$identity = self::identity_fingerprint( $this->source_id, $reference['locator_ref'] );
		if ( null === $identity || ! hash_equals( $identity, $reference['identity_fingerprint'] ) ) {
			return array(
				'state'       => 'denied',
				'reason_code' => 'forbidden',
			);
		}
		return null;
	}

	/**
	 * Checks the protected operation context and source generation.
	 *
	 * @param array<string,mixed> $context Candidate item delivery access context.
	 * @return array<string,string>|null
	 */
	private function validate_delivery_context( array $context ): ?array {
		$expected = array( 'schema_version', 'operation', 'subject_kind', 'subject_id', 'asset_binding_fingerprint', 'source_configuration_generation', 'authorization_decision_fingerprint', 'request_id', 'range', 'issued_at' );
		if ( ! self::exact_keys( $context, $expected ) || self::SCHEMA_VERSION !== ( $context['schema_version'] ?? null ) || ! in_array( $context['operation'] ?? null, array( 'content.read', 'content.download' ), true ) || 'item' !== ( $context['subject_kind'] ?? null ) || ! is_int( $context['subject_id'] ?? null ) || $context['subject_id'] < 1 || ! self::valid_fingerprint( $context['asset_binding_fingerprint'] ?? null ) || ! self::valid_fingerprint( $context['authorization_decision_fingerprint'] ?? null ) || ! self::valid_opaque_id( $context['request_id'] ?? null ) || null !== ( $context['range'] ?? null ) || ! self::valid_timestamp( $context['issued_at'] ?? null ) ) {
			return array(
				'state'       => 'failed',
				'reason_code' => 'invalid_request',
			);
		}
		if ( ! is_int( $context['source_configuration_generation'] ) || $this->configuration_generation !== $context['source_configuration_generation'] ) {
			return array(
				'state'       => 'conflict',
				'reason_code' => 'stale_generation',
			);
		}
		return null;
	}

	/**
	 * Returns the injected UTC timestamp when it matches the accepted format.
	 *
	 * @return string|null Validated UTC timestamp, or null when the clock fails validation.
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
	 * Calls one configured filesystem callable and converts thrown errors to false.
	 *
	 * @param string $name Configured filesystem callable name.
	 * @param mixed  ...$arguments Native function arguments.
	 * @return mixed
	 */
	private function call_filesystem( string $name, ...$arguments ) {
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native open/stat failures become finite path-free results.
			return @call_user_func_array( $this->filesystem[ $name ], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Closes a resource through the configured filesystem callable.
	 *
	 * @param resource $handle Resource to close.
	 */
	private function close_handle( $handle ): void {
		$this->call_filesystem( 'fclose', $handle );
	}

	/**
	 * Builds the finite readiness envelope for this source generation.
	 *
	 * @param string      $state Finite readiness state.
	 * @param string|null $reason Finite readiness reason, when present.
	 * @param string|null $checked_at Validated UTC check time, when available.
	 * @return array<string,mixed>
	 */
	private function readiness_result( string $state, ?string $reason, ?string $checked_at ): array {
		return array(
			'schema_version'           => self::SCHEMA_VERSION,
			'state'                    => $state,
			'reason_code'              => $reason,
			'configuration_generation' => $this->configuration_generation,
			'checked_at'               => $checked_at,
		);
	}

	/**
	 * Hashes the canonical source-locator identity envelope.
	 *
	 * @param string $source_id Source UUID included in the identity.
	 * @param string $locator Exact validated source locator.
	 * @return string|null Canonical identity fingerprint, or null when encoding fails.
	 */
	private static function identity_fingerprint( string $source_id, string $locator ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'identity_kind'  => 'source_locator',
				'locator_ref'    => $locator,
				'schema_version' => self::SCHEMA_VERSION,
				'source_id'      => $source_id,
			)
		);
		return 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['payload'] ?? null ) ? hash( 'sha256', $encoded['payload'] ) : null;
	}

	/**
	 * Returns the checked device, inode, mode, size, and modification-time fields.
	 *
	 * @param mixed $candidate Native stat candidate.
	 * @return array<string,int>|null
	 */
	private static function validated_file_stat( $candidate ): ?array {
		$normalized = array();
		foreach ( array( 'dev', 'ino', 'mode', 'size', 'mtime' ) as $field ) {
			if ( ! is_array( $candidate ) || ! array_key_exists( $field, $candidate ) || ! is_int( $candidate[ $field ] ) ) {
				return null;
			}
			$normalized[ $field ] = $candidate[ $field ];
		}
		if ( 0100000 !== ( $normalized['mode'] & 0170000 ) || 0 > $normalized['size'] ) {
			return null;
		}
		return $normalized;
	}

	/**
	 * Reports whether two normalized file-stat identities are equal.
	 *
	 * @param array<string,mixed> $left First file identity.
	 * @param array<string,mixed> $right Second file identity.
	 */
	private static function same_file_identity( array $left, array $right ): bool {
		$normalized_left  = self::validated_file_stat( $left );
		$normalized_right = self::validated_file_stat( $right );
		return null !== $normalized_left && $normalized_left === $normalized_right;
	}

	/**
	 * Hashes the canonical normalized file-stat record.
	 *
	 * @param array<string,int> $stat Normalized file-stat fields to fingerprint.
	 */
	private static function stat_fingerprint( array $stat ): ?string {
		// The device number of a network or stacked file system changes at each mount.
		unset( $stat['dev'] );
		$encoded = Free_Library_Source_Canonical_JSON::encode( $stat );
		return 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['payload'] ?? null ) ? hash( 'sha256', $encoded['payload'] ) : null;
	}

	/**
	 * Builds a finite source-observation failure envelope.
	 *
	 * @param string $state Finite observation state.
	 * @param string $reason Finite observation reason.
	 * @return array<string,mixed>
	 */
	private static function observation_failure( string $state, string $reason ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => self::finite_state( $state, 'failed' ),
			'observation'    => null,
			'reason_code'    => self::finite_reason( $reason, 'invalid_request' ),
		);
	}

	/**
	 * Builds a finite source-read failure envelope.
	 *
	 * @param string $state Finite read state.
	 * @param string $reason Finite read reason.
	 * @return array<string,mixed>
	 */
	private static function read_failure( string $state, string $reason ): array {
		return array(
			'schema_version'   => self::SCHEMA_VERSION,
			'state'            => self::finite_state( $state, 'failed' ),
			'read_handle'      => null,
			'media_type'       => null,
			'size_bytes'       => null,
			'etag_fingerprint' => null,
			'reason_code'      => self::finite_reason( $reason, 'invalid_request' ),
		);
	}

	/**
	 * Checks for a lowercase UUID using the accepted version and variant syntax.
	 *
	 * @param mixed $value Candidate UUID.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Checks for a non-empty, trimmed UTF-8 label within the configured length bound.
	 *
	 * @param mixed $value Candidate source label.
	 */
	private static function valid_label( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || trim( $value ) !== $value || 1 !== preg_match( '//u', $value ) ) {
			return false;
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		return 191 >= $length;
	}

	/**
	 * Checks for a lowercase 64-character hexadecimal fingerprint.
	 *
	 * @param mixed $value Candidate lowercase fingerprint.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Checks for a bounded UTF-8 identifier without surrounding whitespace or controls.
	 *
	 * @param mixed $value Candidate bounded opaque identifier.
	 */
	private static function valid_opaque_id( $value ): bool {
		return is_string( $value ) && '' !== $value && 191 >= strlen( $value ) && trim( $value ) === $value && 1 === preg_match( '//u', $value ) && 0 === preg_match( '/[\x00-\x1F\x7F]/', $value );
	}

	/**
	 * Checks for a valid UTC timestamp in the accepted format and year range.
	 *
	 * @param mixed $value Candidate UTC timestamp.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		if ( 1000 > (int) substr( $value, 0, 4 ) ) {
			return false;
		}
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		return false !== $parsed && $parsed->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Checks whether an envelope contains exactly the expected keys.
	 *
	 * @param array<string,mixed> $value Candidate envelope.
	 * @param array<int,string>   $expected Exact field names.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Returns an accepted state or the supplied fallback.
	 *
	 * @param mixed  $value Candidate state value.
	 * @param string $fallback State returned when the value is not accepted.
	 */
	private static function finite_state( $value, string $fallback ): string {
		return is_string( $value ) && in_array( $value, array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' ), true ) ? $value : $fallback;
	}

	/**
	 * Returns an accepted reason or the supplied fallback.
	 *
	 * @param mixed  $value Candidate reason value.
	 * @param string $fallback Reason returned when the value is not accepted.
	 */
	private static function finite_reason( $value, string $fallback ): string {
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'permanent_failure', 'cancelled', 'quarantined' );
		return is_string( $value ) && in_array( $value, $reasons, true ) ? $value : $fallback;
	}
}
