<?php
// Caption contract: batched binding/saga reads, language resolution and the
// finite refusal paths of one immutable LMS projection revision.
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message, $data = [] ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_get_environment_type() { return 'development'; }
function get_current_blog_id() { return 7; }
function free_library_normalize_language_code( $value, $fallback = 'en' ) { return $value ? strtolower( (string) $value ) : $fallback; }

class Contract_Test_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $stage = null;
	public $versions = [];
	public $bindings = [];
	public $sagas = [];
	public $previous_payload = null;
	public $lang_map = [ 'en' => 'en', 'de' => 'de' ];
	public $query_log = [];
	public function esc_like( $value ) { return $value; }
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
		foreach ( $args as $arg ) {
			$query = preg_replace_callback( '/%[idsf]/', function( $p ) use ( $arg ) {
				if ( '%i' === $p[0] ) return '`' . str_replace( '`', '``', (string) $arg ) . '`';
				return '%d' === $p[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
			}, $query, 1 );
		}
		return $query;
	}
	public function get_var( $sql ) {
		$this->last_error = '';
		$this->query_log[] = $sql;
		if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) && preg_match( "/LIKE '([^']+)'/", $sql, $m ) ) return $m[1];
		if ( false !== strpos( $sql, 'SELECT youtube_code' ) && preg_match( "/language_code = '([^']+)'/", $sql, $m ) ) return $this->lang_map[ $m[1] ] ?? null;
		return null;
	}
	public function get_row( $sql, $output = null ) {
		$this->last_error = '';
		$this->query_log[] = $sql;
		if ( false !== strpos( $sql, 'SHOW TABLE STATUS' ) && preg_match( "/Name = '([^']+)'/", $sql, $m ) ) return [ 'Name' => $m[1], 'Engine' => 'InnoDB' ];
		if ( false !== strpos( $sql, 'free_library_lms_projection_revisions' ) ) {
			if ( false !== strpos( $sql, 'lms_revision_id <>' ) ) return null === $this->previous_payload ? null : [ 'payload' => $this->previous_payload ];
			return $this->stage;
		}
		return null;
	}
	public function get_results( $sql = '' ) {
		$this->last_error = '';
		$this->query_log[] = $sql;
		if ( false !== strpos( $sql, 'INNER JOIN wp_free_library_youtube_caption_sagas owner' ) ) return [];
		if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match_all( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $pairs, PREG_SET_ORDER ) ) {
			$rows = [];
			foreach ( $pairs as $pair ) { $row = $this->bindings[ (int) $pair[1] . ':' . (int) $pair[2] ] ?? null; if ( null !== $row ) $rows[] = $row; }
			return $rows;
		}
		if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( '/requirement_key IN \(([^)]+)\)/', $sql, $m ) ) {
			preg_match_all( "/'([^']+)'/", $m[1], $keys );
			$rows = [];
			foreach ( $keys[1] as $key ) { foreach ( $this->sagas as $saga ) { if ( (string) ( $saga['requirement_key'] ?? '' ) === $key ) $rows[] = $saga; } }
			return $rows;
		}
		if ( false !== strpos( $sql, 'free_library_item_versions' ) && preg_match( '/ WHERE id IN \(([^)]+)\)/', $sql, $m ) ) {
			$ids = array_map( 'intval', explode( ',', $m[1] ) );
			return array_values( array_filter( $this->versions, function( $r ) use ( $ids ) { return in_array( (int) ( $r['id'] ?? 0 ), $ids, true ); } ) );
		}
		return [];
	}
	public function query( $sql ) {
		$this->query_log[] = $sql;
		if ( str_contains( $sql, 'item_versions' ) && str_contains( $sql, 'FOR UPDATE' ) ) {
			$rows = $this->get_results( $sql );
			$this->last_result = array_map( fn( $row ) => (object) $row, $rows );
			return count( $rows );
		}
		$this->last_result = [];
		return 0;
	}
	public function suppress_errors( $suppress = true ) { return false; }
}
$GLOBALS['wpdb'] = new Contract_Test_DB();
class Free_Library_Database {
	private static $instance;
	public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
function contract_assert( $condition, $message ) {
	$GLOBALS['contract_checks'] = ( $GLOBALS['contract_checks'] ?? 0 ) + 1;
	if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-lms-caption-contract.php';

$db = $GLOBALS['wpdb'];
$vtt_en = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nHello\n";
$vtt_de = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nHallo\n";
$hash_en = hash( 'sha256', $vtt_en );
$hash_de = hash( 'sha256', $vtt_de );
$payload = [
	'course' => [ 'source_language' => 'en' ],
	'publication_options' => [ 'caption_delivery_policy' => 'all' ],
	'media_tracks' => [
		[ 'id' => 41, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'main', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [
			[ 'library_version_id' => 101, 'provider' => 'youtube', 'readiness_status' => 'ready' ],
			[ 'library_version_id' => 102, 'provider' => 'youtube', 'readiness_status' => 'ready' ],
		] ],
		[ 'id' => 43, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [
			[ 'library_version_id' => 201, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_en ],
		] ],
		[ 'id' => 44, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'subtitle', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [
			[ 'library_version_id' => 202, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_de ],
		] ],
	],
];
$stage_payload = function( array $payload, $state = 'staged' ) use ( $db ) {
	$json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$db->stage = [ 'id' => 6, 'lms_course_id' => 9, 'lms_revision_id' => 6, 'projection_state' => $state, 'payload' => $json, 'checksum' => hash( 'sha256', $json ) ];
};
$db->versions = [
	101 => [ 'id' => 101, 'item_id' => 70, 'source_type' => 'youtube', 'source_value' => 'video-main', 'version_role' => 'main', 'readiness_status' => 'ready' ],
	102 => [ 'id' => 102, 'item_id' => 70, 'source_type' => 'youtube', 'source_value' => 'video-dub', 'version_role' => 'dub', 'readiness_status' => 'ready' ],
	201 => [ 'id' => 201, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-en', 'version_role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'file_type' => 'text/vtt', 'source_hash' => $hash_en ],
	202 => [ 'id' => 202, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-de', 'version_role' => 'subtitle', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'file_type' => 'text/vtt', 'source_hash' => $hash_de ],
];
$count_queries = function( string $needle ) use ( $db ): int {
	return count( array_filter( $db->query_log, static fn( $sql ) => str_contains( $sql, $needle ) ) );
};
$version_reads  = array();
$version_reader = static function ( array $ids, $for_update = false ) use ( $db, &$version_reads ) {
	$version_reads[] = array( array_values( $ids ), (bool) $for_update );
	$rows            = array();
	foreach ( $db->versions as $version ) {
		if ( in_array( (int) $version['id'], $ids, true ) ) {
			$rows[ (int) $version['id'] ] = $version;
		}
	}
	return $rows;
};
$contract = new Free_Library_LMS_Caption_Contract( array( 'versions' => $version_reader ) );

// 1. Batched reads: four pairs still issue one binding and one saga query.
$stage_payload( $payload );
$db->bindings = [
	'101:201' => [ 'id' => 11, 'item_id' => 70, 'youtube_video_version_id' => 101, 'subtitle_version_id' => 201, 'youtube_caption_id' => 'cap-en', 'source_hash' => $hash_en, 'sync_status' => 'synced' ],
];
$db->sagas = [
	'101:201' => [ 'id' => 51, 'lms_course_id' => 9, 'lms_revision_id' => 6, 'requirement_key' => '101:201', 'operation_type' => 'upsert', 'item_id' => 70, 'youtube_video_version_id' => 101, 'youtube_video_id' => 'video-main', 'subtitle_version_id' => 201, 'timeline_group' => 'original', 'language_code' => 'en', 'youtube_code' => 'en', 'source_hash' => $hash_en, 'candidate_name' => Free_Library_LMS_Caption_Contract::candidate_name( 6, '101:201', $hash_en ), 'candidate_generation' => 1, 'candidate_caption_id' => 'cap-en', 'saga_status' => 'activated', 'provider_status' => 'serving' ],
];
$db->query_log = [];
$result = $contract->build( 9, 6 );
contract_assert( ! is_wp_error( $result ) && 4 === count( $result['requirements'] ), 'Four video/subtitle pairs must form the contract.' );
contract_assert( 1 === $count_queries( 'SELECT * FROM `wp_free_library_youtube_caption_bindings` WHERE (' ), 'One batched binding read serves every pair.' );
contract_assert( 1 === $count_queries( 'SELECT * FROM `wp_free_library_youtube_caption_sagas` WHERE lms_course_id' ), 'One batched saga read serves every pair.' );
contract_assert( 2 === $count_queries( 'SELECT youtube_code' ), 'Each distinct language maps once per build.' );
$probes = $count_queries( 'SHOW TABLES LIKE' );
$again  = $contract->build( 9, 6 );
contract_assert( ! is_wp_error( $again ) && $probes === $count_queries( 'SHOW TABLES LIKE' ), 'Table existence is memoised across builds of one instance.' );
$by_key = [];
foreach ( $result['requirements'] as $requirement ) $by_key[ $requirement['requirement_key'] ] = $requirement;
contract_assert( 'cap-en' === $by_key['101:201']['active_caption_id'] && true === $by_key['101:201']['activated'], 'The active binding and saga shape the retained pair.' );
contract_assert( '' === $by_key['102:202']['active_caption_id'] && false === $by_key['102:202']['activated'], 'A pair without a binding stays pending.' );

// 2. A missing language mapping is a finite refusal.
$db->lang_map = [ 'de' => 'de' ];
$missing = $contract->build( 9, 6 );
contract_assert( is_wp_error( $missing ) && 'library_projection_youtube_language_missing' === $missing->get_error_code(), 'A missing YouTube language code must refuse the build.' );
$db->lang_map = [ 'en' => 'en', 'de' => 'de' ];

// 3. The service owns the version read: the contract asks it with the exact
// identities and propagates its refusal unchanged (for example a lost scope).
$requested = $version_reads[0][0] ?? array();
sort( $requested );
contract_assert( array( 101, 102, 201, 202 ) === $requested && false === ( $version_reads[0][1] ?? null ), 'The contract delegates the version read to the owner reader without locking.' );
$refusing_contract = new Free_Library_LMS_Caption_Contract(
	array(
		'versions' => static function () {
			return new WP_Error( 'library_projection_stage_transaction_failed', 'Could not stage the Library projection.', array( 'status' => 500, 'outcome' => 'unknown' ) );
		},
	)
);
$refused = $refusing_contract->build( 9, 6 );
contract_assert( is_wp_error( $refused ) && 'library_projection_stage_transaction_failed' === $refused->get_error_code(), 'A version read that loses the staging scope refuses the build.' );
$unwired = ( new Free_Library_LMS_Caption_Contract() )->build( 9, 6 );
contract_assert( is_wp_error( $unwired ) && 'library_projection_version_read_failed' === $unwired->get_error_code(), 'Without an owner reader the contract fails closed.' );

// 4. A drifted subtitle digest is a source-changed refusal.
$db->versions[201]['source_hash'] = str_repeat( 'f', 64 );
$changed = $contract->build( 9, 6 );
contract_assert( is_wp_error( $changed ) && 'library_projection_caption_source_changed' === $changed->get_error_code(), 'A subtitle whose stored digest left the staged digest refuses.' );
$db->versions[201]['source_hash'] = $hash_en;

// 5. A malformed stage checksum refuses before any pair read.
$db->stage['checksum'] = str_repeat( '0', 64 );
$bad_stage = $contract->build( 9, 6 );
contract_assert( is_wp_error( $bad_stage ) && 'library_projection_checksum_mismatch' === $bad_stage->get_error_code(), 'A drifted stage checksum refuses.' );
$stage_payload( $payload );

// 6. An unknown delivery policy refuses.
$bad_policy = $payload;
$bad_policy['publication_options']['caption_delivery_policy'] = 'some';
$stage_payload( $bad_policy );
$policy = $contract->build( 9, 6 );
contract_assert( is_wp_error( $policy ) && 'library_projection_caption_policy_invalid' === $policy->get_error_code(), 'An unknown delivery policy refuses.' );

// 7. A duplicate saga for one requirement key is refused, not silently merged.
$stage_payload( $payload );
$db->sagas[] = $db->sagas['101:201'];
$duplicate = $contract->build( 9, 6 );
contract_assert( is_wp_error( $duplicate ) && 'library_projection_caption_saga_read_failed' === $duplicate->get_error_code(), 'Duplicate saga rows for one key fail closed.' );
array_pop( $db->sagas );

// 8. Primary policy keeps only same-language or source-original pairs.
$primary = $payload;
$primary['publication_options']['caption_delivery_policy'] = 'primary';
$primary['media_tracks'][0]['sources'] = [ [ 'library_version_id' => 101, 'provider' => 'youtube', 'readiness_status' => 'ready' ] ];
$primary['media_tracks'][] = [ 'id' => 42, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'dub', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [
	[ 'library_version_id' => 102, 'provider' => 'youtube', 'readiness_status' => 'ready' ],
] ];
$stage_payload( $primary );
$kept = $contract->build( 9, 6 );
contract_assert( ! is_wp_error( $kept ) && 3 === count( $kept['requirements'] ), 'Primary policy keeps matching-language and source-original pairs.' );
contract_assert( 1 === (int) $kept['skipped_optional_count'], 'Primary policy counts the skipped dub/EN pair.' );
$kept_keys = array_column( $kept['requirements'], 'requirement_key' );
contract_assert( ! in_array( '102:201', $kept_keys, true ), 'A dub video never borrows the source-original exemption.' );

// 9. The name of a caption does not follow what the Library is called: that word is fixed
// (`free_library_product_name()` does not exist here), and a stored name with another one counts.
$stage_payload( $payload );
$name = Free_Library_LMS_Caption_Contract::candidate_name( 6, '101:201', $hash_en );
contract_assert( 'Free Library development site-7 revision-6 101-201 ' . substr( $hash_en, 0, 24 ) === $name, 'A caption name begins with a fixed word.' );
$of_pair = static function () use ( $contract ) {
	$built = $contract->build( 9, 6 );
	return array_column( $built['requirements'], null, 'requirement_key' )['101:201'];
};
$renamed                                = str_replace( 'Free Library', 'Some Other Library', $name );
$db->sagas['101:201']['candidate_name'] = $renamed;
$kept                                   = $of_pair();
contract_assert( $renamed === $kept['candidate_name'] && true === $kept['complete'] && true === $kept['activated'], 'A caption that was published under an earlier name of the Library stays published, under that name.' );
foreach ( array( 'revision-6' => 'revision-5', '101-201' => '101-202', substr( $hash_en, 0, 24 ) => str_repeat( '0', 24 ), 'site-7' => 'site-8' ) as $part => $other ) {
	$db->sagas['101:201']['candidate_name'] = str_replace( $part, $other, $renamed );
	$foreign                                = $of_pair();
	contract_assert( $name === $foreign['candidate_name'] && false === $foreign['complete'], "A name with another {$part} is not this caption's." );
}

fwrite( STDOUT, "LMS caption contract tests passed.\n" );
