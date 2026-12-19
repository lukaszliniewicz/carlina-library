<?php
/**
 * Bootstrap lifecycle contracts: optional LMS loading, bounded staging GC,
 * site-local staging cutoff, and exact subtitle temp writes.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

function bootstrap_lifecycle_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$plugin_source = file_get_contents( __DIR__ . '/../free-library/free-library.php' );
bootstrap_lifecycle_assert( is_string( $plugin_source ), 'The plugin bootstrap must be readable.' );

// LIB-R-563: the LMS projection service loads only with the LMS integration.
bootstrap_lifecycle_assert( 1 === substr_count( $plugin_source, 'class-free-library-lms-projection-service.php' ), 'The LMS projection service must have exactly one load site.' );
$lazy_start = strpos( $plugin_source, 'class-free-library-lms-projection-service.php' );
$lazy_block = substr( $plugin_source, max( 0, $lazy_start - 900 ), 900 );
bootstrap_lifecycle_assert( false !== strpos( $lazy_block, "add_action(\n\t'plugins_loaded'" ) || false !== strpos( $lazy_block, "add_action( 'plugins_loaded'" ) || false !== strpos( $lazy_block, "'plugins_loaded'" ), 'The LMS projection service must load at the integration boundary.' );
bootstrap_lifecycle_assert( false !== strpos( $lazy_block, "class_exists( 'IARF_LMS_Library_Gateway' )" ) && false !== strpos( $lazy_block, "class_exists( 'IARF_Plugin_Loader' )" ), 'The LMS projection service must require the LMS integration before loading.' );

// LIB-R-152 and LIB-R-254: bounded id-ordered GC with a site-local cutoff.
$gc_start = strpos( $plugin_source, 'public function run_garbage_collection' );
$gc_end   = strpos( $plugin_source, 'public function handle_pending_media_deletions', (int) $gc_start );
bootstrap_lifecycle_assert( false !== $gc_start && false !== $gc_end, 'The staging GC must remain source-visible.' );
$gc = substr( $plugin_source, $gc_start, $gc_end - $gc_start );
bootstrap_lifecycle_assert( false === strpos( $gc, 'NOW()' ) && false === strpos( $gc, 'INTERVAL 24 HOUR' ), 'The staging cutoff must not depend on the database session clock.' );
bootstrap_lifecycle_assert( false !== strpos( $gc, "wp_date( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS )" ), 'The staging cutoff must be computed with the writer\'s site-local clock.' );
bootstrap_lifecycle_assert( 1 === preg_match( '/date_created\s*<\s*%s/', $gc ), 'The staging cutoff must be a bound value.' );
bootstrap_lifecycle_assert( 1 === preg_match( '/WHERE item_id = 0 AND id > %d/', $gc ) && false !== strpos( $gc, 'ORDER BY id ASC LIMIT %d' ), 'The staging query must page by an id cursor with a bounded limit.' );
bootstrap_lifecycle_assert( false !== strpos( $gc, '$staging_last_id = (int) $orphan->id;' ), 'Each processed row must advance the id cursor.' );
bootstrap_lifecycle_assert( false !== strpos( $gc, 'count( $orphans ) < $staging_batch_size' ), 'A short batch must end the paging loop.' );

// LIB-R-264: a failed temp write never leaves a readable caption path.
bootstrap_lifecycle_assert( 2 === substr_count( $plugin_source, 'Free_Library_Files::write_exact( $subtitle_path,' ), 'Both canonical and Drive subtitle temp writes must prove their byte count.' );
bootstrap_lifecycle_assert( false === strpos( $plugin_source, 'file_put_contents( $subtitle_path' ), 'Subtitle temp writes must not ignore the native write result.' );
$resolver_start = strpos( $plugin_source, 'private function resolve_subtitle_source_path' );
$resolver_end   = false !== $resolver_start ? strpos( $plugin_source, 'private function schedule_subtitle_sync_retry', $resolver_start ) : false;
$resolver       = false !== $resolver_start && false !== $resolver_end ? substr( $plugin_source, $resolver_start, $resolver_end - $resolver_start ) : '';
bootstrap_lifecycle_assert( false !== strpos( $resolver, 'download_file_content( $source_value )' ) && 2 === substr_count( $resolver, 'true === Free_Library_Files::write_exact( $subtitle_path,' ) && 2 === substr_count( $resolver, '$subtitle_path = null;' ), 'A failed canonical or Drive temp write must clear the subtitle path before upload.' );
bootstrap_lifecycle_assert( 3 === preg_match_all( '/null === \$subtitle_path && \$legacy_local_allowed/', $resolver ), 'Every legacy subtitle source branch must require the canonical-unavailable guard.' );

echo "Plugin bootstrap lifecycle contracts passed.\n";
