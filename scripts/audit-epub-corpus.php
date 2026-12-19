<?php

declare(strict_types=1);

if ( PHP_SAPI !== 'cli' ) {
    fwrite( STDERR, "This audit must run from the command line.\n" );
    exit( 2 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MB_IN_BYTES', 1048576 );

final class WP_Error {
    private string $code;
    private string $message;
    private array $data;

    public function __construct( string $code = '', string $message = '', array $data = array() ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
    public function get_error_data(): array { return $this->data; }
}

function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function __( string $message, string $domain = '' ): string { return $message; }
function apply_filters( string $hook, $value ) { return $value; }
function get_current_user_id(): int { return 0; }

final class Free_Library_Local_Storage {
    private array $temporary_files = array();

    public function get_temp_dir(): string { return 'temp/'; }

    public function upload_file( array $file, $folder = null, $filename = null, string $visibility = 'public' ) {
        $target = tempnam( sys_get_temp_dir(), 'fl-epub-audit-cover-' );
        if ( ! $target || ! copy( (string) $file['tmp_name'], $target ) ) {
            return new WP_Error( 'cover_copy_failed', 'Could not materialize the extracted cover.' );
        }
        $this->temporary_files[] = $target;
        return 'audit-temp/' . basename( $target );
    }

    public function get_url( string $reference ): string { return 'audit://' . $reference; }

    public function __destruct() {
        foreach ( $this->temporary_files as $path ) @unlink( $path );
    }
}

$project_root = dirname( __DIR__ );
require_once $project_root . '/free-library/includes/services/class-free-library-epub-validator.php';
require_once $project_root . '/free-library/includes/services/class-free-library-epub-extractor.php';
$audit_started_at = microtime( true );

$corpus_root = isset( $argv[1] ) ? realpath( $argv[1] ) : false;
$sample_limit = isset( $argv[2] ) ? max( 1, (int) $argv[2] ) : 100;
if ( ! $corpus_root || ! is_dir( $corpus_root ) ) {
    fwrite( STDERR, "Usage: php scripts/audit-epub-corpus.php /absolute/corpus/path [sample-size]\n" );
    exit( 2 );
}

$paths = array();
$directory = new RecursiveDirectoryIterator( $corpus_root, FilesystemIterator::SKIP_DOTS );
$iterator = new RecursiveIteratorIterator( $directory, RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
foreach ( $iterator as $entry ) {
    if ( ! $entry->isFile() || 'epub' !== strtolower( $entry->getExtension() ) ) continue;
    $paths[] = $entry->getPathname();
}
sort( $paths, SORT_NATURAL | SORT_FLAG_CASE );

$unique = array();
$duplicate_count = 0;
foreach ( $paths as $path ) {
    $hash = @hash_file( 'sha256', $path );
    if ( ! $hash ) continue;
    if ( isset( $unique[ $hash ] ) ) {
        $duplicate_count++;
        continue;
    }
    $unique[ $hash ] = $path;
}
$unique_paths = array_values( $unique );

if ( count( $unique_paths ) > $sample_limit ) {
    $sample = array();
    $last = count( $unique_paths ) - 1;
    for ( $index = 0; $index < $sample_limit; $index++ ) {
        $sample[] = $unique_paths[ (int) floor( $index * $last / max( 1, $sample_limit - 1 ) ) ];
    }
} else {
    $sample = $unique_paths;
}

$summary = array(
    'root' => $corpus_root,
    'files_found' => count( $paths ),
    'duplicates_skipped' => $duplicate_count,
    'unique_files' => count( $unique_paths ),
    'sample_size' => count( $sample ),
    'validation' => array( 'accepted' => 0, 'rejected' => 0 ),
    'extraction_status' => array( 'complete' => 0, 'partial' => 0, 'unavailable' => 0 ),
    'package_versions' => array(),
    'fields' => array( 'title' => 0, 'authors' => 0, 'language' => 0, 'isbn' => 0, 'publisher' => 0, 'publication_date' => 0, 'description' => 0, 'cover' => 0 ),
    'validation_errors' => array(),
    'warnings' => array(),
    'outliers' => array(),
);

foreach ( $sample as $path ) {
    $validation = Free_Library_EPUB_Validator::validate( $path );
    if ( is_wp_error( $validation ) ) {
        $summary['validation']['rejected']++;
        $code = $validation->get_error_code();
        $summary['validation_errors'][ $code ] = ( $summary['validation_errors'][ $code ] ?? 0 ) + 1;
        if ( count( $summary['outliers'] ) < 30 ) {
            $summary['outliers'][] = array( 'file' => $path, 'phase' => 'validation', 'code' => $code );
        }
        continue;
    }

    $summary['validation']['accepted']++;
    $result = Free_Library_EPUB_Extractor::extract( $path );
    $status = in_array( $result['status'] ?? '', array( 'complete', 'partial', 'unavailable' ), true ) ? $result['status'] : 'unavailable';
    $summary['extraction_status'][ $status ]++;
    $metadata = is_array( $result['metadata'] ?? null ) ? $result['metadata'] : array();
    $package_version = trim( (string) ( $metadata['package_version'] ?? '' ) );
    if ( '' !== $package_version ) {
        $summary['package_versions'][ $package_version ] = ( $summary['package_versions'][ $package_version ] ?? 0 ) + 1;
    }

    foreach ( array_keys( $summary['fields'] ) as $field ) {
        if ( 'cover' === $field ) {
            if ( ! empty( $result['cover'] ) ) $summary['fields']['cover']++;
            continue;
        }
        if ( ! empty( $metadata[ $field ] ) ) $summary['fields'][ $field ]++;
    }

    $warning_codes = array();
    foreach ( (array) ( $result['warnings'] ?? array() ) as $warning ) {
        $code = is_array( $warning ) ? (string) ( $warning['code'] ?? 'unknown' ) : 'unknown';
        $warning_codes[] = $code;
        $summary['warnings'][ $code ] = ( $summary['warnings'][ $code ] ?? 0 ) + 1;
    }
    if ( 'unavailable' === $status || in_array( 'package_unavailable', $warning_codes, true ) || in_array( 'container_xml_invalid', $warning_codes, true ) ) {
        if ( count( $summary['outliers'] ) < 30 ) {
            $summary['outliers'][] = array( 'file' => $path, 'phase' => 'extraction', 'status' => $status, 'warnings' => $warning_codes );
        }
    }
}

arsort( $summary['validation_errors'] );
arsort( $summary['warnings'] );
$summary['elapsed_seconds'] = round( microtime( true ) - $audit_started_at, 3 );
fwrite( STDOUT, json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
