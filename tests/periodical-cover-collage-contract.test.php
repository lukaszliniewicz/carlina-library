<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

if ( ! class_exists( 'WP_Error' ) ) {
    final class WP_Error {
        public function __construct( ...$args ) {}
    }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
    function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
}
if ( ! function_exists( 'sanitize_key' ) ) {
    function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
}

function periodical_cover_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

function periodical_cover_source( $relative ) {
    $source = file_get_contents( dirname( __DIR__ ) . '/' . $relative );
    periodical_cover_assert( false !== $source, "Expected {$relative} to be readable." );
    return $source;
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-periodical-cover-collage.php';

if ( function_exists( 'imagecreatetruecolor' ) ) {
    $orientation_method = new ReflectionMethod( Free_Library_Periodical_Cover_Collage::class, 'orient_gd_image' );
    $landscape          = imagecreatetruecolor( 4, 2 );
    $upright            = $orientation_method->invoke( null, $landscape, 6 );
    periodical_cover_assert( 2 === imagesx( $upright ) && 4 === imagesy( $upright ), 'A rotated EXIF orientation is applied in the GD path like Imagick auto-orient.' );
    $normal = imagecreatetruecolor( 4, 2 );
    periodical_cover_assert( $normal === $orientation_method->invoke( null, $normal, 1 ), 'An unrotated orientation leaves the GD image unchanged.' );
}

// Only the selected sources are hashed: a missing path is never read, and the
// same readable path is hashed once per request.
$hash_source = tempnam( sys_get_temp_dir(), 'fl-periodical-' );
file_put_contents( $hash_source, 'cover-bytes' );
$hash_missing = $hash_source . '-missing';
$hash_method  = new ReflectionMethod( Free_Library_Periodical_Cover_Collage::class, 'with_source_hashes' );
$hashed_sources = $hash_method->invoke(
	null,
	array(
		array( 'item_id' => 1, 'reference' => 'a', 'full_path' => $hash_source, 'sha256' => '' ),
		array( 'item_id' => 2, 'reference' => 'b', 'full_path' => $hash_missing, 'sha256' => '' ),
	)
);
periodical_cover_assert(
	hash( 'sha256', 'cover-bytes' ) === $hashed_sources[0]['sha256'] && '' === $hashed_sources[1]['sha256'],
	'Source hashing fills only the selected readable sources and never reads a missing one.'
);
$sha_method = new ReflectionMethod( Free_Library_Periodical_Cover_Collage::class, 'source_sha256' );
$first_hash = $sha_method->invoke( null, $hash_source );
$source_mtime = filemtime( $hash_source );
file_put_contents( $hash_source, 'other-bytes' );
touch( $hash_source, $source_mtime );
periodical_cover_assert(
	$first_hash === $sha_method->invoke( null, $hash_source ) && $first_hash !== hash( 'sha256', 'other-bytes' ),
	'One request reuses a source hash for the same path, size and modification time.'
);
unlink( $hash_source );

$scoped_queue_lock = Free_Library_Periodical_Cover_Collage::scoped_lock_name( Free_Library_Periodical_Cover_Collage::QUEUE_LOCK_NAME );
periodical_cover_assert(
	$scoped_queue_lock !== Free_Library_Periodical_Cover_Collage::QUEUE_LOCK_NAME
		&& $scoped_queue_lock === Free_Library_Periodical_Cover_Collage::scoped_lock_name( Free_Library_Periodical_Cover_Collage::QUEUE_LOCK_NAME )
		&& $scoped_queue_lock !== Free_Library_Periodical_Cover_Collage::scoped_lock_name( Free_Library_Periodical_Cover_Collage::PROCESS_LOCK_NAME )
		&& strlen( $scoped_queue_lock ) <= 64,
	'Advisory lock names are deterministic, installation-scoped, distinct and within the MySQL limit.'
);

$policy_classifier = new ReflectionMethod( Free_Library_Periodical_Cover_Collage::class, 'index_decision_allows_issue_cover' );
periodical_cover_assert( true === $policy_classifier->invoke( null, array( 'allowed' => true, 'reason' => array( 'code' => 'item_index_allowed' ) ) ), 'An allowed anonymous index decision must admit the issue cover.' );
periodical_cover_assert( true === $policy_classifier->invoke( null, array( 'allowed' => false, 'reason' => array( 'code' => 'item_index_no_public_type' ) ) ), 'The exact subsidiary-type denial must admit a direct periodical-issue cover.' );
foreach ( array( 'item_index_not_published', 'item_index_not_public', 'item_index_unlisted', 'item_index_lms_owned', 'item_index_lms_ambiguous', 'item_index_members_only', 'item_index_catalogue_not_public' ) as $denial ) {
    periodical_cover_assert( false === $policy_classifier->invoke( null, array( 'allowed' => false, 'reason' => array( 'code' => $denial ) ) ), "The {$denial} decision must reject the issue cover." );
}
periodical_cover_assert( $policy_classifier->invoke( null, array( 'allowed' => false, 'reason' => array( 'code' => 'item_index_query_failed' ) ) ) instanceof WP_Error, 'Policy query failure must stop issue-cover reconciliation.' );

$sources = array();
for ( $index = 1; $index <= 10; $index++ ) $sources[] = array( 'item_id' => $index );
$selected = Free_Library_Periodical_Cover_Collage::select_representative_sources( $sources );
periodical_cover_assert( 4 === count( $selected ), 'Representative sampling must never exceed four covers.' );
periodical_cover_assert( array( 1, 4, 7, 10 ) === array_column( $selected, 'item_id' ), 'Representative sampling must retain deterministic chronological spread.' );
periodical_cover_assert( array_slice( $sources, 0, 3 ) === Free_Library_Periodical_Cover_Collage::select_representative_sources( array_slice( $sources, 0, 3 ) ), 'Three or fewer covers must retain source order.' );

foreach ( range( 1, 4 ) as $count ) {
    $cells = Free_Library_Periodical_Cover_Collage::layout_cells( $count, 1200, 1600 );
    periodical_cover_assert( $count === count( $cells ), "The {$count}-cover layout must expose exactly {$count} cells." );
    foreach ( $cells as $cell ) {
        periodical_cover_assert( 4 === count( $cell ), 'Every layout cell must use x/y/width/height geometry.' );
        list( $x, $y, $width, $height ) = $cell;
        periodical_cover_assert( $x >= 0 && $y >= 0 && $width > 0 && $height > 0, 'Every cell must have positive in-canvas geometry.' );
        periodical_cover_assert( $x + $width <= 1200 && $y + $height <= 1600, 'Every cell must remain within the output canvas.' );
    }
}

$periodical_orientation = new ReflectionMethod( Free_Library_Periodical_Cover_Collage::class, 'auto_orient_if_supported' );
$periodical_orientable  = new class() {
	/**
	 * Number of native orientation calls.
	 *
	 * @var int
	 */
	public $calls = 0;

	/**
	 * Apply the case-insensitive native method name once.
	 *
	 * @return void
	 */
	public function autoorient(): void {
		++$this->calls;
	}
};
$periodical_orientation->invoke( null, $periodical_orientable );
periodical_cover_assert( 1 === $periodical_orientable->calls, 'A compiled orientation method must be called exactly once.' );

$periodical_unorientable = (object) array( 'untouched' => true );
$periodical_preimage     = clone $periodical_unorientable;
periodical_cover_assert( null === $periodical_orientation->invoke( null, $periodical_unorientable ) && (array) $periodical_preimage === (array) $periodical_unorientable, 'A native build without orientation must preserve the image unchanged.' );

$periodical_throwing           = new class() {
	/**
	 * Preserve native exceptions for the existing renderer failure boundary.
	 *
	 * @return void
	 * @throws RuntimeException Deliberate native-method failure.
	 */
	public function autoorient(): void {
		throw new RuntimeException( 'periodical orientation fixture failure' );
	}
};
$periodical_orientation_failed = false;
try {
	$periodical_orientation->invoke( null, $periodical_throwing );
} catch ( RuntimeException $periodical_error ) {
	$periodical_orientation_failed = 'periodical orientation fixture failure' === $periodical_error->getMessage();
}
periodical_cover_assert( $periodical_orientation_failed, 'Native orientation exceptions must reach the existing renderer catch.' );

periodical_cover_assert(
    Free_Library_Periodical_Cover_Collage::cover_claim_changed( array( 'thumbnail_path' => 'temp/manual.jpg' ), null ),
    'A new staged path must count as a cover claim.'
);
periodical_cover_assert(
    ! Free_Library_Periodical_Cover_Collage::cover_claim_changed( array( 'thumbnail_id' => 0 ), null ),
    'An empty new cover tuple must not count as a cover claim.'
);

$fingerprint = str_repeat( 'a', 64 );
$existing = (object) array(
    'id'                  => 42,
    'thumbnail_id'        => 0,
    'thumbnail_gdrive_id' => '',
    'thumbnail_path'      => 'items/42/periodical-collage-' . substr( $fingerprint, 0, 16 ) . '-thumb.jpg',
    'og_thumbnail_id'     => 0,
    'og_image_path'       => 'items/42/periodical-collage-' . substr( $fingerprint, 0, 16 ) . '-og.jpg',
);
$marker = array(
    'schema_version' => 1,
    'parent_id'      => 42,
    'fingerprint'    => $fingerprint,
    'thumbnail_path' => $existing->thumbnail_path,
    'og_image_path'  => $existing->og_image_path,
    'selected'       => array( array( 'item_id' => 7, 'sha256' => str_repeat( 'b', 64 ) ) ),
    'generated_at'   => '2026-09-07 12:00:00',
);
$existing->extra_data = wp_json_encode( array( Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY => $marker, 'catalogue_note' => 'retained' ) );

$preserved = json_decode( Free_Library_Periodical_Cover_Collage::prepare_extra_data_json( array( 'extra_data' => array( 'catalogue_note' => 'changed' ) ), $existing, false ), true );
periodical_cover_assert( $marker === $preserved[ Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY ], 'A verified marker must survive an unrelated catalogue edit.' );
periodical_cover_assert( 'changed' === $preserved['catalogue_note'], 'Unrelated arbitrary extra data must remain editable.' );

$manual_attachment = clone $existing;
$manual_attachment->thumbnail_id = 123;
$manual_attachment_extra = json_decode( Free_Library_Periodical_Cover_Collage::prepare_extra_data_json( array( 'extra_data' => array( 'catalogue_note' => 'manual' ) ), $manual_attachment, false ), true );
periodical_cover_assert( ! isset( $manual_attachment_extra[ Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY ] ), 'An independently attached cover must invalidate stale generated ownership.' );

$superseded = json_decode( Free_Library_Periodical_Cover_Collage::prepare_extra_data_json( array( 'extra_data' => array( Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY => $marker ) ), $existing, true ), true );
periodical_cover_assert( ! isset( $superseded[ Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY ] ), 'A manual cover change must remove generated ownership.' );

$forged = json_decode( Free_Library_Periodical_Cover_Collage::prepare_extra_data_json( array( 'extra_data' => array( Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY => $marker ) ), null, false ), true );
periodical_cover_assert( ! isset( $forged[ Free_Library_Periodical_Cover_Collage::PROVENANCE_KEY ] ), 'A caller must not forge generated-cover ownership.' );

$service = periodical_cover_source( 'free-library/includes/services/class-free-library-periodical-cover-collage.php' );
$writer = periodical_cover_source( 'free-library/includes/services/class-free-library-item-write-service.php' );
$reader = periodical_cover_source( 'free-library/includes/services/class-free-library-item-read-service.php' );
$bootstrap = periodical_cover_source( 'free-library/free-library.php' );
periodical_cover_assert( false !== strpos( $service, 'Free_Library_Policy_Service::decide_item_index( $row )' ), 'Collage pixels must pass the canonical anonymous item-index decision.' );
periodical_cover_assert( false !== strpos( $service, "'item_index_no_public_type' === \$reason_code" ), 'Only the expected subsidiary-type denial may bypass the top-level catalogue-type gate.' );
periodical_cover_assert( false !== strpos( $service, "'item_index_query_failed' === \$reason_code" ), 'Anonymous policy query uncertainty must fail the source audit.' );
periodical_cover_assert( false !== strpos( $service, 'self::item_has_cover( $parent ) && ! $marker' ), 'A manual periodical cover must take precedence.' );
periodical_cover_assert( false !== strpos( $service, 'MAX_SOURCE_PIXELS' ) && false !== strpos( $service, 'MAX_SOURCE_BYTES' ), 'Source image work must remain byte- and pixel-bounded.' );
periodical_cover_assert( false !== strpos( $service, 'self::acquire_process_lock()' ) && false === strpos( $service, 'set_transient( self::PROCESS_LOCK' ), 'Queue processing must use atomic admission rather than a get/set transient race.' );
periodical_cover_assert( false !== strpos( $service, "'free_library_item_storage_busy' === \$result->get_error_code()" ), 'Parent-lock contention must not consume the durable retry budget.' );
periodical_cover_assert( false !== strpos( $writer, 'prepare_extra_data_json(' ) && false !== strpos( $writer, 'after_item_saved(' ), 'The canonical item writer must preserve ownership and enqueue reconciliation.' );
periodical_cover_assert( false !== strpos( $reader, 'item_extra_data_for_response' ) && false !== strpos( $reader, "unset( \$extra_data['periodical_cover_collage_v1'] )" ), 'Generated storage provenance must be removed from root and nested item responses.' );
periodical_cover_assert( false !== strpos( $bootstrap, 'Free_Library_Periodical_Cover_Collage::register_hooks()' ), 'The bounded collage processor must be registered.' );

fwrite( STDOUT, "Periodical cover collage contract tests passed.\n" );
