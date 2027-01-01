<?php

declare(strict_types=1);

/**
 * Verifies recursive child version buckets are built from finalized versions,
 * including private delivery URLs and locator redaction.
 */

$GLOBALS['item_read_policy_fixture_only'] = true;
require_once __DIR__ . '/item-read-policy-boundary-regression.php';
unset( $GLOBALS['item_read_policy_fixture_only'] );

$recursive_media_failures = array();

function item_read_recursive_media_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		$GLOBALS['recursive_media_failures'][] = $message;
	}
}

/** @return array<string,mixed> */
function item_read_recursive_media_version( array $overrides = array() ): array {
	return array_merge(
		array(
			'id'                  => 1100,
			'item_id'             => 501,
			'author_id'           => 7,
			'file_type'           => 'pdf',
			'source_type'         => 'local_file',
			'source_value'        => 'private://recursive-media-default-secret',
			'is_encrypted'        => 0,
			'original_filename'   => 'resource.pdf',
			'language_code'       => 'en',
			'variant_label'       => '',
			'version_role'        => 'main',
			'is_primary'          => 0,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '',
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 1,
			'source_hash'         => str_repeat( 'a', 64 ),
			'date_created'        => '2026-10-25 12:00:00',
		),
		$overrides
	);
}

function item_read_recursive_media_bucket( array $versions, array $roles ): array {
	return array_values(
		array_filter(
			$versions,
			static function ( $version ) use ( $roles ): bool {
				return in_array( $version['version_role'] ?? 'main', $roles, true );
			}
		)
	);
}

/**
 * Assert unrecognized version fields and their marker values are absent.
 *
 * @param mixed               $projection Projection or bucket to inspect.
 * @param array<string,mixed> $canaries Unknown-column canary tree.
 * @param string              $label Projection label for failure messages.
 */
function item_read_recursive_media_assert_no_future_canaries( $projection, array $canaries, string $label ): void {
	$encoded = wp_json_encode( $projection );
	item_read_recursive_media_assert( '' !== $encoded, $label . ' remains JSON encodable' );
	foreach ( $canaries as $field => $value ) {
		item_read_recursive_media_assert(
			false === strpos( $encoded, '"' . $field . '"' ),
			$label . ' omits unknown field ' . $field
		);
		if ( is_array( $value ) ) {
			item_read_recursive_media_assert_no_future_canaries( $projection, $value, $label );
		} elseif ( is_string( $value ) ) {
			item_read_recursive_media_assert(
				false === strpos( $encoded, $value ),
				$label . ' omits marker value for ' . $field
			);
		}
	}
}

item_read_policy_reset();
$private_child_id = 501;
$denied_child_id = 502;
$public_child_id = 503;
$empty_child_id = 504;
$private_token = 'opaque-recursive-media-token';

$available_language_coverage = array(
	array(
		'language'       => 'en',
		'delivery_level' => 'text',
		'text'           => true,
		'subtitles'      => false,
		'audio'          => false,
	),
	array(
		'language'       => 'de',
		'delivery_level' => 'text',
		'text'           => true,
		'subtitles'      => false,
		'audio'          => false,
	),
);

Free_Library_Localization_Service::$decorations_by_item[ $private_child_id ] = array(
	'source_language'     => 'pt',
	'requested_language'  => 'fr',
	'resolved_language'   => 'de',
	'fallback_used'       => true,
	'available_languages' => $available_language_coverage,
);

$private_child = item_read_policy_item(
	array(
		'id'              => $private_child_id,
		'parent_id'       => 1,
		'title'           => 'Private recursive media child',
		'slug'            => 'private-recursive-media-child',
		'description'     => 'Authorized private content',
		'visibility'      => 'private',
		'sharing_token'   => $private_token,
		'language_code'   => 'it',
		'menu_order'      => 1,
	)
);
$denied_child = item_read_policy_item(
	array(
		'id'            => $denied_child_id,
		'parent_id'     => 1,
		'title'         => 'Denied recursive media child',
		'visibility'    => 'private',
		'sharing_token' => 'different-recursive-media-token',
		'menu_order'    => 2,
	)
);
$public_child = item_read_policy_item(
	array(
		'id'         => $public_child_id,
		'parent_id'  => 1,
		'title'      => 'Public recursive media child',
		'slug'       => 'public-recursive-media-child',
		'menu_order' => 3,
	)
);
$empty_child = item_read_policy_item(
	array(
		'id'         => $empty_child_id,
		'parent_id'  => 1,
		'title'      => 'Empty recursive media child',
		'menu_order' => 4,
	)
);
$GLOBALS['wpdb']->children = array(
	(array) $private_child,
	(array) $denied_child,
	(array) $public_child,
	(array) $empty_child,
);
foreach ( $GLOBALS['wpdb']->children as &$bibliographic_child ) {
	$bibliographic_child['date_display']          = (int) $bibliographic_child['id'] === $private_child_id
		? '2024'
		: ( (int) $bibliographic_child['id'] === $public_child_id ? '' : null );
	$bibliographic_child['publisher']             = (int) $bibliographic_child['id'] === $private_child_id
		? 'Canonical publisher'
		: ( (int) $bibliographic_child['id'] === $public_child_id ? '' : null );
	$bibliographic_child['book_publication_date'] = '1991-01-02';
	$bibliographic_child['publisher_name']        = 'Retired publisher name';
	$bibliographic_child['book_publisher']        = 'Retired publisher';
	$bibliographic_child['container_title']   = 'Canonical journal';
	$bibliographic_child['identifier_1']      = (int) $bibliographic_child['id'] === $private_child_id
		? 'Canonical ISBN'
		: ( (int) $bibliographic_child['id'] === $public_child_id ? '' : null );
	$bibliographic_child['identifier_2']      = (int) $bibliographic_child['id'] === $private_child_id
		? '0'
		: ( (int) $bibliographic_child['id'] === $public_child_id ? '' : null );
	$bibliographic_child['book_isbn']         = 'Retired ISBN';
	$bibliographic_child['periodical_issn']   = 'Retired ISSN';
	$bibliographic_child['part_detail_1']     = '0';
	$bibliographic_child['part_detail_2']     = '';
	$bibliographic_child['extent']            = null;
	$bibliographic_child['article_journal']   = 'Retired journal';
	$bibliographic_child['periodical_volume'] = 'Retired volume';
	$bibliographic_child['periodical_issue']  = 'Retired issue';
	$bibliographic_child['periodical_pages']  = 'Retired pages';
	$bibliographic_child['book_page_count']   = 999;
}
unset( $bibliographic_child );

$future_version_canaries = array(
	'future_private_locator_canary'   => 'private://future-version-locator-canary',
	'future_provider_marker_canary'   => 'future-provider-column-marker-secret',
	'future_nested_projection_canary' => array( 'future_nested_marker_key' => 'future-nested-column-marker-secret' ),
);
$private_versions = array(
	item_read_recursive_media_version(
		array_merge(
			array(
				'id'                => '1101',
				'item_id'           => '501',
				'author_id'         => '7',
				'source_value'      => 'private://recursive-main-locator-secret',
				'is_encrypted'      => '0',
				'file_type'         => 'video/mp4',
				'original_filename' => 'main.mp4',
				'version_role'      => 'MAIN',
				'is_primary'        => 1,
				'source_version_id' => '1099',
				'source_metadata'   => '{"provider_source_id":"recursive-provider-metadata-secret"}',
			),
			$future_version_canaries
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1102,
			'source_type' => 'google_drive',
			'source_value' => 'recursive-private-drive-id-secret',
			'file_type' => 'audio/mpeg',
			'original_filename' => 'dub.mp3',
			'version_role' => 'dub',
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1103,
			'source_type' => 'media_library_id',
			'source_value' => 'recursive-private-attachment-id-secret',
			'file_type' => 'application/pdf',
			'original_filename' => 'translated.pdf',
			'version_role' => 'translated_document',
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1104,
			'source_value' => 'private://recursive-transcript-locator-secret',
			'file_type' => 'text/plain',
			'original_filename' => 'transcript.txt',
			'version_role' => 'transcript',
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1105,
			'source_value' => 'private://recursive-subtitle-locator-secret',
			'file_type' => 'vtt',
			'original_filename' => 'captions.vtt',
			'version_role' => 'subtitle',
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1106,
			'source_value' => 'private://recursive-unready-locator-secret',
			'readiness_status' => 'processing',
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1107,
			'source_value' => 'private://recursive-superseded-locator-secret',
			'source_metadata' => '{"pdf_replacement":{"replaced_by":1199}}',
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1108,
			'source_value' => 'private://recursive-invalid-role-locator-secret',
			'version_role' => 'audio',
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1109,
			'source_value' => 'private://recursive-invalid-subtitle-locator-secret',
			'file_type' => 'srt',
			'original_filename' => 'captions.srt',
			'version_role' => 'subtitle',
		)
	),
	item_read_recursive_media_version(
		array(
			'id'                => 1111,
			'source_value'      => 'private://recursive-superseded-epub',
			'file_type'         => 'application/epub+zip',
			'original_filename' => 'replaced.epub',
			'source_metadata'   => '{"epub_replacement":{"replaced_by":1198}}',
		)
	),
	item_read_recursive_media_version(
		array(
			'id'                => 1112,
			'source_value'      => 'private://recursive-withdrawn-epub',
			'file_type'         => 'application/epub+zip',
			'original_filename' => 'withdrawn.epub',
			'source_metadata'   => '{"reader_withdrawal_v1":{"schema_version":1,"withdrawn_at":"2026-11-25 12:00:00","withdrawn_by":8}}',
		)
	),
	item_read_recursive_media_version(
		array(
			'id'           => 1110,
			'source_value' => 'private://recursive-invalid-translation-locator-secret',
			'file_type'    => 'application/pdf',
			'version_role' => 'translation',
		)
	),
);
$public_versions = array(
	item_read_recursive_media_version(
		array(
			'id' => 1201,
			'item_id' => $public_child_id,
			'source_type' => 'youtube',
			'source_value' => 'AbCdEf12345',
			'file_type' => 'video',
			'original_filename' => 'public-video.mp4',
			'version_role' => 'main',
			'is_primary' => 1,
		)
	),
	item_read_recursive_media_version(
		array(
			'id' => 1202,
			'item_id' => $public_child_id,
			'source_type' => 'local_file',
			'source_value' => 'public://recursive-public-locator',
			'file_type' => 'audio/mpeg',
			'original_filename' => 'public-dub.mp3',
			'version_role' => 'dub',
			'playback_compatible' => 0,
		)
	),
);
$GLOBALS['wpdb']->versions = array_merge( $private_versions, $public_versions );
$GLOBALS['wpdb']->child_types = array(
	(object) array( 'item_id' => $private_child_id, 'term_id' => 3, 'slug' => 'unit', 'name' => 'Unit', 'logical_archetype' => 'unit', 'type_config' => '', 'media_type' => 'video' ),
	(object) array( 'item_id' => $public_child_id, 'term_id' => 4, 'slug' => 'media', 'name' => 'Media', 'logical_archetype' => 'singular', 'type_config' => '', 'media_type' => 'video' ),
);

$service = new Free_Library_Item_Read_Service();
$children = item_read_policy_invoke(
	$service,
	'get_related_materials_recursive',
	array( 1, 0, $private_token, 'fr' )
);
$child_ids = array_values(
	array_map(
		static function ( $child ): int {
			return (int) ( $child->id ?? 0 );
		},
		$children
	)
);
foreach ( $children as $bibliographic_projection ) {
	item_read_recursive_media_assert(
		array() === array_intersect( array( 'publisher_name', 'book_publication_date', 'book_publisher', 'article_journal', 'book_isbn', 'periodical_issn', 'periodical_volume', 'periodical_issue', 'periodical_pages', 'book_page_count' ), array_keys( (array) $bibliographic_projection ) ),
		'public and metadata-only recursive children omit retired bibliographic aliases'
	);
	$expected_date      = (int) $bibliographic_projection->id === $private_child_id
		? '2024'
		: ( (int) $bibliographic_projection->id === $public_child_id ? '' : null );
	$expected_publisher = (int) $bibliographic_projection->id === $private_child_id
		? 'Canonical publisher'
		: ( (int) $bibliographic_projection->id === $public_child_id ? '' : null );
	item_read_recursive_media_assert(
		property_exists( $bibliographic_projection, 'date_display' )
			&& $expected_date === $bibliographic_projection->date_display
			&& property_exists( $bibliographic_projection, 'publisher' )
			&& $expected_publisher === $bibliographic_projection->publisher,
		'recursive children preserve canonical date precision, publisher, blank and NULL claims'
	);
	item_read_recursive_media_assert(
		'Canonical journal' === ( $bibliographic_projection->container_title ?? '' )
			&& ( (int) $bibliographic_projection->id === $private_child_id
				? 'Canonical ISBN' === $bibliographic_projection->identifier_1
				: ( (int) $bibliographic_projection->id === $public_child_id
					? '' === $bibliographic_projection->identifier_1
					: null === $bibliographic_projection->identifier_1 ) )
			&& ( (int) $bibliographic_projection->id === $private_child_id
				? '0' === $bibliographic_projection->identifier_2
				: ( (int) $bibliographic_projection->id === $public_child_id
					? '' === $bibliographic_projection->identifier_2
					: null === $bibliographic_projection->identifier_2 ) )
			&& '0' === ( $bibliographic_projection->part_detail_1 ?? null )
			&& '' === ( $bibliographic_projection->part_detail_2 ?? null )
			&& property_exists( $bibliographic_projection, 'extent' )
			&& null === $bibliographic_projection->extent,
		'recursive public children preserve canonical metadata without reviving aliases'
	);
}
item_read_recursive_media_assert(
	array( $private_child_id, $public_child_id, $empty_child_id ) === $child_ids,
	'denied child is omitted while authorized survivors retain database order'
);

$children_by_id = array();
foreach ( $children as $child ) {
	$children_by_id[(int) ( $child->id ?? 0 )] = $child;
}
$private_projection = $children_by_id[$private_child_id] ?? null;
item_read_recursive_media_assert( is_object( $private_projection ), 'authorized private child is projected' );
if ( is_object( $private_projection ) ) {
	$expected_version_ids = array( 1101, 1102, 1103, 1104, 1105 );
	$actual_version_ids = array_values(
		array_map(
			static function ( $version ): int {
				return (int) ( $version['id'] ?? 0 );
			},
		(array) ( $private_projection->versions ?? array() )
		)
	);
	item_read_recursive_media_assert(
		$expected_version_ids === $actual_version_ids,
		'ready valid roles survive in database order while unready, superseded, withdrawn, invalid-role and invalid-subtitle rows are filtered'
	);
	item_read_recursive_media_assert(
		'translated_document' === ( $private_projection->versions[2]['version_role'] ?? null )
			&& ! in_array( 1110, $actual_version_ids, true ),
		'recursive public media retains canonical translated documents and omits the retired role alias'
	);

	$private_projected_versions = (array) ( $private_projection->versions ?? array() );
	$expected_private_main      = $private_versions[0];
	foreach ( $future_version_canaries as $field => $value ) {
		unset( $expected_private_main[ $field ] );
	}
	$expected_private_main['version_role'] = sanitize_key( $expected_private_main['version_role'] );
	// What the file was made of, said of every offered file (ADR-0209).
	$expected_private_main['edition'] = null;
	$expected_private_main['recording'] = null;
	$expected_private_main['is_encrypted'] = (int) $expected_private_main['is_encrypted'];
	if ( 'private' === ( $private_projection->visibility ?? 'public' ) && 'youtube' !== $expected_private_main['source_type'] ) {
		$expected_private_main['source_value'] = '';
	}
	$actual_private_main = $private_projected_versions[0] ?? array();
	unset( $actual_private_main['url'] );
	foreach ( $future_version_canaries as $field => $value ) {
		unset( $actual_private_main[ $field ] );
	}
	item_read_recursive_media_assert(
		$expected_private_main === $actual_private_main,
		'canonical native version fields retain their seeded values, types, presence and order after established transformations'
	);
	item_read_recursive_media_assert(
		'1101' === ( $actual_private_main['id'] ?? null ) &&
		'501' === ( $actual_private_main['item_id'] ?? null ) &&
		'7' === ( $actual_private_main['author_id'] ?? null ) &&
		'1099' === ( $actual_private_main['source_version_id'] ?? null ),
		'numeric-string version identity, owner, item and source-version link retain their native representation'
	);
	foreach (
		array(
			'versions'     => $private_projected_versions,
			'assets'       => $private_projection->assets ?? array(),
			'translations' => $private_projection->translations ?? array(),
			'subtitles'    => $private_projection->subtitles ?? array(),
		) as $bucket => $payload
	) {
		item_read_recursive_media_assert_no_future_canaries(
			$payload,
			$future_version_canaries,
			'authorized child ' . $bucket . ' before anonymous scrub'
		);
	}
	item_read_recursive_media_assert_no_future_canaries(
		$private_projection,
		$future_version_canaries,
		'authorized child output before anonymous scrub'
	);
	$expected_role_buckets = array(
		'assets' => item_read_recursive_media_bucket( $private_projected_versions, array( 'main', 'dub' ) ),
		'translations' => item_read_recursive_media_bucket( $private_projected_versions, array( 'translated_document', 'transcript' ) ),
		'subtitles' => item_read_recursive_media_bucket( $private_projected_versions, array( 'subtitle' ) ),
	);
	foreach ( $expected_role_buckets as $bucket => $expected_versions ) {
		item_read_recursive_media_assert(
			$expected_versions === ( $private_projection->{$bucket} ?? null ),
			$bucket . ' is an exact copy of the finalized versions'
		);
	}

	$expected_capability_ids = $expected_version_ids;
	$private_capability_ids = array();
	foreach ( $GLOBALS['item_read_policy_state']['capability_calls'] as $call ) {
		if ( $private_child_id === (int) ( $call['subject_id'] ?? 0 ) ) {
			$private_capability_ids[] = (int) ( $call['resource_id'] ?? 0 );
		}
	}
	sort( $private_capability_ids );
	sort( $expected_capability_ids );
	item_read_recursive_media_assert(
		$expected_capability_ids === $private_capability_ids,
	'correct direct-token authorization issues one version-scoped capability for each retained private version'
	);
	item_read_recursive_media_assert(
		( $private_projected_versions[0]['url'] ?? null ) === ( $private_projection->download_url ?? null ) &&
		( $private_projected_versions[0]['url'] ?? null ) === ( $private_projection->url ?? null ) &&
		'local_file' === ( $private_projection->source_type ?? null ) &&
		'' === ( $private_projection->source_value ?? null ),
	'primary private download and playback selection uses the finalized main version'
	);

	foreach ( $private_projected_versions as $version ) {
		$version_id = (int) ( $version['id'] ?? 0 );
		item_read_recursive_media_assert(
			'' === (string) ( $version['source_value'] ?? 'missing' ),
			'private non-YouTube source locator is cleared for version ' . $version_id
		);
		item_read_recursive_media_assert(
			false !== strpos( (string) ( $version['url'] ?? '' ), 'media_cap=' ),
			'authorized private delivery URL carries its media capability for version ' . $version_id
		);
		item_read_recursive_media_assert(
			false === strpos( (string) ( $version['url'] ?? '' ), $private_token ),
			'delivery URL does not contain the direct share token for version ' . $version_id
		);
	}
	item_read_recursive_media_assert(
		! in_array( $denied_child_id, array_column( $GLOBALS['item_read_policy_state']['capability_calls'], 'subject_id' ), true ),
		'denied child receives no media capability'
	);

	$public_projection = item_read_policy_invoke(
		$service,
		'prepare_public_item_response',
		array( (array) $private_projection )
	);
	foreach ( array( 'versions', 'assets', 'translations', 'subtitles' ) as $bucket ) {
		item_read_recursive_media_assert_no_future_canaries(
			$public_projection[ $bucket ] ?? array(),
			$future_version_canaries,
			'public child ' . $bucket . ' after anonymous scrub'
		);
	}
	item_read_recursive_media_assert_no_future_canaries(
		$public_projection,
		$future_version_canaries,
		'public child output after anonymous scrub'
	);
	$public_json = wp_json_encode( $public_projection );
	foreach ( array(
		$private_token,
		'private://recursive-main-locator-secret',
		'recursive-private-drive-id-secret',
		'recursive-private-attachment-id-secret',
		'private://recursive-invalid-translation-locator-secret',
		'private://recursive-transcript-locator-secret',
		'private://recursive-subtitle-locator-secret',
		'recursive-provider-metadata-secret',
		str_repeat( 'a', 64 ),
	) as $secret ) {
		item_read_recursive_media_assert(
			false === strpos( $public_json, $secret ),
			'public child projection omits credential, private locator or provider metadata: ' . $secret
		);
	}
	foreach ( array( 'sharing_token', 'source_metadata', 'provider_managed', 'source_hash' ) as $field ) {
		item_read_recursive_media_assert(
			false === strpos( $public_json, '"' . $field . '"' ),
			'public child projection omits sensitive field ' . $field
		);
	}
	item_read_recursive_media_assert( 'pt' === ( $private_projection->source_language ?? null ), 'source language remains projected' );
	item_read_recursive_media_assert( 'fr' === ( $private_projection->requested_language ?? null ), 'requested language remains projected' );
	item_read_recursive_media_assert( 'de' === ( $private_projection->resolved_language ?? null ), 'resolved language remains projected' );
	item_read_recursive_media_assert( true === ( $private_projection->fallback_used ?? null ), 'fallback state remains projected' );
	item_read_recursive_media_assert( ( $private_projection->available_languages ?? null ) === $available_language_coverage, 'available languages remain projected' );
	item_read_recursive_media_assert( array( 'it' ) === ( $private_projection->resource_languages ?? null ), 'resource languages remain projected' );
}

$public_projection = $children_by_id[$public_child_id] ?? null;
item_read_recursive_media_assert( is_object( $public_projection ), 'public child remains projected' );
if ( is_object( $public_projection ) ) {
	$public_versions_by_id = array();
	foreach ( (array) ( $public_projection->versions ?? array() ) as $version ) {
		$public_versions_by_id[(int) ( $version['id'] ?? 0 )] = $version;
	}
	item_read_recursive_media_assert(
		'https://www.youtube.com/watch?v=AbCdEf12345' === ( $public_versions_by_id[1201]['url'] ?? null ),
		'public YouTube version keeps its canonical URL'
	);
	item_read_recursive_media_assert(
		'AbCdEf12345' === ( $public_projection->youtube_id ?? null ) &&
		'AbCdEf12345' === ( $public_projection->source_value ?? null ),
		'public primary YouTube identifier remains available'
	);
	item_read_recursive_media_assert(
		( $public_versions_by_id[1201]['url'] ?? null ) === ( $public_projection->download_url ?? null ) &&
		( $public_versions_by_id[1201]['url'] ?? null ) === ( $public_projection->url ?? null ) &&
		'youtube' === ( $public_projection->source_type ?? null ),
		'public YouTube primary retains download and playback selection'
	);
	item_read_recursive_media_assert(
		'https://library.invalid/files/public%3A%2F%2Frecursive-public-locator' === ( $public_versions_by_id[1202]['url'] ?? null ),
		'public local source keeps its local URL: ' . (string) ( $public_versions_by_id[1202]['url'] ?? 'missing' )
	);
	item_read_recursive_media_assert(
		'' === ( $public_versions_by_id[1202]['source_value'] ?? null ),
		'a reader gets a public local source through its URL, not its locator'
	);

	// In a parent's list of parts only a site editor keeps storage locators; an owner
	// who may edit the part reads them on the part itself or in the edit context.
	$child_versions = static function ( array $children, int $child_id ): array {
		$by_id = array();
		foreach ( $children as $child ) {
			if ( (int) ( $child->id ?? 0 ) === $child_id ) {
				foreach ( (array) ( $child->versions ?? array() ) as $version ) {
					$by_id[(int) ( $version['id'] ?? 0 )] = $version;
				}
			}
		}
		return $by_id;
	};
	$GLOBALS['item_read_policy_state']['member_access'] = true;
	$GLOBALS['item_read_policy_state']['edit_allow']    = true;
	$owner_versions = $child_versions( item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, $private_token, 'fr' ) ), $public_child_id );
	$GLOBALS['item_read_policy_state']['editor'] = true;
	$editor_versions = $child_versions( item_read_policy_invoke( $service, 'get_related_materials_recursive', array( 1, 0, $private_token, 'fr' ) ), $public_child_id );
	$GLOBALS['item_read_policy_state']['editor']        = false;
	$GLOBALS['item_read_policy_state']['member_access'] = false;
	$GLOBALS['item_read_policy_state']['edit_allow']    = false;
	item_read_recursive_media_assert(
		'' === ( $owner_versions[1202]['source_value'] ?? null ) && 'AbCdEf12345' === ( $owner_versions[1201]['source_value'] ?? null ),
		'a signed-in owner who is not a site editor gets a part\'s local source by URL and its YouTube id'
	);
	item_read_recursive_media_assert(
		'public://recursive-public-locator' === ( $editor_versions[1202]['source_value'] ?? null )
		&& 'AbCdEf12345' === ( $editor_versions[1201]['source_value'] ?? null ),
		'a site editor keeps a public part\'s local locator and YouTube id'
	);
}

$empty_projection = $children_by_id[$empty_child_id] ?? null;
item_read_recursive_media_assert( is_object( $empty_projection ), 'empty-version child remains projected' );
if ( is_object( $empty_projection ) ) {
	foreach ( array( 'assets', 'translations', 'subtitles' ) as $bucket ) {
		item_read_recursive_media_assert( array() === ( $empty_projection->{$bucket} ?? null ), $bucket . ' is initialized for a child with no versions' );
	}
}

if ( ! empty( $GLOBALS['recursive_media_failures'] ) ) {
	fwrite( STDERR, "Recursive media projection regression failed:\n- " . implode( "\n- ", $GLOBALS['recursive_media_failures'] ) . "\n" );
	exit( 1 );
}

echo "Recursive media projection regression passed.\n";
