<?php
/**
 * Finite author response fields after caller-owned authorization and enrichment.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bound author response keys and optional presentation values without selecting policy. */
final class Free_Library_Author_Response_Projection {
	/**
	 * Current physical author fields; future columns require explicit admission.
	 *
	 * @var array<string,true>
	 */
	private const RECORD_KEYS = array(
		'id'               => true,
		'name'             => true,
		'slug'             => true,
		'author_type'      => true,
		'entity_type'      => true,
		'is_structured'    => true,
		'honorific_prefix' => true,
		'first_name'       => true,
		'middle_name'      => true,
		'last_name_prefix' => true,
		'last_name'        => true,
		'honorific_suffix' => true,
		'date_of_birth'    => true,
		'date_of_death'    => true,
		'network_user_id'  => true,
		'bio'              => true,
		'override_bio'     => true,
		'photo_path'       => true,
		'og_photo_path'    => true,
		'override_photo'   => true,
		'date_created'     => true,
		'date_modified'    => true,
	);

	/**
	 * Existing relationship and presentation fields in item contributor output.
	 *
	 * @var array<string,true>
	 */
	private const CONTRIBUTOR_KEYS = array(
		'item_id'      => true,
		'author_role'  => true,
		'display_name' => true,
		'role'         => true,
		'is_editor'    => true,
		'photo_url'    => true,
		'permalink'    => true,
	);

	/**
	 * Existing derived profile fields; framework links are assembled separately.
	 *
	 * @var array<string,true>
	 */
	private const PROFILE_KEYS = array(
		'aliases'             => true,
		'network_user_name'   => true,
		'network_user_avatar' => true,
		'network_user_link'   => true,
		'network_profile_url' => true,
		'toc_contributions'   => true,
		'photo_url'           => true,
		'permalink'           => true,
		'lms_courses'         => true,
		'identifiers'         => true,
		'photo_credit'        => true,
		'bio_credit'          => true,
	);

	/**
	 * Identify supported typed formatting cells without coercion or provider work.
	 *
	 * @param mixed $value Already selected biography formatting value.
	 * @return bool Whether existing scalar/null formatting may continue.
	 */
	public static function biography_value_is_supported( $value ): bool {
		return is_scalar( $value ) || null === $value;
	}

	/**
	 * Admit an already returned avatar cell without changing valid URL bytes.
	 *
	 * @param mixed $value Provider result, without provider or fallback ownership.
	 * @return string|false|null Admitted HTTP(S) URL or the existing no-image value.
	 */
	public static function avatar_value( $value ) {
		if ( false === $value || null === $value || '' === $value ) {
			return $value;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value )
			|| preg_match( '/[\x00-\x20\x7f]/', $value ) || false !== strpos( $value, '\\' )
			|| 1 !== preg_match( '#^https?://#i', $value ) ) {
			return '';
		}

		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] )
			|| ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true )
			|| '' === $parts['host']
			|| array_key_exists( 'user', $parts ) || array_key_exists( 'pass', $parts ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * Retain a canonical record for the caller's merge result representation.
	 *
	 * @param array<array-key,mixed> $data Authorized physical author row.
	 * @return array<array-key,mixed> Present values in their original key order.
	 */
	public static function record( array $data ): array {
		return array_intersect_key( $data, self::RECORD_KEYS );
	}

	/**
	 * Bound an already formatted editor contributor response.
	 *
	 * @param array<array-key,mixed> $data Existing contributor response.
	 * @return array<array-key,mixed> Present values in their original key order.
	 */
	public static function item_contributor( array $data ): array {
		return array_intersect_key( $data, self::RECORD_KEYS + self::CONTRIBUTOR_KEYS );
	}

	/**
	 * Bound prepared profile data before the caller's final context projection.
	 *
	 * @param array<array-key,mixed> $data Existing prepared profile response.
	 * @return array<array-key,mixed> Present values in their original key order.
	 */
	public static function profile( array $data ): array {
		return array_intersect_key( $data, self::RECORD_KEYS + self::PROFILE_KEYS );
	}
}
