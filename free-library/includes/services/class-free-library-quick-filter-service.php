<?php
/**
 * Revisioned ownership of the two public catalogue quick-filter options.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Fixed catalogue configuration command, independent of administrator settings. */
final class Free_Library_Quick_Filter_Service {
	/** Physical keys in deterministic revision and write order. */
	private const OPTIONS = array( 'free_library_quick_filters', 'free_library_quick_filters_enabled' );

	/**
	 * Read public configuration without initializing or repairing stored state.
	 *
	 * @return array<string,mixed>|WP_Error Admitted state or finite unavailability.
	 */
	public static function read(): array|WP_Error {
		try {
			$owner = self::capture();
			$state = self::state( $owner, self::snapshot( $owner ) );
			self::guard( $owner );
			return $state;
		} catch ( Throwable $error ) {
			return self::error( 'quick_filters_unavailable' );
		}
	}

	/**
	 * Replace the complete filter set and enabled flag under their fixed scope.
	 *
	 * @param array<string,mixed> $payload Decoded command, with unrelated fields ignored.
	 * @return array<string,mixed>|WP_Error Confirmed state or finite refusal.
	 */
	public static function update( array $payload ): array|WP_Error {
		try {
			$actor = get_current_user_id();
			if ( ! self::actor_is_current( $actor ) ) {
				return self::error( 'quick_filters_forbidden' );
			}
		} catch ( Throwable $error ) {
			return self::error( 'quick_filters_unavailable' );
		}
		if ( array_key_exists( 'expected_user_id', $payload ) && ( ! is_int( $payload['expected_user_id'] ) || $actor !== $payload['expected_user_id'] ) ) {
			return self::error( 'quick_filters_principal_changed' );
		}
		if ( ! isset( $payload['expected_revision'] ) || ! is_string( $payload['expected_revision'] ) || 1 !== preg_match( '/\A[a-f0-9]{64}\z/', $payload['expected_revision'] ) ) {
			return self::error( 'quick_filters_revision_required' );
		}
		try {
			if ( ! array_key_exists( 'enabled', $payload ) || ! is_bool( $payload['enabled'] ) || ! array_key_exists( 'filters', $payload ) ) {
				return self::error( 'quick_filters_invalid' );
			}
			$filters = self::filters( $payload['filters'] );
		} catch ( Throwable $error ) {
			return self::error( 'quick_filters_invalid' );
		}

		try {
			if ( get_current_user_id() !== $actor ) {
				return self::error( 'quick_filters_principal_changed' );
			}
			if ( ! self::actor_is_current( $actor ) ) {
				return self::error( 'quick_filters_forbidden' );
			}
		} catch ( Throwable $error ) {
			return self::error( 'quick_filters_unavailable' );
		}

		$lock = Free_Library_Settings_Lock::acquire_quick_filters();
		if ( ! $lock instanceof Free_Library_Settings_Lock ) {
			return self::error( 'busy' === $lock ? 'quick_filters_busy' : 'quick_filters_unavailable' );
		}
		$effects = false;
		try {
			$owner  = self::capture();
			$before = self::snapshot( $owner, $lock, $actor );
			self::state( $owner, $before );
			self::guard( $owner, $lock, $actor );
			if ( self::revision( $owner, $before ) !== $payload['expected_revision'] ) {
				return self::error( 'quick_filters_conflict' );
			}
			$values  = array( $filters, $payload['enabled'] );
			$desired = array( maybe_serialize( $filters ), $payload['enabled'] ? '1' : '' );
			foreach ( self::OPTIONS as $index => $name ) {
				self::guard( $owner, $lock, $actor );
				$effects = true;
				foreach ( array( 'alloptions', 'notoptions', $name ) as $cache_key ) {
					self::guard( $owner, $lock, $actor );
					wp_cache_delete( $cache_key, 'options' );
					self::guard( $owner, $lock, $actor );
				}
				if ( $before[ $name ]['exists'] ) {
					update_option( $name, $values[ $index ] );
				} else {
					add_option( $name, $values[ $index ], '', false );
				}
				self::guard( $owner, $lock, $actor );
				$after = self::snapshot( $owner, $lock, $actor );
				if ( ! $after[ $name ]['exists'] || $after[ $name ]['value'] !== $desired[ $index ] ) {
					return self::error( 'quick_filters_unconfirmed' );
				}
			}
			self::guard( $owner, $lock, $actor );
			self::prove_desired( self::snapshot( $owner, $lock, $actor ), $desired );
			try {
				$cache_complete = Free_Library_Public_Cache_Completion::complete();
			} catch ( Throwable $error ) {
				$cache_complete = false;
			}
			self::guard( $owner, $lock, $actor );
			$after = self::snapshot( $owner, $lock, $actor );
			self::prove_desired( $after, $desired );
			$state = self::state( $owner, $after );
			self::guard( $owner, $lock, $actor );
			if ( ! $cache_complete ) {
				return new WP_Error(
					'quick_filters_committed_cache_failed',
					__( 'Quick-filter settings were saved, but the catalogue refresh could not be confirmed.', 'free-library' ),
					array(
						'status'                => 500,
						'configuration_written' => true,
						'state'                 => $state,
					)
				);
			}
			return array_merge( array( 'message' => __( 'Quick filters updated.', 'free-library' ) ), $state );
		} catch ( Throwable $error ) {
			return self::error( $effects ? 'quick_filters_unconfirmed' : 'quick_filters_unavailable' );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Capture the physical owner and public tenant binding without creating state.
	 *
	 * @return array<string,mixed> Original driver, table and tenant.
	 * @throws RuntimeException When the native owner is unavailable.
	 */
	private static function capture(): array {
		$database   = $GLOBALS['wpdb'] ?? null;
		$properties = is_object( $database ) ? get_object_vars( $database ) : array();
		if ( ! $database instanceof wpdb || ! is_string( $properties['options'] ?? null ) || '' === trim( $properties['options'] ) || ! is_string( $properties['prefix'] ?? null ) ) {
			throw new RuntimeException();
		}
		$owner = array(
			'database' => $database,
			'options'  => $properties['options'],
			'prefix'   => $properties['prefix'],
			'blog'     => get_current_blog_id(),
			'home'     => home_url(),
			'db_name'  => defined( 'DB_NAME' ) ? (string) DB_NAME : '',
		);
		if ( $owner['blog'] <= 0 || '' === $owner['home'] ) {
			throw new RuntimeException();
		}
		self::guard( $owner );
		return $owner;
	}

	/**
	 * Reprove current owner, tenant and optionally native lease and editorial actor.
	 *
	 * @param array<string,mixed>             $owner Captured binding.
	 * @param Free_Library_Settings_Lock|null $lock Optional owned write scope.
	 * @param int                             $actor Captured write principal, or zero for a public read.
	 * @return void
	 * @throws RuntimeException When a proof becomes unavailable.
	 */
	private static function guard( array $owner, ?Free_Library_Settings_Lock $lock = null, int $actor = 0 ): void {
		if ( ! self::binding_is_current( $owner ) || ( $actor > 0 && ! self::actor_is_current( $actor ) ) || ( null !== $lock && ! $lock->is_quick_filters_current() ) ) {
			throw new RuntimeException();
		}
		if ( ! self::binding_is_current( $owner ) || ( $actor > 0 && ! self::actor_is_current( $actor ) ) ) {
			throw new RuntimeException();
		}
	}

	/**
	 * Observe current native actor and optional membership authority afresh.
	 *
	 * @phpstan-impure
	 *
	 * @param int $actor Captured native actor.
	 * @return bool Whether the approved original actor remains current.
	 */
	private static function actor_is_current( int $actor ): bool {
		return $actor > 0 && get_current_user_id() === $actor && free_library_is_editor_or_admin() && get_current_user_id() === $actor;
	}

	/**
	 * Observe tenant callbacks before checking their original database binding.
	 *
	 * @phpstan-impure
	 *
	 * @param array<string,mixed> $owner Captured native binding.
	 * @return bool Whether every observed owner field remains exact.
	 */
	private static function binding_is_current( array $owner ): bool {
		$blog       = get_current_blog_id();
		$home       = home_url();
		$db         = $owner['database'];
		$properties = get_object_vars( $db );
		return ( $GLOBALS['wpdb'] ?? null ) === $db && ( $properties['options'] ?? null ) === $owner['options'] && ( $properties['prefix'] ?? null ) === $owner['prefix']
			&& '' === ( $properties['last_error'] ?? null ) && $blog === $owner['blog'] && $home === $owner['home']
			&& ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) === $owner['db_name'];
	}

	/**
	 * Read only the fixed physical pair, preserving exact absence and raw bytes.
	 *
	 * @param array<string,mixed>             $owner Captured binding.
	 * @param Free_Library_Settings_Lock|null $lock Optional owned scope.
	 * @param int                             $actor Captured write actor or zero for public reads.
	 * @return array<string,array{exists:bool,value:string}> Admitted physical state.
	 * @throws RuntimeException When a native observation is not exact.
	 */
	private static function snapshot( array $owner, ?Free_Library_Settings_Lock $lock = null, int $actor = 0 ): array {
		$db       = $owner['database'];
		$previous = null;
		$result   = null;
		try {
			self::guard( $owner, $lock, $actor );
			$previous = $db->suppress_errors( true );
			if ( ! is_bool( $previous ) ) {
				throw new RuntimeException();
			}
			self::guard( $owner, $lock, $actor );
			$sql = $db->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name IN (%s,%s) LIMIT 3', $owner['options'], self::OPTIONS[0], self::OPTIONS[1] );
			if ( ! is_string( $sql ) || '' === $sql ) {
				throw new RuntimeException();
			}
			self::guard( $owner, $lock, $actor );
			$db->last_error  = '';
			$db->last_result = array();
			$db->num_rows    = 0;
			$count           = $db->query( $sql );
			$envelope        = get_object_vars( $db );
			$rows            = $envelope['last_result'] ?? null;
			if ( '' !== ( $envelope['last_error'] ?? null ) || ! is_int( $count ) || $count < 0 || $count > 2 || ( $envelope['num_rows'] ?? null ) !== $count
				|| ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
				throw new RuntimeException();
			}
			self::guard( $owner, $lock, $actor );
			$result = array_fill_keys(
				self::OPTIONS,
				array(
					'exists' => false,
					'value'  => '',
				)
			);
			foreach ( $rows as $row ) {
				if ( ! $row instanceof stdClass || stdClass::class !== get_class( $row ) ) {
					throw new RuntimeException();
				}
				$fields = get_object_vars( $row );
				if ( array( 'option_name', 'option_value' ) !== array_keys( $fields ) || ! is_string( $fields['option_name'] ) || ! in_array( $fields['option_name'], self::OPTIONS, true )
					|| ! is_string( $fields['option_value'] ) || $result[ $fields['option_name'] ]['exists'] ) {
					throw new RuntimeException();
				}
				$result[ $fields['option_name'] ] = array(
					'exists' => true,
					'value'  => $fields['option_value'],
				);
			}
		} finally {
			if ( is_bool( $previous ) ) {
				$restored = $db->suppress_errors( $previous );
				if ( ! is_bool( $restored ) ) {
					throw new RuntimeException();
				}
				self::guard( $owner, $lock, $actor );
			}
		}
		return $result;
	}

	/**
	 * Decode known serialized bytes without constructing stored objects.
	 *
	 * @param string $value Exact physical bytes.
	 * @return mixed Decoded native value, or unchanged scalar bytes.
	 */
	private static function decode( string $value ): mixed {
		if ( ! is_serialized( $value ) ) {
			return $value;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Classify malformed fixed stored bytes as unavailable; restore the previous handler in finally.
		set_error_handler(
			static function ( int $severity, string $message, string $file, int $line ): never {
				unset( $severity, $message, $file, $line );
				throw new RuntimeException();
			}
		);
		try {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Decode only fixed physical option bytes with classes disabled, then strictly admit native rows.
			return unserialize( $value, array( 'allowed_classes' => false ) );
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * Admit dense rows and sanitize only native string fields and map values.
	 *
	 * Numeric PHP keys are retained: decoded JSON loses numeric-map/list identity.
	 *
	 * @param mixed $value Raw decoded filter set.
	 * @return list<array{label:string,icon:string,params:array<int|string,string>}> Stored native rows.
	 * @throws RuntimeException When any row or value is malformed.
	 */
	private static function filters( mixed $value ): array {
		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			throw new RuntimeException();
		}
		$result = array();
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) || 3 !== count( $row ) || ! array_key_exists( 'label', $row ) || ! array_key_exists( 'icon', $row ) || ! array_key_exists( 'params', $row )
				|| ! is_string( $row['label'] ) || ! is_string( $row['icon'] ) || ! is_array( $row['params'] ) ) {
				throw new RuntimeException();
			}
			$label = sanitize_text_field( $row['label'] );
			// An unlabelled chip has no accessible name, so it is not admissible state.
			if ( '' === trim( $label ) ) {
				throw new RuntimeException();
			}
			$params = array();
			foreach ( $row['params'] as $key => $entry ) {
				if ( ! is_string( $entry ) ) {
					throw new RuntimeException();
				}
				$params[ $key ] = sanitize_text_field( $entry );
			}
			$result[] = array(
				'label'  => $label,
				'icon'   => sanitize_text_field( $row['icon'] ),
				'params' => $params,
			);
		}
		return $result;
	}

	/**
	 * Hash exact physical presence/bytes and the public installation binding.
	 *
	 * @param array<string,mixed>                           $owner Captured tenant.
	 * @param array<string,array{exists:bool,value:string}> $snapshot Physical pair.
	 * @return string Non-authorizing lowercase SHA256 revision.
	 */
	private static function revision( array $owner, array $snapshot ): string {
		$parts = array( (string) $owner['blog'], $owner['home'] );
		foreach ( self::OPTIONS as $name ) {
			$parts[] = $snapshot[ $name ]['exists'] ? '1' : '0';
			$parts[] = $snapshot[ $name ]['value'];
		}
		$material = 'free-library.quick-filters.v1';
		foreach ( $parts as $part ) {
			$material .= strlen( $part ) . ':' . $part;
		}
		return hash( 'sha256', $material );
	}

	/**
	 * Project admitted physical state, keeping all parameter maps JSON objects.
	 *
	 * @param array<string,mixed>                           $owner Captured tenant.
	 * @param array<string,array{exists:bool,value:string}> $snapshot Physical pair.
	 * @return array<string,mixed> Complete public schema1 state.
	 * @throws RuntimeException When stored configuration is malformed.
	 */
	private static function state( array $owner, array $snapshot ): array {
		$filters = $snapshot[ self::OPTIONS[0] ]['exists'] ? self::filters( self::decode( $snapshot[ self::OPTIONS[0] ]['value'] ) ) : array();
		$enabled = $snapshot[ self::OPTIONS[1] ]['exists'] ? self::decode( $snapshot[ self::OPTIONS[1] ]['value'] ) : true;
		if ( ! in_array( $enabled, array( false, true, 0, 1, '', '0', '1', 'false', 'true' ), true ) ) {
			throw new RuntimeException();
		}
		foreach ( $filters as &$row ) {
			$row['params'] = (object) $row['params'];
		}
		unset( $row );
		return array(
			'schema_version' => 1,
			'revision'       => self::revision( $owner, $snapshot ),
			'enabled'        => in_array( $enabled, array( true, 1, '1', 'true' ), true ),
			'filters'        => $filters,
		);
	}

	/**
	 * Prove both desired physical rows without using cached option echoes.
	 *
	 * @param array<string,array{exists:bool,value:string}> $snapshot Physical pair.
	 * @param array<int,string>                             $desired Desired WordPress serialized bytes.
	 * @return void
	 * @throws RuntimeException When either row is uncertain or different.
	 */
	private static function prove_desired( array $snapshot, array $desired ): void {
		foreach ( self::OPTIONS as $index => $name ) {
			if ( ! $snapshot[ $name ]['exists'] || $snapshot[ $name ]['value'] !== $desired[ $index ] ) {
				throw new RuntimeException();
			}
		}
	}

	/**
	 * Return only the fixed finite error code, translated message and status.
	 *
	 * @param string $code Fixed refusal selector.
	 * @return WP_Error Finite public error.
	 */
	private static function error( string $code ): WP_Error {
		list( $status, $message ) = match ( $code ) {
			'quick_filters_forbidden' => array( 403, __( 'You do not have permission to change quick filters.', 'free-library' ) ),
			'quick_filters_principal_changed' => array( 403, __( 'The session changed. Reload the page before saving quick filters.', 'free-library' ) ),
			'quick_filters_invalid' => array( 400, __( 'Quick-filter settings are invalid.', 'free-library' ) ),
			'quick_filters_revision_required' => array( 400, __( 'Reload quick-filter settings before saving.', 'free-library' ) ),
			'quick_filters_conflict' => array( 409, __( 'Quick-filter settings changed. Reload before saving.', 'free-library' ) ),
			'quick_filters_busy' => array( 409, __( 'Quick-filter settings are being updated. Try again.', 'free-library' ) ),
			'quick_filters_unconfirmed' => array( 500, __( 'The changes could not be confirmed. Reload quick-filter settings before trying again.', 'free-library' ) ),
			default => array( 503, __( 'Quick-filter settings are temporarily unavailable.', 'free-library' ) ),
		};
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
