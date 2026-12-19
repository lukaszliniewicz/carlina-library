<?php
/**
 * Bounded, read-only legacy YouTube conversion manifests.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Builds structural proposals; every eventual write must reprove authority. */
final class Free_Library_YouTube_Conversion_Plan {
	public const SCHEMA_VERSION         = 2;
	public const MAX_ITEMS              = 25;
	public const MAX_VERSIONS           = 100;
	public const MAX_ITEM_TEXT_BYTES    = 65536;
	public const MAX_VERSION_TEXT_BYTES = 1048576;

	/**
	 * Construct a bounded manifest without changing any persistent state.
	 *
	 * @param array<mixed> $item_ids Strict native positive item identifiers.
	 * @param int          $actor Explicit WordPress principal.
	 * @param int          $schema_version Current retirement schema or historical structural reproof.
	 * @return array<string,mixed>|WP_Error
	 * @throws RuntimeException Internally caught and returned as a finite WP_Error.
	 */
	public static function create( array $item_ids, int $actor, int $schema_version = self::SCHEMA_VERSION ): array|WP_Error {
		$stage = 'input';
		try {
			if ( ! in_array( $schema_version, array( 1, 2 ), true ) || count( $item_ids ) < 1 || count( $item_ids ) > self::MAX_ITEMS ) {
				throw new RuntimeException();
			}
			$seen = array();
			foreach ( $item_ids as $id ) {
				if ( ! is_int( $id ) || $id < 1 || isset( $seen[ $id ] ) ) {
					throw new RuntimeException();
				}
				$seen[ $id ] = true;
			}
			sort( $item_ids, SORT_NUMERIC );
			$stage = 'actor';
			self::actor( $actor );
			$stage = 'binding';
			$salt  = self::read_only_key();
			$url   = home_url( '/' );
			$blog  = get_current_blog_id();
			if ( '' === $salt || '' === $url || $blog < 1 ) {
				throw new RuntimeException();
			}
			$binding  = self::proof(
				array(
					'blog_id'  => $blog,
					'home_url' => $url,
				),
				$salt,
				'installation'
			);
			$stage    = 'snapshot';
			$db       = Free_Library_Database::instance();
			$items    = $db->get_table_name( 'items' );
			$versions = $db->get_table_name( 'item_versions' );
			if ( '' === $items || '' === $versions ) {
				throw new RuntimeException();
			}
			$snapshots = array();
			$records   = array();
			foreach ( $item_ids as $id ) {
				$snapshot         = self::snapshot( $id, $actor, $items, $versions );
				$snapshots[ $id ] = self::json( $snapshot );
				$records[]        = self::record( $id, $snapshot, $salt, $schema_version );
			}
			$stage = 'reproof';
			self::actor( $actor );
			foreach ( $item_ids as $id ) {
				if ( self::json( self::snapshot( $id, $actor, $items, $versions ) ) !== $snapshots[ $id ] ) {
					throw new RuntimeException();
				}
			}
			return array(
				'schema_version'       => $schema_version,
				'family'               => 'legacy_youtube',
				'installation_binding' => $binding,
				'actor_id'             => $actor,
				'created_at'           => gmdate( 'Y-m-d H:i:s' ),
				'items'                => $records,
			);
		} catch ( Throwable $error ) {
			return new WP_Error( 'youtube_conversion_plan_failed', __( 'The YouTube conversion plan could not be verified.', 'free-library' ), array( 'stage' => $stage ) );
		}
	}

	/**
	 * Derive a signing key from existing material without salt repair or writes.
	 *
	 * Configured constants take precedence individually. Missing or placeholder
	 * constants may use already-persisted network options; no key generation,
	 * auth-salt filters or option updates are permitted here.
	 *
	 * @throws RuntimeException When existing secret material is unavailable.
	 */
	private static function read_only_key(): string {
		$placeholder = __( 'put your unique phrase here', 'default' );
		$material    = array();
		foreach ( array(
			'key'  => 'AUTH_KEY',
			'salt' => 'AUTH_SALT',
		) as $name => $constant ) {
			$value = defined( $constant ) ? constant( $constant ) : null;
			if ( ! is_string( $value ) || '' === $value || 'put your unique phrase here' === $value || $placeholder === $value ) {
				if ( ! function_exists( 'get_site_option' ) ) {
					throw new RuntimeException();
				}
				$value = get_site_option( 'auth_' . $name, null );
			}
			if ( ! is_string( $value ) || '' === $value || 'put your unique phrase here' === $value || $placeholder === $value ) {
				throw new RuntimeException();
			}
			$material[ $name ] = $value;
		}
		return hash( 'sha256', self::json( $material ) );
	}

	/**
	 * Require an existing administrator and the operation helper.
	 *
	 * @param int $actor Explicit principal.
	 * @throws RuntimeException When authority is unavailable.
	 */
	private static function actor( int $actor ): void {
		if ( $actor < 1 || ! function_exists( 'get_userdata' ) || ! function_exists( 'user_can' ) || ! function_exists( 'free_library_user_can_edit_item' ) ) {
			throw new RuntimeException();
		}
		$user = get_userdata( $actor );
		if ( ! $user instanceof WP_User || self::integer( $user->ID, 1 ) !== $actor || true !== user_can( $actor, 'manage_options' ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Read only after cheap quotas and operation authority have passed.
	 *
	 * @param int    $id Item identifier.
	 * @param int    $actor Explicit principal.
	 * @param string $items Canonical item table.
	 * @param string $versions Canonical version table.
	 * @return array<string,mixed>
	 * @throws RuntimeException When required facts cannot be verified.
	 */
	private static function snapshot( int $id, int $actor, string $items, string $versions ): array {
		global $wpdb;
		$lengths = self::read(
			static function () use ( $wpdb, $id, $items ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded uncached preimage quota must precede body transfer.
				$count = $wpdb->query( $wpdb->prepare( 'SELECT id, COALESCE(OCTET_LENGTH(extra_data),0) AS text_bytes FROM %i WHERE id=%d LIMIT 2', $items, $id ) );
				return array( $count, $wpdb->last_error, $wpdb->last_result );
			}
		);
		if ( ! $lengths ) {
			return array(
				'state'  => 'missing',
				'reason' => 'missing_item',
			);
		}
		if ( count( $lengths ) !== 1 || self::integer( $lengths[0]['id'] ?? null, 1 ) !== $id ) {
			throw new RuntimeException();
		}
		if ( self::integer( $lengths[0]['text_bytes'] ?? null ) > self::MAX_ITEM_TEXT_BYTES ) {
			return array(
				'state'   => 'review',
				'reason'  => 'bounded_snapshot_required',
				'lengths' => $lengths,
			);
		}
		$rows = self::read(
			static function () use ( $wpdb, $id, $items ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current exact conversion preimage must bypass row caches.
				$count = $wpdb->query( $wpdb->prepare( 'SELECT id,content_revision,youtube_id,language_code,author_id,status,visibility,lms_mode,extra_data,date_modified, (LOWER(TRIM(youtube_id)) NOT IN (\'\',\'0\',\'null\',\'undefined\')) AS __fl_legacy_valid FROM %i WHERE id=%d LIMIT 2', $items, $id ) );
				return array( $count, $wpdb->last_error, $wpdb->last_result );
			}
		);
		if ( count( $rows ) !== 1 ) {
			throw new RuntimeException();
		}
		$row = $rows[0];
		if ( self::integer( $row['id'] ?? null, 1 ) !== $id ) {
			throw new RuntimeException();
		}
		self::integer( $row['content_revision'] ?? null, 1 );
		self::integer( $row['author_id'] ?? null );
		if ( ! array_key_exists( '__fl_legacy_valid', $row ) || ! in_array( $row['__fl_legacy_valid'], array( null, 0, 1, '0', '1' ), true ) ) {
			throw new RuntimeException();
		}
		foreach ( array( 'youtube_id', 'language_code', 'visibility', 'lms_mode', 'extra_data' ) as $field ) {
			self::nullable_string( $row, $field );
		}
		if ( ! is_string( $row['status'] ?? null ) || ! is_string( $row['date_modified'] ?? null ) ) {
			throw new RuntimeException();
		}
		if ( strlen( $row['extra_data'] ?? '' ) > self::MAX_ITEM_TEXT_BYTES ) {
			throw new RuntimeException();
		}
		if ( true !== free_library_user_can_edit_item( (object) $row, array(), $actor ) ) {
			return array(
				'state'  => 'denied',
				'reason' => 'item_authority_denied',
				'item'   => $row,
			);
		}
		$quota = self::read(
			static function () use ( $wpdb, $id, $versions ) {
				$count = $wpdb->query( $wpdb->prepare( 'SELECT COUNT(*) AS version_count, COALESCE(SUM(COALESCE(OCTET_LENGTH(source_value),0)+COALESCE(OCTET_LENGTH(source_metadata),0)+COALESCE(OCTET_LENGTH(original_filename),0)),0) AS text_bytes FROM %i WHERE item_id=%d', $versions, $id ) );
				return array( $count, $wpdb->last_error, $wpdb->last_result );
			}
		);
		if ( count( $quota ) !== 1 ) {
			throw new RuntimeException();
		}
		$count = self::integer( $quota[0]['version_count'] ?? null );
		$bytes = self::integer( $quota[0]['text_bytes'] ?? null );
		if ( $count > self::MAX_VERSIONS || $bytes > self::MAX_VERSION_TEXT_BYTES ) {
			return array(
				'state'  => 'review',
				'reason' => 'bounded_snapshot_required',
				'item'   => $row,
				'quota'  => $quota,
			);
		}
		$rows = self::read(
			static function () use ( $wpdb, $id, $versions, $row ) {
				$count = $wpdb->query( $wpdb->prepare( "SELECT v.*, (source_type='youtube') AS __fl_youtube, (source_type='youtube' AND version_role IN ('main','dub') AND readiness_status='ready' AND LOWER(TRIM(source_value)) NOT IN ('','0','null','undefined')) AS __fl_eligible, (source_type='youtube' AND CAST(source_value AS BINARY)=CAST(%s AS BINARY)) AS __fl_legacy, CHAR_LENGTH(source_value) AS __fl_chars FROM %i v WHERE item_id=%d ORDER BY is_primary DESC,id ASC LIMIT 101", $row['youtube_id'], $versions, $id ) );
				return array( $count, $wpdb->last_error, $wpdb->last_result );
			}
		);
		if ( count( $rows ) !== $count ) {
			throw new RuntimeException();
		}
		$seen         = array();
		$actual_bytes = 0;
		foreach ( $rows as $version ) {
			$version_id = self::integer( $version['id'] ?? null, 1 );
			if ( isset( $seen[ $version_id ] ) || self::integer( $version['item_id'] ?? null, 1 ) !== $id ) {
				throw new RuntimeException();
			}
			$seen[ $version_id ] = true;
			foreach ( array( 'source_type', 'source_value', 'version_role', 'source_metadata', 'original_filename' ) as $field ) {
				self::nullable_string( $version, $field );
			}
			if ( ! is_string( $version['readiness_status'] ?? null ) || ! array_key_exists( 'is_primary', $version ) || ! array_key_exists( 'source_version_id', $version ) ) {
				throw new RuntimeException();
			}
			self::primary( $version['is_primary'] );
			if ( null !== $version['source_version_id'] ) {
				self::integer( $version['source_version_id'] );
			}
			foreach ( array( '__fl_youtube', '__fl_eligible', '__fl_legacy' ) as $flag ) {
				if ( ! array_key_exists( $flag, $version ) || ! in_array( $version[ $flag ], array( null, 0, 1, '0', '1' ), true ) ) {
					throw new RuntimeException();
				}
			}
			$youtube      = in_array( $version['__fl_youtube'], array( 1, '1' ), true );
			$eligible     = in_array( $version['__fl_eligible'], array( 1, '1' ), true );
			$legacy_match = in_array( $version['__fl_legacy'], array( 1, '1' ), true );
			if ( ( $eligible && ! $youtube ) || ( $legacy_match && ( ! $youtube || $version['source_value'] !== $row['youtube_id'] ) ) ) {
				throw new RuntimeException();
			}
			if ( ! array_key_exists( '__fl_chars', $version ) ) {
				throw new RuntimeException();
			}
			if ( null !== $version['__fl_chars'] ) {
				self::integer( $version['__fl_chars'] );
			}
			$actual_bytes += strlen( $version['source_value'] ?? '' ) + strlen( $version['source_metadata'] ?? '' ) + strlen( $version['original_filename'] ?? '' );
		}
		if ( $actual_bytes !== $bytes ) {
			throw new RuntimeException();
		}
		usort(
			$rows,
			static function ( array $a, array $b ): int {
				$left  = self::primary( $a['is_primary'] );
				$right = self::primary( $b['is_primary'] );
				$order = null === $left ? ( null === $right ? 0 : 1 ) : ( null === $right ? -1 : $right <=> $left );
				return 0 !== $order ? $order : self::integer( $a['id'], 1 ) <=> self::integer( $b['id'], 1 );
			}
		);
		return array(
			'state'              => 'ready',
			'reason'             => 'none',
			'item'               => $row,
			'versions'           => $rows,
			'version_text_bytes' => $actual_bytes,
		);
	}

	/**
	 * Compute the proposal from verified facts.
	 *
	 * @param int                 $id Item identifier.
	 * @param array<string,mixed> $snapshot Verified internal snapshot.
	 * @param string              $salt Derived read-only proof key.
	 * @param int                 $schema_version Current retirement schema or historical structural reproof.
	 * @return array<string,mixed>
	 * @throws RuntimeException When required facts cannot be verified.
	 */
	private static function record( int $id, array $snapshot, string $salt, int $schema_version ): array {
		$record = array(
			'item_id'  => $id,
			'state'    => $snapshot['state'],
			'action'   => null,
			'reason'   => $snapshot['reason'],
			'preimage' => null,
			'proposal' => null,
		);
		if ( 'ready' !== $snapshot['state'] ) {
			return $record;
		}
		$item   = $snapshot['item'];
		$legacy = $item['youtube_id'];
		$valid  = in_array( $item['__fl_legacy_valid'], array( 1, '1' ), true );
		unset( $item['__fl_legacy_valid'] );
		if ( $valid && ! is_string( $legacy ) ) {
			throw new RuntimeException();
		}
		$exact  = null;
		$any    = false;
		$winner = null;
		foreach ( $snapshot['versions'] as $version ) {
			$eligible = in_array( $version['__fl_eligible'], array( 1, '1' ), true );
			$matches  = $valid && in_array( $version['__fl_legacy'], array( 1, '1' ), true );
			$any      = $any || $matches;
			if ( null === $exact && $matches && $eligible ) {
				$exact = $version;
			}
			if ( null === $winner && $eligible ) {
				$winner = $version;
			}
		}
		$reason = null;
		if ( null !== $exact && ! self::canonical_candidate( $exact ) ) {
			$reason = 'noncanonical_exact_identity';
		} elseif ( $any && null === $exact ) {
			$reason = 'ineligible_exact_identity';
		} elseif ( null !== $winner && ! self::canonical_candidate( $winner ) ) {
			$reason = 'noncanonical_candidate';
		}
		$create    = $valid && ! $any;
		$new_wins  = $create && ( null === $winner || null === self::primary( $winner['is_primary'] ) || self::primary( $winner['is_primary'] ) < 1 );
		$projected = null;
		if ( 1 === $schema_version ) {
			$projected = $new_wins ? $legacy : ( $winner['source_value'] ?? null );
			$chars     = $new_wins ? preg_match_all( '/./us', $legacy ) : ( null === $winner ? 0 : self::integer( $winner['__fl_chars'] ) );
			if ( false === $chars ) {
				throw new RuntimeException();
			}
			if ( null === $reason && $chars > 255 ) {
				$reason = 'projection_too_long';
			}
			$action = $create ? 'backfill_and_project' : ( $legacy !== $projected ? 'project' : 'retain' );
		} else {
			$action = $create ? 'backfill_and_retire' : ( null !== $legacy ? 'retire' : 'retain' );
		}
		$revision = self::integer( $item['content_revision'], 1 );
		if ( null === $reason && 'retain' !== $action && PHP_INT_MAX === $revision ) {
			$reason = 'revision_limit';
		}
		if ( null === $reason && $create && count( $snapshot['versions'] ) >= self::MAX_VERSIONS ) {
			$reason = 'conversion_version_limit';
		}
		if ( null === $reason && $create && self::integer( $snapshot['version_text_bytes'] ?? null ) + strlen( $legacy ) > self::MAX_VERSION_TEXT_BYTES ) {
			$reason = 'conversion_text_limit';
		}
		if ( null !== $reason ) {
			$record['state']  = 'review';
			$record['reason'] = $reason;
			return $record;
		}
		$proofs = array();
		foreach ( $snapshot['versions'] as $version ) {
			foreach ( array( '__fl_youtube', '__fl_eligible', '__fl_legacy', '__fl_chars' ) as $flag ) {
				unset( $version[ $flag ] );
			}
			$proofs[] = array(
				'id'    => self::integer( $version['id'], 1 ),
				'proof' => self::proof( $version, $salt, 'version' ),
			);
		}
		usort( $proofs, static fn( array $a, array $b ): int => $a['id'] <=> $b['id'] );
		$record['action']   = $action;
		$record['preimage'] = array(
			'youtube_id'       => $legacy,
			'content_revision' => $revision,
			'date_modified'    => $item['date_modified'],
			'item_proof'       => self::proof( $item, $salt, 'item' ),
			'versions'         => $proofs,
		);
		$record['proposal'] = array(
			'youtube_id'               => $projected,
			'legacy_attachment_id'     => null === $exact ? null : self::integer( $exact['id'], 1 ),
			'projection_attachment_id' => $new_wins || null === $winner ? null : self::integer( $winner['id'], 1 ),
			'create_attachment'        => $create,
			'content_revision'         => 'retain' === $action ? $revision : $revision + 1,
		);
		return $record;
	}

	/**
	 * Verify the literal fields of a SQL-eligible winner.
	 *
	 * @param array<string,mixed> $row SQL-eligible version.
	 */
	private static function canonical_candidate( array $row ): bool {
		return 'youtube' === $row['source_type'] && in_array( $row['version_role'], array( 'main', 'dub' ), true ) && 'ready' === $row['readiness_status'] && is_string( $row['source_value'] );
	}

	/**
	 * Strict wpdb native result protocol, with diagnostics kept private.
	 *
	 * @param callable():mixed $query Prepared callback capturing count, error and rows together.
	 * @return list<array<string,mixed>>
	 * @throws RuntimeException When required facts cannot be verified.
	 */
	private static function read( callable $query ): array {
		global $wpdb;
		$previous = $wpdb->suppress_errors( true );
		try {
			$wpdb->last_error  = '';
			$wpdb->last_result = array();
			$result            = $query();
			if ( ! is_array( $result ) || array( 0, 1, 2 ) !== array_keys( $result ) ) {
				throw new RuntimeException();
			}
			list( $count, $error, $native_rows ) = $result;
			if ( ! is_int( $count ) || $count < 0 || '' !== $error || ! is_array( $native_rows ) || count( $native_rows ) !== $count || ! array_is_list( $native_rows ) ) {
				throw new RuntimeException();
			}
			$rows = array();
			foreach ( $native_rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					throw new RuntimeException();
				}
				$rows[] = get_object_vars( $row );
			}
			return $rows;
		} finally {
			$wpdb->suppress_errors( $previous );
		}
	}

	/**
	 * Validate an exactly representable database integer.
	 *
	 * @param mixed $value Native integer or canonical decimal DB string.
	 * @param int   $minimum Minimum accepted value.
	 * @throws RuntimeException When required facts cannot be verified.
	 */
	private static function integer( mixed $value, int $minimum = 0 ): int {
		if ( is_int( $value ) && $value >= $minimum ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && ( strlen( $value ) < strlen( (string) PHP_INT_MAX ) || ( strlen( $value ) === strlen( (string) PHP_INT_MAX ) && strcmp( $value, (string) PHP_INT_MAX ) <= 0 ) ) && (int) $value >= $minimum ) {
			return (int) $value;
		}
		throw new RuntimeException();
	}

	/**
	 * Preserve SQL nullable primary ordering.
	 *
	 * @param mixed $value Nullable signed tinyint.
	 * @throws RuntimeException When the envelope is malformed.
	 */
	private static function primary( mixed $value ): ?int {
		if ( null === $value ) {
			return null;
		}
		if ( is_string( $value ) && preg_match( '/^(0|-?[1-9][0-9]*)$/D', $value ) && strlen( $value ) <= 4 ) {
			$value = (int) $value;
		}
		if ( is_int( $value ) && $value >= -128 && $value <= 127 ) {
			return $value;
		}
		throw new RuntimeException();
	}

	/**
	 * Require a nullable string field without coercion.
	 *
	 * @param array<string,mixed> $row Raw row.
	 * @param string              $field Required nullable string field.
	 * @throws RuntimeException When required facts cannot be verified.
	 */
	private static function nullable_string( array $row, string $field ): void {
		if ( ! array_key_exists( $field, $row ) || ( null !== $row[ $field ] && ! is_string( $row[ $field ] ) ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Canonical JSON retains raw scalar types and rejects malformed UTF-8.
	 *
	 * @param array<mixed> $value Internal scalar/array snapshot.
	 * @throws RuntimeException When required facts cannot be verified.
	 */
	private static function json( array $value ): string {
		if ( ! array_is_list( $value ) ) {
			ksort( $value, SORT_STRING );
		}
		foreach ( $value as &$entry ) {
			if ( is_array( $entry ) ) {
				$entry = json_decode( self::json( $entry ), true, 512, JSON_THROW_ON_ERROR );
			} elseif ( ! is_scalar( $entry ) && null !== $entry ) {
				throw new RuntimeException();
			}
		}
		unset( $entry );
		return json_encode( $value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
	}

	/**
	 * Hash canonical selected facts with a domain-separated secret.
	 *
	 * @param array<mixed> $value Selected facts or complete raw version.
	 * @param string       $salt Derived read-only installation signing key.
	 * @param string       $domain Proof purpose.
	 */
	private static function proof( array $value, string $salt, string $domain ): string {
		return hash_hmac( 'sha256', 'free-library:youtube-conversion-plan:v1:' . $domain . ':' . self::json( $value ), $salt );
	}
}
