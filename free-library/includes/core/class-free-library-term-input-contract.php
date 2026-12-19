<?php
/**
 * Shared admission for single and bulk taxonomy term inputs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-free-library-input.php';

/**
 * Normalize term inputs without performing database work.
 */
final class Free_Library_Term_Input_Contract {
	/**
	 * Normalize canonical and legacy single-term fields.
	 *
	 * @param mixed $input  Untrusted transport body.
	 * @param mixed $action Existing add/edit/delete action.
	 * @param mixed $json_body Optional raw JSON representation evidence.
	 * @return array<array-key,mixed>|WP_Error Normalized fields or a finite error.
	 */
	public static function normalize( mixed $input, mixed $action, mixed $json_body = null ): array|WP_Error {
		if ( ! is_array( $input ) ) {
			return self::invalid( __( 'Term data must be an object.', 'free-library' ) );
		}

		foreach (
			array(
				'name'        => 'term_name',
				'description' => 'term_description',
				'parent'      => 'term_parent',
			) as $field => $alias
		) {
			$present = array_key_exists( $field, $input );
			$legacy  = array_key_exists( $alias, $input );
			if ( ! $present && ! $legacy ) {
				continue;
			}

			$values = array();
			foreach ( array( $field, $alias ) as $key ) {
				if ( ! array_key_exists( $key, $input ) ) {
					continue;
				}

				$value = $input[ $key ];
				if ( 'parent' === $field ) {
					if ( ! self::non_negative_integer( $value ) ) {
						return self::invalid( __( 'Term parent must be a non-negative integer.', 'free-library' ) );
					}
					$value = (int) $value;
				} elseif ( ! is_string( $value ) ) {
					return self::invalid( __( 'Term name and description must be strings.', 'free-library' ) );
				} else {
					$value = wp_unslash( free_library_decode_input( $value ) );
					$value = 'name' === $field ? sanitize_text_field( $value ) : sanitize_textarea_field( $value );
				}

				$values[] = $value;
			}

			if ( 2 === count( $values ) && $values[0] !== $values[1] ) {
				return self::invalid( __( 'Conflicting canonical and legacy term fields.', 'free-library' ) );
			}

			$input[ $field ] = $values[0];
			unset( $input[ $alias ] );
		}

		if ( isset( $input['name'] ) && null === Free_Library_Input::bounded_string( $input['name'], 200 ) ) {
			return self::invalid( __( 'Term name must be no longer than 200 characters.', 'free-library' ) );
		}
		if ( in_array( $action, array( 'add', 'edit' ), true ) && ( ! isset( $input['name'] ) || '' === trim( $input['name'] ) ) ) {
			return self::invalid( __( 'Term name is required.', 'free-library' ) );
		}
		if ( ! self::type_fields_admitted( $input ) ) {
			return self::invalid( __( 'Invalid data provided.', 'free-library' ) );
		}

		if ( null !== $json_body && ! is_string( $json_body ) ) {
			return self::invalid( __( 'Invalid data provided.', 'free-library' ) );
		}
		return null !== $json_body && array_key_exists( 'type_config', $input )
			? self::restore_type_config_shape( $input, $json_body ) : $input;
	}

	/**
	 * Recover JSON containers only when raw evidence matches current parameters.
	 *
	 * @param array<array-key,mixed> $input Current normalized merged parameters.
	 * @param string                 $json_body Original JSON request body.
	 * @return array<array-key,mixed> Parameters with matching container shape restored.
	 */
	private static function restore_type_config_shape( array $input, string $json_body ): array {
		try {
			$object      = json_decode( $json_body, false, 512, JSON_THROW_ON_ERROR );
			$associative = json_decode( $json_body, true, 512, JSON_THROW_ON_ERROR );
			if ( $object instanceof stdClass && is_array( $associative )
				&& array_key_exists( 'type_config', $associative ) && $associative['type_config'] === $input['type_config'] ) {
				$input['type_config'] = $object->type_config;
			}
		} catch ( JsonException $error ) {
			return $input;
		}
		return $input;
	}

	/**
	 * Admit supported optional type-field representations without conversion.
	 *
	 * @param array<array-key,mixed> $input Untrusted term fields.
	 * @return bool Whether present non-null type fields use supported representations.
	 */
	private static function type_fields_admitted( array $input ): bool {
		foreach ( array( 'media_type', 'logical_archetype', 'allowed_roles' ) as $field ) {
			if ( isset( $input[ $field ] ) && ! is_string( $input[ $field ] ) ) {
				return false;
			}
		}

		if ( isset( $input['allowed_formats'] ) ) {
			$allowed_formats = $input['allowed_formats'];
			if ( ! is_string( $allowed_formats ) && ! is_array( $allowed_formats ) ) {
				return false;
			}

			if ( is_array( $allowed_formats ) ) {
				foreach ( $allowed_formats as $format ) {
					if ( ! is_string( $format ) ) {
						return false;
					}
				}
			}
		}

		foreach ( array( 'is_subsidiary', 'show_in_catalogue' ) as $field ) {
			if ( ! isset( $input[ $field ] ) ) {
				continue;
			}

			$value = $input[ $field ];
			if ( is_bool( $value ) || is_int( $value ) ) {
				continue;
			}

			if (
				! is_string( $value )
				|| 1 !== preg_match( '/^(?:0|-?[1-9][0-9]*)$/D', $value )
				|| false === filter_var( $value, FILTER_VALIDATE_INT )
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Normalize an ordered bulk list before the caller performs term reads.
	 *
	 * @param mixed $input Untrusted ordered bulk term payload.
	 * @return list<array{name:string,level:int}>|WP_Error Canonical terms or a finite error.
	 */
	public static function normalize_bulk( mixed $input ): array|WP_Error {
		if ( ! is_array( $input ) || array() === $input || ! array_is_list( $input ) ) {
			return self::invalid( __( 'Invalid data provided.', 'free-library' ) );
		}

		$terms = array();
		foreach ( $input as $term ) {
			if (
				! is_array( $term )
				|| ! array_key_exists( 'name', $term )
				|| ! array_key_exists( 'level', $term )
				|| ! is_string( $term['name'] )
				|| null === Free_Library_Input::bounded_string( $term['name'], 200 )
				|| ! self::non_negative_integer( $term['level'] )
			) {
				return self::invalid( __( 'Invalid data provided.', 'free-library' ) );
			}

			$terms[] = array(
				'name'  => $term['name'],
				'level' => (int) $term['level'],
			);
		}

		return $terms;
	}

	/**
	 * Admit only non-negative native integers and canonical decimal strings.
	 *
	 * @param mixed $value Untrusted integer value.
	 * @return bool Whether the value is within the PHP integer range.
	 */
	private static function non_negative_integer( mixed $value ): bool {
		if ( ! is_int( $value ) && ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) ) {
			return false;
		}

		return false !== filter_var(
			$value,
			FILTER_VALIDATE_INT,
			array(
				'options' => array(
					'min_range' => 0,
				),
			)
		);
	}

	/**
	 * Build a finite bad-request error.
	 *
	 * @param string $message Finite validation message.
	 * @return WP_Error The bad-request error.
	 */
	private static function invalid( string $message ): WP_Error {
		return new WP_Error( 'bad_request', $message, array( 'status' => 400 ) );
	}
}
