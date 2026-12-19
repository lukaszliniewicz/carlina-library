<?php
/**
 * Standalone behavioral contract for ordinary item input admission.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

/**
 * Minimal WP_Error stand-in for this standalone fixture.
 *
 * @package FreeLibrary
 */
final class WP_Error {
	/**
	 * Create an error with the fields used by the admission contract.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param array  $data Error data.
	 */
	public function __construct(
		private string $code,
		private string $message = '',
		private array $data = array()
	) {}

	/** Return the error code. */
	public function get_error_code(): string {
		return $this->code;
	}

	/** Return the error message. */
	public function get_error_message(): string {
		return $this->message;
	}

	/** Return the error data. */
	public function get_error_data(): array {
		return $this->data;
	}
}



/**
 * Translate strings without WordPress bootstrap for this standalone fixture.
 *
 * @param string $text Text to return.
 * @param string $domain Unused text domain.
 * @return string Original text.
 */
function __( string $text, string $domain = '' ): string {
	unset( $domain );
	return $text;
}

/**
 * Identify the fixture's WordPress error stand-in.
 *
 * @param mixed $value Candidate error value.
 * @return bool Whether the value is a fixture error.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Escape an assertion message as HTML for the WordPress output sniff.
 *
 * @param string $text Text to escape.
 * @return string Escaped text.
 */
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Fail fast when a contract assertion is false.
 *
 * @param bool   $condition Assertion condition.
 * @param string $message Failure message.
 * @throws RuntimeException When the assertion fails.
 */
function item_input_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
	$GLOBALS['item_input_assertions'] = (int) ( $GLOBALS['item_input_assertions'] ?? 0 ) + 1;
}

/**
 * Assert a finite admission error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present legacy alias is rejected.' );
	item_input_assert( 'rest_legacy_media_input' === $result->get_error_code(), 'Legacy alias refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Legacy alias refusal reports only status and a finite field path.'
	);
	item_input_assert( 'Use canonical media versions and explicit deletion IDs.' === $result->get_error_message(), 'Legacy alias refusal uses the contract message.' );
	return $result;
}

/**
 * Assert the finite retired-language error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_language_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present legacy language alias is rejected.' );
	item_input_assert( 'rest_legacy_language_input' === $result->get_error_code(), 'Legacy language refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Legacy language refusal reports only status and a finite field path.'
	);
	item_input_assert( 'Use language_code for the item language.' === $result->get_error_message(), 'Legacy language refusal uses the contract message.' );
	return $result;
}

/**
 * Assert a finite version-language or role error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $code Error code.
 * @param string $field_path Expected finite field path.
 * @param string $message Expected finite error message.
 * @return WP_Error Validated error.
 */
function item_input_version_error( $result, string $code, string $field_path, string $message ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A retired version alias or invalid role is rejected.' );
	item_input_assert( $code === $result->get_error_code(), 'Version admission refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Version admission refusal reports only status and a finite field path.'
	);
	item_input_assert( $message === $result->get_error_message(), 'Version admission refusal uses the contract message.' );
	return $result;
}



/**
 * Assert a finite journal-alias error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_journal_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present legacy journal alias is rejected.' );
	item_input_assert( 'rest_legacy_journal_input' === $result->get_error_code(), 'Legacy journal refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Legacy journal refusal reports only status and a finite field path.'
	);
	item_input_assert(
		'Use container_title for the journal title.' === $result->get_error_message(),
		'Legacy journal refusal uses the contract message.'
	);
	return $result;
}

/**
 * Assert a finite part/extent-alias error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_part_extent_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present legacy part/extent alias is rejected.' );
	item_input_assert( 'rest_legacy_part_extent_input' === $result->get_error_code(), 'Legacy part/extent refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Legacy part/extent refusal reports only status and a finite field path.'
	);
	item_input_assert(
		'Use part_detail_1, part_detail_2 and extent for part and page metadata.' === $result->get_error_message(),
		'Legacy part/extent refusal uses the contract message.'
	);
	return $result;
}

/**
 * Assert a finite ISSN-alias error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_issn_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present legacy ISSN alias is rejected.' );
	item_input_assert( 'rest_legacy_issn_input' === $result->get_error_code(), 'Legacy ISSN refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Legacy ISSN refusal reports only status and a finite field path.'
	);
	item_input_assert(
		'Use identifier_1 for ISSN and identifier_2 for DOI.' === $result->get_error_message(),
		'Legacy ISSN refusal uses the contract message.'
	);
	return $result;
}

/**
 * Assert a finite ISBN-alias error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_isbn_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present legacy ISBN alias is rejected.' );
	item_input_assert( 'rest_legacy_isbn_input' === $result->get_error_code(), 'Legacy ISBN refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Legacy ISBN refusal reports only status and a finite field path.'
	);
	item_input_assert(
		'Use identifier_1 for ISBN.' === $result->get_error_message(),
		'Legacy ISBN refusal uses the contract message.'
	);
	return $result;
}

/**
 * Assert the finite retired date/publisher error and its bounded path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_date_publisher_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present retired date/publisher alias is rejected.' );
	item_input_assert( 'rest_legacy_date_publisher_input' === $result->get_error_code(), 'Retired date/publisher refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Retired date/publisher refusal reports only status and a finite field path.'
	);
	item_input_assert(
		'Use date_display and publisher for catalogue metadata, and date_end for course end dates.' === $result->get_error_message(),
		'Retired date/publisher refusal uses the exact contract message without an echoed value.'
	);
	return $result;
}

/**
 * Assert the finite canonical endpoint error and its bounded path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_date_end_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'An invalid explicit end date is rejected.' );
	item_input_assert( 'rest_invalid_date_end' === $result->get_error_code(), 'Invalid end date uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 400,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Invalid end date reports only status and a finite field path.'
	);
	item_input_assert(
		'End date must be a valid ISO day or date-time without a time zone.' === $result->get_error_message(),
		'Invalid end date uses the contract message without echoing source input.'
	);
	return $result;
}

/**
 * Assert the finite retired item-sharing-token error and its field path.
 *
 * @param mixed  $result Validation result.
 * @param string $field_path Expected finite field path.
 * @return WP_Error Validated error.
 */
function item_input_sharing_token_error( $result, string $field_path ): WP_Error {
	item_input_assert( $result instanceof WP_Error, 'A present raw item sharing token is rejected.' );
	item_input_assert( 'item_sharing_token_input_retired' === $result->get_error_code(), 'Raw item sharing-token refusal uses its finite code.' );
	item_input_assert(
		array(
			'status'     => 410,
			'field_path' => $field_path,
		) === $result->get_error_data(),
		'Raw item sharing-token refusal reports only status and a finite field path.'
	);
	item_input_assert(
		'Raw item sharing tokens are retired. Use item sharing link creation, rotation or revocation.' === $result->get_error_message(),
		'Raw item sharing-token refusal uses the fixed message without echoing input.'
	);
	return $result;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-input.php';

$GLOBALS['item_input_assertions'] = 0;

item_input_assert(
	array() === Free_Library_Item_Input::normalize_versions( null ),
	'An omitted NULL media-version list normalizes to an empty array.'
);
item_input_assert(
	array() === Free_Library_Item_Input::normalize_versions( array() ),
	'An explicit empty media-version list remains empty.'
);
$preserved_versions = array(
	'primary' => array(
		'source_type'   => 'url',
		'source_value'  => 'https://example.invalid/primary',
		'language_code' => 'en',
		'custom'        => array(
			'label'   => 'Original label',
			'enabled' => false,
		),
	),
	8         => array(
		'source_type'   => 'youtube',
		'source_value'  => 'canonical-video',
		'language_code' => null,
		'version_role'  => 'dub',
		'opaque'        => array( 'retain' => 'exactly' ),
	),
);
item_input_assert(
	Free_Library_Item_Input::normalize_versions( $preserved_versions ) === $preserved_versions,
	'Sparse and associative version keys, order, records and values are preserved.'
);

foreach ( array( 17, 'sensitive scalar input', false, (object) array( 'secret' => 'sensitive object input' ) ) as $invalid_versions_root ) {
	item_input_version_error( Free_Library_Item_Input::normalize_versions( $invalid_versions_root ), 'rest_invalid_versions', 'versions', 'Provide media versions as an array of records.' );
}
$traversal_probe = new ArrayIterator( array( 'first record', 'second record' ) );
$traversal_probe->next();
item_input_version_error( Free_Library_Item_Input::normalize_versions( $traversal_probe ), 'rest_invalid_versions', 'versions', 'Provide media versions as an array of records.' );
item_input_assert(
	1 === $traversal_probe->key() && 'second record' === $traversal_probe->current(),
	'Non-array Traversable roots are refused without changing iterator position.'
);

$invalid_version_members = array(
	7        => 'sensitive scalar member',
	'object' => (object) array( 'secret' => 'sensitive object member' ),
	'null'   => null,
);
foreach ( $invalid_version_members as $invalid_index => $invalid_member ) {
	item_input_version_error(
		Free_Library_Item_Input::normalize_versions(
			array(
				'valid'        => array( 'language_code' => 'en' ),
				$invalid_index => $invalid_member,
			),
			array( 'children', 2, 'versions' )
		),
		'rest_invalid_versions',
		'children.2.versions.' . $invalid_index,
		'Provide media versions as an array of records.'
	);
}
item_input_version_error(
	Free_Library_Item_Input::normalize_versions(
		array(
			0 => array( 'language' => 'legacy' ),
			9 => 'malformed later record',
		)
	),
	'rest_invalid_versions',
	'versions.9',
	'Provide media versions as an array of records.'
);

item_input_version_error(
	Free_Library_Item_Input::normalize_versions(
		array( 4 => array( 'language' => null ) ),
		array( 'structure', 3, 'versions' )
	),
	'rest_legacy_version_language_input',
	'structure.3.versions.4.language',
	'Use language_code for the media version language.'
);
item_input_version_error(
	Free_Library_Item_Input::normalize_versions(
		array( 'media' => array( 'version_role' => 'translation' ) ),
		array( 'children', 1, 'versions' )
	),
	'rest_invalid_version_role',
	'children.1.versions.media.version_role',
	'Use a canonical media version role.'
);
item_input_version_error( Free_Library_Item_Input::validate( array( 'versions' => 'invalid root' ) ), 'rest_invalid_versions', 'versions', 'Provide media versions as an array of records.' );
item_input_version_error( Free_Library_Item_Input::validate( array( 'structure' => array( array( 'versions' => array( 'bad-record' => null ) ) ) ) ), 'rest_invalid_versions', 'structure.0.versions.bad-record', 'Provide media versions as an array of records.' );
item_input_assert(
	true === Free_Library_Item_Input::validate( array( 'versions' => null ) )
		&& true === Free_Library_Item_Input::validate(
			array(
				'children' => array(
					array( 'versions' => null ),
				),
			)
		),
	'NULL media-version omission remains accepted at root and nested item paths.'
);

$canonical_version_roles = array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' );
foreach ( $canonical_version_roles as $canonical_role ) {
	item_input_assert(
		true === Free_Library_Item_Input::validate_versions( array( array( 'version_role' => $canonical_role ) ) ),
		'Canonical version role remains admitted: ' . $canonical_role . '.'
	);
}

foreach ( array( 'synthetic-link-value', null, '', false, array( 'private' => 'metadata' ) ) as $retired_sharing_token ) {
	item_input_sharing_token_error(
		Free_Library_Item_Input::validate( array( 'sharing_token' => $retired_sharing_token ) ),
		'sharing_token'
	);
}
item_input_sharing_token_error(
	Free_Library_Item_Input::validate(
		array(
			'structure' => array(
				array( 'sharing_token' => null ),
			),
		)
	),
	'structure.0.sharing_token'
);
$opaque_sharing_metadata = array(
	'versions'   => array( array( 'sharing_token' => 'opaque-version-metadata' ) ),
	'extra_data' => array( 'sharing_token' => 'opaque-extra-data' ),
);
item_input_assert(
	true === Free_Library_Item_Input::validate( $opaque_sharing_metadata )
		&& array(
			'versions'   => array( array( 'sharing_token' => 'opaque-version-metadata' ) ),
			'extra_data' => array( 'sharing_token' => 'opaque-extra-data' ),
		) === $opaque_sharing_metadata,
	'Token-like keys remain opaque inside version metadata and extra_data.'
);
item_input_assert(
	true === Free_Library_Item_Input::validate_versions( array( array(), 'opaque non-array entry' ) ),
	'Admission skips absent roles and non-array entries without adding generic shape checks.'
);
item_input_assert(
	true === Free_Library_Item_Input::validate_versions( 'opaque version container' ),
	'Admission does not introduce a generic version-container shape error.'
);

foreach ( array( 'translation', 'unknown', 'MAIN', null, array(), false, 1 ) as $invalid_role ) {
	item_input_version_error(
		Free_Library_Item_Input::validate_versions( array( 4 => array( 'version_role' => $invalid_role ) ) ),
		'rest_invalid_version_role',
		'versions.4.version_role',
		'Use a canonical media version role.'
	);
}

foreach (
	array(
		array( 'language' => null ),
		array( 'language' => '' ),
		array(
			'language'      => 'de',
			'language_code' => 'en',
		),
		array(
			'language'      => false,
			'language_code' => null,
		),
	)
	as $legacy_version_language
) {
	item_input_version_error(
		Free_Library_Item_Input::validate_versions( array( 2 => $legacy_version_language ) ),
		'rest_legacy_version_language_input',
		'versions.2.language',
		'Use language_code for the media version language.'
	);
}

item_input_version_error(
	Free_Library_Item_Input::validate(
		array(
			'versions' => array(
				array( 'language' => null ),
			),
		)
	),
	'rest_legacy_version_language_input',
	'versions.0.language',
	'Use language_code for the media version language.'
);
foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
	item_input_version_error(
		Free_Library_Item_Input::validate(
			array(
				$group => array(
					array(
						'versions' => array(
							array( 'language' => '' ),
						),
					),
				),
			)
		),
		'rest_legacy_version_language_input',
		$group . '.0.versions.0.language',
		'Use language_code for the media version language.'
	);
}
item_input_version_error(
	Free_Library_Item_Input::validate(
		array(
			'structure' => array(
				array(
					'children' => array(
						array(
							'versions' => array(
								array( 'version_role' => 'translation' ),
							),
						),
					),
				),
			),
		)
	),
	'rest_invalid_version_role',
	'structure.0.children.0.versions.0.version_role',
	'Use a canonical media version role.'
);
item_input_assert(
	true === Free_Library_Item_Input::validate(
		array(
			'versions'        => array(
				array(
					'source_type'   => 'url',
					'source_value'  => 'https://example.invalid/canonical',
					'language_code' => 'DE',
					'version_role'  => 'translated_document',
				),
			),
			'extra_data'      => array(
				'versions' => array(
					array(
						'language'     => 'legacy',
						'version_role' => 'translation',
					),
				),
			),
			'source_metadata' => array(
				'versions' => array(
					array(
						'language'     => 'legacy',
						'version_role' => 'translation',
					),
				),
			),
		)
	),
	'Canonical version source fields are admitted while opaque metadata remains uninspected.'
);

$date_end_normalized_cases = array(
	array( '2024-02-29', '2024-02-29 00:00:00' ),
	array( '2024-02-29 23:59:59', '2024-02-29 23:59:59' ),
	array( '2024-02-29T23:59:59', '2024-02-29 23:59:59' ),
	array( '', null ),
	array( null, null ),
);
foreach ( $date_end_normalized_cases as $case ) {
	item_input_assert( Free_Library_Item_Input::normalize_date_end( $case[0] ) === $case[1], 'Canonical endpoint normalizes its accepted representation.' );
}
foreach (
	array(
		'2023-02-29',
		'2024-02-30',
		'0999-12-31',
		'2024-02',
		'2024-02-29T23:59:59Z',
		'2024-02-29 23:59:59.1',
		' 2024-02-29',
		'2024-02-29 ',
		'0000-00-00',
		'2024-02-29 24:00:00',
		'2024-02-29 23:60:00',
		'2024-02-29 23:59:60',
		false,
		20240229,
		array(),
	)
	as $invalid_date_end
) {
	item_input_date_end_error( Free_Library_Item_Input::normalize_date_end( $invalid_date_end ), 'date_end' );
}
item_input_assert(
	'1000-01-01 00:00:00' === Free_Library_Item_Input::normalize_date_end( '1000-01-01' )
		&& '9999-12-31 00:00:00' === Free_Library_Item_Input::normalize_date_end( '9999-12-31' ),
	'Endpoint years 1000 and 9999 are accepted inclusively.'
);
item_input_assert(
	true === Free_Library_Item_Input::validate( array( 'date_end' => null ) )
		&& true === Free_Library_Item_Input::validate( array( 'date_end' => '' ) )
		&& true === Free_Library_Item_Input::validate( array( 'date_end' => '2024-02-29' ) ),
	'Null omission, explicit clear, and valid root endpoints pass shared admission.'
);
item_input_date_end_error(
	Free_Library_Item_Input::validate(
		array(
			'structure' => array(
				array(
					'date_end' => '2024-02-30',
				),
			),
		)
	),
	'structure.0.date_end'
);
item_input_assert(
	'rest_legacy_issn_input' === Free_Library_Item_Input::validate(
		array(
			'periodical_issn' => null,
			'date_end'        => '2024-02-30',
		)
	)->get_error_code(),
	'Existing retired-alias errors keep precedence over endpoint validation.'
);

$legacy_fields = array(
	'youtube_id',
	'item_youtube_id',
	'translations',
	'delete_translations',
	'file_version_id',
	'source_type',
	'source_value',
	'subtitle_version_id',
	'subtitle_language',
);
foreach ( $legacy_fields as $field ) {
	foreach ( array( null, '', false, 0, '0', 'not-a-video', array(), array( 'secret' => 'value' ), (object) array( 'secret' => 'value' ) ) as $value ) {
		$result           = Free_Library_Item_Input::validate( array( $field => $value ) );
		$item_media_error = item_input_error( $result, $field );
		item_input_assert(
			array( 'status', 'field_path' ) === array_keys( $item_media_error->get_error_data() ),
			'Legacy alias errors expose only their finite status and field path.'
		);
	}
	item_input_error(
		Free_Library_Item_Input::validate(
			array(
				'versions' => array(
					array(
						'source_type'   => 'youtube',
						'source_value'  => 'canonical-video',
						'language_code' => 'en',
					),
				),
				$field     => false,
			)
		),
		$field
	);
}

$legacy_language_fields = array( 'book_language', 'item_book_language' );
$legacy_language_values = array( null, '', false, 0 );
foreach ( $legacy_language_fields as $field ) {
	foreach ( $legacy_language_values as $value ) {
		item_input_language_error(
			Free_Library_Item_Input::validate(
				array(
					'language_code' => 'pl',
					$field          => $value,
				)
			),
			$field
		);
	}
	foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
		foreach ( $legacy_language_values as $value ) {
			item_input_language_error(
				Free_Library_Item_Input::validate(
					array(
						$group => array(
							'untrusted-provider-key' => array(
								'language_code' => 'pl',
								$field          => $value,
							),
						),
					)
				),
				$group . '.0.' . $field
			);
		}
	}
}

$legacy_journal_fields = array( 'article_journal', 'item_article_journal' );
$journal_alias_values  = array( null, '', false, 'Legacy journal' );
foreach ( $legacy_journal_fields as $field ) {
	foreach ( $journal_alias_values as $value ) {
		item_input_journal_error( Free_Library_Item_Input::validate( array( $field => $value ) ), $field );
		foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
			item_input_journal_error(
				Free_Library_Item_Input::validate(
					array(
						$group => array(
							'untrusted-provider-key' => array(
								'container_title' => 'Canonical journal',
								$field            => $value,
							),
						),
					)
				),
				$group . '.0.' . $field
			);
		}
	}
	item_input_journal_error(
		Free_Library_Item_Input::validate(
			array(
				'container_title' => 'Canonical journal',
				$field            => 'Legacy journal',
			)
		),
		$field
	);
}
item_input_assert(
	true === Free_Library_Item_Input::validate( array( 'container_title' => '' ) ),
	'An explicitly empty canonical journal title remains valid.'
);

$legacy_part_extent_fields = array(
	'periodical_volume'      => 'part_detail_1',
	'item_periodical_volume' => 'part_detail_1',
	'periodical_issue'       => 'part_detail_2',
	'item_periodical_issue'  => 'part_detail_2',
	'periodical_pages'       => 'extent',
	'item_periodical_pages'  => 'extent',
	'book_page_count'        => 'extent',
	'item_book_page_count'   => 'extent',
	'volume'                 => 'part_detail_1',
	'issue'                  => 'part_detail_2',
	'pages'                  => 'extent',
);
$canonical_part_extent     = array(
	'part_detail_1' => 'Canonical volume',
	'part_detail_2' => 'Canonical issue',
	'extent'        => 'Canonical extent',
);
foreach ( $legacy_part_extent_fields as $field => $canonical_field ) {
	foreach ( array( null, false, '', 'Conflicting legacy value' ) as $value ) {
		$payload           = $canonical_part_extent;
		$payload[ $field ] = $value;
		item_input_part_extent_error( Free_Library_Item_Input::validate( $payload ), $field );
	}
	foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
		$payload           = $canonical_part_extent;
		$payload[ $group ] = array(
			'untrusted-provider-key' => array(
				$field           => null,
				$canonical_field => 'Nested canonical value',
			),
		);
		$part_extent_error = item_input_part_extent_error(
			Free_Library_Item_Input::validate( $payload ),
			$group . '.0.' . $field
		);
		item_input_assert(
			false === strpos( $part_extent_error->get_error_data()['field_path'], 'untrusted-provider-key' ),
			'Part/extent field paths use only known groups, integer-cast indices, and rejected fields.'
		);
	}
}
item_input_assert(
	true === Free_Library_Item_Input::validate(
		array(
			'part_detail_1' => '0',
			'part_detail_2' => '',
			'extent'        => '0',
		)
	),
	'Canonical part and extent values accept zero and empty strings.'
);

$legacy_issn_fields = array( 'periodical_issn', 'item_periodical_issn' );
foreach ( $legacy_issn_fields as $field ) {
	foreach ( array( null, false, '', '0', 'Conflicting legacy ISSN' ) as $value ) {
		$payload           = array(
			'identifier_1' => 'Canonical ISSN',
			'identifier_2' => 'Canonical DOI',
		);
		$payload[ $field ] = $value;
		item_input_issn_error( Free_Library_Item_Input::validate( $payload ), $field );
	}
	foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
		item_input_issn_error(
			Free_Library_Item_Input::validate(
				array(
					'identifier_1' => 'Canonical ISSN',
					'identifier_2' => 'Canonical DOI',
					$group         => array(
						'untrusted-provider-key' => array(
							$field => null,
						),
					),
				)
			),
			$group . '.0.' . $field
		);
	}
}
$legacy_isbn_fields = array( 'book_isbn', 'item_book_isbn' );
foreach ( $legacy_isbn_fields as $field ) {
	foreach ( array( null, false, '', '0', 'Conflicting legacy ISBN' ) as $value ) {
		$payload           = array(
			'identifier_1' => 'Canonical ISBN',
			'identifier_2' => 'Canonical DOI',
		);
		$payload[ $field ] = $value;
		item_input_isbn_error( Free_Library_Item_Input::validate( $payload ), $field );
	}
	foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
		item_input_isbn_error(
			Free_Library_Item_Input::validate(
				array(
					'identifier_1' => 'Canonical ISBN',
					'identifier_2' => 'Canonical DOI',
					$group         => array(
						'untrusted-provider-key' => array( $field => null ),
					),
				)
			),
			$group . '.0.' . $field
		);
	}
}
item_input_assert(
	true === Free_Library_Item_Input::validate(
		array(
			'identifier_1' => '0',
			'identifier_2' => '',
		)
	),
	'Canonical identifier values accept zero and empty strings.'
);
item_input_error(
	Free_Library_Item_Input::validate(
		array(
			'youtube_id'        => null,
			'periodical_volume' => null,
			'periodical_issn'   => null,
			'book_isbn'         => null,
		)
	),
	'youtube_id'
);
item_input_journal_error(
	Free_Library_Item_Input::validate(
		array(
			'article_journal' => null,
			'pages'           => null,
			'periodical_issn' => null,
			'book_isbn'       => null,
		)
	),
	'article_journal'
);
item_input_part_extent_error(
	Free_Library_Item_Input::validate(
		array(
			'periodical_issue' => null,
			'periodical_issn'  => null,
			'book_isbn'        => null,
		)
	),
	'periodical_issue'
);
item_input_issn_error(
	Free_Library_Item_Input::validate(
		array(
			'periodical_issn' => null,
			'book_isbn'       => null,
		)
	),
	'periodical_issn'
);
item_input_isbn_error(
	Free_Library_Item_Input::validate(
		array(
			'book_isbn'      => null,
			'item_book_isbn' => null,
			'identifier_1'   => 'Canonical ISBN',
		)
	),
	'book_isbn'
);

$legacy_date_publisher_fields = array(
	'date',
	'publication_date',
	'book_date',
	'book_publication_date',
	'item_book_publication_date',
	'publisher_name',
	'book_publisher',
	'item_book_publisher',
);
$legacy_date_publisher_values = array( null, false, '', '0', 'Conflicting legacy value' );
foreach ( $legacy_date_publisher_fields as $field ) {
	foreach ( $legacy_date_publisher_values as $value ) {
		$payload           = array(
			'date_display' => 'Canonical display date',
			'publisher'    => 'Canonical publisher',
		);
		$payload[ $field ] = $value;
		item_input_date_publisher_error( Free_Library_Item_Input::validate( $payload ), $field );
	}

	foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
		$child = array(
			'date_display' => 'Canonical display date',
			'publisher'    => 'Canonical publisher',
			$field         => 'Conflicting legacy value',
		);
		item_input_date_publisher_error(
			Free_Library_Item_Input::validate(
				array(
					'date_display' => 'Canonical root date',
					'publisher'    => 'Canonical root publisher',
					$group         => array( 'untrusted-provider-key' => $child ),
				)
			),
			$group . '.0.' . $field
		);
	}
}

$legacy_author_values    = array( null, false, '', 0, '0', 'Retired author text', array( 'unexpected' ) );
$canonical_author_values = array(
	array( array( 'name' => 'Canonical author' ) ),
	array(),
	null,
);
foreach ( $legacy_author_values as $index => $value ) {
	$result = Free_Library_Item_Input::validate(
		array(
			'item_author' => $value,
			'authors'     => $canonical_author_values[ $index % count( $canonical_author_values ) ],
		)
	);
	item_input_assert(
		$result instanceof WP_Error
			&& 'rest_legacy_author_input' === $result->get_error_code()
			&& array(
				'status'     => 400,
				'field_path' => 'item_author',
			) === $result->get_error_data()
			&& 'Use authors to supply ordered author relationships.' === $result->get_error_message(),
		'Root item_author presence refuses with the exact error even alongside authors.'
	);
}

foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group_index => $group ) {
	foreach ( $legacy_author_values as $index => $value ) {
		$result = Free_Library_Item_Input::validate(
			array(
				$group => array(
					'untrusted-provider-key' => array(
						'item_author' => $value,
						'authors'     => $canonical_author_values[ ( $index + $group_index ) % count( $canonical_author_values ) ],
					),
				),
			)
		);
		item_input_assert(
			$result instanceof WP_Error
				&& 'rest_legacy_author_input' === $result->get_error_code()
				&& array(
					'status'     => 400,
					'field_path' => $group . '.0.item_author',
				) === $result->get_error_data()
				&& 'Use authors to supply ordered author relationships.' === $result->get_error_message(),
			'Active ' . $group . ' item_author presence refuses with its finite path even alongside authors.'
		);
	}
}

item_input_date_publisher_error(
	Free_Library_Item_Input::validate(
		array(
			'item_author'    => null,
			'book_publisher' => null,
		)
	),
	'book_publisher'
);
$author_before_date_end = Free_Library_Item_Input::validate(
	array(
		'item_author' => null,
		'date_end'    => 'not-a-date',
	)
);
item_input_assert(
	$author_before_date_end instanceof WP_Error
		&& 'rest_legacy_author_input' === $author_before_date_end->get_error_code()
		&& array(
			'status'     => 400,
			'field_path' => 'item_author',
		) === $author_before_date_end->get_error_data()
		&& 'Use authors to supply ordered author relationships.' === $author_before_date_end->get_error_message(),
	'item_author refusal precedes date_end normalization.'
);

item_input_isbn_error(
	Free_Library_Item_Input::validate(
		array(
			'book_isbn'      => null,
			'date_display'   => 'Canonical display date',
			'publisher'      => 'Canonical publisher',
			'book_publisher' => 'Conflicting legacy publisher',
		)
	),
	'book_isbn'
);
item_input_date_publisher_error(
	Free_Library_Item_Input::validate(
		array(
			'publisher'      => 'Canonical publisher',
			'book_publisher' => 'Conflicting legacy publisher',
			'date_end'       => 'not-a-date',
		)
	),
	'book_publisher'
);

$terminal_date_publisher_aliases = array();
foreach ( $legacy_date_publisher_fields as $field ) {
	$terminal_date_publisher_aliases[ $field ] = 'Conflicting legacy value';
}
$terminal_date_publisher_payload = array();
foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
	$terminal_date_publisher_payload[ $group ] = array(
		array_merge(
			array(
				'id'           => 92,
				'detach'       => '1',
				'date_display' => 'Canonical display date',
				'publisher'    => 'Canonical publisher',
			),
			$terminal_date_publisher_aliases
		),
	);
}
item_input_assert(
	true === Free_Library_Item_Input::validate( $terminal_date_publisher_payload ),
	'Terminal detach/delete children continue to skip stale date and publisher aliases.'
);

foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
	item_input_date_end_error(
		Free_Library_Item_Input::validate(
			array(
				$group => array(
					array(
						'date_end' => '2024-02-30',
					),
				),
			)
		),
		$group . '.0.date_end'
	);
	foreach ( $legacy_fields as $field ) {
		$item_media_error = item_input_error(
			Free_Library_Item_Input::validate( array( $group => array( 'untrusted-provider-key' => array( $field => null ) ) ) ),
			$group . '.0.' . $field
		);
		item_input_assert(
			false === strpos( $item_media_error->get_error_data()['field_path'] . $item_media_error->get_error_message(), 'untrusted-provider-key' ),
			'Field paths use only known groups, integer-cast indices, and rejected fields.'
		);
	}
}

item_input_error(
	Free_Library_Item_Input::validate(
		array(
			'delete_translations' => null,
			'translations'        => array(),
		)
	),
	'translations'
);
item_input_error(
	Free_Library_Item_Input::validate(
		array(
			'item_youtube_id' => '',
			'youtube_id'      => null,
		)
	),
	'youtube_id'
);

$canonical_and_unrelated = array(
	'versions'          => array(
		array(
			'source_type'          => 'youtube',
			'source_value'         => 'canonical-video',
			'language_code'        => 'en',
			'youtube_id'           => 'ignored-version-key',
			'file_version_id'      => 'ignored-version-selector',
			'subtitle_version_id'  => 'ignored-version-selector',
			'subtitle_language'    => 'version metadata language',
			'article_journal'      => 'ignored-version-journal',
			'item_article_journal' => 'ignored-version-journal-alias',
			'periodical_pages'     => null,
			'item_book_page_count' => false,
			'volume'               => '',
			'periodical_issn'      => null,
			'item_periodical_issn' => false,
			'book_isbn'            => null,
			'item_book_isbn'       => false,
			'date_end'             => 'not-a-date',
			'book_language'        => 'version metadata',
			'item_book_language'   => 'version metadata alias',
			'item_author'          => 'ignored-version-author',
		),
		array(
			'item_youtube_id'     => null,
			'translations'        => array( 'delete_translations' => array( 92 ) ),
			'file_version_id'     => null,
			'source_type'         => false,
			'source_value'        => '',
			'subtitle_version_id' => 0,
			'subtitle_language'   => false,
		),
	),
	'delete_versions'   => array( 8, '9' ),
	'extra_data'        => array(
		'structure'             => array( array( 'youtube_id' => 'ignored-extra-data' ) ),
		'file_version_id'       => null,
		'source_type'           => false,
		'source_value'          => '',
		'subtitle_version_id'   => 0,
		'subtitle_language'     => false,
		'article_journal'       => 'ignored-extra-data-journal',
		'item_article_journal'  => 'ignored-extra-data-journal-alias',
		'translations'          => array( array( 'item_youtube_id' => 'ignored-extra-data-translation' ) ),
		'periodical_volume'     => null,
		'item_periodical_issue' => false,
		'book_page_count'       => '',
		'periodical_issn'       => null,
		'item_periodical_issn'  => false,
		'book_isbn'             => null,
		'item_book_isbn'        => false,
		'date_end'              => array( 'not-a-date' ),
		'book_language'         => 'extra-data metadata',
		'item_book_language'    => 'extra-data metadata alias',
		'item_author'           => 'ignored-extra-data-author',
		'delete_translations'   => array( 91 ),
	),
	'unknown_namespace' => array(
		array(
			'youtube_id'         => 'ignored-extra-group',
			'book_language'      => 'provider metadata',
			'item_book_language' => 'provider metadata alias',
			'item_author'        => 'ignored-provider-author',
		),
	),
);

$canonical_and_unrelated_preimage = $canonical_and_unrelated;
item_input_assert(
	true === Free_Library_Item_Input::validate( $canonical_and_unrelated )
		&& $canonical_and_unrelated_preimage === $canonical_and_unrelated,
	'Canonical per-version media fields remain valid and opaque version/extra-data namespaces are not pruned.'
);
item_input_assert(
	true === Free_Library_Item_Input::validate(
		array(
			'article_volume'          => null,
			'article_issue'           => false,
			'article_pages'           => '',
			'article_book_page_count' => 'legacy-looking but unsupported',
			'article_issn'            => 'legacy-looking but unsupported',
			'article_isbn'            => 'legacy-looking but unsupported',
		)
	),
	'Article-prefixed names outside the retained journal family remain unsupported and are not newly rejected.'
);
item_input_assert(
	true === Free_Library_Item_Input::validate(
		array(
			'versions'        => array(),
			'delete_versions' => array(),
		)
	),
	'Empty canonical upsert and explicit deletion arrays remain valid.'
);

$terminal_payload = array(
	'children' => array(
		array(
			'id'                   => 12,
			'item_id'              => 99,
			'detach'               => 1,
			'sharing_token'        => 'stale-terminal-item-token',
			'versions'             => array(
				array(
					'language'     => null,
					'version_role' => 'translation',
				),
			),
			'book_language'        => null,
			'item_book_language'   => 0,
			'item_author'          => null,
			'youtube_id'           => 'stale-terminal-alias',
			'file_version_id'      => null,
			'source_type'          => false,
			'source_value'         => '',
			'subtitle_version_id'  => 0,
			'subtitle_language'    => false,
			'translations'         => null,
			'delete_translations'  => array(),
			'children'             => array(
				array(
					'sharing_token'       => 'ignored-descendant-item-token',
					'translations'        => array(),
					'file_version_id'     => 'nested terminal alias',
					'source_type'         => null,
					'source_value'        => false,
					'subtitle_version_id' => '',
					'subtitle_language'   => 0,
					'book_language'       => false,
					'item_book_language'  => '',
					'item_author'         => 'stale-terminal-author',
					'article_journal'     => 'ignored-terminal-journal',
					'pages'               => null,
				),
				array(
					'delete_translations'  => null,
					'item_article_journal' => null,
				),
			),
			'article_journal'      => null,
			'item_article_journal' => 'stale-terminal-journal-alias',
			'periodical_volume'    => null,
			'item_book_page_count' => false,
			'pages'                => '',
			'periodical_issn'      => null,
			'item_periodical_issn' => false,
			'book_isbn'            => null,
			'item_book_isbn'       => false,
			'date_end'             => 'not-a-date',
		),
		array(
			'item_id'              => 13,
			'delete'               => '1',
			'book_language'        => false,
			'item_book_language'   => '',
			'item_author'          => false,
			'item_youtube_id'      => 'stale-terminal-alias',
			'file_version_id'      => false,
			'source_type'          => '',
			'source_value'         => null,
			'subtitle_version_id'  => '',
			'subtitle_language'    => null,
			'translations'         => array(),
			'delete_translations'  => null,
			'article_journal'      => '',
			'item_article_journal' => false,
			'issue'                => null,
			'periodical_pages'     => '',
			'periodical_issn'      => false,
			'book_isbn'            => null,
			'item_book_isbn'       => false,
			'date_end'             => array( 'not-a-date' ),
		),
	),
);
item_input_assert( true === Free_Library_Item_Input::validate( $terminal_payload ), 'Terminal detach/delete children skip their own stale aliases and descendants.' );
item_input_assert(
	true === Free_Library_Item_Input::validate(
		array(
			'children' => array(
				array(
					'id'       => 14,
					'detach'   => '1',
					'versions' => array( 'stale' => null ),
				),
			),
		)
	),
	'Positive-ID terminal children continue to skip malformed stale media versions.'
);
item_input_assert(
	true === Free_Library_Item_Input::is_terminal_child(
		array(
			'id'     => 12,
			'detach' => 1,
		)
	)
		&& true === Free_Library_Item_Input::is_terminal_child(
			array(
				'item_id' => 13,
				'delete'  => '1',
			)
		)
		&& false === Free_Library_Item_Input::is_terminal_child(
			array(
				'id'      => 0,
				'item_id' => 13,
				'detach'  => '1',
			)
		),
	'The shared internal terminal classifier retains positive-ID detach/delete semantics.'
);
item_input_error(
	Free_Library_Item_Input::validate(
		array(
			'children' => array(
				array(
					'id'         => 0,
					'item_id'    => 13,
					'detach'     => '1',
					'youtube_id' => null,
				),
			),
		)
	),
	'children.0.youtube_id'
);
item_input_part_extent_error(
	Free_Library_Item_Input::validate(
		array(
			'children' => array(
				array(
					'id'      => 0,
					'item_id' => 13,
					'detach'  => '1',
					'pages'   => null,
				),
			),
		)
	),
	'children.0.pages'
);
item_input_issn_error(
	Free_Library_Item_Input::validate(
		array(
			'children' => array(
				array(
					'id'                   => 0,
					'item_id'              => 13,
					'detach'               => '1',
					'item_periodical_issn' => null,
				),
			),
		)
	),
	'children.0.item_periodical_issn'
);
item_input_isbn_error(
	Free_Library_Item_Input::validate(
		array(
			'children' => array(
				array(
					'id'             => 0,
					'item_id'        => 13,
					'detach'         => '1',
					'item_book_isbn' => null,
				),
			),
		)
	),
	'children.0.item_book_isbn'
);
foreach ( array( 'translations', 'delete_translations' ) as $field ) {
	item_input_error(
		Free_Library_Item_Input::validate(
			array(
				'children' => array(
					array(
						'id'      => 0,
						'item_id' => 13,
						'detach'  => '1',
						$field    => null,
					),
				),
			)
		),
		'children.0.' . $field
	);
}

/**
 * Build a nested child tree at the requested depth.
 *
 * @param int         $target_depth Number of nested child nodes.
 * @param bool|string $with_alias   Whether and which legacy alias the last node includes.
 * @return array Nested child tree.
 */
function item_input_at_depth( int $target_depth, bool|string $with_alias = false ): array {
	$root = array();
	$node =& $root;
	for ( $index = 0; $index < $target_depth; $index++ ) {
		$node['children'] = array( array() );
		$node             =& $node['children'][0];
	}
	if ( $with_alias ) {
		$alias_field          = is_string( $with_alias ) ? $with_alias : 'youtube_id';
		$node[ $alias_field ] = null;
	}
	unset( $node );
	return $root;
}

foreach ( $legacy_fields as $field ) {
	item_input_error(
		Free_Library_Item_Input::validate( item_input_at_depth( 255, $field ) ),
		str_repeat( 'children.0.', 255 ) . $field
	);
}
foreach ( array_keys( $legacy_part_extent_fields ) as $field ) {
	item_input_part_extent_error(
		Free_Library_Item_Input::validate( item_input_at_depth( 255, $field ) ),
		str_repeat( 'children.0.', 255 ) . $field
	);
}
foreach ( $legacy_issn_fields as $field ) {
	item_input_issn_error(
		Free_Library_Item_Input::validate( item_input_at_depth( 255, $field ) ),
		str_repeat( 'children.0.', 255 ) . $field
	);
}
foreach ( $legacy_isbn_fields as $field ) {
	item_input_isbn_error(
		Free_Library_Item_Input::validate( item_input_at_depth( 255, $field ) ),
		str_repeat( 'children.0.', 255 ) . $field
	);
}
item_input_assert( true === Free_Library_Item_Input::validate( item_input_at_depth( 255 ) ), 'The current maximum admitted hierarchy depth is accepted.' );
$depth_error = Free_Library_Item_Input::validate( item_input_at_depth( 256, 'translations' ) );
item_input_assert(
	$depth_error instanceof WP_Error
		&& 'rest_structure_depth_exceeded' === $depth_error->get_error_code()
		&& array( 'status' => 409 ) === $depth_error->get_error_data()
		&& 'The selected item hierarchy is too deep.' === $depth_error->get_error_message(),
	'Depth 256 uses the existing finite 409 hierarchy failure before checking its alias.'
);

$cyclic_payload               = array();
$cyclic_payload['children'][] =& $cyclic_payload;
$cycle_result                 = Free_Library_Item_Input::validate( $cyclic_payload );
item_input_assert(
	$cycle_result instanceof WP_Error && 'rest_structure_depth_exceeded' === $cycle_result->get_error_code(),
	'A cyclic PHP array terminates at the existing hierarchy depth limit.'
);

$legacy_cover_fields = array( 'thumbnail_gdrive_id', 'item_image_gdrive_id', 'og_thumbnail_id', 'item_og_image_id' );
foreach ( $legacy_cover_fields as $field ) {
	foreach ( array( null, '', 0, '0', false ) as $empty_value ) {
		item_input_assert( true === Free_Library_Item_Input::validate( array( $field => $empty_value ) ), 'Empty legacy cover acknowledgements remain admitted.' );
	}
	foreach ( array( 'private-provider-locator', 42, true, array(), new stdClass() ) as $active_value ) {
		$result = Free_Library_Item_Input::validate( array( $field => $active_value ) );
		item_input_assert( $result instanceof WP_Error && 'rest_legacy_cover_input' === $result->get_error_code(), 'Active legacy cover inputs use the finite refusal.' );
		item_input_assert(
			array(
				'status'     => 400,
				'field_path' => $field,
			) === $result->get_error_data(),
			'Cover refusal exposes only its finite path and status.'
		);
		item_input_assert( 'Use a Media Library image or a staged preview to change the cover.' === $result->get_error_message(), 'Cover refusal does not echo the submitted value.' );
	}
	foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
		$result = Free_Library_Item_Input::validate( array( $group => array( 'private-key' => array( $field => 'private-provider-locator' ) ) ) );
		item_input_assert(
			$result instanceof WP_Error && array(
				'status'     => 400,
				'field_path' => $group . '.0.' . $field,
			) === $result->get_error_data(),
			'Cover refusal bounds associative child keys to an ordinal.'
		);
		foreach ( array( 'detach', 'delete' ) as $terminal_key ) {
			item_input_assert(
				true === Free_Library_Item_Input::validate(
					array(
						$group => array(
							array(
								'id'          => 5,
								$terminal_key => '1',
								$field        => 9,
								'children'    => array( array( $field => 9 ) ),
							),
						),
					)
				),
				'Terminal children skip cover fields and descendants.'
			);
		}
	}
	item_input_assert(
		true === Free_Library_Item_Input::validate(
			array(
				'versions'   => array( array( $field => 'historical' ) ),
				'extra_data' => array( $field => 'historical' ),
			)
		),
		'Cover admission never inspects versions or extra data.'
	);
}
item_input_assert(
	true === Free_Library_Item_Input::validate(
		array(
			'thumbnail_id'   => '42suffix',
			'item_image_id'  => 43,
			'thumbnail_path' => 'free-library/temp/example.png',
		)
	),
	'Attachment selectors and staged paths remain allowed.'
);

// Canonical active text metadata is admitted before writes without sanitizing it here.
$catalogue_text_fields = array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'date_display' );
foreach ( $catalogue_text_fields as $field ) {
	foreach ( array( null, '', 0, '0', false, true, 1.5, '<b>Canonical text</b>' ) as $value ) {
		item_input_assert( true === Free_Library_Item_Input::validate( array( $field => $value ) ), 'Null and finite scalar canonical text remains admitted for the existing writer sanitizer.' );
	}
	foreach ( array( array(), new stdClass(), STDIN, INF, -INF, NAN ) as $value ) {
		$root_error = Free_Library_Item_Input::validate( array( $field => $value ) );
		item_input_version_error( $root_error, 'rest_invalid_catalogue_metadata', $field, 'Provide a valid catalogue metadata value.' );
		foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
			$result = Free_Library_Item_Input::validate( array( $group => array( array( 'children' => array( array( $field => $value ) ) ) ) ) );
			item_input_version_error( $result, 'rest_invalid_catalogue_metadata', $group . '.0.children.0.' . $field, 'Provide a valid catalogue metadata value.' );
		}
	}
	foreach ( array( 'detach', 'delete' ) as $terminal ) {
		item_input_assert(
			true === Free_Library_Item_Input::validate(
				array(
					'children' => array(
						array(
							'id'       => 7,
							$terminal  => '1',
							$field     => array(),
							'children' => array( array( $field => new stdClass() ) ),
						),
					),
				)
			),
			'Terminal positive-ID children continue to skip stale metadata and descendants.'
		);
	}
}
$priority = Free_Library_Item_Input::validate(
	array(
		'item_author' => null,
		'publisher'   => array(),
		'date_end'    => 'invalid',
	)
);
item_input_assert( $priority instanceof WP_Error && 'rest_legacy_author_input' === $priority->get_error_code(), 'Legacy author aliases retain priority over canonical text and end-date admission.' );
$priority = Free_Library_Item_Input::validate(
	array(
		'publisher' => array(),
		'date_end'  => 'invalid',
	)
);
item_input_version_error( $priority, 'rest_invalid_catalogue_metadata', 'publisher', 'Provide a valid catalogue metadata value.' );
item_input_assert( true === Free_Library_Item_Input::validate( array( 'extra_data' => array( 'publisher' => array() ) ) ), 'Canonical text admission does not interpret opaque extra_data extensions.' );

// Root additions admit canonical identities and never consult runtime state.
item_input_assert( array( 7, 9, PHP_INT_MAX ) === Free_Library_Item_Input::normalize_reference_additions( array( 7, '9', '7', (string) PHP_INT_MAX ) ), 'Reference additions retain first-seen canonical unique IDs.' );
item_input_assert( array() === Free_Library_Item_Input::normalize_reference_additions( array() ), 'Empty additions remain a valid no-op.' );
item_input_assert( array( 7 ) === Free_Library_Item_Input::normalize_reference_additions( array_fill( 0, 500, 7 ) ), 'The raw bound is inclusive before deduplication.' );
foreach ( array( null, false, 7, '7', new stdClass(), STDIN, array( 'x' => 7 ), array_fill( 0, 501, 7 ) ) as $value ) {
	item_input_version_error( Free_Library_Item_Input::normalize_reference_additions( $value ), 'rest_invalid_item_reference_additions', 'reference_additions', 'The item reference additions are invalid.' );
}
foreach ( array( null, false, true, 0, -1, 1.0, INF, NAN, '', '0', '01', ' 1', '1 ', '+1', '1.0', (string) PHP_INT_MAX . '0', array(), new stdClass(), STDIN ) as $value ) {
	item_input_version_error( Free_Library_Item_Input::validate( array( 'reference_additions' => array( 7, $value ) ) ), 'rest_invalid_item_reference_additions', 'reference_additions.1', 'The item reference additions are invalid.' );
}
foreach ( array( null, array() ) as $legacy ) {
	item_input_version_error(
		Free_Library_Item_Input::validate(
			array(
				'references'          => $legacy,
				'reference_additions' => array(),
			)
		),
		'rest_invalid_item_reference_additions',
		'reference_additions',
		'The item reference additions are invalid.'
	);
}
foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
	foreach ( array(
		array(),
		array(
			'id'     => 7,
			'delete' => true,
		),
		array(
			'id'     => 7,
			'detach' => true,
		),
	) as $child ) {
		$child['reference_additions'] = array();
		item_input_version_error( Free_Library_Item_Input::validate( array( $group => array( $child ) ) ), 'rest_invalid_item_reference_additions', $group . '.0.reference_additions', 'The item reference additions are invalid.' );
	}
	item_input_version_error( Free_Library_Item_Input::validate( array( $group => array( array( 'children' => array( array( 'reference_additions' => array( 7 ) ) ) ) ) ) ), 'rest_invalid_item_reference_additions', $group . '.0.children.0.reference_additions', 'The item reference additions are invalid.' );
}
item_input_assert( true === Free_Library_Item_Input::validate( array( 'references' => array( 'legacy untouched' ) ) ), 'The explicit replacement input contract remains unchanged.' );
item_input_assert( true === Free_Library_Item_Input::validate( array( 'extra_data' => array( 'reference_additions' => null ) ) ), 'Opaque metadata is not interpreted as an addition command.' );

echo 'PASS: item input contract (' . (int) $GLOBALS['item_input_assertions'] . " assertions).\n";
