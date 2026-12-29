<?php
/**
 * Recommendation provenance independent of resource type and membership.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Installation_Context', false ) ) {
	require_once __DIR__ . '/class-free-library-installation-context.php';
}

/** Own curation authority, protected provenance and redacted recommendations. */
final class Free_Library_Recommendations {
	const META_KEY    = 'recommendation_v1';
	const OPTION_NAME = 'free_library_recommendation_settings';
	const CAPABILITY  = 'free_library_curate_recommendations';

	/**
	 * Check the selected WordPress principal's explicit curation capability.
	 *
	 * @param mixed $user_id Positive principal identity, or the current principal.
	 * @return bool
	 */
	public static function can_curate( $user_id = 0 ) {
		if ( (int) $user_id > 0 ) {
			return function_exists( 'user_can' ) && ( user_can( (int) $user_id, 'manage_options' ) || user_can( (int) $user_id, self::CAPABILITY ) );
		}
		return function_exists( 'current_user_can' ) && ( current_user_can( 'manage_options' ) || current_user_can( self::CAPABILITY ) );
	}

	/**
	 * Read public configuration without exposing private installation identity.
	 *
	 * @return array{used:bool,enabled:bool,label:string,curator_name:string,show_note:bool}
	 */
	public static function settings() {
		$raw   = get_option( self::OPTION_NAME, array() );
		$raw   = is_array( $raw ) ? $raw : array();
		$label = self::text( $raw['label'] ?? '', 120 );
		return array(
			'used'         => self::are_used(),
			'enabled'      => self::truth( $raw['enabled'] ?? false ),
			'label'        => $label ? $label : __( 'Editorial selection', 'free-library' ),
			'curator_name' => self::text( $raw['curator_name'] ?? '', 190 ),
			'show_note'    => ! array_key_exists( 'show_note', $raw ) || self::truth( $raw['show_note'] ),
		);
	}

	/**
	 * Sanitize configuration for the administrator-only Settings API writer.
	 *
	 * @param mixed $raw Submitted settings.
	 * @return array{used:bool,enabled:bool,label:string,curator_name:string,show_note:bool}
	 */
	public static function sanitize_settings( $raw ) {
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'used'         => self::truth( $raw['used'] ?? true ),
			'enabled'      => self::truth( $raw['enabled'] ?? false ),
			'label'        => self::text( $raw['label'] ?? '', 120 ),
			'curator_name' => self::text( $raw['curator_name'] ?? '', 190 ),
			'show_note'    => self::truth( $raw['show_note'] ?? false ),
		);
	}

	/**
	 * Whether this library has recommendations at all.
	 *
	 * Where it does not, what was recommended earlier is shown as any other work, nothing new can be recommended, and the
	 * stored recommendation is kept for the day somebody switches them on again.
	 *
	 * @return bool
	 */
	public static function are_used(): bool {
		$raw = get_option( self::OPTION_NAME, array() );
		return is_array( $raw ) && array_key_exists( 'used', $raw ) ? self::truth( $raw['used'] ) : ! Free_Library_Installation_Context::is_for_own_use();
	}

	/**
	 * Invalidate the public cache when the host provides its existing helper.
	 *
	 * @return void
	 */
	public static function invalidate_cache() {
		if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
			free_library_bump_public_cache_version();
		}
	}

	/**
	 * Read dynamic fields from a stored record or JSON envelope.
	 *
	 * @param mixed $item Existing record.
	 * @return array<array-key,mixed>
	 */
	private static function extra( $item ) {
		$item = (array) $item;
		$raw  = $item['extra_data'] ?? array();
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Read only the recognized version of protected provenance.
	 *
	 * @param mixed $item Existing record.
	 * @return array<array-key,mixed>
	 */
	private static function metadata( $item ) {
		$extra = self::extra( $item );
		$meta  = $extra[ self::META_KEY ] ?? array();
		return is_array( $meta ) && 1 === ( $meta['schema_version'] ?? null ) ? $meta : array();
	}

	/**
	 * Classify stored provenance without treating presentation as authority.
	 *
	 * @param mixed $item Existing record.
	 * @return 'community'|'editorial'
	 */
	public static function kind( $item ) {
		$item = (array) $item;
		return self::truth( $item['is_recommendation'] ?? false )
			&& 'editorial' === ( self::metadata( $item )['kind'] ?? '' ) ? 'editorial' : 'community';
	}

	/**
	 * Reject forged provenance before files, child records or other effects.
	 *
	 * @param array<array-key,mixed> $data     Submitted item fields.
	 * @param mixed                  $existing Existing record, when updating.
	 * @return true|WP_Error
	 */
	public static function validate_write( array $data, $existing = null ) {
		$previous = self::extra( $existing );
		if ( array_key_exists( 'extra_data', $data ) ) {
			$incoming = $data['extra_data'];
			if ( is_string( $incoming ) ) {
				$incoming = json_decode( $incoming, true );
			}
			if ( ! is_array( $incoming ) ) {
				return self::error( 'invalid_recommendation_metadata', 'Extra data must be an object.', 400 );
			}
			if ( array_key_exists( self::META_KEY, $incoming ) && ( ( $previous[ self::META_KEY ] ?? null ) !== $incoming[ self::META_KEY ] ) ) {
				return self::error( 'reserved_recommendation_metadata', 'Use the typed recommendation fields, not raw provenance metadata.', 400 );
			}
		}
		$old_kind = self::kind( $existing );
		if ( ! self::are_used() ) {
			if ( self::truth( $data['is_recommendation'] ?? false ) || 'editorial' === ( $data['recommendation_kind'] ?? '' ) ) {
				return self::error( 'recommendations_off', 'Recommendations are switched off in this library.', 409 );
			}
			return 'editorial' !== $old_kind || self::can_curate()
				? true
				: self::error( 'editorial_recommendation_forbidden', 'Editorial selections require curation permission.', 403 );
		}
		$kind = $data['recommendation_kind'] ?? $old_kind;
		if ( ! is_string( $kind ) || ! in_array( $kind, array( 'community', 'editorial' ), true ) ) {
			return self::error( 'invalid_recommendation_kind', 'Recommendation kind must be community or editorial.', 400 );
		}
		if ( ( 'editorial' === $kind || 'editorial' === $old_kind ) && ! self::can_curate() ) {
			return self::error( 'editorial_recommendation_forbidden', 'Editorial selections require curation permission.', 403 );
		}
		if ( 'editorial' === $kind && 'editorial' !== $old_kind && ! self::settings()['enabled'] ) {
			return self::error( 'editorial_recommendations_disabled', 'Enable editorial selections in Library settings first.', 409 );
		}
		$existing          = (array) $existing;
		$is_recommendation = array_key_exists( 'is_recommendation', $data )
			? self::truth( $data['is_recommendation'] ) : self::truth( $existing['is_recommendation'] ?? false );
		if ( 'editorial' === $kind && ! $is_recommendation ) {
			return self::error( 'editorial_requires_recommendation', 'An editorial selection must be an external recommendation. Change its kind to community before removing recommendation mode.', 400 );
		}
		foreach ( array(
			'recommendation_provider_name'  => 190,
			'recommendation_provider_url'   => 2048,
			'recommendation_editorial_note' => 2000,
		) as $field => $limit ) {
			if ( ! array_key_exists( $field, $data ) ) {
				continue;
			}
			if ( ! is_string( $data[ $field ] ) || ( function_exists( 'mb_strlen' ) ? mb_strlen( $data[ $field ], 'UTF-8' ) : strlen( $data[ $field ] ) ) > $limit ) {
				return self::error( 'invalid_recommendation_field', 'Recommendation fields must be bounded strings.', 400 );
			}
			if ( 'community' === $kind && '' !== trim( $data[ $field ] ) ) {
				return self::error( 'editorial_field_requires_editorial_kind', 'Provider and editorial-note fields belong to editorial selections.', 400 );
			}
		}
		if ( ! empty( $data['recommendation_provider_url'] ) && ! self::safe_url( $data['recommendation_provider_url'] ) ) {
			return self::error( 'invalid_recommendation_provider_url', 'Provider URL must be an absolute HTTP or HTTPS URL without credentials.', 400 );
		}
		return true;
	}

	/**
	 * Preserve provenance through unrelated dynamic-field edits after validation.
	 *
	 * @param array<array-key,mixed> $data     Validated item fields.
	 * @param mixed                  $existing Existing record, when updating.
	 * @return array<array-key,mixed>
	 */
	public static function prepare_storage( array $data, $existing = null ) {
		if ( ! self::are_used() ) {
			// Nobody saw that it is a recommendation, so nobody meant to change that.
			foreach ( array( 'is_recommendation', 'recommendation_kind', 'recommendation_provider_name', 'recommendation_provider_url', 'recommendation_editorial_note' ) as $field ) {
				unset( $data[ $field ] );
			}
		}
		$extra = array_key_exists( 'extra_data', $data ) ? self::extra( $data ) : self::extra( $existing );
		unset( $extra[ self::META_KEY ] );
		$kind = $data['recommendation_kind'] ?? self::kind( $existing );
		if ( 'editorial' === $kind ) {
			$old  = self::metadata( $existing );
			$meta = array(
				'schema_version' => 1,
				'kind'           => 'editorial',
			);
			foreach ( array(
				'provider_name'  => 190,
				'provider_url'   => 2048,
				'editorial_note' => 2000,
			) as $field => $limit ) {
				$value          = $data[ 'recommendation_' . $field ] ?? $old[ $field ] ?? '';
				$meta[ $field ] = 'provider_url' === $field ? self::safe_url( $value ) : self::text( $value, $limit );
			}
			// Operational provenance remains server-only; never present the operator as the curator.
			$meta['curated_by_user_id'] = $old['curated_by_user_id'] ?? get_current_user_id();
			$extra[ self::META_KEY ]    = $meta;
		}
		// Avoid touching legacy extra_data at all for ordinary unrelated writes.
		if ( 'editorial' === $kind || isset( self::extra( $existing )[ self::META_KEY ] ) || array_key_exists( 'extra_data', $data ) ) {
			$data['extra_data'] = $extra;
		}
		return $data;
	}

	/**
	 * Project public attribution without publishing the protected envelope.
	 *
	 * @param mixed $item Existing record.
	 * @return array{kind:'community'}|array{kind:'editorial',label:string,curator_name:string,provider_name:string,provider_url:string,editorial_note:string}
	 */
	public static function presentation( $item ) {
		$kind = self::kind( $item );
		if ( 'editorial' !== $kind ) {
			return array( 'kind' => 'community' );
		}
		$meta     = self::metadata( $item );
		$settings = self::settings();
		// Authoring can be disabled without relabelling previously published selections.
		return array(
			'kind'           => 'editorial',
			'label'          => $settings['label'],
			'curator_name'   => $settings['curator_name'],
			'provider_name'  => self::text( $meta['provider_name'] ?? '', 190 ),
			'provider_url'   => self::safe_url( $meta['provider_url'] ?? '' ),
			'editorial_note' => $settings['show_note'] ? self::text( $meta['editorial_note'] ?? '', 2000 ) : '',
		);
	}

	/**
	 * Read already-redacted REST presentation without granting authority.
	 *
	 * @param mixed $item Redacted item projection or existing record.
	 * @return array{kind:'community'}|array{kind:'editorial',label:string,curator_name:string,provider_name:string,provider_url:string,editorial_note:string}
	 */
	public static function display( $item ) {
		$item   = (array) $item;
		$public = $item['recommendation'] ?? null;
		if ( self::truth( $item['is_recommendation'] ?? false ) && 'editorial' === ( $item['recommendation_kind'] ?? '' )
			&& is_array( $public ) && 'editorial' === ( $public['kind'] ?? '' ) ) {
			return array(
				'kind'           => 'editorial',
				'label'          => self::text( $public['label'] ?? '', 120 ),
				'curator_name'   => self::text( $public['curator_name'] ?? '', 190 ),
				'provider_name'  => self::text( $public['provider_name'] ?? '', 190 ),
				'provider_url'   => self::safe_url( $public['provider_url'] ?? '' ),
				'editorial_note' => self::text( $public['editorial_note'] ?? '', 2000 ),
			);
		}
		return self::presentation( $item );
	}

	/**
	 * Add redacted recommendation fields while retaining unrelated item data.
	 *
	 * @param array<array-key,mixed> $data     Item projection.
	 * @param mixed                  $item     Existing record.
	 * @param mixed                  $editable Whether editable fields are requested.
	 * @return array<array-key,mixed>
	 */
	public static function project( array $data, $item, $editable = false ) {
		$record = (array) $item;
		$used   = self::are_used();
		if ( ! $used && ! empty( $data['is_recommendation'] ) ) {
			$data['is_recommendation'] = is_bool( $data['is_recommendation'] ) ? false : 0;
		}
		if ( ! $used || ! self::truth( $record['is_recommendation'] ?? false ) ) {
			if ( isset( $data['extra_data'] ) && is_array( $data['extra_data'] ) ) {
				unset( $data['extra_data'][ self::META_KEY ] );
			}
			return $data;
		}
		$data['recommendation_kind'] = self::kind( $item );
		$data['recommendation']      = self::presentation( $item );
		if ( 'editorial' === $data['recommendation_kind'] ) {
			$data['submitter'] = null;
			if ( ! $editable ) {
				$data['submission_reason'] = '';
			}
		}
		if ( $editable ) {
			$meta = self::metadata( $item );
			foreach ( array( 'provider_name', 'provider_url', 'editorial_note' ) as $field ) {
				$data[ 'recommendation_' . $field ] = (string) ( $meta[ $field ] ?? '' );
			}
		}
		if ( isset( $data['extra_data'] ) && is_array( $data['extra_data'] ) ) {
			unset( $data['extra_data'][ self::META_KEY ] );
		}
		return $data;
	}

	/**
	 * Recognize the finite stored and submitted true values.
	 *
	 * @param mixed $value Candidate flag.
	 * @return bool
	 */
	private static function truth( $value ) {
		return in_array( $value, array( true, 1, '1', 'true' ), true );
	}
	/**
	 * Sanitize and bound public text.
	 *
	 * @param mixed $value Candidate text.
	 * @param int   $limit Maximum character count.
	 * @return string
	 */
	private static function text( $value, $limit ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = sanitize_textarea_field( $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit ) : substr( $value, 0, $limit );
	}
	/**
	 * Accept only absolute HTTP(S) URLs without credentials or unsafe separators.
	 *
	 * @param mixed $value Candidate public URL.
	 * @return string
	 */
	private static function safe_url( $value ) {
		if ( ! is_string( $value ) || '' === $value || preg_match( '/[\s\x00-\x1f\x7f\\\\]/', $value ) ) {
			return '';
		}
		$parts = filter_var( $value, FILTER_VALIDATE_URL ) ? parse_url( $value ) : false;
		return is_array( $parts ) && in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true )
			&& ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ? $value : '';
	}
	/**
	 * Construct the existing finite recommendation failure.
	 *
	 * @param string $code    Error code.
	 * @param string $message Failure description.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( $code, $message, $status ) {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
