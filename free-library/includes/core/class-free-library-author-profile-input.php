<?php
/**
 * Shared author profile input admission.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admit profile field shapes before persistence or provider work.
 */
final class Free_Library_Author_Profile_Input {

	/**
	 * Check supplied non-null field types before downstream sanitization.
	 *
	 * @param array<array-key,mixed> $input Supplied author fields.
	 * @return true|WP_Error Admission or addressed field failure.
	 */
	public static function validate( array $input ): true|WP_Error {
		foreach ( array( 'entity_type', 'name', 'slug', 'type', 'date_of_birth', 'date_of_death', 'bio', 'is_structured', 'override_bio', 'override_photo', 'photo_path' ) as $field ) {
			if ( ! isset( $input[ $field ] ) ) {
				continue;
			}
			$valid = match ( $field ) {
				'is_structured', 'override_bio', 'override_photo' => is_bool( $input[ $field ] ) || is_string( $input[ $field ] ) || is_int( $input[ $field ] ),
				'photo_path' => is_string( $input[ $field ] ),
				default => is_scalar( $input[ $field ] ),
			};
			if ( ! $valid ) {
				if ( 'photo_path' === $field ) {
					return new WP_Error( 'rest_author_photo_path_invalid', __( 'Select a Media Library attachment to change the author photo.', 'free-library' ), array( 'status' => 400 ) );
				}
				return new WP_Error(
					'rest_invalid_author',
					__( 'Provide one value per author field.', 'free-library' ),
					array(
						'status' => 400,
						'field'  => $field,
					)
				);
			}
		}
		return true;
	}
}
