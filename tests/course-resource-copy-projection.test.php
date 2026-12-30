<?php
/** Upload and private-copy delivery navigation before first course publication; no provider or persistent writes. */
declare(strict_types=1);
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
final class WP_Error {
    public function __construct(private string $code, string $message = '', private array $data = array()) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_data(): array { return $this->data; }
}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function __($text,$domain=''): string { return $text; }
function get_current_user_id(): int { return $GLOBALS['actor']; }
function wp_json_encode($value,$flags=0): string|false { return json_encode($value,$flags); }
function get_option($key,$fallback=false) { return $fallback; }
function free_library_get_catalogue_url(): string { return 'https://example.invalid/library'; }
function wp_parse_url($value,$component=-1) { return parse_url($value,$component); }
function add_query_arg($args,$url): string { return $url.(str_contains($url,'?')?'&':'?').http_build_query($args); }
final class Free_Library_Database {
    public static function instance(): self { return new self(); }
    public function get_table_name($name): string { return 'wp_free_library_'.$name; }
    public function version_toc_schema_status(): array { return array('ready'=>true); }
}
final class Free_Library_Policy_Service {
	/** Nobody is limited here (ADR-0220). */
	public static function conceals_item( $item, int $user = 0 ): bool {
		return false;
	}
    public static function decide_item_content_read($item): array {
        $GLOBALS['policy_reads'][]=(int)$item->id;
        return array('allowed'=>$GLOBALS['published'] && 'publish'===($item->status??null));
    }
}
class Projection_Gateway_Base {
    public const CONTRACT_VERSION=1;
    public static function contract_version(): int { return 1; }
    public static function readiness(): array { return array('ready'=>true,'status'=>'ready','reason'=>'ready','installed_db_version'=>'1','required_db_version'=>'1','contract_version'=>1); }
    public static function preflight_media_upload($a,$b,$c,$d,$e,$f,$g,$h): array { return array(); }
    public static function inspect_library_reference_deletion($a,$b): array { return array(); }
    public static function validate_recoverable_upload_claim($a): array { return array(); }
    public static function authorize_library_operation($a,$b): array { return array(); }
    public static function authorize_working_media_read($course,$version,$actor): array {
        $GLOBALS['upload_gateway_reads'][]=array($course,$version,$actor);
        if (is_callable($GLOBALS['upload_authority_hook'])) ($GLOBALS['upload_authority_hook'])();
        if ($GLOBALS['upload_gateway_throw']) throw new RuntimeException('synthetic working authority failure');
        $allow=$GLOBALS['uploaded'] && $course===9 && $version===20 && in_array($actor,$GLOBALS['managers'],true) && $GLOBALS['binding'] && !$GLOBALS['upload_preview'];
        return array_merge(array('decision'=>$allow?'allow':'deny','reason'=>$allow?'manager_allowed':'working_source_not_found','course_id'=>$course,'library_version_id'=>$version,'contract_version'=>1),$GLOBALS['upload_gateway_override']);
    }
    public static function authorize_working_preview_media_read($course,$version,$actor=null): array {
        return array('decision'=>$GLOBALS['upload_preview']?'allow':'deny','reason'=>$GLOBALS['upload_preview']?'preview_allowed':'preview_forbidden','course_id'=>$course,'library_version_id'=>$version,'contract_version'=>1);
    }
}
if (in_array('--incompatible-gateway',$argv,true)) {
    final class IARF_LMS_Library_Authoring_Gateway extends Projection_Gateway_Base {}
} else {
    final class IARF_LMS_Library_Authoring_Gateway extends Projection_Gateway_Base {
        public static function authorize_resource_copy_read($course,$resource,$version,$actor): array {
            $GLOBALS['gateway_reads'][]=array($course,$resource,$version,$actor);
            if ($GLOBALS['drift']==='actor') $GLOBALS['actor']=6;
            if ($GLOBALS['drift']==='driver') $GLOBALS['wpdb']=new Projection_DB();
            if ($GLOBALS['drift']==='error') $GLOBALS['wpdb']->last_error='synthetic authority diagnostic';
            $allow=$course===9 && $resource===90 && $version===20 && in_array($actor,$GLOBALS['managers'],true) && $GLOBALS['binding'];
            return array_merge(array('decision'=>$allow?'allow':'deny','reason'=>$allow?'manager_allowed':'resource_not_found','course_id'=>$course,'resource_id'=>$resource,'library_version_id'=>$version,'contract_version'=>1),$GLOBALS['gateway_override']);
        }
    }
}
final class Free_Library_LMS_Adapter {
    public static function authorize_published_media_read($course,$version,$actor): array {
        return array('decision'=>$GLOBALS['published'] && $course===9 && $version===30?'allow':'deny','source'=>'gateway','course_id'=>$course,'library_version_id'=>$version,'contract_version'=>1);
    }
}
final class Projection_DB {
    public string $prefix='wp_';
    public string $last_error='';
	/**
	 * Raw object rows returned by the most recent native query.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();
    public array $items=array();
    public array $versions=array();
    public array $tocs=array();
    public array $reads=array();
    public function prepare($sql,...$args): string {
        $i=0;return preg_replace_callback('/%[ids]/',static function($m)use($args,&$i){$v=$args[$i++];return '%d'===$m[0]?(string)(int)$v:('%i'===$m[0]?'`'.$v.'`':"'".addslashes((string)$v)."'");},$sql);
    }
	/**
	 * Materialize one fixed native required-row query.
	 *
	 * @param string $sql Prepared canonical row statement.
	 * @return int|false Native row count or query failure.
	 * @throws RuntimeException For an unrecognized statement or non-native row.
	 */
	public function query( string $sql ): int|false {
		$row_query_pattern = '/\ASELECT \* FROM (`?)(wp_free_library_'
			. '(?:items|item_versions|version_tocs))\1 WHERE '
			. '(id|version_id) = ([1-9][0-9]*)(?: FOR UPDATE)?\z/';
		if ( 1 !== preg_match( $row_query_pattern, $sql, $matches ) ) {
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
    public function get_row($sql) {
        $this->reads[]=$sql;
        preg_match('/(?:version_id|id) = ([0-9]+)/',$sql,$m);$id=(int)($m[1]??0);
        if (str_contains($sql,'version_tocs')) return isset($this->tocs[$id])?clone $this->tocs[$id]:null;
        if (str_contains($sql,'item_versions')) return isset($this->versions[$id])?clone $this->versions[$id]:null;
        return isset($this->items[$id])?clone $this->items[$id]:null;
    }
    public function get_results($sql,$output=null): array {
        $this->reads[]=$sql;
        if (preg_match('/WHERE item_id = ([0-9]+) AND \(id = ([0-9]+) OR source_version_id = ([0-9]+)\)/',$sql,$m)) {
            return array_values(array_map(static fn($row)=>(array)$row,array_filter($this->versions,static fn($row)=>(int)$row->item_id===(int)$m[1] && ((int)$row->id===(int)$m[2] || (int)$row->source_version_id===(int)$m[3]) && 'ready'===$row->readiness_status)));
        }
        if (preg_match('/WHERE id = ([0-9]+) AND readiness_status/',$sql,$m)) return isset($this->versions[(int)$m[1]])?array((array)$this->versions[(int)$m[1]]):array();
        throw new RuntimeException('unexpected read-only projection query');
    }
}
$root=dirname(__DIR__).'/free-library/includes/';
require $root.'core/class-free-library-lms-projection-classifier.php';
require $root.'core/class-free-library-lms-authoring-adapter.php';
require $root.'services/class-free-library-version-toc-service.php';
require $root.'services/class-free-library-pdf-outline-extractor.php';
if (!in_array('--missing-copy-service',$argv,true)) require $root.'services/class-free-library-course-resource-copy-service.php';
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
$navigation_source=$root.'services/class-free-library-version-navigation-service.php';
$source_argument=array_search('--navigation-source',$argv,true);
if (false!==$source_argument) $navigation_source=$argv[$source_argument+1];
require $navigation_source;
require $root.'services/class-free-library-document-resource-service.php';
function projection_check($condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
function projection_reset(string $format='pdf'): Projection_DB {
    $GLOBALS['uploaded']=false;$GLOBALS['upload_gateway_reads']=array();$GLOBALS['upload_gateway_override']=array();$GLOBALS['upload_gateway_throw']=false;$GLOBALS['upload_preview']=false;$GLOBALS['upload_authority_hook']=null;
    $GLOBALS['actor']=4;$GLOBALS['managers']=array(4,5);$GLOBALS['published']=false;$GLOBALS['binding']=true;$GLOBALS['drift']='';$GLOBALS['gateway_override']=array();$GLOBALS['gateway_reads']=array();$GLOBALS['policy_reads']=array();
    $db=new Projection_DB();$GLOBALS['wpdb']=$db;
    $toc=new Free_Library_Version_TOC_Service();
    $original=(object)array('id'=>10,'item_id'=>1,'author_id'=>4,'source_type'=>'google_drive','source_value'=>'synthetic-stored-object','source_hash'=>str_repeat('a',64),'is_encrypted'=>1,'file_type'=>$format,'original_filename'=>'source.'.$format,'language_code'=>null,'timeline_group'=>null,'version_role'=>'main','readiness_status'=>'ready','provider_managed'=>1,'source_version_id'=>null,'source_metadata'=>'{}');
    $claim=array('contract_version'=>1,'course_id'=>9,'resource_id'=>90,'source_item_id'=>1,'source_version_id'=>10,'actor_id'=>4,'source_fingerprint'=>$toc->source_fingerprint($original));
    $stage=clone $original;$stage->id=20;$stage->item_id=0;$stage->provider_managed=0;$stage->source_version_id=10;$stage->source_metadata=wp_json_encode(array('lms_resource_copy_claim'=>$claim));
    $child=clone $stage;$child->id=30;$child->item_id=2;$child->source_version_id=20;$child->language_code='und';$child->timeline_group='original';
    $db->versions=array(20=>$stage,30=>$child); // Original personal source is deliberately absent.
    $db->items[2]=(object)array('id'=>2,'status'=>'publish','lms_mode'=>1,'extra_data'=>wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'owned','lms_entity_type'=>'attachment','lms_entity_id'=>90)));
    $entries=$toc->canonicalize_entries(array(array('label'=>'Chapter','target'=>$format==='pdf'?array('type'=>'pdf','page'=>3):array('type'=>'epub','href'=>'Text/chapter.xhtml#section'))));
    $json=wp_json_encode($entries,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $db->tocs[20]=(object)array('version_id'=>20,'published_json'=>$json,'published_source_kind'=>$format==='pdf'?'manual':'epub3_nav','published_source_fingerprint'=>$toc->source_fingerprint($stage),'published_content_hash'=>hash('sha256',$json));
    return $db;
}
$db=projection_reset();
if (in_array('--missing-copy-service',$argv,true)||in_array('--incompatible-gateway',$argv,true)) {
    projection_check(is_wp_error((new Free_Library_Version_Navigation_Service())->read(30,9)),'missing/incompatible dependency granted derived copy access');
    $db=projection_upload_reset();
    $upload=(new Free_Library_Version_Navigation_Service())->read(30,9);
    projection_check(!is_wp_error($upload),'upload path mishandled missing copy service or incompatible gateway');
    echo "PASS: derived-copy dependency refusal and isolated upload dependency behavior\n";exit;
}
if (in_array('--before-fix',$argv,true)) {
    $result=(new Free_Library_Version_Navigation_Service())->read(30,9);
    projection_check(is_wp_error($result)&&'navigation_forbidden'===$result->get_error_code(),'old navigation did not reproduce first-publication draft policy denial');
    echo "PASS: old source reproduces draft policy denial\n";exit;
}
foreach (array('pdf','epub') as $format) {
    $db=projection_reset($format);$navigation=new Free_Library_Version_Navigation_Service();
    $read=$navigation->read(30,9);
    projection_check(!is_wp_error($read)&&'ready'===$read['availability'],'manager could not read derived '.$format.' before first publication');
    projection_check(str_contains($read['reader_path'],'lms_course_id=9')&&str_contains($read['reader_path'],'view=working_draft'),'child reader path lost request-scoped working context');
    $selection=$navigation->resolve_selection(30,$read['entries'][0]['id'],$read['toc_revision'],$read['source_fingerprint'],9);
    projection_check(!is_wp_error($selection)&&$selection['version_id']===30,'derived child selection failed');
    $stage_read=$navigation->read(20,9);
    projection_check(!is_wp_error($stage_read)&&'ready'===$stage_read['availability'],'staged copy own TOC snapshot is unavailable');
    $stage_selection=$navigation->resolve_selection(20,$stage_read['entries'][0]['id'],$stage_read['toc_revision'],$stage_read['source_fingerprint'],9);
    $rebound=$navigation->rebind_selection($stage_selection,30,9);
    projection_check(!is_wp_error($rebound)&&30===$rebound['version_id']&&$selection['target']===$rebound['target'],'staged chapter did not canonically rebind to delivery');
    $approved=$navigation->approved_selection_path($rebound,9);
    projection_check(!is_wp_error($approved)&&str_contains($approved['reader_path'],'view=working_draft')&&str_contains($approved['reader_path'],$format==='pdf'?'reader_page=3':'reader_href='),'rebound delivery approval lost exact chapter or working scope');
    projection_check(30===Free_Library_Document_Resource_Service::resolve_projected_version(2,20,9),'canonical projected candidate resolver rejected the derived delivery');
    projection_check(!in_array(1,$GLOBALS['policy_reads'],true),'derived proof consulted the original personal item policy');
    projection_check(!array_filter($GLOBALS['gateway_reads'],static fn($call)=>$call[2]!==20),'derived proof generalized the gateway to the child ID');
}
foreach (array('participant','anonymous','wrong_course','no_course','former_manager','orphan','wrong_entity_id','string_entity_id','wrong_entity_type','linked','archived','claim','bytes','multihop','unready','nonmain','actor_drift','driver_drift','database_error','malformed_gateway') as $fault) {
    $db=projection_reset();
    if ($fault==='participant') $GLOBALS['actor']=6;
    elseif ($fault==='anonymous') $GLOBALS['actor']=0;
    elseif ($fault==='former_manager') $GLOBALS['managers']=array();
    elseif ($fault==='orphan') $GLOBALS['binding']=false;
    elseif ($fault==='wrong_entity_id'||$fault==='string_entity_id'||$fault==='wrong_entity_type'||$fault==='linked') {
        $extra=json_decode($db->items[2]->extra_data,true);
        if ($fault==='wrong_entity_id') $extra['lms_entity_id']=91;
        if ($fault==='string_entity_id') $extra['lms_entity_id']='90';
        if ($fault==='wrong_entity_type') $extra['lms_entity_type']='syllabus';
        if ($fault==='linked') $extra['lms_sync_mode']='linked';
        $db->items[2]->extra_data=wp_json_encode($extra);
    } elseif ($fault==='archived') $db->items[2]->status='archive';
    elseif ($fault==='claim') { $metadata=json_decode($db->versions[30]->source_metadata,true);$metadata['lms_resource_copy_claim']['resource_id']=91;$db->versions[30]->source_metadata=wp_json_encode($metadata); }
    elseif ($fault==='bytes') $db->versions[30]->source_value='different-stored-object';
    elseif ($fault==='multihop') { $middle=clone $db->versions[30];$middle->id=25;$db->versions[25]=$middle;$db->versions[30]->source_version_id=25; }
    elseif ($fault==='unready') $db->versions[20]->readiness_status='processing';
    elseif ($fault==='nonmain') $db->versions[30]->version_role='transcript';
    elseif ($fault==='actor_drift') $GLOBALS['drift']='actor';
    elseif ($fault==='driver_drift') $GLOBALS['drift']='driver';
    elseif ($fault==='database_error') $GLOBALS['drift']='error';
    elseif ($fault==='malformed_gateway') $GLOBALS['gateway_override']=array('resource_id'=>91);
    $result=(new Free_Library_Version_Navigation_Service())->read(30,$fault==='wrong_course'?8:($fault==='no_course'?0:9));
    projection_check(is_wp_error($result),'derived delivery granted invalid scope: '.$fault);
}
$db=projection_reset();$GLOBALS['published']=true;$GLOBALS['actor']=6;unset($db->versions[20]);$GLOBALS['binding']=false;
$authorized=(new Free_Library_Version_Navigation_Service())->authorize_version(30);
projection_check(!is_wp_error($authorized)&&$authorized->id===30,'normal published exact audience became dependent on the working stage');
$db=projection_reset();$GLOBALS['actor']=5;
projection_check(!is_wp_error((new Free_Library_Version_Navigation_Service())->read(30,9)),'another current course manager could not authorize derived copy');
echo "PASS: derived private-copy projection navigation and exact current authority\n";

function projection_upload_reset(string $format='pdf'): Projection_DB {
    $db=projection_reset($format);$GLOBALS['uploaded']=true;
    $claim=array('course_id'=>9,'entity_type'=>'attachment','entity_id'=>90,'role'=>'main','language_code'=>'und','timeline_group'=>'original','source_version_id'=>0,'expected_revision'=>1,'claimed_by_user_id'=>17,'claimed_at_gmt'=>'2001-01-01 00:00:00');
    foreach (array(20,30) as $id) {
        $db->versions[$id]->source_metadata=wp_json_encode(array('lms_upload_claim'=>$claim));
        $db->versions[$id]->language_code='und';$db->versions[$id]->timeline_group='original';
    }
    $db->versions[20]->source_version_id=null;$db->versions[20]->provider_managed=1;
    return $db;
}
foreach (array('pdf','epub') as $format) {
    $db=projection_upload_reset($format);$navigation=new Free_Library_Version_Navigation_Service();
    $read=$navigation->read(30,9);
    if (in_array('--before-upload-fix',$argv,true)) {
        projection_check(is_wp_error($read)&&'navigation_forbidden'===$read->get_error_code(),'preimage did not reproduce uploaded projection policy denial');
        echo "PASS: preimage reproduces uploaded document first-publication policy denial\n";exit;
    }
    projection_check(!is_wp_error($read)&&'ready'===$read['availability'],'uploaded '.$format.' projection denied before first publication');
    projection_check(str_contains($read['reader_path'],'view=working_draft')&&str_contains($read['reader_path'],'lms_course_id=9'),'uploaded child lost derived working reader context');
    $selection=$navigation->resolve_selection(30,$read['entries'][0]['id'],$read['toc_revision'],$read['source_fingerprint'],9);
    projection_check(!is_wp_error($selection)&&30===$selection['version_id'],'uploaded projected selection failed');
    projection_check(30===Free_Library_Document_Resource_Service::resolve_projected_version(2,20,9),'uploaded exact delivery resolver failed');
    projection_check(!empty($GLOBALS['upload_gateway_reads'])&&!array_filter($GLOBALS['upload_gateway_reads'],static fn($call)=>$call!==array(9,20,4)),'upload gateway received a derived ID or changed principal');
    projection_check(false===$GLOBALS['published'],'upload positive control accidentally enabled published content policy');
}
$upload_faults=array(
    'anonymous','removed_manager','wrong_course','wrong_resource','string_resource','wrong_entity_type','linked','archived','nonmain','unsupported',
    'missing_source','unready_source','source_item','source_nonmain','source_format','self_source','source_hop','source_id_leading_zero','source_id_overflow','source_row_id','candidate_id',
    'missing_child_claim','null_child_claim','missing_source_claim','null_source_claim','child_private_claim','source_private_claim','child_claim_changed',
    'provider_type','provider_value','provider_hash','encryption','filetype',
    'gateway_deny','gateway_unavailable','gateway_throw','gateway_malformed','gateway_course','gateway_version','gateway_contract','preview',
    'actor_drift','driver_drift','database_error','source_hash_drift','source_value_drift','source_encryption_drift','source_filetype_drift','source_claim_drift','source_item_drift','source_hop_drift','source_ready_drift','source_id_drift','source_role_drift','source_language_drift','source_timeline_drift',
    'child_claim_drift','child_hash_drift','child_value_drift','child_encryption_drift','child_filetype_drift','child_item_drift','child_hop_drift','child_ready_drift','child_id_drift','child_role_drift','child_language_drift','child_timeline_drift','item_course_drift','item_resource_drift','item_entity_drift','item_mode_drift','item_status_drift'
);
foreach ($upload_faults as $fault) {
    $db=projection_upload_reset();
    if ($fault==='anonymous') $GLOBALS['actor']=0;
    elseif ($fault==='removed_manager') $GLOBALS['managers']=array();
    elseif (in_array($fault,array('wrong_resource','string_resource','wrong_entity_type','linked'),true)) {
        $extra=json_decode($db->items[2]->extra_data,true);
        if ($fault==='wrong_resource') $extra['lms_entity_id']=91;
        if ($fault==='string_resource') $extra['lms_entity_id']='90';
        if ($fault==='wrong_entity_type') $extra['lms_entity_type']='syllabus';
        if ($fault==='linked') $extra['lms_sync_mode']='linked';
        $db->items[2]->extra_data=wp_json_encode($extra);
    } elseif ($fault==='archived') $db->items[2]->status='archive';
    elseif ($fault==='nonmain') $db->versions[30]->version_role='subtitle';
    elseif ($fault==='unsupported') $db->versions[30]->file_type='mp3';
    elseif ($fault==='missing_source') unset($db->versions[20]);
    elseif ($fault==='unready_source') $db->versions[20]->readiness_status='processing';
    elseif ($fault==='source_item') $db->versions[20]->item_id=1;
    elseif ($fault==='source_nonmain') $db->versions[20]->version_role='subtitle';
    elseif ($fault==='source_format') $db->versions[20]->file_type='epub';
    elseif ($fault==='self_source') $db->versions[30]->source_version_id=30;
    elseif ($fault==='source_hop') $db->versions[20]->source_version_id=10;
    elseif ($fault==='source_id_leading_zero') $db->versions[30]->source_version_id='020';
    elseif ($fault==='source_id_overflow') $db->versions[30]->source_version_id='999999999999999999999999999';
    elseif ($fault==='source_row_id') $db->versions[20]->id='020';
    elseif ($fault==='candidate_id') $db->versions[30]->id='030';
    elseif (in_array($fault,array('missing_child_claim','null_child_claim','missing_source_claim','null_source_claim','child_private_claim','source_private_claim','child_claim_changed'),true)) {
        $id=str_contains($fault,'source')?20:30;$metadata=json_decode($db->versions[$id]->source_metadata,true);
        if (str_starts_with($fault,'missing')) unset($metadata['lms_upload_claim']);
        elseif (str_starts_with($fault,'null')) $metadata['lms_upload_claim']=null;
        elseif (str_contains($fault,'private')) $metadata['lms_resource_copy_claim']=array();
        else $metadata['lms_upload_claim']['claimed_by_user_id']=18;
        $db->versions[$id]->source_metadata=wp_json_encode($metadata);
    } elseif (in_array($fault,array('provider_type','provider_value','provider_hash','encryption','filetype'),true)) {
        $key=array('provider_type'=>'source_type','provider_value'=>'source_value','provider_hash'=>'source_hash','encryption'=>'is_encrypted','filetype'=>'file_type')[$fault];
        $db->versions[30]->$key=$key==='is_encrypted'?0:'changed';
    } elseif (str_starts_with($fault,'gateway_')) {
        if ($fault==='gateway_throw') $GLOBALS['upload_gateway_throw']=true;
        elseif ($fault==='gateway_deny') $GLOBALS['binding']=false;
        else $GLOBALS['upload_gateway_override']=array(
            'gateway_unavailable'=>array('decision'=>'unavailable','reason'=>'authorization_failed'),
            'gateway_malformed'=>array('extra'=>'unexpected'),
            'gateway_course'=>array('course_id'=>8),
            'gateway_version'=>array('library_version_id'=>30),
            'gateway_contract'=>array('contract_version'=>2),
        )[$fault];
    } elseif ($fault==='preview') $GLOBALS['upload_preview']=true;
    elseif (str_ends_with($fault,'_drift')||$fault==='database_error') {
        $GLOBALS['upload_authority_hook']=static function()use($db,$fault): void {
            if ($fault==='actor_drift') $GLOBALS['actor']     =6;
            elseif ($fault==='driver_drift') $GLOBALS['wpdb']=new Projection_DB();
			elseif ( 'database_error' === $fault ) {
				$db->last_error                              = 'synthetic working authority read error';
				$GLOBALS['projection_authority_error_reads'] = count( $db->reads );
			} elseif ($fault==='source_claim_drift'||$fault==='child_claim_drift') {
                $id=$fault==='source_claim_drift'?20:30;
                $metadata=json_decode($db->versions[$id]->source_metadata,true);$metadata['lms_upload_claim']['expected_revision']=2;$db->versions[$id]->source_metadata=wp_json_encode($metadata);
            } elseif (str_starts_with($fault,'child_')) {
                $changes=array('child_hash_drift'=>array('source_hash','changed'),'child_value_drift'=>array('source_value','changed'),'child_encryption_drift'=>array('is_encrypted',0),'child_filetype_drift'=>array('file_type','epub'),'child_item_drift'=>array('item_id',3),'child_hop_drift'=>array('source_version_id',10),'child_ready_drift'=>array('readiness_status','processing'),'child_id_drift'=>array('id','030'),'child_role_drift'=>array('version_role','subtitle'),'child_language_drift'=>array('language_code','pl'),'child_timeline_drift'=>array('timeline_group','translated'));
                [$key,$value]=$changes[$fault];$db->versions[30]->$key=$value;
            } elseif (str_starts_with($fault,'item_')) {
                if ($fault==='item_status_drift') $db->items[2]->status='archive';
                else {
                    $extra=json_decode($db->items[2]->extra_data,true);
                    $changes=array('item_course_drift'=>array('lms_course_id',8),'item_resource_drift'=>array('lms_entity_id',91),'item_entity_drift'=>array('lms_entity_type','syllabus'),'item_mode_drift'=>array('lms_sync_mode','linked'));
                    [$key,$value]=$changes[$fault];$extra[$key]=$value;$db->items[2]->extra_data=wp_json_encode($extra);
                }
            } else {
                $changes=array('source_hash_drift'=>array('source_hash','changed'),'source_value_drift'=>array('source_value','changed'),'source_encryption_drift'=>array('is_encrypted',0),'source_filetype_drift'=>array('file_type','epub'),'source_item_drift'=>array('item_id',2),'source_hop_drift'=>array('source_version_id',10),'source_ready_drift'=>array('readiness_status','processing'),'source_id_drift'=>array('id','020'),'source_role_drift'=>array('version_role','subtitle'),'source_language_drift'=>array('language_code','pl'),'source_timeline_drift'=>array('timeline_group','translated'));
                [$key,$value]=$changes[$fault];$db->versions[20]->$key=$value;
            }
        };
    }
    $result=(new Free_Library_Version_Navigation_Service())->authorize_working_version(30,$fault==='wrong_course'?8:9);
    projection_check(is_wp_error($result),'uploaded projection granted invalid scope: '.$fault);
	if ( 'database_error' === $fault ) {
		projection_check( 'navigation_working_authority_unavailable' === $result->get_error_code() && array( 'status' => 503 ) === $result->get_error_data(), 'Authority handoff failure lost its finite unavailable result.' );
		projection_check( count( $db->reads ) === $GLOBALS['projection_authority_error_reads'], 'Authority handoff failure continued into fresh row reads.' );
	}
}
// Exact claim schema and typed values are tested on matching child/source pairs,
// so a mismatch between otherwise valid claims cannot mask malformed admission.
$claim_faults=array(
    'course_id'=>array(8,'9',0),'entity_type'=>array('syllabus',null),'entity_id'=>array(91,'90',0),'role'=>array('subtitle',null),
    'language_code'=>array('pl',null),'timeline_group'=>array('translated',null),'source_version_id'=>array(-1,'0',null),
    'expected_revision'=>array(0,'1',null),'claimed_by_user_id'=>array(0,'17',null),'claimed_at_gmt'=>array('',null,1),
);
foreach ($claim_faults as $key=>$values) foreach ($values as $value) {
    $db=projection_upload_reset();
    foreach (array(20,30) as $id) {
        $metadata=json_decode($db->versions[$id]->source_metadata,true);$metadata['lms_upload_claim'][$key]=$value;$db->versions[$id]->source_metadata=wp_json_encode($metadata);
    }
    projection_check(is_wp_error((new Free_Library_Version_Navigation_Service())->authorize_working_version(30,9)),'malformed matching upload claims granted '.$key.'='.json_encode($value));
}
foreach (array('missing_key','extra_key') as $fault) {
    $db=projection_upload_reset();
    foreach (array(20,30) as $id) {
        $metadata=json_decode($db->versions[$id]->source_metadata,true);
        if ($fault==='missing_key') unset($metadata['lms_upload_claim']['claimed_at_gmt']);
        else $metadata['lms_upload_claim']['extra']=true;
        $db->versions[$id]->source_metadata=wp_json_encode($metadata);
    }
    projection_check(is_wp_error((new Free_Library_Version_Navigation_Service())->authorize_working_version(30,9)),'nonexact upload schema granted '.$fault);
}
$db=projection_upload_reset();$GLOBALS['actor']=0;
$explicit=(new Free_Library_Version_Navigation_Service())->authorize_working_version(30,9,5);
projection_check(!is_wp_error($explicit)&&'working'===$explicit->_lms_reader_authority&&array(9,20,5)===$GLOBALS['upload_gateway_reads'][0]&&0===$GLOBALS['actor'],'explicit principal was not forwarded with ambient anonymous actor');
$db=projection_upload_reset();
projection_check(is_wp_error((new Free_Library_Version_Navigation_Service())->authorize_working_version(30,9,0))&&array()===$GLOBALS['upload_gateway_reads'],'explicit zero inherited ambient authority');
$db=projection_upload_reset();$db->versions[20]->id='20';$db->versions[20]->item_id='0';$db->versions[20]->source_version_id='0';$db->versions[30]->id='30';$db->versions[30]->source_version_id='20';
$metadata=json_decode($db->versions[30]->source_metadata,true);$metadata['lms_upload_claim']=array_reverse($metadata['lms_upload_claim'],true);$db->versions[30]->source_metadata=wp_json_encode($metadata);
projection_check(!is_wp_error((new Free_Library_Version_Navigation_Service())->authorize_working_version(30,9)),'canonical DB string identities or reordered exact upload keys were denied');
$db=projection_upload_reset();$GLOBALS['upload_preview']=true;
$preview_navigation=new Free_Library_Version_Navigation_Service();$preview=$preview_navigation->authorize_working_version(20,9);
projection_check(!is_wp_error($preview)&&'preview'===$preview->_lms_reader_authority&&is_wp_error($preview_navigation->authorize_working_version(30,9)),'canonical preview control was not preserved or was elevated through projection');
$db=projection_upload_reset();$GLOBALS['published']=true;$GLOBALS['actor']=6;unset($db->versions[20]);$GLOBALS['binding']=false;
projection_check(!is_wp_error((new Free_Library_Version_Navigation_Service())->authorize_version(30)),'published uploaded delivery became dependent on canonical working source');
$db=projection_upload_reset();unset($db->versions[30]);
projection_check(!is_wp_error((new Free_Library_Version_Navigation_Service())->authorize_working_version(20,9)),'standalone canonical uploaded working read changed');
echo "PASS: uploaded attachment projection exact canonical working authority and fail-closed drift matrix\n";
