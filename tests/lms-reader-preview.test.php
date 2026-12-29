<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- The standalone contract runner uses descriptive .test.php names.
/** Exact working-reader metadata and underlying protected download contracts. */
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- This standalone contract keeps its WordPress, provider and request collaborators together.
declare(strict_types=1);
define('FREE_LIBRARY_NAVIGATION_FIXTURE_ONLY',true);
require __DIR__.'/version-navigation-service.test.php';
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
function __($message,$domain=null):string{return $message;}
function is_user_logged_in():bool{return get_current_user_id()>0;}
function free_library_user_can_edit_item($item):bool{return true;}
function free_library_is_editor_or_admin():bool{return true;}
function free_library_reader_format_for_version($version):string{return free_library_contents_format_for_version($version);}
function free_library_reader_stored_format_for_version($version):string{return free_library_contents_format_for_version($version);}
function free_library_get_request_share_token($request):string{return (string)($request->get_param('share_token') ?? '');}
function sanitize_text_field($value):string{return trim(strip_tags((string)$value));}
function wp_basename($value):string{return basename($value);}
function rest_url($path):string{return 'https://example.invalid/subsite/wp-json/'.$path;}
/**
 * Count only native browser credential creation.
 *
 * @param string $action Native nonce action.
 * @return string Current synthetic browser nonce.
 */
function wp_create_nonce( $action ): string {
	unset( $action );
	$GLOBALS['preview_nonce_calls'] = ( $GLOBALS['preview_nonce_calls'] ?? 0 ) + 1;
	return 'nonce-for-user-' . get_current_user_id();
}

/**
 * Supply the site secret that keys the reader's content key.
 *
 * @param string $scheme Salt scheme.
 * @return string Synthetic salt.
 */
function wp_salt( $scheme ): string {
	return 'lms-reader-preview-salt-' . $scheme;
}

/** Optional OAuth callback context for the native descriptor fixture. */
final class Free_Library_OAuth_Context {
	/**
	 * Current synthetic delegated callback.
	 *
	 * @var object|null
	 */
	public static ?object $context = null;
	/**
	 * Return the current synthetic delegated callback.
	 *
	 * @return object|null
	 */
	public static function current(): ?object {
		return self::$context;
	}
}
final class Free_Library_Media_Capability {
    public static int $issued=0;
    public static function issue($item,$operation,$type,$id):string{self::$issued++;return 'scoped-capability';}
    public static function verify($cap,$item,$operation,$type,$id):bool{return 'scoped-capability'===$cap;}
    public static function verify_authority($cap,$item,$operation,$type,$id):?array{return self::verify($cap,$item,$operation,$type,$id)?array('actor_id'=>get_current_user_id(),'oauth'=>false):null;}
	/**
	 * Detect a delegated fixture credential without admitting it.
	 *
	 * @param mixed $cap Candidate credential.
	 * @return bool Whether strict delegated verification is required.
	 */
	public static function requires_delegation( $cap ): bool {
		return is_string( $cap ) && str_starts_with( $cap, 'scoped-working-' );
	}
	/**
	 * Whether the synthetic lifecycle permits a credential.
	 *
	 * @var bool
	 */
	public static bool $working_available = true;
	/**
	 * Whether delivery can still verify the delegated credential.
	 *
	 * @var bool
	 */
	public static bool $working_valid = true;
	/**
	 * Exact issuance requests.
	 *
	 * @var array<int,array{int,int,string}>
	 */
	public static array $working_issued = array();
	/**
	 * Record the descriptor's exact already-authorized working context.
	 *
	 * @param int    $version_id Exact version.
	 * @param int    $course_id Exact course.
	 * @param string $authority_kind Native working or preview authority.
	 * @return string Synthetic signed credential or unavailable result.
	 */
	public static function issue_working( int $version_id, int $course_id, string $authority_kind ): string {
		self::$working_issued[] = array( $version_id, $course_id, $authority_kind );
		return self::$working_available ? 'scoped-working-' . $authority_kind : '';
	}
	/**
	 * Model a valid explicit principal for the actual download guard.
	 *
	 * @param mixed $token Synthetic delegated credential.
	 * @param int   $version_id Exact version.
	 * @param int   $course_id Exact course.
	 * @param mixed $view Exact native download view.
	 * @return array<string,int|bool>|null Verified fixture actor or denial.
	 */
	public static function verify_working_authority( $token, int $version_id, int $course_id, $view = null ): ?array {
		$mode_matches = ( 'scoped-working-working' === $token && ( null === $view || '' === $view ) )
			|| ( 'scoped-working-preview' === $token && 'working_draft' === $view );
		return self::$working_valid && 1 === $version_id && 9 === $course_id && $mode_matches
			? array(
				'actor_id' => 4,
				'oauth'    => true,
			) : null;
	}
}
final class Free_Library_Item_Read_Service {
    public static int $calls=0;
    public function get_item_media_context($id,$token=''):array {
        self::$calls++;if($id<1)throw new RuntimeException('Synthetic item must never reach ordinary item reader.');
        return array('id'=>$id,'title'=>'Published item','slug'=>'published','visibility'=>'public','can_share'=>false,'can_edit'=>false,'permalink'=>'https://example.invalid/subsite/library/item/published','authors_full'=>array(),'date_display'=>'','publisher'=>'','identifier_1'=>'','identifier_2'=>'','versions'=>array_map(static fn($row)=>(array)$row,$GLOBALS['wpdb']->versions));
    }
}
final class Preview_Request implements ArrayAccess {
    public function __construct(private int $id,private array $query=array(),private string $type='version'){}
    public function get_param($key):mixed{return $this->query[$key] ?? null;}
    public function offsetExists(mixed $key):bool{return in_array($key,array('id','type'),true);}
    public function offsetGet(mixed $key):mixed{return 'id'===$key?$this->id:$this->type;}
    public function offsetSet(mixed $key,mixed $value):void{}
    public function offsetUnset(mixed $key):void{}
}
require_once dirname(__DIR__).'/free-library/includes/services/class-free-library-lms-reader-preview-service.php';
require_once dirname(__DIR__).'/free-library/includes/rest-api/class-free-library-rest-reader-controller.php';
require_once dirname(__DIR__).'/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
$GLOBALS['user']=4;$GLOBALS['allowed']=true;$GLOBALS['working']='allow';$GLOBALS['preview']='unavailable';$GLOBALS['policy_calls']=0;
$GLOBALS['published_versions']=array();$GLOBALS['published_calls']=array();$GLOBALS['working_calls']=array();$GLOBALS['preview_calls']=array();
$wpdb=new Navigation_DB();
$wpdb->versions[1]=(object)array('id'=>1,'item_id'=>0,'readiness_status'=>'ready','source_type'=>'google_drive','source_value'=>'private-provider-object-id','source_hash'=>str_repeat('a',64),'source_metadata'=>wp_json_encode(array('lms_upload_claim'=>array('course_id'=>9),'remote_url'=>'https://private.invalid/provider-object')),'file_type'=>'pdf','original_filename'=>'../private/Faith.pdf','is_encrypted'=>0,'language_code'=>'en','variant_label'=>'Working English','version_role'=>'main','is_primary'=>false);
$service=new Free_Library_LMS_Reader_Preview_Service();
$controller=new Free_Library_REST_Reader_Controller();
$downloads=(new ReflectionClass(Free_Library_REST_Uploads_Controller::class))->newInstanceWithoutConstructor();
$payload=$service->get_payload(1,9);
check(is_array($payload) && 0===$payload['item']['id'] && 0===$payload['version']['item_id'] && array('type'=>'lms_working','course_id'=>9)===$payload['reading_context'],'Ready unattached manager upload receives honest synthetic working context.');
check('Faith.pdf'===$payload['item']['title'] && !$payload['item']['can_share'] && !$payload['item']['can_edit'] && array()===$payload['item']['authors_full'],'Synthetic item exposes safe filename and no sharing/editing or invented attribution.');
check(0===Free_Library_Item_Read_Service::$calls && !isset($wpdb->versions[1]->_lms_reader_authority),'No synthetic item read, item write, or authority-mode persistence occurs.');
check(array($payload['version'])===$payload['available_versions'] && null===$payload['toc'],'Preview contains only the exact version and preserves existing reader TOC shape.');
$serialized=json_encode($payload);check(!str_contains($serialized,'private-provider-object-id')&&!str_contains($serialized,'private.invalid')&&!str_contains($serialized,'source_metadata')&&!str_contains($serialized,'source_hash')&&!str_contains($serialized,'_lms_reader_authority'),'Preview DTO redacts provider locator, metadata, hash and internal authority mode.');
parse_str((string)parse_url($payload['asset_url'],PHP_URL_QUERY),$query);
check(str_contains($payload['asset_url'],'/downloads/version/1?') && '9'===$query['lms_course_id'] && 'nonce-for-user-4'===$query['_wpnonce'] && !isset($query['view']),'Normal working grant uses existing normal download family even when preview is unavailable.');
check($downloads->check_download_permissions(new Preview_Request(1,$query)),'Normal manager asset URL passes the actual existing download guard.');
$GLOBALS['working']='deny';$GLOBALS['preview']='allow';$named=$service->get_payload(1,9);parse_str((string)parse_url($named['asset_url'],PHP_URL_QUERY),$named_query);
check('working_draft'===$named_query['view'] && $downloads->check_download_permissions(new Preview_Request(1,$named_query)),'Named-only preview uses the exact preview binary family.');
$normal_query=$named_query;unset($normal_query['view']);check(!$downloads->check_download_permissions(new Preview_Request(1,$normal_query)),'Named-only grantee cannot omit preview view to gain normal delivery.');
$GLOBALS['preview']='deny';check(!$downloads->check_download_permissions(new Preview_Request(1,$named_query)),'Each asset/range permission check repeats fresh named-preview authority.');
check(code($service->get_payload(1,9),'navigation_forbidden'),'Unrelated principal cannot get preview metadata.');
$GLOBALS['working']='unavailable';$GLOBALS['preview']='allow';check(code($service->get_payload(1,9),'navigation_forbidden'),'Unavailable normal authority has no preview bypass.');
$GLOBALS['working']='allow';$GLOBALS['user']=0;check(code($service->get_payload(1,9),'navigation_authentication_required'),'Anonymous working metadata denies.');$GLOBALS['user']=4;
check(code($service->get_payload(1,8),'navigation_working_authority_unavailable'),'Working claim course mismatch denies.');
$wpdb->versions[1]->readiness_status='pending';check(code($service->get_payload(1,9),'navigation_version_unready'),'Pending upload is not readable.');$wpdb->versions[1]->readiness_status='ready';
$wpdb->versions[2]=clone $wpdb->versions[1];$wpdb->versions[2]->id=2;$wpdb->versions[2]->item_id=2;$wpdb->versions[2]->original_filename='Published.pdf';
$wpdb->versions[3]=clone $wpdb->versions[2];$wpdb->versions[3]->id=3;$wpdb->versions[3]->original_filename='Private draft filename.pdf';
$wpdb->items[2]=(object)array('id'=>2,'status'=>'publish','lms_mode'=>1,'extra_data'=>wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'owned')));
$GLOBALS['published_versions']=array(2);$GLOBALS['working']='deny';$GLOBALS['preview']='deny';
$issued=Free_Library_Media_Capability::$issued;
check(code($controller->get_reader_version(new Preview_Request(3)),'navigation_forbidden') && $issued===Free_Library_Media_Capability::$issued,'Ordinary owned metadata denies guessed READY draft before capability issuance.');
check(code($controller->stream_reader_asset(new Preview_Request(3,array('media_cap'=>'scoped-capability'))),'navigation_forbidden'),'Valid existing capability cannot authorize unpublished owned asset.');
$ordinary=$controller->get_reader_version(new Preview_Request(2));
check($ordinary instanceof WP_REST_Response && 2===$ordinary->data['item']['id']&&!isset($ordinary->data['reading_context']),'Ordinary exact published reader payload retains its positive-item DTO.');
check(!in_array(3,array_column($ordinary->data['available_versions'],'id'),true)&&!str_contains(json_encode($ordinary->data),'Private draft filename'),'Published reader payload omits unpublished ready variant IDs and filenames.');

// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This isolated PHP fixture does not load WordPress URL helpers.
parse_str( (string) parse_url( $ordinary->data['asset_url'], PHP_URL_QUERY ), $published_native_query );
check( 'nonce-for-user-4' === ( $published_native_query['_wpnonce'] ?? '' ), 'Native published course descriptors retain their current browser nonce.' );
$published_nonce_calls               = $GLOBALS['preview_nonce_calls'];
Free_Library_OAuth_Context::$context = (object) array( 'actor_id' => 4 );
$published_delegated                 = $controller->get_reader_version( new Preview_Request( 2 ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This isolated PHP fixture does not load WordPress URL helpers.
parse_str( (string) parse_url( $published_delegated->data['asset_url'], PHP_URL_QUERY ), $published_delegated_query );
check( 'scoped-capability' === ( $published_delegated_query['media_cap'] ?? '' ) && ! isset( $published_delegated_query['_wpnonce'] ) && $published_nonce_calls === $GLOBALS['preview_nonce_calls'], 'OAuth published course descriptors retain the media capability without minting a browser nonce.' );
Free_Library_OAuth_Context::$context = null;
$published_native_again              = $controller->get_reader_version( new Preview_Request( 2 ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This isolated PHP fixture does not load WordPress URL helpers.
parse_str( (string) parse_url( $published_native_again->data['asset_url'], PHP_URL_QUERY ), $published_native_query_again );
check( 'nonce-for-user-4' === ( $published_native_query_again['_wpnonce'] ?? '' ), 'Native published course nonce delivery is restored after the delegated callback.' );

check(code($service->get_payload(2,9),'navigation_forbidden'),'Public published membership alone cannot enter working-preview metadata.');
$GLOBALS['working']='allow';$response=$controller->get_reader_version(new Preview_Request(1,array('lms_course_id'=>'9','view'=>'working_draft')));
check($response instanceof WP_REST_Response && 0===$response->data['item']['id']&&'private, no-store, max-age=0'===$response->headers['Cache-Control']&&'no-cache'===$response->headers['Pragma'],'Controller dispatches explicit context before ordinary item lookup and prevents caching.');
foreach(array(array('lms_course_id'=>'9'),array('view'=>'working_draft'),array('lms_course_id'=>array(9),'view'=>'working_draft'),array('lms_course_id'=>0,'view'=>'working_draft'),array('lms_course_id'=>'9','view'=>'unknown')) as $bad){check(code($controller->get_reader_version(new Preview_Request(1,$bad)),'reader_preview_context_invalid'),'Malformed or partial working context denies.');}
$GLOBALS['user']=0;check(code($controller->get_reader_version(new Preview_Request(1,array('lms_course_id'=>9,'view'=>'working_draft'))),'navigation_authentication_required'),'Controller callback repeats authentication.');$GLOBALS['user']=4;
$wpdb->items[2]->extra_data=wp_json_encode(array('lms_course_id'=>9,'lms_sync_mode'=>'linked'));
check(code($service->get_payload(2,9),'navigation_forbidden'),'Linked independent item cannot be entered using arbitrary course context.');
unset($wpdb->items[2]);check(code($service->get_payload(2,9),'navigation_forbidden'),'Standalone item cannot be entered using arbitrary course context.');
$controller->register_routes();$metadata_route=$GLOBALS['routes']['/reader/versions/(?P<id>[\d]+)'][0];$asset_route=$GLOBALS['routes']['/reader/assets/(?P<id>[\d]+)'][0];
check(isset($metadata_route['args']['lms_course_id'],$metadata_route['args']['view'])&&!isset($asset_route['args']['view']),'Only existing metadata route gains optional working context arguments.');
check(!array_filter($wpdb->commands,static fn($command)=>!str_starts_with($command,'SELECT')),'Preview and reader permission fixtures observe no DDL or business writes.');

foreach ( array( 'working', 'preview' ) as $authority_kind ) {
	$GLOBALS['user']    = 4;
	$GLOBALS['working'] = 'working' === $authority_kind ? 'allow' : 'deny';
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated fixture flag predates these OAuth cases and models the native preview gateway.
	$GLOBALS['preview']                  = 'preview' === $authority_kind ? 'allow' : 'unavailable';
	Free_Library_OAuth_Context::$context = (object) array( 'actor_id' => 4 );
	$nonce_calls                         = $GLOBALS['preview_nonce_calls'];
	$delegated                           = $service->get_payload( 1, 9 );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Parses the fixed synthetic ASCII fixture origin without a WordPress URL-parser dependency.
	parse_str( (string) parse_url( $delegated['asset_url'], PHP_URL_QUERY ), $delegated_query );
	check( 'scoped-working-' . $authority_kind === $delegated_query['media_cap'] && ! isset( $delegated_query['_wpnonce'] ) && $nonce_calls === $GLOBALS['preview_nonce_calls'], 'OAuth working metadata issues only a delegated capability without creating a browser nonce.' );
	check( array( 1, 9, $authority_kind ) === end( Free_Library_Media_Capability::$working_issued ), 'OAuth issuance receives the exact version, course and native authority kind.' );
	check( '9' === $delegated_query['lms_course_id'] && ( 'preview' === $authority_kind ? 'working_draft' === $delegated_query['view'] : ! isset( $delegated_query['view'] ) ), 'OAuth descriptor preserves the exact native course and view distinction.' );
	Free_Library_OAuth_Context::$context = null;
	$GLOBALS['user']                     = 0;
	check( $downloads->check_download_permissions( new Preview_Request( 1, $delegated_query ) ) && 0 === get_current_user_id(), 'Cookieless delegated working download uses its explicit principal without rebinding the global user.' );
	$authority_calls = 'working' === $authority_kind ? $GLOBALS['working_calls'] : $GLOBALS['preview_calls'];
	check( array( 9, 1, 4 ) === end( $authority_calls ), 'The original download guard repeats native authority with the verified actor.' );
	$GLOBALS[ $authority_kind ] = 'deny';
	check( ! $downloads->check_download_permissions( new Preview_Request( 1, $delegated_query ) ), 'A verified delegated actor cannot bypass current native working or preview denial.' );
	$GLOBALS[ $authority_kind ]                   = 'allow';
	$GLOBALS['user']                              = 4;
	Free_Library_Media_Capability::$working_valid = false;
	check( ! $downloads->check_download_permissions( new Preview_Request( 1, $delegated_query ) ), 'A failed delegated credential never falls back to an otherwise permitted logged-in actor.' );
	Free_Library_Media_Capability::$working_valid = true;
}
$GLOBALS['working'] = 'allow';
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Controls only the isolated native preview-gateway collaborator.
$GLOBALS['preview']                               = 'unavailable';
Free_Library_OAuth_Context::$context              = (object) array( 'actor_id' => 4 );
Free_Library_Media_Capability::$working_available = false;
$nonce_calls                                      = $GLOBALS['preview_nonce_calls'];
check( code( $service->get_payload( 1, 9 ), 'reader_capability_failed' ) && $nonce_calls === $GLOBALS['preview_nonce_calls'], 'Unavailable OAuth issuance fails closed without minting a native nonce credential.' );
Free_Library_Media_Capability::$working_available = true;
Free_Library_OAuth_Context::$context              = null;
$native_again                                     = $service->get_payload( 1, 9 );
// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Parses the same fixed synthetic ASCII fixture origin as the native baseline.
parse_str( (string) parse_url( $native_again['asset_url'], PHP_URL_QUERY ), $native_query_again );
check( 'nonce-for-user-4' === $native_query_again['_wpnonce'] && ! isset( $native_query_again['media_cap'] ), 'Native working descriptors retain their original browser nonce URL after OAuth cases.' );
// A file that stays in a server folder: the same refusals as in the reader.
require_once __DIR__ . '/fixtures/linked-file-fixture.php';
$linked                           = new Linked_Fixture();
$linked->link['item_version_id']  = 1;
$linked_service                   = new Free_Library_LMS_Reader_Preview_Service( $linked->service() );
$wpdb->versions[1]->source_type   = 'source_object';
$wpdb->versions[1]->source_value  = LINKED_UUID;
$linked_payload                   = $linked_service->get_payload( 1, 9 );
check( is_array( $linked_payload ) && ! str_contains( (string) json_encode( $linked_payload ), LINKED_UUID ), 'A linked file is offered without its link.' );
unlink( $linked->path() );
check( code( $linked_service->get_payload( 1, 9 ), 'library_file_missing' ), 'A linked file that is gone is refused with the reason.' );
if (in_array('--emit-payload',$argv ?? array(),true)) {
    echo json_encode($payload,JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} else {
    echo "LMS reader preview: $checks checks passed.\n";
}
