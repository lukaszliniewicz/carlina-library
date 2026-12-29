<?php
/** Offline private-course-copy boundary, transaction and navigation fault matrix. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
define('AUTH_KEY', 'course-copy-fixture-auth-key');
define('SECURE_AUTH_KEY', 'course-copy-fixture-secure-auth-key');
if(in_array('--incompatible-importer',$argv,true)) {
    class Free_Library_MCP_Private_PDF_Import_Service {
        public function __construct() { $GLOBALS['incompatible_import_constructor']++; }
        public function is_completed_resource_copy_source(array $item): bool { return true; }
    }
} elseif(in_array('--missing-import-predicate',$argv,true)) {
    class Free_Library_MCP_Private_PDF_Import_Service {
        public function __construct() { $GLOBALS['incompatible_import_constructor']++; }
    }
}
final class WP_Error {
    public function __construct(private string $code, private string $message = '', private array $data = array()) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_data(): array { return $this->data; }
}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function __($message, $domain = ''): string { return $message; }
function get_current_user_id(): int { return $GLOBALS['actor']; }
function current_time($type): string { return '2026-10-19 12:00:00'; }
function wp_json_encode($value, $flags = 0): string|false { return json_encode($value, $flags); }
function free_library_is_editor_or_admin(): bool { return $GLOBALS['admin']; }
function free_library_current_user_has_member_access(): bool { return $GLOBALS['member']; }
function get_userdata($user_id) { $user_id=(int)$user_id; return $user_id>0 && $user_id===(int)$GLOBALS['actor'] ? (object)array('ID'=>$user_id) : false; }
function free_library_user_can_edit_item($item,$params=array(),$user_id=0) { unset($params); $user_id=(int)$user_id>0?(int)$user_id:(int)$GLOBALS['actor']; return $user_id>0 && (!empty($GLOBALS['admin']) || (is_object($item) && (int)($item->author_id??0)===$user_id)); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function free_library_get_catalogue_url(): string { return 'https://example.invalid/library/'; }
function wp_parse_url($value, $component = -1) { return parse_url($value, $component); }
function add_query_arg($args, $url): string { return $url . '?' . http_build_query($args); }
final class Free_Library_Database {
    public static function instance(): self { return new self(); }
    public function get_table_name($name): string { return 'wp_free_library_' . $name; }
    public function version_toc_schema_status(): array { return array('ready' => !$GLOBALS['schema_fault']); }
    public function version_toc_authors_schema_status(): array { return array('ready' => !$GLOBALS['authors_fault']); }
}
class Copy_Authoring_Base {
    public const CONTRACT_VERSION = 1;
    public static function contract_version(): int { return 1; }
    public static function readiness(): array { return array('ready'=>true,'status'=>'ready','reason'=>'ready','installed_db_version'=>'1','required_db_version'=>'1','contract_version'=>1); }
    public static function preflight_media_upload($a,$b,$c,$d,$e,$f,$g,$h): array { return array(); }
    public static function inspect_library_reference_deletion($a,$b): array { return array(); }
    public static function validate_recoverable_upload_claim($a): array { return array(); }
    public static function authorize_library_operation($a,$b): array { return array(); }
    public static function authorize_resource_copy($course,$resource,$user): array {
        if ($GLOBALS['actor_adapter_drift']) $GLOBALS['actor']=5;
        if ($GLOBALS['gateway_throw']) throw new RuntimeException('synthetic provider secret');
        $allow = $course === 9 && $resource === 90 && in_array($user, $GLOBALS['managers'], true);
        return array_merge(array('decision'=>$allow?'allow':'deny','reason'=>$allow?'manager_allowed':'manager_required','course_id'=>$course,'resource_id'=>$resource,'contract_version'=>1), $GLOBALS['gateway_override']);
    }
    public static function authorize_working_media_read($course,$version,$user): array {
        $allow = $course === 9 && (in_array($user, $GLOBALS['managers'], true)||in_array($user,$GLOBALS['translators'],true)) && in_array($version,$GLOBALS['pinned'],true);
        return array('decision'=>$allow?'allow':'deny','reason'=>$allow?'manager_allowed':'working_source_not_found','course_id'=>$course,'library_version_id'=>$version,'contract_version'=>1);
    }
}
trait Copy_Read_Authority {
    public static function authorize_resource_copy_read($course,$resource,$version,$user): array {
        if ($GLOBALS['read_throw']) throw new RuntimeException('synthetic read failure');
        $authority=self::authorize_working_media_read($course,$version,$user);
        if (!$GLOBALS['copy_binding'] || $resource!==90) {$authority['decision']='deny';$authority['reason']='resource_not_found';}
        $authority['resource_id']=$resource;
        return array_merge($authority,$GLOBALS['read_override']);
    }
}
if (!in_array('--gateway-absent',$argv,true)) {
    if (in_array('--missing-copy-read',$argv,true)) {
        final class IARF_LMS_Library_Authoring_Gateway extends Copy_Authoring_Base {}
    } else {
        final class IARF_LMS_Library_Authoring_Gateway extends Copy_Authoring_Base { use Copy_Read_Authority; }
    }
}
final class Free_Library_LMS_Adapter {
    public static function authorize_projection($course,$action): array { return array('decision'=>$course===9?'allow':'deny'); }
    public static function authorize_published_media_read($course,$version,$actor): array {
        return array('decision'=>$course===9&&in_array($version,$GLOBALS['published']??array(),true)?'allow':'deny','source'=>'gateway','contract_version'=>1,'course_id'=>$course,'library_version_id'=>$version);
    }
}
final class Copy_DB {
	/**
	 * Current rows acknowledged by the policy's native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 0;
    public bool $active = true;
    public string $fault = '';
    public string $drift = '';
    public array $commands = array();
    public array $items = array();
    public array $versions = array();
    public array $tocs = array();
    public array $authors = array();
    public function prepare($sql,...$args): string {
        $i=0; return preg_replace_callback('/%[ids]/',static function($m)use($args,&$i){$v=$args[$i++];return '%d'===$m[0]?(string)(int)$v:('%i'===$m[0]?'`'.$v.'`':"'".addslashes((string)$v)."'");},$sql);
    }
    public function suppress_errors($value): bool { return false; }
	/**
	 * Acknowledge native required-row reads, the policy grant projection and controls.
	 *
	 * @param string $sql Prepared native row, policy or control statement.
	 * @return int|false Native acknowledgement.
	 * @throws RuntimeException On an unexpected statement.
	 */
	public function query( $sql ) {
		if ( 1 === preg_match( '/\ASELECT id, name, slug FROM `wp_free_library_authors` WHERE id IN \(([0-9,]+)\) ORDER BY id ASC(?: FOR UPDATE)?\z/', $sql, $metadata_match ) ) {
			$requested         = array_map( 'intval', explode( ',', $metadata_match[1] ) );
			$rows              = $this->get_results( $sql, ARRAY_A );
			$this->last_result = array();
			if ( '' !== $this->last_error ) {
				return false;
			}
			foreach ( $rows as $row ) {
				if ( in_array( $row['id'], $requested, true ) ) {
					$this->last_result[] = (object) $row;
				}
			}
			usort( $this->last_result, static fn( stdClass $left, stdClass $right ): int => $left->id <=> $right->id );
			return count( $this->last_result );
		}
		$row_query_pattern = '/\ASELECT \* FROM (`?)(wp_free_library_'
			. '(?:items|item_versions|version_tocs))\1 WHERE '
			. '(id|version_id) = ([1-9][0-9]*)(?: FOR UPDATE)?\z/';
		if ( 1 === preg_match( $row_query_pattern, $sql, $matches ) ) {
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
			$row               = $this->get_row( $sql );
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
		$this->commands[] = $sql;
		if ( str_starts_with( $sql, 'SELECT 1 AS can_access FROM `wp_free_library_shared_access` ' ) ) {
			$grant = $this->get_var( $sql );
			if ( '' !== $this->last_error ) {
				return false;
			}
			$this->last_result = empty( $grant ) ? array() : array( (object) array( 'can_access' => '1' ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $sql, 'SAVEPOINT ' ) ) {
			if ( 'probe' === $this->fault ) {
				$this->last_error = 'synthetic probe failure';
				return false;
			} return 0; }
		if ( str_starts_with( $sql, 'RELEASE SAVEPOINT ' ) ) {
			if ( ! $this->active ) {
				$this->last_error = 'no savepoint';
				return false;
			} return 0;
		}
		throw new RuntimeException( 'Unexpected transaction or mutation.' );
	}
    public function get_var($sql) {
        $this->commands[]=$sql;
        if ('actor-policy'===$this->drift) $GLOBALS['actor']=5;
        if ('driver-policy'===$this->drift) $GLOBALS['wpdb']=clone $this;
        if ('type' === $this->fault) {$this->last_error='synthetic SQL failure';return null;}
        return 'archive' === $this->fault ? null : 1;
    }
    public function get_row($sql,$mode=null) {
        $this->commands[]=$sql;
        if (str_starts_with($sql,'SHOW ERRORS')) return array('Code'=>1305);
        if (str_starts_with($sql,'SHOW TABLE STATUS')) {
            preg_match("/Name = '([^']+)'/",$sql,$table);
            if ('engine-read'===$this->fault) {$this->last_error='engine SQL fault';return null;}
            return (object)array('Name'=>$table[1]??'','Engine'=>'myisam'===$this->fault?'MyISAM':'InnoDB');
        }
        preg_match('/(?:version_id|id) = (\d+)/',$sql,$match);$id=(int)($match[1]??0);
        if ('read' === $this->fault) {$this->last_error='synthetic SQL failure';return null;}
        if (str_contains($sql,'version_tocs')) {
            if ('toc-read' === $this->fault) {$this->last_error='synthetic SQL failure';return null;}
            return isset($this->tocs[$id])?clone $this->tocs[$id]:null;
        }
        if (str_contains($sql,'item_versions')) {
            if ('actor-source'===$this->drift) $GLOBALS['actor']=5;
            if ('driver-source'===$this->drift) $GLOBALS['wpdb']=clone $this;
            if ($id>20 && 'readback'===$this->fault) return null;
            return isset($this->versions[$id])?clone $this->versions[$id]:null;
        }
        return isset($this->items[$id])?clone $this->items[$id]:null;
    }
    public function get_results($sql,$mode=null): array {
        $this->commands[]=$sql;
        if (str_starts_with($sql,'SHOW COLUMNS')) {
            return array_map(static fn($name)=>(object)array('Field'=>$name),array('id','item_id','author_id','file_type','source_type','source_value','source_hash','is_encrypted','original_filename','language_code','timeline_group','source_version_id','provider_managed','readiness_status','version_role','is_primary','variant_label','playback_compatible','source_metadata','date_created'));
        }
        preg_match('/item_id = (\d+)/',$sql,$match);$id=(int)($match[1]??0);
        if ('actor-describe'===$this->drift) $GLOBALS['actor']=5;
        if ('driver-describe'===$this->drift) $GLOBALS['wpdb']=clone $this;
        if (str_contains($sql,'item_versions')) return array_values(array_map(static fn($v)=>clone $v,array_filter($this->versions,static fn($v)=>(int)$v->item_id===$id)));
        return $this->authors;
    }
    public function insert($table,$data) {
        $this->commands[]='INSERT '.$table;
        if (str_contains($table,'version_tocs')) {
            if ('snapshot' === $this->fault) return false;
            $this->tocs[$data['version_id']]=(object)$data;return 1;
        }
        if (str_contains($table,'toc_authors')) return 1;
        if ('insert'===$this->fault) return false;
        $this->insert_id=100+count($this->versions);
        $this->versions[$this->insert_id]=(object)array_merge($data,array('id'=>$this->insert_id));
        if ('bad-ack'===$this->fault) return 0;
        return 1;
    }
    public function delete($table,$where,$format=null) { $this->commands[]='DELETE '.$table;return 0; }
}
$root=dirname(__DIR__).'/free-library/includes/';
require_once $root.'core/class-free-library-lms-projection-classifier.php';
require_once $root.'core/class-free-library-policy-service.php';
require_once $root.'core/class-free-library-lms-authoring-adapter.php';
require_once $root.'services/class-free-library-version-toc-service.php';
require_once $root.'services/class-free-library-pdf-outline-extractor.php';
// Mirror free-library-helpers.php's reader format resolver: this standalone
// harness cannot load the full helper bootstrap.
if ( ! function_exists( 'free_library_contents_format_for_version' ) ) {
	/**
	 * Infer the supported reader format from version metadata.
	 *
	 * @param mixed $version Raw version row.
	 * @return string 'pdf', 'epub' or an empty string.
	 */
	function free_library_contents_format_for_version( $version ): string {
		if ( ! is_object( $version ) && ! is_array( $version ) ) {
			return '';
		}
		$file_type = is_array( $version ) ? (string) ( $version['file_type'] ?? '' ) : (string) ( $version->file_type ?? '' );
		$filename  = is_array( $version ) ? (string) ( $version['original_filename'] ?? '' ) : (string) ( $version->original_filename ?? '' );
		$file_type = strtolower( trim( $file_type ) );
		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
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
require_once $root.'services/class-free-library-version-navigation-service.php';
require_once $root.'services/class-free-library-course-resource-copy-service.php';
require_once $root.'rest-api/class-free-library-rest-uploads-controller.php';
require_once $root.'services/class-free-library-media-service.php';
// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI assertion diagnostics are not browser output.
function check($condition,string $message): void { $GLOBALS['checks']++; if (!$condition) throw new RuntimeException($message); }
function reset_copy(string $format='pdf',string $kind='manual'): Copy_DB {
    $GLOBALS['actor']=4;$GLOBALS['admin']=false;$GLOBALS['member']=true;$GLOBALS['schema_fault']=false;$GLOBALS['authors_fault']=false;
    $GLOBALS['actor_adapter_drift']=false;$GLOBALS['copy_binding']=true;$GLOBALS['read_throw']=false;$GLOBALS['read_override']=array();$GLOBALS['translators']=array(7);$GLOBALS['published']=array();$GLOBALS['gateway_throw']=false;$GLOBALS['gateway_override']=array();$GLOBALS['managers']=array(4,5);$GLOBALS['pinned']=array();$GLOBALS['options']=array();
    $db=new Copy_DB();$GLOBALS['wpdb']=$db;
    $db->items[1]=(object)array('id'=>1,'author_id'=>4,'visibility'=>'private','status'=>'publish','title'=>'Private source','language_code'=>'en','extra_data'=>'{}','sharing_token'=>'synthetic-secret');
    $db->versions[10]=(object)array('id'=>10,'item_id'=>1,'author_id'=>4,'file_type'=>$format,'source_type'=>'google_drive','source_value'=>'synthetic-private-object','source_hash'=>str_repeat('a',64),'is_encrypted'=>1,'provider_managed'=>1,'original_filename'=>'source.'.$format,'language_code'=>'en','timeline_group'=>'original','version_role'=>'main','readiness_status'=>'ready','source_version_id'=>null,'source_metadata'=>'{}','variant_label'=>'Source file');
    $toc=new Free_Library_Version_TOC_Service();
    $entries=$toc->canonicalize_entries(array(array('label'=>'Chapter','target'=>'pdf'===$format?array('type'=>'pdf','page'=>3):array('type'=>'epub','href'=>'Text/chapter.xhtml#section'),'contributors'=>array(array('name'=>'Author','role'=>'author','author_id'=>7)))));
    $json=wp_json_encode($entries,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $db->tocs[10]=(object)array('version_id'=>10,'published_json'=>$json,'published_source_kind'=>$kind,'published_source_fingerprint'=>$toc->source_fingerprint($db->versions[10]),'published_content_hash'=>hash('sha256',$json));
    $db->authors=array(array('id'=>7,'name'=>'Author','slug'=>'author'));
    return $db;
}
function refused($value): bool { return is_wp_error($value) && 'course_resource_copy_unavailable'===$value->get_error_code(); }
$GLOBALS['checks']=0;
if(in_array('--incompatible-importer',$argv,true)||in_array('--missing-import-predicate',$argv,true)) {
    $db=reset_copy();$GLOBALS['incompatible_import_constructor']=0;$db->versions[10]->source_metadata=wp_json_encode(array('mcp_private_import'=>array()));
    check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1))&&refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'An incompatible importer predicate refuses admission and staging.');
    check(0===$GLOBALS['incompatible_import_constructor']&&count($db->versions)===1,'Incompatible importer is never constructed and cannot allocate a copy.');
    echo "Course resource copy incompatible importer checks passed.\n";exit(0);
}
if(in_array('--gateway-absent',$argv,true)) {
    $db=reset_copy();check(refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10))&&count($db->versions)===1,'Missing gateway cannot allocate a copy.');
    check('unavailable'===Free_Library_LMS_Authoring_Adapter::authorize_resource_copy_read(9,90,101,4)['decision'],'Missing gateway read has no fallback.');
    echo "Course resource copy absent gateway checks passed.\n";exit(0);
}
if(in_array('--missing-copy-read',$argv,true)) {
    $db=reset_copy();$result=Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10);$GLOBALS['pinned']=array($result['version_id']);
    check('allow'===Free_Library_LMS_Authoring_Adapter::authorize_working_media_read(9,$result['version_id'],4)['decision'],'Generic gateway remains available.');
    check(is_wp_error((new Free_Library_Version_Navigation_Service())->read($result['version_id'],9)),'Missing specialized read cannot fall back to generic working authority.');
    echo "Course resource copy missing specialized read checks passed.\n";exit(0);
}
$db=reset_copy();$source=clone $db->versions[10];$item=clone $db->items[1];
$d=Free_Library_Course_Resource_Copy_Service::describe_source(1,array(10));
check(is_array($d)&&'private'===$d['content_access']&&10===$d['versions'][0]['id'],'Current private owner can select exact PDF.');
check(!str_contains(wp_json_encode($d),'synthetic-')&&!str_contains(wp_json_encode($d),'source_metadata'),'Descriptor excludes locators and tokens.');
check(array()===array_filter($db->commands,static fn($q)=>preg_match('/^(INSERT|UPDATE|DELETE|CREATE|ALTER|SAVEPOINT)/',$q)),'Description is read-only.');
check(!class_exists('Free_Library_MCP_Private_PDF_Import_Service',false),'Ordinary source admission does not load the private importer.');
foreach (array('{}','[]',null,'') as $empty_extra) {
    $db=reset_copy();$db->items[1]->extra_data=$empty_extra;$original_item=clone $db->items[1];$original_version=clone $db->versions[10];
    check(is_array(Free_Library_Course_Resource_Copy_Service::describe_source(1,array(10))),'Benign empty item metadata is admitted.');
    check(is_array(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Benign empty item metadata supports staging.');
    check($db->items[1]==$original_item&&$db->versions[10]==$original_version,'Empty-metadata admission and staging leave original rows unchanged.');
}
foreach (array('{broken','[1]','[{}]','null','false','1','"scalar"') as $invalid_extra) {
    $db=reset_copy();$db->items[1]->extra_data=$invalid_extra;$original_item=clone $db->items[1];$original_version=clone $db->versions[10];
    check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1))&&refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Malformed/scalar/nonempty-list item metadata remains denied.');
    check(count($db->versions)===1&&$db->items[1]==$original_item&&$db->versions[10]==$original_version,'Rejected item metadata cannot mutate original rows.');
}
foreach (array(0,5,6) as $candidate_actor) {reset_copy();$GLOBALS['actor']=$candidate_actor;$GLOBALS['admin']=true;check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1,array(10))),'Anonymous, foreign manager and foreign admin cannot select owner source.');}
$db=reset_copy();$GLOBALS['actor']=5;
check(true===Free_Library_Policy_Service::decide_item_content_read($db->items[1])['allowed']&&refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'A live foreign grant does not authorize copying.');
$db=reset_copy();$GLOBALS['actor']=0;
check(true===Free_Library_Policy_Service::decide_item_content_read($db->items[1],'synthetic-secret')['allowed']&&refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Bearer content access does not authorize copying.');
$db=reset_copy();$db->items[1]->status='draft';
check(is_array(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Owned private drafts are eligible independently of publish status.');
foreach (array('public','members_only') as $visibility) {$db=reset_copy();$db->items[1]->visibility=$visibility;check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Private visibility is independent.');}
foreach (array('trash','pending') as $status) {$db=reset_copy();$db->items[1]->status=$status;check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Archived/unavailable item status denied.');}
foreach (array('owned','linked','') as $mode) {$db=reset_copy();$db->items[1]->lms_mode=1;$db->items[1]->extra_data=wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>$mode));check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Non-standalone source denied.');}
foreach (array('lms_upload_claim','lms_resource_copy_claim','provider_claim','mcp_private_import','subtitle_archive','file_trash_v1') as $key) {$db=reset_copy();$db->versions[10]->source_metadata=wp_json_encode(array($key=>array()));check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Claim/archive source denied.');}
$db=reset_copy();$db->versions[10]->source_metadata=wp_json_encode(array('reader_withdrawal_v1'=>array('schema_version'=>1,'withdrawn_at'=>'2026-11-25 12:00:00','withdrawn_by'=>8)));check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'A version withdrawn from readers is not offered as new course media.');
// The owner copy boundary invokes the real importer predicate and authority helper.
require_once $root.'services/class-free-library-mcp-private-pdf-import-service.php';
$importer                                = new Free_Library_MCP_Private_PDF_Import_Service();
$sign_import                             = new ReflectionMethod(Free_Library_MCP_Private_PDF_Import_Service::class,'envelope_authority_receipt');
$completed_envelope=array('schema_version'=>1,'operation_ref'=>str_repeat('a',64),'trace_id'=>'flimp_'.str_repeat('a',24),'intent_fingerprint'=>str_repeat('b',64),'collision_receipt'=>str_repeat('c',64),'lifecycle'=>'complete','created_at_gmt'=>'2026-10-19 11:00:00','completed_at_gmt'=>'2026-10-19 12:00:00','cover_state'=>'not_generated');
$completed_envelope['authority_receipt']=$sign_import->invoke($importer,$completed_envelope);
$completed_marker=array_intersect_key($completed_envelope,array_fill_keys(array('operation_ref','trace_id','intent_fingerprint'),true));
foreach(array(array('library_private'=>true,'upload_state'=>'ready'),array('library_private'=>false),new stdClass())as$kept){
    $db=reset_copy();$db->versions[10]->source_metadata=wp_json_encode($kept);
    $marked_copy=Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10);
    $marked_metadata=json_decode($db->versions[$marked_copy['version_id']]->source_metadata,true);$marked_keys=array_keys($marked_metadata);
    check(in_array($marked_metadata['library_private']??true,array(true),true),'The mark is true or absent.');
    check((array('library_private'=>true,'upload_state'=>'ready')===$kept?array('lms_resource_copy_claim','library_private'):array('lms_resource_copy_claim'))===$marked_keys,'A copy of a file that only the Library hands out says so too, and inherits nothing else.');
}
$db=reset_copy();$db->items[1]->sharing_token=null;$db->items[1]->extra_data=wp_json_encode(array('mcp_private_import'=>$completed_marker));$db->versions[10]->source_metadata=wp_json_encode(array('mcp_private_import'=>$completed_envelope,'upload_state'=>'ready','provider'=>'google_drive'));
$completed_item=clone $db->items[1];$completed_version=clone $db->versions[10];$completed_preimage=wp_json_encode(array($completed_item,$completed_version));
check($importer->is_completed_resource_copy_source((array)$completed_item,(array)$completed_version),'A completed owner import passes its canonical importer predicate.');
check(is_array(Free_Library_Course_Resource_Copy_Service::describe_source(1,array(10))),'Completed owner import can be selected for a course copy.');
$completed_copy=Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10);
check(is_array($completed_copy)&&$completed_copy['version_id']>0,'Completed owner import can create an exact course copy.');
$new_metadata=json_decode($db->versions[$completed_copy['version_id']]->source_metadata,true);
check(array('lms_resource_copy_claim')===array_keys($new_metadata)&&!array_key_exists('mcp_private_import',$new_metadata),'Copy inherits no import/upload receipt or source grants.');
check($completed_preimage===wp_json_encode(array($db->items[1],$db->versions[10])),'Completed imported source item/version and exact metadata remain untouched.');
foreach(array(array('status','draft'),array('sharing_token','later-owner-share'),array('thumbnail_path','updated-owner-cover.jpg'))as[$field,$value]){
    $db=reset_copy();$db->items[1]=clone $completed_item;$db->versions[10]=clone $completed_version;$db->items[1]->$field=$value;
    $preimage=wp_json_encode(array($db->items[1],$db->versions[10]));
    check(is_array(Free_Library_Course_Resource_Copy_Service::describe_source(1))&&is_array(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Completed import remains selectable and copyable after later item change: '.$field);
    check($preimage===wp_json_encode(array($db->items[1],$db->versions[10])),'Completed source later sharing/status/cover state is preserved exactly.');
}
foreach(array('public','foreign-owner')as$policy_fault){
    $db=reset_copy();$db->items[1]=clone $completed_item;$db->versions[10]=clone $completed_version;
    if('public'===$policy_fault)$db->items[1]->visibility='public';else$db->items[1]->author_id=5;
    check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1))&&refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Canonical copy policy still denies completed import without current private ownership: '.$policy_fault);
}
foreach(array('staged','processed','bad-hmac','missing-completed','retained-upload-url','mismatched-marker','malformed')as$import_fault){
    $db=reset_copy();$db->items[1]=clone $completed_item;$db->versions[10]=clone $completed_version;
    $metadata=json_decode($db->versions[10]->source_metadata,true);
    if(in_array($import_fault,array('staged','processed'),true))$metadata['mcp_private_import']['lifecycle']=$import_fault;
    if('bad-hmac'===$import_fault)$metadata['mcp_private_import']['authority_receipt']=str_repeat('0',64);
    if('missing-completed'===$import_fault)unset($metadata['mcp_private_import']['completed_at_gmt']);
    if('retained-upload-url'===$import_fault)$metadata['mcp_private_import']['encrypted_upload_url']=null;
    $db->versions[10]->source_metadata='malformed'===$import_fault?'{broken':wp_json_encode($metadata);
    if('mismatched-marker'===$import_fault){$marker=$completed_marker;$marker['trace_id']='flimp_'.str_repeat('0',24);$db->items[1]->extra_data=wp_json_encode(array('mcp_private_import'=>$marker));}
    $preimage=wp_json_encode(array($db->items[1],$db->versions[10]));
    check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1))&&refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Incomplete/corrupt import is denied by describe and stage: '.$import_fault);
    check(count($db->versions)===1&&$preimage===wp_json_encode(array($db->items[1],$db->versions[10])),'Denied import leaves rows and metadata unchanged: '.$import_fault);
}
foreach (array('01',1.1,true,array()) as $id) {reset_copy();check(refused(Free_Library_Course_Resource_Copy_Service::describe_source($id)),'Malformed item identity denied.');}
foreach (array(array('10'),array(10,10),array(11),array(-1)) as $pins) {reset_copy();check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1,$pins)),'Pins are exact, native and present.');}
foreach (array('archive','type','read') as $fault) {$db=reset_copy();$db->fault=$fault;check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Missing type and database errors denied.');}
$db=reset_copy();$db->active=false;check(refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10))&&count($db->versions)===1,'An active caller transaction is required.');
foreach(array('actor-policy','driver-policy') as $drift) {$db=reset_copy();$db->drift=$drift;check(false===Free_Library_Policy_Service::decide_item_resource_copy($db->items[1])['allowed'],'Policy refuses principal or driver drift.');}
foreach(array('actor-policy','driver-policy','actor-describe','driver-describe') as $drift) {$db=reset_copy();$db->drift=$drift;check(refused(Free_Library_Course_Resource_Copy_Service::describe_source(1)),'Description refuses principal or driver drift before returning metadata.');}
foreach(array('actor-policy','driver-policy','actor-source','driver-source') as $drift) {$db=reset_copy();$db->drift=$drift;check(refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10))&&count($db->versions)===1,'Staging refuses principal or driver drift without allocating rows.');}
$db=reset_copy();$GLOBALS['actor_adapter_drift']=true;check(refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10))&&count($db->versions)===1,'Adapter principal drift cannot allocate a copy.');
foreach (array('probe','insert','bad-ack','readback','snapshot','toc-read','myisam','engine-read') as $fault) {$db=reset_copy();$db->fault=$fault;$fault_result=Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10);check(refused($fault_result)&&503===($fault_result->get_error_data()['status']??null),'Insert/readback/snapshot failures are controlled unavailable responses.');check(!array_filter($db->commands,static fn($q)=>preg_match('/^(START|COMMIT|ROLLBACK)/',$q)),'Borrowed transaction is never controlled.');}
$db=reset_copy();$db->tocs[10]->published_content_hash=str_repeat('0',64);
check(refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Corrupt current canonical TOC fails closed.');
foreach(array('type','read') as $fault){$db=reset_copy();$db->fault=$fault;$refusal=Free_Library_Course_Resource_Copy_Service::describe_source(1);check(is_wp_error($refusal)&&503===($refusal->get_error_data()['status']??null),'Source discovery reports infrastructure failures as unavailable without partial results.');}
foreach (array('schema_fault','authors_fault','gateway_throw') as $fault) {$db=reset_copy();$GLOBALS[$fault]=true;check(refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Unavailable dependency refuses the copy.');}
foreach (array(array('course_id'=>'9'),array('resource_id'=>91),array('contract_version'=>2),array('reason'=>'surprise'),array('extra'=>'secret')) as $override) {reset_copy();$GLOBALS['gateway_override']=$override;check(refused(Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10)),'Malformed gateway envelope fails closed.');}
$db=reset_copy();$db->versions[10]->source_hash=null;$db->versions[10]->original_filename=null;$db->versions[10]->language_code=null;unset($db->tocs[10]);
$nullable=Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10);
check(is_array($nullable)&&null===$db->versions[$nullable['version_id']]->source_hash&&null===$db->versions[$nullable['version_id']]->original_filename&&null===$db->versions[$nullable['version_id']]->language_code,'Genuinely nullable source columns remain exact nulls.');
$db=reset_copy();$ancestor=clone $db->versions[10];$ancestor->id=9;$ancestor->item_id=3;$db->versions[9]=$ancestor;$db->versions[10]->source_version_id=9;
$toc=new Free_Library_Version_TOC_Service();$db->tocs[9]=clone $db->tocs[10];$db->tocs[9]->version_id=9;$db->tocs[9]->published_source_fingerprint=$toc->source_fingerprint($ancestor);unset($db->tocs[10]);
$nav=new Free_Library_Version_Navigation_Service();$inherited=$nav->read(10);$original_selection=$nav->resolve_selection(10,$inherited['entries'][0]['id'],$inherited['toc_revision'],$inherited['source_fingerprint']);
$ordinary=clone $db->versions[10];$ordinary->id=201;$ordinary->item_id=4;$ordinary->source_version_id=10;$db->versions[201]=$ordinary;$db->items[4]=(object)array('id'=>4,'author_id'=>4,'status'=>'publish','visibility'=>'public');
check(is_wp_error($nav->rebind_selection($original_selection,201)),'Ordinary multi-hop rebinding is still refused.');
$inherited_copy=Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10);$id=$inherited_copy['version_id'];$GLOBALS['pinned']=array($id);
$inherited_rebound=$nav->rebind_selection($original_selection,$id,9);
check(is_array($inherited_rebound)&&$inherited_rebound['version_id']===$id,'One-hop inherited private original navigation is flattened and rebound to copy.');
unset($db->versions[9],$db->versions[10],$db->tocs[9],$db->items[1]);
check(is_array($nav->read($id,9)),'Flattened snapshot survives removal of original and its ancestor.');
$delivery=clone $db->versions[$id];$delivery->id=200;$delivery->item_id=2;$delivery->source_version_id=$id;$db->versions[200]=$delivery;$db->items[2]=(object)array('id'=>2,'status'=>'publish','lms_mode'=>1,'extra_data'=>wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'owned','lms_entity_type'=>'attachment')));$GLOBALS['published']=array(200);
check(is_array($nav->rebind_selection($inherited_rebound,200,9)),'Inherited private source publishes through the copy-owned snapshot with one hop.');
foreach (array(array('pdf','manual'),array('pdf','pdf_outline'),array('epub','epub3_nav')) as [$format,$kind]) {
    $db=reset_copy($format,$kind);$source=clone $db->versions[10];$item=clone $db->items[1];
    if ('pdf_outline'===$kind) {
        $entries=json_decode($db->tocs[10]->published_json,true);unset($db->tocs[10]);
        $toc=new Free_Library_Version_TOC_Service();$cache='free_library_navigation_v1_'.hash('sha256',$toc->source_fingerprint($source));
        // Cache key is version-fingerprint-bound; use its actual service definition below.
        $method                     =new ReflectionMethod(Free_Library_Version_Navigation_Service::class,'cache_key');
        $cache=$method->invoke(new Free_Library_Version_Navigation_Service(),$source);
        $GLOBALS['options'][$cache]=array('entries'=>$entries,'source_kind'=>'pdf_outline');
    }
    $nav=new Free_Library_Version_Navigation_Service();$before=$nav->read(10);
    $selection=$nav->resolve_selection(10,$before['entries'][0]['id'],$before['toc_revision'],$before['source_fingerprint']);
    $result=Free_Library_Course_Resource_Copy_Service::stage_copy(9,90,1,10);
    check(is_array($result)&&array('version_id')===array_keys($result)&&is_int($result['version_id']),'Copy returns only a positive native version ID.');
    $id=$result['version_id'];$copy=$db->versions[$id];$GLOBALS['pinned']=array($id);
    check($db->versions[10]==$source&&$db->items[1]==$item,'Source item, ownership, grants and version remain untouched.');
    check($copy->source_value===$source->source_value&&0===$copy->provider_managed&&0===$copy->item_id&&10===$copy->source_version_id,'Copy is a non-owning exact-byte stage.');
    $after=$nav->read($id,9);
    check(is_array($after)&&$before['entries']===$after['entries']&&$before['toc_revision']===$after['toc_revision']&&$before['source_fingerprint']!==$after['source_fingerprint'],'Snapshot preserves entries and kind revision with a new fingerprint.');
    $rebound=$nav->rebind_selection($selection,$id,9);
    check(is_array($rebound)&&$rebound['version_id']===$id&&$rebound['target']===$selection['target'],'PDF/EPUB original selection rebinds to stage.');
    $controller=(new ReflectionClass(Free_Library_REST_Uploads_Controller::class))->newInstanceWithoutConstructor();
    $request=new class(array('type'=>'version','id'=>$id,'lms_course_id'=>9)) extends ArrayObject {
        public function get_param($key) { return $this[$key]??null; }
    };
    check(true===$controller->check_download_permissions($request),'Copy download requires exact working authority and valid claim.');
    $GLOBALS['copy_binding']=false;
    check('allow'===Free_Library_LMS_Authoring_Adapter::authorize_working_media_read(9,$id,4)['decision']&&is_wp_error($nav->read($id,9))&&false===$controller->check_download_permissions($request),'An orphan source is denied despite generic course/version allow.');$GLOBALS['copy_binding']=true;
    foreach(array(array('resource_id'=>91),array('library_version_id'=>$id+1),array('course_id'=>'9'),array('reason'=>'surprise'),array('extra'=>'unexpected')) as $override) {
        $GLOBALS['read_override']=$override;check(is_wp_error($nav->read($id,9))&&false===$controller->check_download_permissions($request),'Specialized read requires every exact echoed ID and finite envelope.');
    }
    $GLOBALS['read_override']=array();$GLOBALS['read_throw']=true;
    check(is_wp_error($nav->read($id,9))&&false===$controller->check_download_permissions($request),'Resource-binding lookup/authority failure denies copy reads.');$GLOBALS['read_throw']=false;
    $GLOBALS['actor']=7;check(is_array($nav->read($id,9))&&true===$controller->check_download_permissions($request),'Assigned translator requires the same exact current copy resource binding.');$GLOBALS['actor']=4;

    foreach(array(0,6) as $candidate_actor) {$GLOBALS['actor']=$candidate_actor;check(false===$controller->check_download_permissions($request),'Anonymous/participant cannot download draft copy.');}
    $GLOBALS['actor']=4;$request['lms_course_id']=8;
    check(false===$controller->check_download_permissions($request),'Wrong course cannot download draft copy.');
    $request['lms_course_id']=0;
    check(false===$controller->check_download_permissions($request),'Ordinary download cannot adopt item0 copy authority.');
    $request['lms_course_id']=9;
    $GLOBALS['actor']=5;check(is_array($nav->read($id,9)),'Another course manager previews without owning original.');
    foreach (array(0,6) as $candidate_actor) {$GLOBALS['actor']=$candidate_actor;check(is_wp_error($nav->read($id,9)),'Anonymous and participant draft navigation denied.');}
    $GLOBALS['actor']=4;check(is_wp_error($nav->read($id,8)),'Another course denied.');
    $GLOBALS['managers']=array();check(is_wp_error($nav->read($id,9))&&false===$controller->check_download_permissions($request),'Removed manager denied.');$GLOBALS['managers']=array(4,5);
    $claim=json_decode($copy->source_metadata,true);$claim['lms_resource_copy_claim']['resource_id']='90';$copy->source_metadata=wp_json_encode($claim);
    check(is_wp_error($nav->read($id,9))&&false===$controller->check_download_permissions($request),'Malformed claim fails closed despite gateway allow.');
    $claim['lms_resource_copy_claim']['resource_id']=90;$copy->source_metadata=wp_json_encode($claim);
    foreach (array(array(null,1),array(999,0)) as [$lineage,$custody]) {
        $copy->source_version_id=$lineage;$copy->provider_managed=$custody;
        check(is_array($nav->read($id,9)),'Working authority survives custody transfer and sibling lineage rewire.');
    }
    foreach (array('source_value','source_hash','original_filename','is_encrypted') as $field) {
        $saved=$copy->$field;$copy->$field='is_encrypted'===$field?0:'changed';
        check(is_wp_error($nav->read($id,9)),'Byte identity drift fails closed after custody transfer.');$copy->$field=$saved;
    }
    unset($db->versions[10],$db->tocs[10],$db->items[1]);$GLOBALS['options']=array();
    check(is_array($nav->read($id,9)),'Canonical copy navigation survives source and cache removal.');
    $delivery=clone $copy;$delivery->id=200;$delivery->item_id=2;$delivery->source_version_id=$id;$delivery->author_id=5;
    $db->versions[200]=$delivery;$db->items[2]=(object)array('id'=>2,'status'=>'publish','lms_mode'=>1,'extra_data'=>wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'owned','lms_entity_type'=>'attachment')));$GLOBALS['published']=array(200);
    $GLOBALS['actor']=6;$published_nav=$nav->read(200);
    check(is_array($published_nav)&&$before['entries']===$published_nav['entries'],'Published delivery uses a single hop to independent staged navigation after source removal.');
    $GLOBALS['actor']=4;$published_selection=$nav->rebind_selection($rebound,200,9);
    check(is_array($published_selection)&&200===$published_selection['version_id']&&$published_selection['target']===$selection['target'],'Stage selection rebinds to exact publication after original source removal.');
    $db->fault='read';check(is_wp_error($nav->read($id,9))&&false===$controller->check_download_permissions($request),'Copy row lookup failure denies navigation and download.');$db->fault='';
    $GLOBALS['published']=array();check(is_wp_error($nav->read(200)),'Withdrawal revokes published delivery.');$GLOBALS['actor']=4;
    $media=(new ReflectionClass(Free_Library_Media_Service::class))->newInstanceWithoutConstructor();
    $guard=new ReflectionMethod($media,'assert_version_claim_allowed');$escape=null;
    $GLOBALS['admin']=true;$args=array($copy,20,4,&$escape);
    check(is_wp_error($guard->invokeArgs($media,$args)),'Ordinary staged adoption cannot use uploader/admin bypass.');
    $args=array($delivery,20,4,&$escape);check(is_wp_error($guard->invokeArgs($media,$args)),'Published copy cannot escape into an ordinary cross-item reference.');
    $purge=new ReflectionMethod($media,'assert_cancellable_staged_source');
    check(is_wp_error($purge->invoke($media,$copy)),'Copy cannot be cancelled through ordinary upload purge.');
}
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI fixture prints an integer assertion count.
echo 'Course resource copy: '.$GLOBALS['checks']." checks passed.\n";
