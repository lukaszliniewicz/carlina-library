<?php
/**
 * Explicit public catalogue presentation state.
 *
 * This option is deliberately separate from private installation identity and
 * uses direct, byte-exact compare-and-swap writes. Public consumers should use
 * public_projection(), which treats absence and malformed state as the legacy
 * compatibility condition without repairing the option.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Type definitions for validated public presentation state and option rows.
 *
 * @phpstan-type Presentation array{catalogue_name:string,catalogue_summary:string}
 * @phpstan-type LocalisedPresentation array{catalogue_name:string,catalogue_summary:string,display_language:string,name_language:string,summary_language:string}
 * @phpstan-type PresentationState array{revision:int,presentation:Presentation|null}
 * @phpstan-type RawRow array{exists:bool,raw:string|null}
 */
final class Free_Library_Public_Presentation {
	const OPTION_NAME                  = 'free_library_public_presentation';
	const SITE_TEXT_GROUP              = 'library.catalogue';
	const SCHEMA_VERSION               = 1;
	const COMMAND_VERSION              = 1;
	const COMMAND_REPLACE              = 'public_presentation.replace';
	const MAX_CATALOGUE_NAME_LENGTH    = 190;
	const MAX_CATALOGUE_SUMMARY_LENGTH = 500;

	/**
	 * Read the protected presentation state.
	 *
	 * @return array{schema_version:int,command_version:int,configured:bool,revision:int,presentation:Presentation|null}|WP_Error
	 */
	public static function read() {
		$row = self::read_raw_row();
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$state = self::state_from_row( $row );
		if ( is_wp_error( $state ) ) {
			return $state;
		}

		return self::envelope_from_state( $state );
	}

	/**
	 * Return only explicitly configured public copy. This is a safe
	 * compatibility projection: missing, malformed, and unavailable state
	 * all result in null and never cause a persistent repair.
	 *
	 * @return Presentation|null
	 */
	public static function public_projection() {
		$row = self::read_raw_row();
		if ( is_wp_error( $row ) ) {
			return null;
		}

		$state = self::state_from_row( $row );
		if ( is_wp_error( $state ) || null === $state['presentation'] ) {
			return null;
		}

		return array(
			'catalogue_name'    => $state['presentation']['catalogue_name'],
			'catalogue_summary' => $state['presentation']['catalogue_summary'],
		);
	}

	/**
	 * Return public copy for one reader language.
	 *
	 * Each stored value is offered to the optional site text filter. A filtered
	 * value replaces it only when the filter answers with usable text, so an
	 * English request, an absent content-language plugin and untranslated copy
	 * all return the stored values unchanged. The stored option is the only
	 * source: this read never writes or repairs it.
	 *
	 * @param string $language Primary language subtag of the reader, or an empty string for none.
	 * @return LocalisedPresentation|null
	 */
	public static function public_projection_for_language( string $language ) {
		$projection = self::public_projection();
		if ( null === $projection ) {
			return null;
		}

		$display_language = 'en';
		$name_language    = 'en';
		$summary_language = 'en';
		if ( '' !== $language && function_exists( 'apply_filters' ) ) {
			$localised = false;
			foreach ( array( 'catalogue_name', 'catalogue_summary' ) as $key ) {
				$value    = $projection[ $key ];
				$filtered = apply_filters( 'iarf_site_text', $value, self::SITE_TEXT_GROUP, 'plain', $language );
				if ( is_string( $filtered ) && '' !== trim( $filtered ) && $filtered !== $value ) {
					$projection[ $key ] = $filtered;
					$localised          = true;
					if ( 'catalogue_name' === $key ) {
						$name_language = $language;
					} else {
						$summary_language = $language;
					}
				}
			}
			if ( $localised ) {
				$display_language = $language;
			}
		}

		return array(
			'catalogue_name'    => $projection['catalogue_name'],
			'catalogue_summary' => $projection['catalogue_summary'],
			'display_language'  => $display_language,
			// Per-field languages: a reader may see one translated value next to
			// one stored English value, and each element needs its own tag.
			'name_language'     => $name_language,
			'summary_language'  => $summary_language,
		);
	}

	/**
	 * Replace the explicit public copy using an expected-revision CAS.
	 *
	 * @param mixed $command Complete REST request payload.
	 * @return array{schema_version:int,command_version:int,configured:bool,revision:int,presentation:Presentation|null}|WP_Error
	 */
	public static function replace( $command ) {
		$desired = self::validate_command( $command );
		if ( is_wp_error( $desired ) ) {
			return $desired;
		}

		$row = self::read_raw_row();
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$current = self::state_from_row( $row );
		if ( is_wp_error( $current ) ) {
			return $current;
		}

		if ( $desired['expected_revision'] !== $current['revision'] ) {
			return self::conflict( $current['revision'] );
		}

		if ( null !== $current['presentation'] && self::same_presentation( $current['presentation'], $desired['presentation'] ) ) {
			return self::envelope_from_state( $current );
		}
		if ( PHP_INT_MAX === $current['revision'] ) {
			return self::failure();
		}

		$next       = array(
			'schema_version'    => self::SCHEMA_VERSION,
			'revision'          => $current['revision'] + 1,
			'catalogue_name'    => $desired['presentation']['catalogue_name'],
			'catalogue_summary' => $desired['presentation']['catalogue_summary'],
		);
		$serialized = self::serialize_value( $next );

		if ( $row['exists'] ) {
			$result = self::compare_and_swap_update( $row['raw'], $serialized );
		} else {
			$result = self::insert_absent( $serialized );
		}

		// Direct SQL bypasses WordPress's option cache. Clear all relevant
		// buckets even when the write result is ambiguous or failed.
		self::invalidate_option_caches();
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$verified = self::read_raw_row();
		if ( is_wp_error( $verified ) || ! self::row_matches_serialized_state( $verified, $serialized ) ) {
			return self::failure();
		}

		$verified_state = self::state_from_row( $verified );
		if ( is_wp_error( $verified_state ) || $next['revision'] !== $verified_state['revision'] || null === $verified_state['presentation'] || ! self::same_presentation( $next, $verified_state['presentation'] ) ) {
			return self::failure();
		}

		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}

		return self::envelope_from_state( $verified_state );
	}

	/**
	 * Validate the replacement command and return its normalized values.
	 *
	 * @param mixed $command Incoming replacement payload to validate.
	 * @return array{expected_revision:int,presentation:Presentation}|WP_Error
	 */
	private static function validate_command( $command ) {
		if ( ! is_array( $command ) || array( 'command', 'command_version', 'expected_revision', 'presentation' ) !== self::sorted_keys( $command ) ) {
			return self::invalid_command();
		}
		if ( self::COMMAND_REPLACE !== $command['command'] || self::COMMAND_VERSION !== $command['command_version'] ) {
			return self::invalid_command();
		}
		if ( ! is_int( $command['expected_revision'] ) || $command['expected_revision'] < 0 ) {
			return self::invalid_command();
		}

		$presentation = $command['presentation'];
		if ( ! is_array( $presentation ) || array( 'catalogue_name', 'catalogue_summary' ) !== self::sorted_keys( $presentation ) ) {
			return self::invalid_command();
		}

		$name    = self::validate_plain_text( $presentation['catalogue_name'], self::MAX_CATALOGUE_NAME_LENGTH );
		$summary = self::validate_plain_text( $presentation['catalogue_summary'], self::MAX_CATALOGUE_SUMMARY_LENGTH );
		if ( is_wp_error( $name ) || is_wp_error( $summary ) ) {
			return self::invalid_command();
		}

		return array(
			'expected_revision' => $command['expected_revision'],
			'presentation'      => array(
				'catalogue_name'    => $name,
				'catalogue_summary' => $summary,
			),
		);
	}

	/**
	 * Whether a text would be stored as it is, for a caller that checks before it writes.
	 *
	 * @param string $value          Candidate name or summary.
	 * @param int    $maximum_length One of the two maximum lengths.
	 */
	public static function accepts_text( string $value, int $maximum_length ): bool {
		return ! is_wp_error( self::validate_plain_text( $value, $maximum_length ) );
	}

	/**
	 * Validate without applying lossy sanitization. The value must already be
	 * trimmed, valid UTF-8, single-line plain text, and contain no URL scheme
	 * or markup delimiter.
	 *
	 * @param mixed $value Input value to validate.
	 * @param int   $maximum_length Maximum accepted length for the value.
	 * @return string|WP_Error
	 */
	private static function validate_plain_text( $value, $maximum_length ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return self::invalid_command();
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		if ( $length > $maximum_length || trim( $value ) !== $value ) {
			return self::invalid_command();
		}
		if ( false === preg_match( '//u', $value ) || 1 === preg_match( '/[\x00-\x1F\x7F<>]/', $value ) || 1 === preg_match( '/\R/u', $value ) ) {
			return self::invalid_command();
		}
		if ( 1 === preg_match( '/(?:[a-z][a-z0-9+.-]*:\/\/|www\.|(?:mailto|tel|sms|javascript|data|file|webcal|ws|wss|urn|doi):)/i', $value ) ) {
			return self::invalid_command();
		}

		return $value;
	}

	/**
	 * Read one raw option row. A null value means no option row; an empty or
	 * invalid serialized value remains observable as malformed state.
	 *
	 * @return RawRow|WP_Error
	 */
	private static function read_raw_row() {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; the option name remains prepared.
			$record = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s LIMIT 1", self::OPTION_NAME ), ARRAY_A );
		} catch ( Throwable $exception ) {
			return self::failure();
		}
		if ( self::db_error() ) {
			return self::failure();
		}
		if ( null !== $record && ( ! is_array( $record ) || ! array_key_exists( 'option_value', $record ) ) ) {
			return self::failure();
		}

		return array(
			'exists' => null !== $record,
			'raw'    => null === $record ? null : (string) $record['option_value'],
		);
	}

	/**
	 * Update an existing option row when its stored value matches the preimage.
	 *
	 * @param string|null $raw Expected current raw option value.
	 * @param string      $serialized Serialized replacement value.
	 * @return true|WP_Error
	 */
	private static function compare_and_swap_update( $raw, $serialized ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET option_value = %s, autoload = 'no' WHERE option_name = %s AND BINARY option_value = BINARY %s", $serialized, self::OPTION_NAME, $raw ) );
		} catch ( Throwable $exception ) {
			return self::failure();
		}
		if ( false === $result ) {
			$readback = self::read_raw_row();
			return ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized )
				? true
				: self::failure();
		}
		if ( 0 === (int) $result ) {
			$readback = self::read_raw_row();
			if ( is_wp_error( $readback ) ) {
				return self::failure();
			}
			if ( self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			$state = self::state_from_row( $readback );
			return is_wp_error( $state ) ? self::failure() : self::conflict( $state['revision'] );
		}

		return true;
	}

	/**
	 * Insert the serialized value when the option row is absent.
	 *
	 * @param string $serialized Serialized replacement value to insert.
	 * @return true|WP_Error
	 */
	private static function insert_absent( $serialized ) {
		global $wpdb;
		$table = self::options_table();
		self::clear_db_error();
		try {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is WordPress's fixed options table; all values are prepared.
			$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (option_name, option_value, autoload) VALUES (%s, %s, %s)", self::OPTION_NAME, $serialized, 'no' ) );
		} catch ( Throwable $exception ) {
			return self::failure();
		}
		if ( false === $result || 0 === (int) $result ) {
			$readback = self::read_raw_row();
			if ( ! is_wp_error( $readback ) && self::row_matches_serialized_state( $readback, $serialized ) ) {
				return true;
			}
			if ( ! is_wp_error( $readback ) && ! empty( $readback['exists'] ) ) {
				$state = self::state_from_row( $readback );
				return is_wp_error( $state ) ? self::failure() : self::conflict( $state['revision'] );
			}
			return self::failure();
		}

		return true;
	}

	/**
	 * Build normalized presentation state from a raw option row.
	 *
	 * @param array $row Raw option row returned by the database read.
	 * @phpstan-param RawRow $row
	 * @return PresentationState|WP_Error
	 */
	private static function state_from_row( array $row ) {
		if ( empty( $row['exists'] ) ) {
			return array(
				'revision'     => 0,
				'presentation' => null,
			);
		}
		if ( ! is_string( $row['raw'] ) ) {
			return self::malformed();
		}

		$stored = self::deserialize_value( $row['raw'] );
		if ( ! is_array( $stored ) || array( 'catalogue_name', 'catalogue_summary', 'revision', 'schema_version' ) !== self::sorted_keys( $stored ) || self::SCHEMA_VERSION !== ( $stored['schema_version'] ?? null ) || ! is_int( $stored['revision'] ) || $stored['revision'] < 1 ) {
			return self::malformed();
		}
		if ( is_wp_error( self::validate_plain_text( $stored['catalogue_name'] ?? null, self::MAX_CATALOGUE_NAME_LENGTH ) ) || is_wp_error( self::validate_plain_text( $stored['catalogue_summary'] ?? null, self::MAX_CATALOGUE_SUMMARY_LENGTH ) ) ) {
			return self::malformed();
		}

		return array(
			'revision'     => $stored['revision'],
			'presentation' => array(
				'catalogue_name'    => $stored['catalogue_name'],
				'catalogue_summary' => $stored['catalogue_summary'],
			),
		);
	}

	/**
	 * Build the versioned response envelope from normalized presentation state.
	 *
	 * @param array $state Normalized presentation state and revision.
	 * @phpstan-param PresentationState $state
	 * @return array{schema_version:int,command_version:int,configured:bool,revision:int,presentation:Presentation|null}
	 */
	private static function envelope_from_state( array $state ) {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'command_version' => self::COMMAND_VERSION,
			'configured'      => null !== $state['presentation'],
			'revision'        => (int) $state['revision'],
			'presentation'    => $state['presentation'],
		);
	}

	/**
	 * Compare the public fields in two presentation values.
	 *
	 * @param array<string,mixed> $presentation_a First presentation value.
	 * @param array<string,mixed> $presentation_b Second presentation value.
	 * @return bool
	 */
	private static function same_presentation( array $presentation_a, array $presentation_b ) {
		return array(
			'catalogue_name'    => $presentation_a['catalogue_name'] ?? null,
			'catalogue_summary' => $presentation_a['catalogue_summary'] ?? null,
		) === array(
			'catalogue_name'    => $presentation_b['catalogue_name'] ?? null,
			'catalogue_summary' => $presentation_b['catalogue_summary'] ?? null,
		);
	}

	/**
	 * Check whether the raw option row matches the serialized state.
	 *
	 * @param array  $row Raw option row returned by the database read.
	 * @param string $serialized Expected serialized option value.
	 * @phpstan-param RawRow $row
	 * @return bool
	 */
	private static function row_matches_serialized_state( array $row, $serialized ) {
		return ! empty( $row['exists'] ) && is_string( $row['raw'] ) && hash_equals( $serialized, $row['raw'] );
	}

	/**
	 * Return the current WordPress options table name.
	 *
	 * @return string
	 */
	private static function options_table() {
		global $wpdb;
		return isset( $wpdb->options ) && is_string( $wpdb->options ) && '' !== $wpdb->options
			? $wpdb->options
			: $wpdb->prefix . 'options';
	}

	/**
	 * Invalidate option-cache entries for this setting after a write.
	 *
	 * @return void
	 */
	private static function invalidate_option_caches() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION_NAME, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Serialize a state value for option storage.
	 *
	 * @param array<string,mixed> $value State values to serialize.
	 * @return string
	 */
	private static function serialize_value( array $value ) {
		return function_exists( 'maybe_serialize' ) ? maybe_serialize( $value ) : serialize( $value );
	}

	/**
	 * Deserialize stored option bytes with object classes disabled.
	 *
	 * @param string $value Serialized option bytes.
	 * @return mixed
	 */
	private static function deserialize_value( $value ) {
		// This option is an exact owned array. WordPress's maybe_unserialize()
		// permits object instantiation, which would let a malformed/tampered
		// public option trigger __wakeup() before shape validation rejects it.
		$unserialized = @unserialize( $value, array( 'allowed_classes' => false ) );
		return false === $unserialized && 'b:0;' !== $value ? null : $unserialized;
	}

	/**
	 * Return array keys in sorted order.
	 *
	 * @param array<string,mixed> $value Value whose keys are sorted.
	 * @return list<array-key>
	 */
	private static function sorted_keys( array $value ) {
		$keys = array_keys( $value );
		sort( $keys );
		return $keys;
	}

	/**
	 * Clear the last database error recorded in wpdb.
	 *
	 * @return void
	 */
	private static function clear_db_error() {
		global $wpdb;
		$wpdb->last_error = '';
	}

	/**
	 * Check whether wpdb reports a database error.
	 *
	 * @return bool
	 */
	private static function db_error() {
		global $wpdb;
		return isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}

	/**
	 * Return the standard invalid-command error.
	 *
	 * @return WP_Error
	 */
	private static function invalid_command() {
		return new WP_Error( 'free_library_public_presentation_invalid_command', __( 'The public catalogue presentation command is invalid.', 'free-library' ), array( 'status' => 400 ) );
	}

	/**
	 * Return a conflict error with the known current revision.
	 *
	 * @param int|null $revision Current revision when it is available.
	 * @return WP_Error
	 */
	private static function conflict( $revision = null ) {
		$data = array( 'status' => 409 );
		if ( null !== $revision ) {
			$data['current_revision'] = (int) $revision;
		}
		return new WP_Error( 'free_library_public_presentation_revision_conflict', __( 'The public catalogue presentation changed. Reload it and try again.', 'free-library' ), $data );
	}

	/**
	 * Return the malformed-state error.
	 *
	 * @return WP_Error
	 */
	private static function malformed() {
		return new WP_Error( 'free_library_public_presentation_malformed', __( 'The public catalogue presentation is malformed and requires administrator attention.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Return the generic persistence-failure error.
	 *
	 * @return WP_Error
	 */
	private static function failure() {
		return new WP_Error( 'free_library_public_presentation_unavailable', __( 'The public catalogue presentation could not be safely verified.', 'free-library' ), array( 'status' => 503 ) );
	}
}
