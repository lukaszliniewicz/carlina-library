<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Standalone contract beside the item-read fixture it reuses.
/**
 * Verifies that a reader's item response keeps storage locators only for the item's editors.
 *
 * Readers reach a file through its `url`. A YouTube id and an outside link
 * stay for everyone; a Google Drive id, a file path or a media attachment id
 * stays only for someone who can edit the item, and the file stays offered
 * for download either way. Where delivery goes through the download route
 * (encrypted Drive files, protected local files, private items) the locator
 * then appears nowhere in the response. An unencrypted Drive file or an
 * unprotected local file is delivered by its direct address, which names it:
 * that is the delivery design, asserted here so it is not mistaken for hidden.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

require_once __DIR__ . '/fixtures/test-sql-identifiers.php';

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This isolated contract reuses the item-read doubles.

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

$GLOBALS['source_locator_failures'] = array();
$GLOBALS['source_locator_checks']   = 0;

/**
 * Record one check.
 *
 * @param bool   $condition Whether the check holds.
 * @param string $message   What the check proves.
 */
function source_locator_assert( bool $condition, string $message ): void {
	++$GLOBALS['source_locator_checks'];
	if ( ! $condition ) {
		$GLOBALS['source_locator_failures'][] = $message;
	}
}

/**
 * One stored version row.
 *
 * @param array<string,mixed> $overrides Fields that differ from a ready local PDF.
 * @return array<string,mixed>
 */
function source_locator_version( array $overrides ): array {
	return array_merge(
		array(
			'id'                  => 3100,
			'item_id'             => 31,
			'author_id'           => 7,
			'file_type'           => 'pdf',
			'source_type'         => 'local_file',
			'source_value'        => 'items/locator-secret.pdf',
			'is_encrypted'        => 0,
			'original_filename'   => 'book.pdf',
			'language_code'       => 'en',
			'variant_label'       => '',
			'version_role'        => 'main',
			'is_primary'          => 0,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '',
			'readiness_status'    => 'ready',
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => str_repeat( 'b', 64 ),
			'date_created'        => '2026-12-07 12:00:00',
		),
		$overrides
	);
}

$versions = array(
	source_locator_version(
		array(
			'id'           => 3101,
			'source_type'  => 'google_drive',
			'source_value' => '1DriveLocatorSecret0123456789abcd',
			'is_encrypted' => 1,
			'is_primary'   => 1,
		)
	),
	source_locator_version(
		array(
			'id'                => 3102,
			'file_type'         => 'epub',
			'source_type'       => 'local_file',
			// The fixture's protected scheme (`protected-local://` in the plugin).
			'source_value'      => 'private://items/locator-secret.epub',
			'original_filename' => 'book.epub',
		)
	),
	source_locator_version(
		array(
			'id'           => 3106,
			'file_type'    => 'pdf',
			'source_type'  => 'google_drive',
			'source_value' => '1DirectDriveId0123456789abcdefgh',
			'version_role' => 'dub',
		)
	),
	source_locator_version(
		array(
			'id'           => 3107,
			'file_type'    => 'pdf',
			'source_type'  => 'local_file',
			'source_value' => 'items/direct-upload.pdf',
			'version_role' => 'dub',
		)
	),
	source_locator_version(
		array(
			'id'           => 3108,
			'source_type'  => 'source_object',
			'source_value' => '00000000-0000-4000-8000-00000000f11e',
			'version_role' => 'dub',
		)
	),
	source_locator_version(
		array(
			'id'           => 3103,
			'file_type'    => 'pdf',
			'source_type'  => 'media_library_id',
			'source_value' => '4242',
			'version_role' => 'translated_document',
			'language_code' => 'de',
		)
	),
	source_locator_version(
		array(
			'id'           => 3104,
			'file_type'    => 'url',
			'source_type'  => 'url',
			'source_value' => 'https://example.org/book',
		)
	),
	source_locator_version(
		array(
			'id'                  => 3105,
			'file_type'           => 'video',
			'source_type'         => 'youtube',
			'source_value'        => 'AbCdEf12345',
			'original_filename'   => 'talk.mp4',
			'playback_compatible' => 1,
		)
	),
);

/**
 * Read the item as the current principal.
 *
 * @param string              $visibility   Item visibility.
 * @param string              $access_level Item access level.
 * @param array<string,mixed> $fields       Other item fields.
 * @return array<string,mixed> The reader response.
 */
function source_locator_read( string $visibility, string $access_level = 'public', array $fields = array() ): array {
	$service = new Free_Library_Item_Read_Service();
	$item    = item_read_policy_item(
		array_merge(
			array(
				'id'           => 31,
				'slug'         => 'locator-book',
				'visibility'   => $visibility,
				'access_level' => $access_level,
			),
			$fields
		)
	);
	return item_read_policy_invoke( $service, 'format_item_response', array( $item, array(), $GLOBALS['source_locator_versions'], array(), array(), array(), null, '', '' ) );
}

/**
 * Source values by version id across every bucket of a response.
 *
 * @param array<string,mixed> $response Reader response.
 * @return array<int,array<int,string>> Values seen per id, one per bucket that carries it.
 */
function source_locator_values( array $response ): array {
	$seen = array();
	foreach ( array( 'versions', 'assets', 'translations', 'subtitles', 'transcripts' ) as $bucket ) {
		foreach ( (array) ( $response[ $bucket ] ?? array() ) as $row ) {
			$seen[ (int) $row['id'] ][] = (string) $row['source_value'];
		}
	}
	return $seen;
}

/**
 * Version URLs by id from a response's versions bucket.
 *
 * @param array<string,mixed> $response Reader response.
 * @return array<int,string>
 */
function source_locator_urls( array $response ): array {
	$urls = array();
	foreach ( (array) ( $response['versions'] ?? array() ) as $row ) {
		$urls[ (int) $row['id'] ] = (string) $row['url'];
	}
	return $urls;
}

item_read_policy_reset();
$GLOBALS['source_locator_versions'] = $versions;
$state                              = &$GLOBALS['item_read_policy_state'];

// Signed out, then a member who cannot edit the item.
foreach ( array( 'signed out' => false, 'a member' => true ) as $who => $member ) {
	$state['member_access'] = $member;
	$state['edit_allow']    = false;
	$state['editor']        = false;
	$response               = source_locator_read( 'public' );
	$values                 = source_locator_values( $response );
	$json                   = (string) wp_json_encode( $response );

	foreach ( array( 3101 => 'encrypted Drive id', 3102 => 'protected file path', 3103 => 'attachment id', 3106 => 'direct Drive id', 3107 => 'direct file path' ) as $id => $kind ) {
		source_locator_assert(
			isset( $values[ $id ] ) && array( '' ) === array_unique( $values[ $id ] ),
			$who . ': the ' . $kind . ' is withheld in every bucket: ' . wp_json_encode( $values[ $id ] ?? null )
		);
	}
	foreach ( array( '1DriveLocatorSecret0123456789abcd', 'locator-secret', '"4242"' ) as $secret ) {
		source_locator_assert( false === strpos( $json, $secret ), $who . ': a file delivered through the download route is not named anywhere: ' . $secret );
	}
	source_locator_assert( isset( $values[3108] ) && array( '' ) === array_unique( $values[3108] ) && false === strpos( $json, '00000000f11e' ), $who . ': a linked file\'s link is named nowhere' );
	$urls = array();
	foreach ( (array) ( $response['versions'] ?? array() ) as $row ) {
		$urls[ (int) $row['id'] ] = (string) $row['url'];
	}
	source_locator_assert( 0 === strpos( $urls[3108] ?? '', 'https://library.invalid/wp-json/free-library/v1/downloads/version/3108' ) && in_array( 3108, array_map( 'intval', array_column( $response['assets'], 'id' ) ), true ), $who . ': a linked file is offered through the download route' );
	source_locator_assert(
		0 === strpos( $urls[3101] ?? '', 'https://library.invalid/wp-json/free-library/v1/downloads/version/3101' )
			&& 0 === strpos( $urls[3102] ?? '', 'https://library.invalid/wp-json/free-library/v1/downloads/version/3102' ),
		$who . ': the encrypted Drive file and the protected file go through the download route: ' . wp_json_encode( $urls )
	);
	source_locator_assert(
		false !== strpos( $urls[3106] ?? '', '1DirectDriveId0123456789abcdefgh' )
			&& false !== strpos( $urls[3107] ?? '', rawurlencode( 'items/direct-upload.pdf' ) ),
		$who . ': an unencrypted Drive file and an unprotected file keep their direct addresses (delivery design)'
	);
	source_locator_assert(
		array( 'https://example.org/book' ) === array_unique( $values[3104] ?? array() ),
		$who . ': an outside link keeps its address'
	);
	source_locator_assert(
		array( 'AbCdEf12345' ) === array_unique( $values[3105] ?? array() ),
		$who . ': a YouTube id stays for the player'
	);
	source_locator_assert(
		'' === ( $response['source_value'] ?? null ) && 'google_drive' === ( $response['source_type'] ?? null ),
		$who . ': the primary file is still named by type, without its locator'
	);
	source_locator_assert(
		is_string( $response['download_url'] ?? null ) && '' !== $response['download_url']
			&& $response['download_url'] === ( $response['assets'][0]['url'] ?? null ),
		$who . ': the primary file is still offered for download through its URL'
	);
	source_locator_assert( false === ( $response['can_edit'] ?? null ), $who . ': cannot edit' );
}

// A members-only item: every stored file goes through the download route, so a member's
// response names no Drive id or path at all, not even in a direct address.
$state['member_access'] = true;
$state['edit_allow']    = false;
$response               = source_locator_read( 'public', 'members_only' );
$json                   = (string) wp_json_encode( $response );
$member_urls            = array();
foreach ( (array) ( $response['versions'] ?? array() ) as $row ) {
	$member_urls[ (int) $row['id'] ] = (string) $row['url'];
}
foreach ( array( 3101, 3102, 3103, 3106, 3107 ) as $id ) {
	source_locator_assert(
		0 === strpos( $member_urls[ $id ] ?? '', 'https://library.invalid/wp-json/free-library/v1/downloads/version/' . $id ),
		'a members-only file goes through the download route: ' . $id . ' ' . ( $member_urls[ $id ] ?? 'missing' )
	);
}
foreach ( array( '1DriveLocatorSecret0123456789abcd', '1DirectDriveId0123456789abcdefgh', 'locator-secret', 'direct-upload', '/attachment/4242' ) as $secret ) {
	source_locator_assert( false === strpos( $json, $secret ), 'a member\'s response for a members-only item never names ' . $secret );
}
source_locator_assert(
	'https://example.org/book' === ( $member_urls[3104] ?? null ) && 'https://www.youtube.com/watch?v=AbCdEf12345' === ( $member_urls[3105] ?? null ),
	'an outside link and a YouTube video keep their own addresses on a members-only item'
);
foreach ( array( 3101, 3102, 3103, 3106, 3107 ) as $id ) {
	source_locator_assert(
		false !== strpos( $member_urls[ $id ] ?? '', 'media_cap=' ),
		'a members-only address carries the media capability a browser link needs: ' . $id
	);
}

// Default access follows the site's settings: routed when the site keeps content for members,
// direct when everything is public.
$state['options']['free_library_access_visibility'] = 'members_only';
$default_urls = source_locator_urls( source_locator_read( 'public', 'default' ) );
source_locator_assert(
	0 === strpos( $default_urls[3106] ?? '', 'https://library.invalid/wp-json/free-library/v1/downloads/version/3106' )
		&& 0 === strpos( $default_urls[3107] ?? '', 'https://library.invalid/wp-json/free-library/v1/downloads/version/3107' ),
	'default access on a members-only site routes stored files: ' . wp_json_encode( $default_urls )
);
$state['options']['free_library_access_visibility'] = 'public';
$default_urls = source_locator_urls( source_locator_read( 'public', 'default' ) );
source_locator_assert(
	false !== strpos( $default_urls[3106] ?? '', '1DirectDriveId0123456789abcdefgh' ),
	'default access on a public site keeps the direct address: ' . wp_json_encode( $default_urls )
);

// A course-owned item keeps its delivery: the route re-checks course access as the requesting tab,
// which sends no REST nonce, so a routed link would fail for an enrolled member.
$course_fields = array(
	'lms_mode'   => 1,
	'extra_data' => (string) wp_json_encode(
		array(
			'lms_course_id'   => 5,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'lesson',
		)
	),
);
source_locator_assert( 'owned' === Free_Library_LMS_Projection_Classifier::classify( item_read_policy_item( $course_fields ) )['kind'], 'the course fixture is a course-owned item' );
$course_urls = source_locator_urls( source_locator_read( 'public', 'members_only', $course_fields ) );
source_locator_assert(
	false !== strpos( $course_urls[3106] ?? '', '1DirectDriveId0123456789abcdefgh' )
		&& false !== strpos( $course_urls[3107] ?? '', rawurlencode( 'items/direct-upload.pdf' ) )
		&& 0 === strpos( $course_urls[3101] ?? '', 'https://library.invalid/wp-json/free-library/v1/downloads/version/3101' ),
	'a course-owned members-only item keeps direct addresses for unencrypted files, and the route for encrypted ones: ' . wp_json_encode( $course_urls )
);

// Someone who can edit the item keeps every locator.
$state['member_access'] = true;
$state['edit_allow']    = true;
$response               = source_locator_read( 'public' );
$values                 = source_locator_values( $response );
source_locator_assert(
	array( '1DriveLocatorSecret0123456789abcd' ) === array_unique( $values[3101] ?? array() )
		&& array( 'private://items/locator-secret.epub' ) === array_unique( $values[3102] ?? array() )
		&& array( '1DirectDriveId0123456789abcdefgh' ) === array_unique( $values[3106] ?? array() )
		&& array( '4242' ) === array_unique( $values[3103] ?? array() ),
	'an editor keeps the Drive id, file path and attachment id: ' . wp_json_encode( $values )
);
source_locator_assert(
	'1DriveLocatorSecret0123456789abcd' === ( $response['source_value'] ?? null ) && true === ( $response['can_edit'] ?? null ),
	'an editor keeps the primary locator and can edit'
);

// A private item keeps only the YouTube id, even for an editor (unchanged).
$response = source_locator_read( 'private' );
$values   = source_locator_values( $response );
source_locator_assert(
	array( '' ) === array_unique( array_merge( $values[3101] ?? array( 'x' ), $values[3102] ?? array( 'x' ), $values[3104] ?? array( 'x' ) ) )
		&& array( 'AbCdEf12345' ) === array_unique( $values[3105] ?? array() ),
	'a private item keeps only the YouTube id: ' . wp_json_encode( $values )
);

$state['member_access'] = false;
$state['edit_allow']    = false;

// A copy from a source is private in Drive, so only the Library can hand it out.
item_read_policy_reset();
$GLOBALS['source_locator_versions'] = array(
	source_locator_version( array( 'id' => 3110, 'source_type' => 'google_drive', 'source_value' => '1SharedDriveId0123456789abcdefgh' ) ),
	source_locator_version( array( 'id' => 3111, 'source_type' => 'google_drive', 'source_value' => '1CopiedDriveId0123456789abcdefgh', 'source_metadata' => '{"library_private":true}' ) ),
);
$urls = source_locator_urls( source_locator_read( 'public' ) );
source_locator_assert( 0 === strpos( $urls[3110], 'https://drive.google.com/uc' ), 'an uploaded public Drive file keeps its Drive address: ' . $urls[3110] );
source_locator_assert( 0 === strpos( $urls[3111], 'https://library.invalid/wp-json/free-library/v1/downloads/version/3111' ), 'a copied one is read through the Library: ' . $urls[3111] );

if ( ! empty( $GLOBALS['source_locator_failures'] ) ) {
	fwrite( STDERR, "Reader source locator contract failed:\n- " . implode( "\n- ", $GLOBALS['source_locator_failures'] ) . "\n" );
	exit( 1 );
}

echo 'Reader source locator contract: ' . $GLOBALS['source_locator_checks'] . " checks passed.\n";
