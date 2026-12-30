<?php
/** Finite navigation contract and native Poppler fixture. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
final class WP_Error {
    public function __construct(private string $code, string $message = '', private array $data = array()) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_data(): array { return $this->data; }
}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
if ( ! function_exists( '__' ) ) {
	/**
	 * Preserve the generic WordPress error text in this isolated fixture.
	 *
	 * @param string $text Untranslated source text.
	 * @return string
	 */
	function __( string $text ): string {
		return $text;
	}
}
function wp_json_encode($value, int $flags = 0): string|false { return json_encode($value, $flags); }
function get_current_user_id(): int { return $GLOBALS['user']; }
function current_user_can($cap): bool { return true; } // Admin must still obey content authority.
/**
 * Delete an owned fixture file, with an optional throwing WordPress filter double.
 *
 * @param string $path Owned temporary path.
 * @return void
 */
function wp_delete_file( $path ): void {
	if ( isset( $GLOBALS['navigation_delete_hook'] ) ) {
		$GLOBALS['navigation_delete_hook']( $path );
	}
	unlink( $path );
}
function wp_tempnam($name): string { return tempnam(sys_get_temp_dir(), 'fl-nav-'); }
/**
 * Select only the current fixture's private temporary directory.
 *
 * @return string
 */
function get_temp_dir(): string {
	return $GLOBALS['navigation_temp_directory'] ?? sys_get_temp_dir();
}
function free_library_get_catalogue_url(): string { return 'https://example.invalid/subsite/library/'; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function add_query_arg($arguments,$value=null,$url=null):string {
    if (!is_array($arguments)) {$arguments=array($arguments=>$value);} else {$url=$value;}
    $url=(string)$url;
    $fragment='';
    $fragment_position=strpos($url,'#');
    if (false!==$fragment_position) {$fragment=substr($url,$fragment_position);$url=substr($url,0,$fragment_position);}
    $parts=explode('?',$url,2);parse_str($parts[1] ?? '',$query);
    $new_keys=array_fill_keys(array_keys($arguments),true);
    foreach($arguments as $key=>$new_value) {$query[$key]=$new_value;}
    $pairs=array();
    foreach($query as $key=>$query_value) {
        if (false===$query_value) {continue;}
        $pairs[]=(string)$key.'='.(isset($new_keys[$key])?(string)$query_value:urlencode((string)$query_value));
    }
    return $parts[0].(empty($pairs)?'':'?'.implode('&',$pairs)).$fragment;
}
function get_option($key, $default = false) { return $GLOBALS['navigation_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null): bool { $GLOBALS['navigation_options'][$key] = $value; return true; }
function add_option($key, $value, $deprecated = '', $autoload = null): bool { if (isset($GLOBALS['navigation_options'][$key])) return false; $GLOBALS['navigation_options'][$key] = $value; return true; }
function sanitize_key($value): string { return strtolower(preg_replace('/[^a-z0-9_\-]/', '', (string) $value)); }
if ( ! function_exists( 'free_library_contents_format_for_version' ) ) {
	/**
	 * Stand-in for the helper that names the format of contents.
	 *
	 * @param mixed $version Version row.
	 * @return string Reader format.
	 */
	function free_library_contents_format_for_version( $version ) {
		$file_type  = strtolower( trim( (string) ( $version->file_type ?? '' ) ) );
		$extension  = strtolower( pathinfo( (string) ( $version->original_filename ?? '' ), PATHINFO_EXTENSION ) );
		$candidates = array_filter( array( $file_type, $extension ) );
		foreach ( $candidates as $candidate ) {
			if ( in_array( $candidate, array( 'pdf', 'application/pdf' ), true ) ) {
				return 'pdf';
			}
			if ( in_array( $candidate, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
				return 'epub';
			}
		}
		return '';
	}
}
final class Free_Library_Policy_Service {
	/** Nobody is limited here (ADR-0220). */
	public static function conceals_item( $item, int $user = 0 ): bool {
		return false;
	}
	/** Record the explicit principal passed to the canonical policy call.
	 *
	 * @param mixed  $item Canonical item fixture.
	 * @param string $share_token Share token fixture.
	 * @param mixed  $principal_id Explicit policy principal.
	 * @return array<string,bool>
	 */
	public static function decide_item_content_read( $item, $share_token = '', $principal_id = null ): array {
		++$GLOBALS['policy_calls'];
		$GLOBALS['policy_principals'][]   = $principal_id;
		$GLOBALS['policy_share_tokens'][] = $share_token;
		if ( isset( $GLOBALS['navigation_policy_hook'] ) ) {
			$GLOBALS['navigation_policy_hook']();
		}
		return array( 'allowed' => $GLOBALS['allowed'] );
	}
	/** Record publication-gate calls for standalone and linked items.
	 *
	 * @param mixed $item Canonical item fixture.
	 * @param int   $principal_id Exact principal the navigation branch used.
	 * @return bool
	 */
	public static function allows_publication_state( $item, int $principal_id ): bool {
		$GLOBALS['publication_principals'][] = $principal_id;
		$status = is_object( $item ) ? (string) ( $item->status ?? '' ) : (string) ( $item['status'] ?? '' );
		if ( 'publish' === $status ) {
			return true;
		}
		return $principal_id > 0 && ! empty( $GLOBALS['navigation_can_edit'] );
	}
}
final class Free_Library_LMS_Authoring_Adapter {
    public static function authorize_working_media_read($course, $version, $user): array {
        $GLOBALS['working_calls'][]=array($course,$version,$user);
        if (!empty($GLOBALS['working_throw'])) throw new RuntimeException('unavailable');
        return array_merge(array('decision' => $GLOBALS['working'], 'source' => 'gateway', 'contract_version' => 1, 'course_id' => $course, 'library_version_id' => $version),$GLOBALS['working_override'] ?? array());
    }
    public static function authorize_working_preview_media_read($course,$version,$user):array {
        $GLOBALS['preview_calls'][]=array($course,$version,$user);
        if (!empty($GLOBALS['preview_throw'])) throw new RuntimeException('unavailable');
        return array_merge(array('decision'=>$GLOBALS['preview'] ?? 'deny','reason'=>'allow'===($GLOBALS['preview'] ?? 'deny')?'preview_allowed':'preview_forbidden','source'=>'gateway','contract_version'=>1,'course_id'=>$course,'library_version_id'=>$version),$GLOBALS['preview_override'] ?? array());
    }
	/** Record an exact resource-copy authority request.
	 *
	 * @param int $course Course identity.
	 * @param int $resource_id Resource identity.
	 * @param int $version Version identity.
	 * @param int $user Explicit principal.
	 * @return array<string,mixed>
	 * @throws RuntimeException When the fixture simulates gateway failure.
	 */
	public static function authorize_resource_copy_read( $course, $resource_id, $version, $user ): array {
		$GLOBALS['resource_copy_calls'][] = array( $course, $resource_id, $version, $user );
		if ( ! empty( $GLOBALS['resource_copy_throw'] ) ) {
			throw new RuntimeException( 'unavailable' );
		}
		$decision = $GLOBALS['resource_copy'] ?? 'allow';
		return array(
			'decision'           => $decision,
			'source'             => 'gateway',
			'contract_version'   => 1,
			'course_id'          => $course,
			'library_version_id' => $version,
			'resource_id'        => $resource_id,
		);
	}

}
final class Free_Library_LMS_Adapter {
    public static function authorize_published_media_read($course,$version,$user):array {
        $GLOBALS['published_calls'][]=array($course,$version,$user);
        if (!empty($GLOBALS['published_throw'])) throw new RuntimeException('unavailable');
        $decision=in_array($version,$GLOBALS['published_versions'] ?? array(),true)?'allow':($GLOBALS['published_missing'] ?? 'deny');
        return array_merge(array('decision'=>$decision,'source'=>'gateway','contract_version'=>1,'course_id'=>$course,'library_version_id'=>$version),$GLOBALS['published_override'] ?? array());
    }
}
final class Free_Library_Database {
    public static function instance(): self { return new self(); }
    public function get_table_name($name): string { return 'wp_free_library_' . $name; }
    public function version_toc_schema_status(): array { return array('ready' => true); }
}
final class Navigation_DB {
    public string $prefix = 'wp_';
    public string $last_error = '';
	/**
	 * Raw object rows returned by the most recent native query.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();
    public array $versions = array();
    public array $tocs = array();
    public array $items = array();
    public array $commands = array();
    public bool $lock = true;
    /** No file here was made by machine. */
    public function get_results($query, $output = null): array { return array(); }
    public function prepare($query, ...$arguments): string { foreach ($arguments as $arg) $query = preg_replace('/%[dis]/', (string) $arg, $query, 1); return $query; }
	/**
	 * Materialize one fixed native required-row query.
	 *
	 * @param string $query Prepared canonical row statement.
	 * @return int|false Native row count or query failure.
	 * @throws RuntimeException For an unrecognized statement or non-native row.
	 */
	public function query( string $query ): int|false {
		$row_query_pattern = '/\ASELECT \* FROM (`?)(wp_free_library_'
			. '(?:items|item_versions|version_tocs))\1 WHERE '
			. '(id|version_id) = ([1-9][0-9]*)(?: FOR UPDATE)?\z/';
		if ( 1 !== preg_match( $row_query_pattern, $query, $matches ) ) {
			throw new RuntimeException( 'Unexpected native required-row query.' );
		}
		$table_name      = substr( $matches[2], strlen( 'wp_free_library_' ) );
		$expected_column = 'version_tocs' === $table_name ? 'version_id' : 'id';
		if ( $expected_column !== $matches[3] ) {
			throw new RuntimeException( 'Native required-row query used an unexpected identity column.' );
		}
		$id = filter_var( $matches[4], FILTER_VALIDATE_INT );
		if ( false === $id || $id < 1 ) {
			throw new RuntimeException( 'Native required-row query must use a positive integer ID.' );
		}

		$this->last_result = array();
		$row               = $this->get_row( $query );
		if ( '' !== $this->last_error ) {
			return false;
		}
		if ( null === $row ) {
			return 0;
		}
		if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
			throw new RuntimeException( 'Native required-row generator did not return a stdClass row.' );
		}
		$this->last_result = array( $row );
		return count( $this->last_result );
	}
    public function get_row($query) {
        $this->commands[] = $query;
        preg_match('/(?:id|version_id) = (\d+)/', $query, $matches);
        $id = (int) ($matches[1] ?? 0);
        if (str_contains($query, 'version_tocs')) return isset($this->tocs[$id]) ? clone $this->tocs[$id] : null;
        if (str_contains($query, 'item_versions')) return isset($this->versions[$id]) ? clone $this->versions[$id] : null;
        return $this->items[$id] ?? (object) array('id' => $id, 'status' => 'publish', 'author_id' => 4);
    }
    public function get_var($query) {
        $this->commands[] = $query;
        if (str_starts_with($query, 'SELECT source_metadata')) { preg_match('/id = (\d+)/', $query, $matches); return $this->versions[(int) $matches[1]]->source_metadata ?? null; }
        return str_contains($query, 'GET_LOCK') ? (int) $this->lock : 1;
    }
    public function update($table, $data, $where) {
        $rows = str_contains($table, 'version_tocs') ? 'tocs' : 'versions';
        $id = (int) ($where['version_id'] ?? $where['id']);
        foreach ($data as $column => $value) { $this->{$rows}[$id]->{$column} = $value; }
        return 1;
    }
}
final class Navigation_Cache {
    public array $values = array(); public int $writes = 0; public int $reads = 0;
    public function get($key) { $this->reads++; return $this->values[$key] ?? null; }
    public function set($key, $value): void { $this->writes++; $this->values[$key] = $value; }
}
final class Navigation_Materializer {
    public int $calls = 0;
    public function __construct(public string $path) {}
    public function materialize_navigation_version($id, $course): array { $this->calls++; return array('path' => $this->path, 'own' => false, 'bytes' => filesize($this->path)); }
}
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-version-toc-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-course-resource-copy-service.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-epub-extractor.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-item-file-service.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-pdf-outline-extractor.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-version-navigation-service.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-version-toc-rebind.php';
final class WP_REST_Server { const READABLE='GET'; const CREATABLE='POST'; }
final class WP_REST_Response {
    public array $headers=array(); public function __construct(public array $data) {}
    public function header($name,$value):void { $this->headers[$name]=$value; }
}
final class Free_Library_REST_API { public static function instance():self{return new self();} public function get_namespace():string{return 'free-library/v1';} }
function register_rest_route($namespace,$path,$route):void { $GLOBALS['routes'][$path]=$route; }
final class Navigation_Request implements ArrayAccess {
    public function __construct(public array $query=array(),public mixed $json=array(),public mixed $id='1',public ?string $raw=null) {}
    public function get_query_params():array{return $this->query;}
    public function get_json_params():mixed{return $this->json;}
    public function get_body():string{return $this->raw ?? (empty($this->json)?'{}':json_encode($this->json));}
    public function offsetExists(mixed $offset):bool{return 'id'===$offset;}
    public function offsetGet(mixed $offset):mixed{return $this->id;}
    public function offsetSet(mixed $offset,mixed $value):void{}
    public function offsetUnset(mixed $offset):void{}
}
require_once dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-navigation-controller.php';
$checks = 0;
function check($condition, string $message): void { global $checks; $checks++; if (!$condition) throw new RuntimeException($message); }
function code($value, string $expected): bool { return is_wp_error($value) && $expected === $value->get_error_code(); }
/**
 * Verify the outline extractor's raw admission and injected command protocol.
 *
 * @param string $native_path Owned valid native PDF fixture.
 * @return void
 */
function navigation_outline_protocol_contracts( string $native_path ): void {
	$outline_xml       = '<pdf2xml><outline><item page="1">Part</item><outline><item page="2">Child</item></outline><item page="5">End</item></outline></pdf2xml>';
	$outline_calls     = array();
	$outline_path      = 'outline with spaces; $(literal).pdf';
	$outline_runner    = static function ( $arguments ) use ( &$outline_calls, $outline_xml ) {
		$outline_calls[] = $arguments;
		return 'pdfinfo' === $arguments[0] ? "Pages: 5\n" : $outline_xml;
	};
	$outline_extractor = new Free_Library_PDF_Outline_Extractor( $outline_runner );
	$outline_result    = $outline_extractor->extract( $outline_path );
	check(
		'ready' === $outline_result['status'] && 2 === $outline_result['entries'][0]['children'][0]['target']['page'],
		'The injected outline protocol preserves hierarchy and physical pages.'
	);
	check(
		array(
			array( 'pdfinfo', $outline_path ),
			array( 'pdftohtml', '-xml', '-i', '-f', '1', '-l', '1', '-stdout', $outline_path ),
		) === $outline_calls,
		'Outline extraction retains both fixed argv vectors and the literal input path.'
	);
	foreach ( array( null, false, 0, array(), new stdClass(), '', "outline\0.pdf" ) as $invalid_outline_path ) {
		$outline_calls  = array();
		$outline_result = $outline_extractor->extract( $invalid_outline_path );
		check(
			'unavailable' === $outline_result['status'] && array() === $outline_calls,
			'Malformed outline paths fail before either injected command.'
		);
	}
	foreach ( array( null, false, 7, array(), new stdClass(), new WP_Error( 'synthetic' ), "Pages: 5\n" . str_repeat( 'x', Free_Library_PDF_Outline_Extractor::MAX_OUTPUT ) ) as $invalid_outline_result ) {
		$outline_calls            = array();
		$malformed_outline_runner = static function ( $arguments ) use ( &$outline_calls, $invalid_outline_result ) {
			$outline_calls[] = $arguments;
			return $invalid_outline_result;
		};
		$outline_result           = ( new Free_Library_PDF_Outline_Extractor( $malformed_outline_runner ) )->extract( $outline_path );
		check(
			'unavailable' === $outline_result['status'] && 1 === count( $outline_calls ),
			'Malformed or oversized injected results stop before the next outline command.'
		);
	}
	$outline_exception          = new RuntimeException( 'Synthetic outline runner exception.' );
	$throwing_outline_runner    = static function () use ( $outline_exception ) {
		throw $outline_exception;
	};
	$observed_outline_exception = null;
	try {
		( new Free_Library_PDF_Outline_Extractor( $throwing_outline_runner ) )->extract( $outline_path );
	} catch ( RuntimeException $error ) {
		$observed_outline_exception = $error;
	}
	check( $outline_exception === $observed_outline_exception, 'Injected runner exceptions preserve their existing identity and propagation.' );

	foreach ( array( false, 0, '', 7, 'not-a-callback', new stdClass(), array() ) as $invalid_outline_runner ) {
		$outline_result = ( new Free_Library_PDF_Outline_Extractor( $invalid_outline_runner ) )->extract( $native_path );
		check(
			'unavailable' === $outline_result['status'],
			'An unsupported injected runner cannot fall through to native extraction of a valid PDF.'
		);
	}
}
/**
 * Exercise preparation cleanup on the acquiring database object.
 *
 * @return void
 * @throws RuntimeException When an ownership or cleanup assertion fails.
 */
function navigation_preparation_cleanup_contracts(): void {
	$previous_database = $GLOBALS['wpdb'];
	$previous_user     = $GLOBALS['user'];
	$previous_allowed  = $GLOBALS['allowed'];
	$observations      = array();
	$cases             = array( 'materializer_throw', 'runner_throw', 'cleanup_throw', 'database_replaced', 'database_replaced_cleanup_throw' );
	try {
		$GLOBALS['user']    = 4;
		$GLOBALS['allowed'] = true;
		foreach ( $cases as $case ) {
			$owner              = new Navigation_DB();
			$owner->versions[1] = (object) array(
				'id'                => 1,
				'item_id'           => 2,
				'readiness_status'  => 'ready',
				'source_type'       => 'local_file',
				'source_value'      => 'owned-fixture',
				'source_hash'       => str_repeat( 'a', 64 ),
				'is_encrypted'      => 0,
				'file_type'         => 'pdf',
				'original_filename' => 'fixture.pdf',
			);
			$replacement        = clone $owner;
			$GLOBALS['wpdb']    = $owner; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Select only this disposable preparation fixture's database double.
			$path               = tempnam( sys_get_temp_dir(), 'fl-nav-cleanup-' );
			$bytes              = '%PDF-1.4 owned cleanup fixture';
			file_put_contents( $path, $bytes );
			$expected_exception = new RuntimeException( 'Synthetic preparation ' . $case );
			$observed_exception = null;
			$provider           = new class( $path, $case, $replacement, $expected_exception ) {
				/**
				 * Keep the exact owned input and selected dependency fault.
				 *
				 * @param string           $path Owned path.
				 * @param string           $scenario Selected fault.
				 * @param Navigation_DB    $replacement Replacement global database.
				 * @param RuntimeException $exception Exact selected exception.
				 */
				public function __construct( private string $path, private string $scenario, private Navigation_DB $replacement, private RuntimeException $exception ) {}

				/**
				 * Return owned bytes or surface the selected dependency failure.
				 *
				 * @return array{path:string,own:true}
				 * @throws RuntimeException For the selected materializer exception.
				 */
				public function materialize_navigation_version(): array {
					if ( 'materializer_throw' === $this->scenario ) {
						throw $this->exception;
					}
					if ( str_starts_with( $this->scenario, 'database_replaced' ) ) {
						$GLOBALS['wpdb'] = $this->replacement; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a dependency replacing the global double after lock acquisition.
					}
					return array(
						'path' => $this->path,
						'own'  => true,
					);
				}
			};
			$runner             = static function () use ( $case, $expected_exception ) {
				if ( 'runner_throw' === $case ) {
					throw $expected_exception;
				}
				return new WP_Error( 'synthetic_extraction_unavailable' );
			};
			if ( str_ends_with( $case, 'cleanup_throw' ) ) {
				$GLOBALS['navigation_delete_hook'] = static function () use ( $expected_exception ): void {
					throw $expected_exception;
				};
			}
			try {
				( new Free_Library_Version_Navigation_Service( $provider, $runner, new Navigation_Cache() ) )->prepare( 1 );
			} catch ( RuntimeException $error ) {
				$observed_exception = $error;
			} finally {
				unset( $GLOBALS['navigation_delete_hook'] );
				$owner_gets     = array_values( array_filter( $owner->commands, static fn( string $query ): bool => str_contains( $query, 'GET_LOCK' ) ) );
				$owner_releases = array_values( array_filter( $owner->commands, static fn( string $query ): bool => str_contains( $query, 'RELEASE_LOCK' ) ) );
				$other_releases = array_filter( $replacement->commands, static fn( string $query ): bool => str_contains( $query, 'RELEASE_LOCK' ) );
				$remains        = is_file( $path );
				$must_remain    = 'materializer_throw' === $case || str_ends_with( $case, 'cleanup_throw' );
				$expected_lock  = 'fl_nav_' . substr( ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $owner->versions[1] ), 0, 55 );
				$observations[] = array(
					'case'      => $case,
					'lock'      => array( 'SELECT GET_LOCK(' . $expected_lock . ', 2)' ) === $owner_gets
						&& array( 'SELECT RELEASE_LOCK(' . $expected_lock . ')' ) === $owner_releases && array() === $other_releases,
					'exception' => ( 'database_replaced' === $case ? null : $expected_exception ) === $observed_exception,
					'temporary' => $must_remain === $remains && ( ! $remains || hash( 'sha256', $bytes ) === hash_file( 'sha256', $path ) ),
				);
				if ( $remains ) {
					unlink( $path );
				}
			}
		}
	} finally {
		unset( $GLOBALS['navigation_delete_hook'] );
		$GLOBALS['wpdb']    = $previous_database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact fixture bootstrap double after all owned cases.
		$GLOBALS['user']    = $previous_user;
		$GLOBALS['allowed'] = $previous_allowed;
	}
	foreach ( $observations as $observation ) {
		check( $observation['lock'], 'Preparation releases the exact acquired lock on its owner: ' . $observation['case'] );
		check( $observation['exception'], 'Preparation preserves the selected dependency exception: ' . $observation['case'] );
		check( $observation['temporary'], 'Preparation deletes only returned owned temporary bytes, retaining unreturned or failed cleanup bytes: ' . $observation['case'] );
	}
}
/**
 * Verify ownership until the real local materializer finishes reauthorization.
 *
 * @return void
 * @throws RuntimeException When the materialization assertions fail.
 */
function navigation_materialization_cleanup_contracts(): void {
	$previous_database = $GLOBALS['wpdb'];
	$previous_user     = $GLOBALS['user'];
	$previous_allowed  = $GLOBALS['allowed'];
	$directory         = sys_get_temp_dir() . '/fl-navigation-materialize-' . bin2hex( random_bytes( 8 ) );
	$owned_directory   = $directory . '/owned';
	$source_path       = $directory . '/source.pdf';
	$source_bytes      = '%PDF-1.4 private materialization source';
	mkdir( $directory, 0700 );
	mkdir( $owned_directory, 0700 );
	file_put_contents( $source_path, $source_bytes );
	$GLOBALS['navigation_temp_directory'] = $owned_directory;
	try {
		foreach ( array( 'throw', 'deny', 'drift', 'success', 'prepare_throw' ) as $scenario ) {
			$database                          = new Navigation_DB();
			$database->versions[1]             = (object) array(
				'id'                => 1,
				'item_id'           => 2,
				'readiness_status'  => 'ready',
				'source_type'       => 'local_file',
				'source_value'      => 'fixture-source',
				'source_hash'       => str_repeat( 'a', 64 ),
				'is_encrypted'      => 0,
				'file_type'         => 'pdf',
				'original_filename' => 'fixture.pdf',
			);
			$GLOBALS['wpdb']                   = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Select this disposable materialization fixture's database double.
			$GLOBALS['user']                   = 4;
			$GLOBALS['allowed']                = true;
			$expected_exception                = new RuntimeException( 'Synthetic post-materialization authority failure.' );
			$observed_exception                = null;
			$observed_path                     = null;
			$observed_copy                     = false;
			$GLOBALS['navigation_policy_hook'] = static function () use ( $owned_directory, $source_bytes, $scenario, $database, $expected_exception, &$observed_path, &$observed_copy ): void {
				$paths = glob( $owned_directory . '/*' );
				if ( array() === $paths ) {
					return;
				}
				check( is_array( $paths ) && 1 === count( $paths ), 'Only one owned temporary exists at post-materialization authority reproof.' );
				$observed_path = $paths[0];
				$observed_copy = hash( 'sha256', $source_bytes ) === hash_file( 'sha256', $observed_path ) && 0600 === ( fileperms( $observed_path ) & 0777 );
				if ( str_ends_with( $scenario, 'throw' ) ) {
					throw $expected_exception;
				}
				if ( 'deny' === $scenario ) {
					$GLOBALS['allowed'] = false;
				}
			};
			$storage                           = new class( $source_path, $database, 'drift' === $scenario ) {
				/**
				 * Retain the exact owned input fixture.
				 *
				 * @param string        $path Private input PDF.
				 * @param Navigation_DB $database Disposable source row owner.
				 * @param bool          $drift Whether to change identity before the fresh row read.
				 */
				public function __construct( private string $path, private Navigation_DB $database, private bool $drift ) {}

				/**
				 * Return the fixture input without a provider operation.
				 *
				 * @return string
				 */
				public function get_path(): string {
					if ( $this->drift ) {
						$this->database->versions[1]->source_hash = str_repeat( 'b', 64 );
					}
					return $this->path;
				}
			};
			$files                             = new Free_Library_Item_File_Service( null, $storage );
			$result                            = null;
			try {
				$result = 'prepare_throw' === $scenario
					? ( new Free_Library_Version_Navigation_Service( $files, static fn() => new WP_Error( 'unused' ), new Navigation_Cache() ) )->prepare( 1 )
					: $files->materialize_navigation_version( 1 );
			} catch ( RuntimeException $error ) {
				$observed_exception = $error;
			} finally {
				unset( $GLOBALS['navigation_policy_hook'] );
			}
			check( $observed_copy, 'Reproof follows an exact private copy with mode 0600: ' . $scenario );
			check( ( 'success' === $scenario ) === is_file( $observed_path ), 'Only successful materialization transfers temporary ownership to its caller: ' . $scenario );
			if ( str_ends_with( $scenario, 'throw' ) ) {
				check( $expected_exception === $observed_exception && null === $result, 'Materialization preserves the exact post-copy authority exception: ' . $scenario );
			} elseif ( 'success' === $scenario ) {
				check( is_array( $result ) && $result['own'] && $observed_path === $result['path'], 'Successful materialization hands the exact owned path to its caller.' );
				unlink( $result['path'] );
			} else {
				check( null === $observed_exception && code( $result, 'deny' === $scenario ? 'navigation_forbidden' : 'navigation_source_changed' ), 'Returned authority and identity failures preserve their finite code: ' . $scenario );
			}
			if ( 'prepare_throw' === $scenario ) {
				check( 1 === count( array_filter( $database->commands, static fn( string $query ): bool => str_contains( $query, 'RELEASE_LOCK' ) ) ), 'Real materializer exception also reaches the navigation caller lock release.' );
			}
			check( hash( 'sha256', $source_bytes ) === hash_file( 'sha256', $source_path ), 'Materialization cleanup preserves the original fixture bytes: ' . $scenario );
		}
	} finally {
		unset( $GLOBALS['navigation_policy_hook'], $GLOBALS['navigation_temp_directory'] );
		foreach ( glob( $owned_directory . '/*' ) as $leftover ) {
			unlink( $leftover );
		}
		unlink( $source_path );
		rmdir( $owned_directory );
		rmdir( $directory );
		$GLOBALS['wpdb']    = $previous_database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact fixture bootstrap double.
		$GLOBALS['user']    = $previous_user;
		$GLOBALS['allowed'] = $previous_allowed;
	}
}
if ( defined('FREE_LIBRARY_NAVIGATION_FIXTURE_ONLY') && FREE_LIBRARY_NAVIGATION_FIXTURE_ONLY ) return;
$GLOBALS['user'] = 4; $GLOBALS['allowed'] = true; $GLOBALS['working'] = 'allow'; $GLOBALS['policy_calls'] = 0;
$GLOBALS['navigation_can_edit'] = false; $GLOBALS['publication_principals'] = array();
$GLOBALS['policy_principals']   = array();
$GLOBALS['policy_share_tokens'] = array();
$GLOBALS['resource_copy_calls'] = array();
$GLOBALS['resource_copy']       = 'allow';
$wpdb = new Navigation_DB(); $cache = new Navigation_Cache();
$toc = new Free_Library_Version_TOC_Service();
$wpdb->versions[1] = (object) array('id' => 1, 'item_id' => 2, 'readiness_status' => 'ready', 'source_type' => 'local_file', 'source_value' => 'private/object', 'source_hash' => str_repeat('a',64), 'is_encrypted' => 0, 'file_type' => 'pdf', 'original_filename' => 'sample.pdf');
$entries = $toc->canonicalize_entries(array(array('label' => 'Curated', 'target' => array('type' => 'pdf', 'page' => 3))));
function stored($version, $entries, $kind, $slot = 'published'): object { global $toc; $json = wp_json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); return (object) array($slot.'_json' => $json, $slot.'_content_hash' => hash('sha256',$json), $slot.'_source_fingerprint' => $toc->source_fingerprint($version), $slot.'_source_kind' => $kind); }
$wpdb->tocs[1] = stored($wpdb->versions[1], $entries, 'manual');
$path = tempnam(sys_get_temp_dir(), 'fl-nav-'); file_put_contents($path, '%PDF-1.4 fixture');
$materializer = new Navigation_Materializer($path);
$xml = '<?xml version="1.0"?><!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd"><pdf2xml><page number="1"><text>Body must never be TOC</text></page><outline><item page="1">Part</item><outline><item page="2">Child</item></outline><item page="5">End</item></outline></pdf2xml>';
$runner = static fn($args) => 'pdfinfo' === $args[0] ? "Pages: 5\n" : $GLOBALS['xml']; $GLOBALS['xml'] = $xml;
$service = new Free_Library_Version_Navigation_Service($materializer, $runner, $cache);
try {
    $raw_href = 'Text/chapter.xhtml#section';
    $raw_href_url = add_query_arg(array('reader_href'=>$raw_href),'/subsite/library/reader/77');
    parse_str((string)parse_url($raw_href_url,PHP_URL_QUERY),$raw_href_query);
    check('/subsite/library/reader/77?reader_href=Text/chapter.xhtml#section'===$raw_href_url && 'section'===parse_url($raw_href_url,PHP_URL_FRAGMENT) && 'Text/chapter.xhtml'===($raw_href_query['reader_href'] ?? null),'Fixture add_query_arg leaves new values raw so a canonical href fragment becomes the outer URL fragment.');
    $read = $service->read(1); check('ready' === $read['availability'] && 'Curated' === $read['entries'][0]['label'], 'Current published curated TOC wins.');
    check('/subsite/library/reader/1' === $read['reader_path'], 'Reader path includes installation base.');
    $selection = $service->resolve_selection(1, $entries[0]['id'], $read['toc_revision'], $read['source_fingerprint']);
    check('/subsite/library/reader/1?reader_page=3' === $selection['reader_path'], 'Selection uses physical PDF page and canonical ID.');
    check(code($service->resolve_selection(1, $entries[0]['id'], str_repeat('0',64), $read['source_fingerprint']), 'navigation_selection_stale'), 'Stale revision rejects.');
    check(code($service->resolve_selection(1, $entries[0]['id'], $read['toc_revision'], str_repeat('0',64)), 'navigation_selection_stale'), 'Stale fingerprint rejects.');
    check(0 === $cache->writes && 0 === $materializer->calls, 'GET and resolve have no cache writes or materialization.');
    // An empty declared file type falls back to the file-name extension.
    $fallback_saved_type = $wpdb->versions[1]->file_type; $fallback_saved_name = $wpdb->versions[1]->original_filename;
    $wpdb->versions[1]->file_type = ''; $wpdb->versions[1]->original_filename = 'fallback.pdf';
    $wpdb->tocs[1] = stored($wpdb->versions[1],$entries,'manual');
    check('ready' === $service->read(1)['availability'], 'An empty declared type falls back to the .pdf file name.');
    $fallback_epub_entries = $toc->canonicalize_entries(array(array('label'=>'Chapter','target'=>array('type'=>'epub','href'=>'Text/one.xhtml#start'))));
    $wpdb->versions[1]->original_filename = 'fallback.epub';
    $wpdb->tocs[1] = stored($wpdb->versions[1],$fallback_epub_entries,'epub3_nav','draft');
    check('ready' === $service->read(1)['availability'], 'An empty declared type falls back to the .epub file name.');
    $wpdb->versions[1]->file_type = $fallback_saved_type; $wpdb->versions[1]->original_filename = $fallback_saved_name;
    $wpdb->tocs[1] = stored($wpdb->versions[1],$entries,'manual');
    $GLOBALS['allowed'] = false; $reads = $cache->reads;
    check(code($service->read(1), 'navigation_forbidden') && $reads === $cache->reads, 'Admin/owner denial precedes cache access.');
    $GLOBALS['allowed'] = true;
    // An owned item's content policy cannot expose every READY attached draft.
    $wpdb->items[2]=(object)array('id'=>2,'status'=>'publish','author_id'=>4,'lms_mode'=>1,'extra_data'=>wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'owned')));
    $wpdb->versions[5]=clone $wpdb->versions[1];$wpdb->versions[5]->id=5;
    $wpdb->versions[5]->source_metadata=wp_json_encode(array('lms_upload_claim'=>array('course_id'=>9),'share_token'=>'not-authority'));
    $GLOBALS['published_versions']=array(1);$GLOBALS['working']='deny';$GLOBALS['published_calls']=array();$GLOBALS['working_calls']=array();
    $participant=$service->read(1);
    check('ready'===$participant['availability'] && array(9,1,4)===$GLOBALS['published_calls'][0], 'Owned published version requires exact gateway membership and explicit principal.');
	$GLOBALS['user']    = 0;
	$explicit_published = $service->authorize_version( 1, 0, 23 );
	check( ! is_wp_error( $explicit_published ) && array( 9, 1, 23 ) === end( $GLOBALS['published_calls'] ) && 23 === end( $GLOBALS['policy_principals'] ) && '' === end( $GLOBALS['policy_share_tokens'] ), 'Explicit principal authorizes published exact-version policy and gateway checks without an ambient account.' );
	$GLOBALS['published_versions'] = array();
	$GLOBALS['published_missing']  = 'deny';
	check( code( $service->authorize_version( 1, 0, 23 ), 'navigation_forbidden' ) && array( 9, 1, 23 ) === end( $GLOBALS['published_calls'] ), 'Explicit published gateway denial remains denied.' );
	$GLOBALS['published_missing'] = 'unavailable';
	check( code( $service->authorize_version( 1, 0, 23 ), 'navigation_forbidden' ) && array( 9, 1, 23 ) === end( $GLOBALS['published_calls'] ), 'Explicit published gateway unavailability remains denied.' );
	$GLOBALS['published_versions'] = array( 1 );
	$GLOBALS['published_missing']  = 'deny';
	$GLOBALS['user']               = 4;
	$GLOBALS['allowed']            = false;
	$explicit_anonymous            = $service->authorize_version( 1, 0, 0 );
	check( code( $explicit_anonymous, 'navigation_forbidden' ) && array( 9, 1, 0 ) === end( $GLOBALS['published_calls'] ) && 0 === end( $GLOBALS['policy_principals'] ), 'Explicit zero remains anonymous despite a logged-in ambient account.' );
	$GLOBALS['allowed'] = true;
    $before_reads=$cache->reads;
    check(code($service->read(5),'navigation_forbidden') && $before_reads===$cache->reads, 'Participant cannot guess another READY attached draft or read its cache.');
    check(code($service->read(5,9),'navigation_forbidden'), 'Explicit context alone gives participant no working grant.');
    $GLOBALS['working']='allow';$before_working=count($GLOBALS['working_calls']);
    check(code($service->read(5),'navigation_forbidden') && $before_working===count($GLOBALS['working_calls']), 'Administrator capability and private version metadata cannot bypass missing course context.');
    check(code($service->read(5,8),'navigation_forbidden') && $before_working===count($GLOBALS['working_calls']), 'Wrong course never requests an owned working grant.');
    check('needs_preparation'===$service->read(5,9)['availability'] && array(9,5,4)===end($GLOBALS['working_calls']), 'Explicit correct course permits exact manager/translator working authority.');
	$GLOBALS['user']    = 0;
	$explicit_recursive = $service->authorize_version( 5, 9, 33 );
	check( ! is_wp_error( $explicit_recursive ) && array( 9, 5, 33 ) === end( $GLOBALS['published_calls'] ) && array( 9, 5, 33 ) === end( $GLOBALS['working_calls'] ) && 33 === end( $GLOBALS['policy_principals'] ), 'Explicit principal is preserved through the recursive working authorization path.' );
	$GLOBALS['user']    = 4;
    $GLOBALS['allowed']=false;check(code($service->read(5,9),'navigation_forbidden'),'Working allow cannot bypass current item content policy.');$GLOBALS['allowed']=true;
    $GLOBALS['user']=0;check('ready'===$service->read(1)['availability'],'Anonymous public reader can read an exact published snapshot.');
    check(code($service->read(5,9),'navigation_forbidden'),'Anonymous public reader cannot receive a working grant.');$GLOBALS['user']=4;
    $GLOBALS['published_versions']=array();$GLOBALS['published_missing']='unavailable';$GLOBALS['working']='unavailable';
    check(code($service->read(1),'navigation_forbidden') && code($service->read(5,9),'navigation_forbidden'), 'Unavailable published and working adapters fail closed.');
    foreach(array(array('course_id'=>8),array('library_version_id'=>77),array('contract_version'=>2),array('source'=>'none')) as $bad) {
        $GLOBALS['published_versions']=array(1);$GLOBALS['published_override']=$bad;
        check(code($service->read(1),'navigation_forbidden'),'Malformed published authority identity/provenance/version never grants access.');
        $GLOBALS['working']='allow';$GLOBALS['working_override']=$bad;
        check(code($service->read(5,9),'navigation_forbidden'),'Malformed working authority identity/provenance/version never grants access.');
    }
    $GLOBALS['published_override']=array();$GLOBALS['working_override']=array();$GLOBALS['published_throw']=true;$GLOBALS['working_throw']=true;
    check(code($service->read(1),'navigation_forbidden') && code($service->read(5,9),'navigation_working_authority_unavailable'),'Throwing adapters fail closed.');
    $GLOBALS['published_throw']=false;$GLOBALS['working_throw']=false;$GLOBALS['working']='allow';$GLOBALS['published_versions']=array();
    $GLOBALS['published_versions']=array(1);$GLOBALS['working']='deny';$GLOBALS['preview']='deny';$GLOBALS['preview_calls']=array();
    $wpdb->items[2]->status='draft';$published_before=count($GLOBALS['published_calls']);
    check(code($service->read(1),'navigation_forbidden') && $published_before===count($GLOBALS['published_calls']), 'Owned draft item cannot use a published snapshot grant.');
    check(code($service->read(1,9),'navigation_forbidden'), 'Owned draft requires actual working or named preview authority.');
    $GLOBALS['working']='allow';check('ready'===$service->read(1,9)['availability'],'Owned draft with matching course and exact working manager grant is readable.');
    foreach(array('pending','trash') as $item_status) {$wpdb->items[2]->status=$item_status;check(code($service->read(1,9),'navigation_forbidden'),'Other owned item statuses reject even published/working allows.');}
    $wpdb->items[2]->status='draft';$GLOBALS['working']='deny';$GLOBALS['preview']='allow';
    check('ready'===$service->read(1,9)['availability'] && array(9,1,4)===end($GLOBALS['preview_calls']),'Named draft preview allows only exact current principal/course/version after normal deny.');
    check(code((new Free_Library_Item_File_Service())->materialize_navigation_version(5),'navigation_forbidden'),'Direct materializer cannot unlock an owned draft without explicit course.');
    $preview_before=count($GLOBALS['preview_calls']);
    check(code($service->read(1,8),'navigation_forbidden') && $preview_before===count($GLOBALS['preview_calls']),'Unrelated course cannot invoke named preview.');
    $GLOBALS['working']='unavailable';
    check(code($service->read(1,9),'navigation_forbidden') && $preview_before===count($GLOBALS['preview_calls']),'Normal unavailable authority never becomes a preview bypass.');
    $GLOBALS['working']='deny';$GLOBALS['working_override']=array('contract_version'=>2);
    check(code($service->read(1,9),'navigation_forbidden') && $preview_before===count($GLOBALS['preview_calls']),'Malformed normal denial cannot reach named preview.');$GLOBALS['working_override']=array();
    foreach(array(array('reason'=>'manager_allowed'),array('course_id'=>8),array('library_version_id'=>77),array('contract_version'=>2),array('source'=>'none'),array('decision'=>'unavailable')) as $bad) {$GLOBALS['preview_override']=$bad;check(code($service->read(1,9),'navigation_forbidden'),'Preview must be exact gateway allow with preview_allowed reason.');}
    $GLOBALS['preview_override']=array();$GLOBALS['preview']='deny';check(code($service->read(1,9),'navigation_forbidden'),'Unrelated principal denied by named preview remains denied.');
    $GLOBALS['preview']='allow';$wpdb->items[2]->status='publish';$GLOBALS['published_versions']=array();
    check('needs_preparation'===$service->read(5,9)['availability'],'Named working preview also supports a working version attached to a published item.');
    $GLOBALS['preview']='deny';$GLOBALS['working']='allow';
    $GLOBALS['published_versions']=array();$GLOBALS['working']='allow';
    $working_nav=$service->read(1,9);$working_selected=$service->resolve_selection(1,$working_nav['entries'][0]['id'],$working_nav['toc_revision'],$working_nav['source_fingerprint'],9);
    parse_str((string)parse_url($working_selected['reader_path'],PHP_URL_QUERY),$working_query);
    check(1===substr_count($working_selected['reader_path'],'?') && '9'===$working_query['lms_course_id'] && 'working_draft'===$working_query['view'] && '3'===$working_query['reader_page'],'Working PDF navigation appends page without losing explicit metadata context.');
    $approved_working=$service->approved_selection_path($working_selected,9);check($approved_working['reader_path']===$working_selected['reader_path'],'Approved working path retains its explicit context.');
    $GLOBALS['published_versions']=array(1);check('/subsite/library/reader/1'===$service->read(1,9)['reader_path'],'A fresh published allow clears prior request-local working context.');
    $wpdb->items[2]->extra_data=wp_json_encode(array('lms_course_id'=>9));
    check(code($service->read(1,9),'navigation_forbidden'),'Ambiguous LMS item cannot use published or working grants.');
    $wpdb->items[2]->extra_data=wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'linked'));
    check('ready'===$service->read(1)['availability'],'Explicit linked items retain ordinary Library content authority.');
    $wpdb->items[2]=(object)array('id'=>2,'status'=>'draft','author_id'=>4);
    $GLOBALS['allowed']=true;$GLOBALS['navigation_can_edit']=false;$GLOBALS['publication_principals']=array();
    check(code($service->read(1),'navigation_forbidden') && 4===end($GLOBALS['publication_principals']),'Unpublished standalone item is refused for a member even when content policy allows.');
    $GLOBALS['navigation_can_edit']=true;
    check('ready'===$service->read(1)['availability'],'Unpublished standalone item is allowed for an editor.');
    $wpdb->items[2]->extra_data=wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'linked'));
    $GLOBALS['navigation_can_edit']=false;
    check(code($service->read(1),'navigation_forbidden'),'Unpublished linked item is refused for a member.');
    $GLOBALS['navigation_can_edit']=true;
    check('ready'===$service->read(1)['availability'],'Unpublished linked item is allowed for an editor.');
    $GLOBALS['navigation_can_edit']=false;
    unset($wpdb->items[2]);$GLOBALS['published_missing']='deny';
    $wpdb->tocs[1]->published_content_hash = str_repeat('0',64);
    check('needs_preparation' === $service->read(1)['availability'], 'Corrupt published hash is not advertised.');
    $wpdb->tocs = array();
    check('needs_preparation' === $service->read(1)['availability'], 'Unprepared PDF is explicit.');
    $prepared = $service->prepare(1);
    check('ready' === $prepared['availability'] && 'pdf_outline' === $prepared['source_kind'], 'Native PDF outline preparation succeeds.');
    check(2 === count($prepared['entries']) && 2 === $prepared['entries'][0]['children'][0]['target']['page'], 'Poppler sibling outline hierarchy belongs to prior item.');
    check(1 === $materializer->calls && 1 === $cache->writes, 'Preparation materializes and caches once.');
    $service->prepare(1); check(1 === $materializer->calls, 'Prepared reads avoid repeat provider I/O.');
    $GLOBALS['allowed'] = false; check(code($service->read(1),'navigation_forbidden'), 'Cached labels cannot bypass fresh policy.'); $GLOBALS['allowed'] = true;
    $wpdb->versions[2] = clone $wpdb->versions[1]; $wpdb->versions[2]->id = 2; $wpdb->versions[2]->item_id = 0; $wpdb->versions[2]->source_metadata = wp_json_encode(array('lms_upload_claim' => array('course_id' => 9)));
    check(code($service->read(2), 'navigation_working_authority_unavailable'), 'Working rows require explicit course.');
    check('needs_preparation' === $service->read(2,9)['availability'], 'Exact working gateway/claim allow succeeds.');
	$GLOBALS['user']  = 0;
	$explicit_working = $service->authorize_working_version( 2, 9, 29 );
	check( ! is_wp_error( $explicit_working ) && array( 9, 2, 29 ) === end( $GLOBALS['working_calls'] ), 'Explicit principal reaches the working gateway when ambient identity is anonymous.' );
	$GLOBALS['user'] = 4;
	$working_before  = count( $GLOBALS['working_calls'] );
	check( code( $service->authorize_working_version( 2, 9, 0 ), 'navigation_authentication_required' ) && count( $GLOBALS['working_calls'] ) === $working_before, 'Explicit zero cannot inherit a logged-in ambient identity for working reads.' );
	$GLOBALS['user']    = 0;
	$GLOBALS['working'] = 'deny';
	check( code( $service->authorize_working_version( 2, 9, 29 ), 'navigation_forbidden' ) && array( 9, 2, 29 ) === end( $GLOBALS['working_calls'] ), 'Explicit working denial remains denied.' );
	$GLOBALS['working'] = 'unavailable';
	check( code( $service->authorize_working_version( 2, 9, 29 ), 'navigation_forbidden' ) && array( 9, 2, 29 ) === end( $GLOBALS['working_calls'] ), 'Explicit working unavailability remains denied.' );
	$GLOBALS['working'] = 'allow';
	$GLOBALS['user']    = 4;
    $GLOBALS['working'] = 'unavailable'; check(code($service->read(2,9),'navigation_forbidden'), 'Unavailable working adapter has no admin bypass.'); $GLOBALS['working'] = 'allow';
    check(code($service->read(2,8),'navigation_working_authority_unavailable'), 'Working claim course mismatch rejects.');
	$copy_source                      = clone $wpdb->versions[2];
	$copy_source->id                  = 99;
	$copy_source->author_id           = 4;
	$copy_source->source_version_id   = 50;
	$copy_source->version_role        = 'main';
	$copy_source->provider_managed    = 0;
	$copy_claim_identity              = clone $copy_source;
	$copy_claim_identity->id          = 50;
	$copy_claim                       = array(
		'contract_version'   => 1,
		'course_id'          => 9,
		'resource_id'        => 90,
		'source_item_id'     => 3,
		'source_version_id'  => 50,
		'actor_id'           => 4,
		'source_fingerprint' => $toc->source_fingerprint( $copy_claim_identity ),
	);
	$copy_source->source_metadata     = wp_json_encode( array( 'lms_resource_copy_claim' => $copy_claim ) );
	$wpdb->versions[99]               = $copy_source;
	$copy_delivery                    = clone $copy_source;
	$copy_delivery->id                = 6;
	$copy_delivery->item_id           = 3;
	$copy_delivery->source_version_id = 99;
	$wpdb->versions[6]                = $copy_delivery;
	$wpdb->items[3]                   = (object) array(
		'id'         => 3,
		'status'     => 'publish',
		'author_id'  => 4,
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'attachment',
				'lms_entity_id'   => 90,
			)
		),
	);
	$GLOBALS['user']                  = 0;
	$GLOBALS['resource_copy_calls']   = array();
	$private_copy                     = $service->authorize_working_version( 6, 9, 31 );
	check( ! is_wp_error( $private_copy ) && array( array( 9, 90, 99, 31 ) ) === $GLOBALS['resource_copy_calls'] && 0 === $GLOBALS['user'], 'Private-copy authorization forwards the explicit principal and preserves the ambient-user snapshot.' );
	$GLOBALS['resource_copy'] = 'deny';
	check( code( $service->authorize_working_version( 6, 9, 31 ), 'navigation_forbidden' ), 'Private-copy gateway denial remains denied for an explicit principal.' );
	$GLOBALS['resource_copy'] = 'unavailable';
	check( code( $service->authorize_working_version( 6, 9, 31 ), 'navigation_forbidden' ), 'Private-copy gateway unavailability remains denied for an explicit principal.' );
	$GLOBALS['resource_copy'] = 'allow';
	$GLOBALS['user']          = 4;
	unset( $wpdb->versions[6], $wpdb->versions[99], $wpdb->items[3] );
    $wpdb->versions[3] = clone $wpdb->versions[1]; $wpdb->versions[3]->id = 3; $wpdb->versions[3]->source_version_id = 1;
    $old = $service->resolve_selection(1,$prepared['entries'][0]['id'],$prepared['toc_revision'],$prepared['source_fingerprint']);
    $rebound = $service->rebind_selection($old,3);
    check(3 === $rebound['version_id'] && $old['target'] === $rebound['target'] && $old['source_fingerprint'] !== $rebound['source_fingerprint'], 'Exact lineage retains target with new identity.');
    $wpdb->versions[3]->source_value = 'different'; check(code($service->rebind_selection($old,3),'navigation_selection_stale'), 'Different bytes lineage rejects.'); $wpdb->versions[3]->source_value = 'private/object';
	// A rename or a move keeps a chosen start: the version remembers the fingerprints it had.
	$change = static function ( int $id, array $changes ) use ( $wpdb ): void {
		if ( isset( $wpdb->tocs[ $id ] ) && ! isset( $wpdb->tocs[ $id ]->version_id ) ) {
			$wpdb->tocs[ $id ]->version_id = $id;
		}
		$result = Free_Library_Version_TOC_Rebind::locked( clone $wpdb->versions[ $id ], $changes );
		check( ! is_wp_error( $result ), 'The change is noted.' );
		foreach ( $changes as $column => $value ) {
			$wpdb->versions[ $id ]->{$column} = $value;
		}
	};
	$copies        = static fn( array $rows ) => array_map( static fn( $row ) => clone $row, $rows );
	$kept          = array( clone $wpdb->versions[1], clone $wpdb->versions[3], $copies( $wpdb->tocs ) );
	$wpdb->tocs[1] = stored( $wpdb->versions[1], $prepared['entries'], 'manual' );
	$stored_read   = $service->read( 1 );
	$chosen        = $service->resolve_selection( 1, $stored_read['entries'][0]['id'], $stored_read['toc_revision'], $stored_read['source_fingerprint'] );
	$other         = array_merge( $chosen, array( 'version_id' => 3 ) );
	$three    = static fn( array $start ) => array(
		$service->resolve_selection( 1, $start['toc_entry_id'], $start['toc_revision'], $start['source_fingerprint'] ),
		$service->rebind_selection( $start, 3 ),
		$service->approved_selection_path( $start ),
	);
	$all_work = static function ( array $start, string $when ) use ( $three, $service ): void {
		list( $resolved, $rebound, $approved ) = $three( $start );
		// As the courses compare it when they resolve a start again: every field as sent.
		$sent = array_intersect_key( $start, array_flip( array( 'version_id', 'toc_entry_id', 'toc_revision', 'source_fingerprint' ) ) );
		check( ! is_wp_error( $resolved ) && array_intersect_key( $resolved, $sent ) == $sent, "Resolved {$when}." );
		check( ! is_wp_error( $rebound ) && 3 === $rebound['version_id'], "Rebound {$when}." );
		check( ! is_wp_error( $approved ) && false === $approved['review_required'], "Approved without review {$when}." );
	};
	foreach ( array( 'after a move' => 'bucket://2026/12/moved.pdf', 'after a second move' => 'protected-local://2026/12/back.pdf' ) as $when => $value ) {
		$change( 1, array( 'source_value' => $value ) );
		$wpdb->versions[3]->source_value = $value;
		$wpdb->tocs[3]                   = stored( $wpdb->versions[3], $prepared['entries'], 'manual' );
		$all_work( $chosen, $when );
	}
	$change( 1, array( 'original_filename' => 'renamed.pdf' ) );
	$wpdb->versions[3]->original_filename = 'renamed.pdf';
	$wpdb->tocs[3]                        = stored( $wpdb->versions[3], $prepared['entries'], 'manual' );
	$all_work( $chosen, 'after a rename' );
	check( is_wp_error( $service->approved_selection_path( $other ) ), 'A start of another version is not translated.' );
	$good = $wpdb->versions[1]->source_metadata;
	foreach ( array( '{broken', '"text"', '{"former_fingerprints":"mine"}' ) as $odd ) {
		$wpdb->versions[1]->source_metadata = $odd;
		check( is_wp_error( $service->approved_selection_path( $chosen ) ), 'Metadata of another shape translates nothing.' );
		$before = $wpdb->versions[1]->source_value;
		$change( 1, array( 'source_value' => $before . 'x' ) );
		check( $odd === $wpdb->versions[1]->source_metadata, 'And is left alone.' );
		$wpdb->versions[1]->source_value = $before;
	}
	$wpdb->versions[1]->source_metadata = $good;
	// A replaced file is another document, also when it is moved afterwards.
	$wpdb->versions[1]->source_value = 'protected-local://2026/12/another.pdf';
	check( is_wp_error( $service->approved_selection_path( $chosen ) ), 'Stale after a replacement.' );
	$change( 1, array( 'source_value' => 'bucket://2026/12/another.pdf' ) );
	check( is_wp_error( $service->approved_selection_path( $chosen ) ), 'Stale when the replacement moves.' );
	for ( $moves = 0; $moves < 14; $moves++ ) {
		$change( 1, array( 'source_value' => "bucket://2026/12/{$moves}.pdf" ) );
	}
	$memory = json_decode( $wpdb->versions[1]->source_metadata, true )['former_fingerprints'];
	check( 10 === count( $memory['was'] ) && $toc->source_fingerprint( $wpdb->versions[1] ) === $memory['now'], 'The ten newest are kept.' );
	list( $wpdb->versions[1], $wpdb->versions[3], $wpdb->tocs ) = $kept;

	// An outline read out of the file is cached under the fingerprint, and goes along.
	$kept           = array( clone $wpdb->versions[1], clone $wpdb->versions[3], $copies( $wpdb->tocs ) );
	$plain          = new Free_Library_Version_Navigation_Service( $materializer, $runner );
	$wpdb->tocs     = array();
	$extracted      = $plain->prepare( 1 );
	$from_outline   = $plain->resolve_selection( 1, $extracted['entries'][0]['id'], $extracted['toc_revision'], $extracted['source_fingerprint'] );
	$old_key        = $toc->navigation_cache_key( $wpdb->versions[1] );
	check( 'ready' === $extracted['availability'] && isset( $GLOBALS['navigation_options'][ $old_key ] ), 'An extracted outline is cached.' );
	$change( 1, array( 'source_value' => 'bucket://2026/12/outline.pdf' ) );
	check( 'ready' === $plain->read( 1 )['availability'] && isset( $GLOBALS['navigation_options'][ $old_key ] ), 'It is there for the new name, and left under the old.' );
	$after_move = $plain->approved_selection_path( $from_outline );
	check( ! is_wp_error( $after_move ) && false === $after_move['review_required'], 'A start chosen from it holds.' );
	$taken = $toc->navigation_cache_key( (object) array_merge( (array) $wpdb->versions[1], array( 'source_value' => 'bucket://2026/12/taken.pdf' ) ) );
	$GLOBALS['navigation_options'][ $taken ] = 'somebody';
	$change( 1, array( 'source_value' => 'bucket://2026/12/taken.pdf' ) );
	check( 'somebody' === $GLOBALS['navigation_options'][ $taken ], 'What stands under a name is not written over.' );
	$GLOBALS['navigation_options'] = array();
	list( $wpdb->versions[1], $wpdb->versions[3], $wpdb->tocs ) = $kept;

	$approved = $service->approved_selection_path( $old );
	check(
		false === $approved['review_required'] && $old['reader_path'] === $approved['reader_path'],
		'An unchanged TOC retains its approved path without review.'
	);
	$wpdb->tocs[1] = stored( $wpdb->versions[1], $entries, 'manual' );
	$removed       = $service->approved_selection_path( $old );
	check(
		code( $removed, 'navigation_selection_stale' ) && 409 === $removed->get_error_data()['status'],
		'A removed selected entry returns a stale-selection conflict.'
	);
	check(
		! array_key_exists( 'reader_path', $removed->get_error_data() ),
		'A removed selected entry exposes no reader link.'
	);
	$retargeted_entries                      = $prepared['entries'];
	$retargeted_entries[0]['target']['page'] = 4;
	$wpdb->tocs[1]                           = stored( $wpdb->versions[1], $retargeted_entries, 'manual' );
	$retargeted                              = $service->approved_selection_path( $old );
	check(
		code( $retargeted, 'navigation_selection_stale' ) && 409 === $retargeted->get_error_data()['status'],
		'A retained entry ID with a different target returns a stale-selection conflict.'
	);
	check(
		! array_key_exists( 'reader_path', $retargeted->get_error_data() ),
		'A retargeted selected entry exposes neither its old nor new reader link.'
	);
	$wpdb->tocs[1] = stored( $wpdb->versions[1], $prepared['entries'], 'manual' );
	$retained      = $service->approved_selection_path( $old );
	check(
		$retained['review_required'] && $old['reader_path'] === $retained['reader_path'] && $old['label'] === $retained['label'],
		'An identical selected target survives a TOC revision with review indicated.'
	);
	$relabeled_entries             = $prepared['entries'];
	$relabeled_entries[0]['label'] = 'Revised heading';
	$wpdb->tocs[1]                 = stored( $wpdb->versions[1], $relabeled_entries, 'manual' );
	$relabeled                     = $service->approved_selection_path( $old );
	check(
		$relabeled['review_required'] && $old['reader_path'] === $relabeled['reader_path'] && $old['label'] === $relabeled['label'],
		'A relabeled entry with an identical target retains the reviewed label and path with review indicated.'
	);
    $wpdb->versions[1]->source_hash = str_repeat('b',64); check(code($service->approved_selection_path($old),'navigation_selection_stale'), 'Changed source revokes approved path.'); $wpdb->versions[1]->source_hash = str_repeat('a',64);
	$GLOBALS['allowed'] = false;
	check(
		code( $service->approved_selection_path( $old ), 'navigation_forbidden' ),
		'Retained targets still require fresh content authority.'
	);
	$GLOBALS['allowed'] = true;

    $wpdb->tocs = array(); $cache->values = array(); $GLOBALS['xml'] = '<pdf2xml><page><text>No outline</text></page></pdf2xml>';
    check('empty' === $service->prepare(1)['availability'], 'Absent outline is empty and body is not treated as TOC.');
    $cache->values = array(); $GLOBALS['xml'] = '<pdf2xml><outline><item page="6">Out of range</item></outline></pdf2xml>';
    check('unavailable' === $service->prepare(1)['availability'], 'Pages above physical page count reject.');
    $GLOBALS['xml'] = '<!DOCTYPE pdf2xml [<!ENTITY x SYSTEM "file:///etc/passwd">]><pdf2xml><outline><item page="1">&x;</item></outline></pdf2xml>';
    check('unavailable' === $service->prepare(1)['availability'], 'DTD entities never expand.');
    $GLOBALS['xml'] = '<pdf2xml><outline><item'; check('unavailable' === $service->prepare(1)['availability'], 'Malformed XML is unavailable.');
    $wpdb->lock = false; check(code($service->prepare(1),'navigation_preparation_busy'), 'Lock contention fails without materializing.'); $wpdb->lock = true;
    $GLOBALS['user'] = 0; check(code($service->prepare(1),'navigation_authentication_required'), 'Prepare requires authentication.'); $GLOBALS['user'] = 4;
    $wpdb->versions[1]->readiness_status = 'trashed'; check(code($service->read(1),'navigation_version_unready'), 'Nonready version rejects before cached data.'); $wpdb->versions[1]->readiness_status = 'ready';
    $wpdb->versions[4] = clone $wpdb->versions[1]; $wpdb->versions[4]->id = 4; $wpdb->versions[4]->file_type = 'epub'; $wpdb->versions[4]->original_filename = 'book.epub';
    $epub_entries = $toc->canonicalize_entries(array(array('label'=>'Chapter','target'=>array('type'=>'epub','href'=>'Text/one.xhtml#start'))));
    $wpdb->tocs[4] = stored($wpdb->versions[4],$epub_entries,'epub3_nav','draft');
    $epub_read = $service->read(4); check('ready' === $epub_read['availability'], 'Current hashed automatic EPUB draft is reused.');
    $epub_href = 'Text/one.xhtml#start';
    $public_epub_base = '/subsite/library/reader/4';
    $epub_selection = $service->resolve_selection(4,$epub_entries[0]['id'],$epub_read['toc_revision'],$epub_read['source_fingerprint']);
    parse_str((string)parse_url($epub_selection['reader_path'],PHP_URL_QUERY),$epub_selection_query);
    check($public_epub_base.'?reader_href='.rawurlencode($epub_href)===$epub_selection['reader_path'] && $public_epub_base===parse_url($epub_selection['reader_path'],PHP_URL_PATH) && null===parse_url($epub_selection['reader_path'],PHP_URL_FRAGMENT) && array('reader_href'=>$epub_href)===$epub_selection_query,'Public EPUB selection returns the exact reader base and keeps its canonical href fragment in the query.');
    $approved_epub_selection = $service->approved_selection_path($epub_selection);
    parse_str((string)parse_url($approved_epub_selection['reader_path'],PHP_URL_QUERY),$approved_epub_query);
    check($public_epub_base.'?reader_href='.rawurlencode($epub_href)===$approved_epub_selection['reader_path'] && $public_epub_base===parse_url($approved_epub_selection['reader_path'],PHP_URL_PATH) && null===parse_url($approved_epub_selection['reader_path'],PHP_URL_FRAGMENT) && array('reader_href'=>$epub_href)===$approved_epub_query,'Approved public EPUB selection preserves the exact base and canonical href fragment.');
    $wpdb->versions[6]=clone $wpdb->versions[4];$wpdb->versions[6]->id=6;$wpdb->versions[6]->item_id=0;$wpdb->versions[6]->source_metadata=wp_json_encode(array('lms_upload_claim'=>array('course_id'=>9)));
    $wpdb->tocs[6]=stored($wpdb->versions[6],$epub_entries,'epub3_nav','draft');$working_epub=$service->read(6,9);$working_epub_selection=$service->resolve_selection(6,$working_epub['entries'][0]['id'],$working_epub['toc_revision'],$working_epub['source_fingerprint'],9);
    parse_str((string)parse_url($working_epub_selection['reader_path'],PHP_URL_QUERY),$working_epub_query);
    $working_epub_base = '/subsite/library/reader/6';
    check($working_epub_base.'?lms_course_id=9&view=working_draft&reader_href='.rawurlencode($epub_href)===$working_epub_selection['reader_path'] && $working_epub_base===parse_url($working_epub_selection['reader_path'],PHP_URL_PATH) && null===parse_url($working_epub_selection['reader_path'],PHP_URL_FRAGMENT) && array('lms_course_id'=>'9','view'=>'working_draft','reader_href'=>$epub_href)===$working_epub_query,'Working EPUB selection preserves the exact base, context, and canonical href fragment.');
    $approved_working_epub = $service->approved_selection_path($working_epub_selection,9);
    parse_str((string)parse_url($approved_working_epub['reader_path'],PHP_URL_QUERY),$approved_working_epub_query);
    check($working_epub_base.'?lms_course_id=9&view=working_draft&reader_href='.rawurlencode($epub_href)===$approved_working_epub['reader_path'] && $working_epub_base===parse_url($approved_working_epub['reader_path'],PHP_URL_PATH) && null===parse_url($approved_working_epub['reader_path'],PHP_URL_FRAGMENT) && array('lms_course_id'=>'9','view'=>'working_draft','reader_href'=>$epub_href)===$approved_working_epub_query,'Approved working EPUB selection preserves the exact base, context, and canonical href fragment.');
    $wpdb->tocs[4]->draft_source_kind = 'manual'; check('needs_preparation' === $service->read(4)['availability'], 'Human draft is never reused.');
    $wpdb->tocs[4] = stored($wpdb->versions[4],$epub_entries,'epub2_ncx','draft'); $wpdb->tocs[4]->draft_source_fingerprint = str_repeat('0',64); check('needs_preparation' === $service->read(4)['availability'], 'Stale automatic draft rejects.');
    $unsafe = $epub_selection; $unsafe['target']['href'] = 'https://evil.invalid/'; check(code($service->approved_selection_path($unsafe),'navigation_selection_stale'), 'Approved EPUB href still undergoes local-target validation.');
	$uncurated_toc = $wpdb->tocs[4];
	unset( $wpdb->tocs[4] );
	try {
		$raw_cache   = new Navigation_Cache();
		$raw_service = new Free_Library_Version_Navigation_Service( null, null, $raw_cache );
		$raw_key     = 'free_library_navigation_' . $toc->source_fingerprint( $wpdb->versions[4] );
		foreach ( array(
			array( 'entries' => array() ),
			array(
				'entries'     => array(),
				'source_kind' => null,
			),
		) as $invalid_cached_payload ) {
			$raw_cache->values[ $raw_key ] = $invalid_cached_payload;
			$raw_read                      = $raw_service->read( 4 );
			check( 'needs_preparation' === $raw_read['availability'] && '' === $raw_read['source_kind'], 'Missing or null cached EPUB provenance cannot advertise derived navigation.' );
		}
		$raw_cache->values[ $raw_key ] = array(
			'entries'     => array(),
			'source_kind' => '',
		);
		$raw_read                      = $raw_service->read( 4 );
		check( 'empty' === $raw_read['availability'] && '' === $raw_read['source_kind'], 'Explicit empty EPUB provenance retains its admitted empty-navigation behavior.' );
	} finally {
		$wpdb->tocs[4] = $uncurated_toc;
	}
    // Real existing materializer uses policy itself; no arbitrary public path flags.
    $GLOBALS['allowed'] = false; $files = new Free_Library_Item_File_Service(); check(code($files->materialize_navigation_version(1),'navigation_forbidden'), 'Direct materializer independently enforces policy.'); $GLOBALS['allowed'] = true;
    // Actual existing EPUB extractor, including safe package href retention.
    $epub_path = tempnam(sys_get_temp_dir(), 'fl-nav-epub-');
    $zip = new ZipArchive(); $zip->open($epub_path,ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $zip->addFromString('mimetype','application/epub+zip');
    $zip->addFromString('META-INF/container.xml','<container xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/package.opf"/></rootfiles></container>');
    $zip->addFromString('OEBPS/package.opf','<package xmlns="http://www.idpf.org/2007/opf" version="3.0"><metadata/><manifest><item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/><item id="chapter" href="Text/one.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="chapter"/></spine></package>');
    $zip->addFromString('OEBPS/nav.xhtml','<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="toc"><ol><li><a href="Text/one.xhtml?view=1#start">One</a></li></ol></nav></body></html>');
    $zip->addFromString('OEBPS/Text/one.xhtml','<html/>'); $zip->close();
    unset($wpdb->tocs[4]);
    $epub_materializer = new Navigation_Materializer($epub_path);
    $epub_service = new Free_Library_Version_Navigation_Service($epub_materializer,null,new Navigation_Cache());
    $epub_prepared = $epub_service->prepare(4);
    check('ready' === $epub_prepared['availability'] && 'epub3_nav' === $epub_prepared['source_kind'] && 'Text/one.xhtml?view=1#start' === $epub_prepared['entries'][0]['target']['href'], 'Real EPUB extractor prepares local canonical navigation with query and fragment.');
    $zip->open($epub_path); $zip->addFromString('OEBPS/nav.xhtml','<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops"><body><nav epub:type="toc"><ol><li><a href="https://evil.invalid/">Unsafe</a></li></ol></nav></body></html>');$zip->close();
    $unsafe_service = new Free_Library_Version_Navigation_Service($epub_materializer,null,new Navigation_Cache());
    check('unavailable' === $unsafe_service->prepare(4)['availability'], 'Unsafe native EPUB navigation is never advertised as ready.'); unlink($epub_path);
    $no_process = new Free_Library_Version_Navigation_Service($materializer,static fn($args)=>new WP_Error('missing'),new Navigation_Cache());
    check('unavailable' === $no_process->prepare(1)['availability'], 'Missing process dependency produces explicit unavailable state.');
    $controller = new Free_Library_REST_Navigation_Controller(); $controller->register_routes();
    check(3 === count($GLOBALS['routes']) && 'POST' === $GLOBALS['routes']['/navigation/versions/(?P<id>[\d]+)/resolve'][0]['methods'], 'REST registers exact bounded navigation routes.');
    check(code($controller->prepare(new Navigation_Request(array(),array('raw_path'=>'/private'))),'navigation_request_invalid'), 'REST rejects unknown body fields.');
    check(code($controller->prepare(new Navigation_Request(array(),array('course_id'=>9.0))),'navigation_request_invalid'), 'REST rejects noninteger JSON course.');
    check(code($controller->prepare(new Navigation_Request(array(),array('course_id'=>'9'))),'navigation_request_invalid'), 'REST rejects numeric-string JSON course.');
    check(code($controller->prepare(new Navigation_Request(array(),array(), '1','[]')),'navigation_request_invalid'), 'REST requires an object body.');
    check(code($controller->read(new Navigation_Request(array('course_id'=>'0'))),'navigation_request_invalid'), 'REST rejects explicit nonpositive query course.');
    check(code($controller->read(new Navigation_Request(array(),array(),'999999999999999999999999')),'navigation_request_invalid'), 'REST rejects overflowing route integers.');
    check(code($controller->resolve(new Navigation_Request(array(),array('toc_entry_id'=>'bad','toc_revision'=>str_repeat('0',64),'source_fingerprint'=>str_repeat('0',64)))),'navigation_request_invalid'), 'REST resolves only canonical IDs.');
    $GLOBALS['user']=0; check(code($controller->resolve(new Navigation_Request()),'navigation_authentication_required'),'Direct resolve callback repeats authentication.'); $GLOBALS['user']=4;
    $rest_read=$controller->read(new Navigation_Request()); check($rest_read instanceof WP_REST_Response && 'private, no-store' === $rest_read->headers['Cache-Control'],'REST labels prohibit shared caching.');
    $owned_path = tempnam(sys_get_temp_dir(),'fl-nav-owned-'); file_put_contents($owned_path,'%PDF-1.4 owned');
    $owned = new class($owned_path) { public function __construct(private string $path){} public function materialize_navigation_version($id,$course):array{return array('path'=>$this->path,'own'=>true);} };
    (new Free_Library_Version_Navigation_Service($owned,static fn($args)=>new WP_Error('missing'),new Navigation_Cache()))->prepare(1);
    check(!file_exists($owned_path),'Owned plaintext temporary bytes are cleaned on extraction failure.');
	navigation_preparation_cleanup_contracts();
	navigation_materialization_cleanup_contracts();
    $storage = new class($path) {public function __construct(private string $path){} public function get_path($value):string{return $this->path;}};
    $materialized = (new Free_Library_Item_File_Service(null,$storage))->materialize_navigation_version(1);
    check(is_array($materialized) && $materialized['own'] && is_file($materialized['path']) && hash_file('sha256',$path)===$materialized['sha256'],'Real bounded materializer returns independently authorized owned bytes.'); unlink($materialized['path']);
    // A genuine local PDF and the real fixed-argument supervised Poppler path.
    /**
     * Whether the extractor's own search would find an executable Poppler pair.
     *
     * Poppler is an optional dependency (README), so a CI runner may not have
     * it. This mirrors Free_Library_PDF_Outline_Extractor::resolve_tools(): the
     * configured pdftoppm directory when the constant is defined, otherwise
     * /usr/bin, /usr/local/bin and the absolute PATH entries, in that order,
     * looking for the pdfinfo and pdftohtml pair in one directory.
     *
     * @return bool
     */
    $native_poppler_pair_available = static function (): bool {
        $directories = array();
        if ( defined( 'FREE_LIBRARY_PDFTOPPM_BINARY' ) ) {
            $configured = constant( 'FREE_LIBRARY_PDFTOPPM_BINARY' );
            if ( false === $configured ) {
                return false;
            }
            if ( ! is_string( $configured ) || '' === $configured || '/' !== $configured[0] ) {
                return false;
            }
            $directories[] = dirname( $configured );
        } else {
            $directories[] = '/usr/bin';
            $directories[] = '/usr/local/bin';
            $path_value    = getenv( 'PATH' );
            if ( is_string( $path_value ) ) {
                foreach ( explode( PATH_SEPARATOR, $path_value ) as $directory ) {
                    if ( '' !== $directory && '/' === $directory[0] ) {
                        $directories[] = rtrim( $directory, '/' );
                    }
                }
            }
        }
        foreach ( array_unique( $directories ) as $directory ) {
            $info = $directory . '/pdfinfo';
            $html = $directory . '/pdftohtml';
            if ( is_file( $info ) && is_executable( $info ) && is_file( $html ) && is_executable( $html ) ) {
                return true;
            }
        }
        return false;
    };
    // A defined constant lasts for the process, so keep the answer from before
    // the configured-directory checks below define it.
    $native_poppler_available = $native_poppler_pair_available();
    $objects = array('<< /Type /Catalog /Pages 2 0 R /Outlines 8 0 R >>','<< /Type /Pages /Kids [3 0 R 4 0 R 5 0 R 6 0 R 7 0 R] /Count 5 >>');
    for($i=0;$i<5;$i++) $objects[]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Resources << >> >>';
    $objects[]='<< /Type /Outlines /First 9 0 R /Last 11 0 R /Count 3 >>';
    $objects[]='<< /Title (Part) /Parent 8 0 R /Dest [3 0 R /Fit] /Next 11 0 R /First 10 0 R /Last 10 0 R /Count 1 >>';
    $objects[]='<< /Title (Child) /Parent 9 0 R /Dest [4 0 R /Fit] >>';
    $objects[]='<< /Title (End) /Parent 8 0 R /Dest [7 0 R /Fit] /Prev 9 0 R >>';
    $pdf="%PDF-1.4\n"; $offsets=array(0); foreach($objects as $i=>$obj) {$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n$obj\nendobj\n";}
    $xref=strlen($pdf);$pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";foreach(array_slice($offsets,1) as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);$pdf.="trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";file_put_contents($path,$pdf);
	navigation_outline_protocol_contracts( $path );
    $native = new Free_Library_Version_Navigation_Service($materializer,null,new Navigation_Cache());
    $native_read=$native->prepare(1);
    if ( $native_poppler_available ) {
        check('ready' === $native_read['availability'] && 5 === $native_read['entries'][1]['target']['page'], 'Installed native Poppler extracts full five-page outline with first-page-only command.');
        check(2 === $native_read['entries'][0]['children'][0]['target']['page'], 'Installed Poppler nesting is parsed correctly.');
    } else {
        check('unavailable' === $native_read['availability'] && array() === $native_read['entries'], 'A host without Poppler reports native outline extraction unavailable.');
    }
	check( hash( 'sha256', $pdf ) === hash_file( 'sha256', $path ), 'Native outline extraction preserves the input PDF bytes.' );
    $race_xml = '<pdf2xml><outline><item page="1">Race</item></outline></pdf2xml>';
    $mutating = new Free_Library_Version_Navigation_Service($materializer,static function($args) use($wpdb,$race_xml) { if ('pdfinfo' === $args[0])return "Pages: 5\n"; $wpdb->versions[1]->source_value='raced'; return $race_xml; },new Navigation_Cache());
    check(code($mutating->prepare(1),'navigation_source_changed'), 'Source identity race refuses cache/return.');
    check(!array_filter($wpdb->commands,static fn($q)=>!str_starts_with($q,'SELECT')), 'Fixture observes no DDL or business DML.');
	// Poppler is discovered like the preview renderer: a configured pdftoppm
	// directory is honoured instead of a fixed search path. A defined constant
	// lasts for the process, so this runs after the native Poppler checks.
	$tools_dir = sys_get_temp_dir() . '/fl-poppler-' . bin2hex( random_bytes( 4 ) );
	mkdir( $tools_dir );
	$tools = array(
		'pdfinfo'   => '#!/bin/sh
if [ "$1" = "-v" ]; then
  echo "pdfinfo version 23.08.0"
  echo "Copyright 2005-2023 The Poppler Developers"
else
  echo "Pages: 2"
fi
',
		'pdftohtml' => '#!/bin/sh
if [ "$1" = "-h" ]; then
  echo "pdftohtml version 23.08.0"
  echo "Copyright 2005-2023 The Poppler Developers"
  echo "Usage: pdftohtml [options] <PDF-file>"
else
  echo \'<pdf2xml><outline><item page="1">Discovered</item></outline></pdf2xml>\'
fi
',
	);
	foreach ( $tools as $tool => $script ) {
		file_put_contents( $tools_dir . '/' . $tool, $script );
		chmod( $tools_dir . '/' . $tool, 0755 );
	}
	define( 'FREE_LIBRARY_PDFTOPPM_BINARY', $tools_dir . '/pdftoppm' );
	try {
		$discovered = ( new Free_Library_PDF_Outline_Extractor() )->extract( '/synthetic/outline.pdf' );
		check(
			'ready' === $discovered['status'] && 'Discovered' === $discovered['entries'][0]['label'],
			'Native outline extraction discovers attested Poppler from its configured directory instead of a fixed one.'
		);
		// A program that merely shares the name is refused.
		file_put_contents( $tools_dir . '/pdfinfo', '#!/bin/sh
if [ "$1" = "-v" ]; then
  echo "pdfinfo version 23.08.0"
else
  echo "Pages: 2"
fi
' );
		chmod( $tools_dir . '/pdfinfo', 0755 );
		$impostor = ( new Free_Library_PDF_Outline_Extractor() )->extract( '/synthetic/outline.pdf' );
		check(
			'unavailable' === $impostor['status'],
			'An executable named pdfinfo that does not identify as Poppler is refused.'
		);
	} finally {
		foreach ( array_keys( $tools ) as $tool ) {
			unlink( $tools_dir . '/' . $tool );
		}
		rmdir( $tools_dir );
	}
    $native_note = $native_poppler_available ? 'including native Poppler' : 'without native Poppler';
    echo "Version navigation service: $checks checks passed, $native_note.\n";
} finally { @unlink($path); }
