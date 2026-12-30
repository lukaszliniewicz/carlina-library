<?php
/**
 * Contract coverage for the setup in one go: where it says the setup stands, what
 * it refuses before the first write, what it writes, and how it goes on.
 *
 * The real stages run on an in-memory options table. WordPress, MariaDB, HTTP,
 * WP-CLI and MCP are covered by the setup-run rehearsal.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public function __construct( private string $code = '', private string $message = '', private array $data = array() ) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
	public function get_error_data(): array {
		return $this->data;
	}
}

/** Who is who, and what the site holds. */
final class Run_World {
	/** What somebody else does while the answers are checked, once. */
	public static ?Closure $meanwhile = null;
	public static int $user          = 1;
	public static bool $multisite    = false;
	/** @var array<int,object> */
	public static array $pages       = array();
	/** @var array<int,array<string,string>> */
	public static array $meta        = array();
	/** @var array<string,array<string,bool>> */
	public static array $caps        = array();
	/** @var list<string> */
	public static array $actions     = array();
	public static bool $may_publish  = true;
}

/** The options table, with a point after which the request is dead. */
final class Run_WPDB {
	public string $options    = 'wp_options';
	public string $prefix     = 'wp_';
	public string $last_error = '';
	/** @var array<string,string> */
	public array $rows        = array();
	public int $writes        = 0;
	public ?int $dies_after   = null;
	/** @var array<string,bool> */
	private array $locks      = array();

	/** The activation marker is only read through a query that is a string. */
	public function prepare( string $query, mixed ...$args ): array|string {
		if ( str_contains( $query, 'SELECT option_value, autoload' ) ) {
			return (string) $args[0];
		}
		return array(
			'query' => $query,
			'args'  => $args,
		);
	}

	public function get_var( array $prepared ): ?string {
		if ( str_contains( $prepared['query'], 'GET_LOCK' ) ) {
			$free                                = ! isset( $this->locks[ $prepared['args'][0] ] );
			$this->locks[ $prepared['args'][0] ] = true;
			return $free ? '1' : '0';
		}
		unset( $this->locks[ $prepared['args'][0] ] );
		return '1';
	}

	public function get_row( array|string $prepared ): ?array {
		$name = is_string( $prepared ) ? $prepared : $prepared['args'][0];
		return array_key_exists( $name, $this->rows ) ? array(
			'option_value' => $this->rows[ $name ],
			'autoload'     => 'no',
		) : null;
	}

	public function query( array $prepared ): int {
		if ( null !== $this->dies_after && $this->writes >= $this->dies_after ) {
			throw new RuntimeException( 'the request is dead' );
		}
		++$this->writes;
		$args = $prepared['args'];
		if ( str_contains( $prepared['query'], 'INSERT' ) ) {
			if ( array_key_exists( $args[0], $this->rows ) ) {
				return 0;
			}
			$this->rows[ $args[0] ] = $args[1];
			return 1;
		}
		$update = str_contains( $prepared['query'], 'UPDATE' );
		$name   = $update ? $args[1] : $args[0];
		if ( ( $this->rows[ $name ] ?? null ) !== ( $update ? $args[2] : $args[1] ) ) {
			return 0;
		}
		if ( $update ) {
			$this->rows[ $name ] = $args[0];
		} else {
			unset( $this->rows[ $name ] );
		}
		return 1;
	}
}

function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text ): string {
	return $text;
}
function maybe_serialize( mixed $value ): mixed {
	return is_array( $value ) ? serialize( $value ) : $value;
}
function maybe_unserialize( string $value ): mixed {
	$result = @unserialize( $value );
	return false === $result && 'b:0;' !== $value ? $value : $result;
}
function wp_json_encode( mixed $value ): string|false {
	return json_encode( $value );
}
function sanitize_text_field( string $value ): string {
	return trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $value ) ) );
}
function sanitize_title( string $value ): string {
	return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $value ) ), '-' );
}
function wp_strip_all_tags( string $value ): string {
	return strip_tags( $value );
}
function translate_user_role( string $value ): string {
	return $value;
}
function wp_cache_delete(): bool {
	return true;
}
function do_action( string $hook ): void {
	Run_World::$actions[] = $hook;
}
function get_option( string $name, mixed $fallback = false ): mixed {
	global $wpdb;
	return isset( $wpdb->rows[ $name ] ) ? maybe_unserialize( $wpdb->rows[ $name ] ) : $fallback;
}
function update_option(): bool {
	return true;
}
function get_current_user_id(): int {
	return Run_World::$user;
}
function user_can( int $user, string $capability ): bool {
	return 1 === $user || ( $user > 1 && 'read' === $capability );
}
function current_user_can( string $capability ): bool {
	if ( in_array( $capability, array( 'edit_pages', 'publish_pages' ), true ) && ! Run_World::$may_publish ) {
		return false;
	}
	return user_can( Run_World::$user, $capability );
}
function is_multisite(): bool {
	return Run_World::$multisite;
}
function is_user_logged_in(): bool {
	return Run_World::$user > 0;
}
function get_post( int $id ): ?object {
	return Run_World::$pages[ $id ] ?? null;
}
function get_pages( array $args ): array {
	return array_slice( array_values( Run_World::$pages ), (int) $args['offset'], (int) $args['number'] );
}
function get_posts( array $args ): array {
	return array_values( array_filter( Run_World::$pages, static fn( object $page ): bool => ( Run_World::$meta[ $page->ID ][ $args['meta_key'] ] ?? null ) === $args['meta_value'] ) );
}
function has_shortcode( string $content, string $tag ): bool {
	return str_contains( $content, "[{$tag}]" );
}
function get_permalink( object $page ): string {
	return 'https://library.invalid/' . $page->post_name . '/';
}
function run_page( int $id, string $title, string $content, string $status = 'publish' ): void {
	Run_World::$pages[ $id ] = (object) array(
		'ID'           => $id,
		'post_author'  => 1,
		'post_content' => $content,
		'post_name'    => 'page-' . $id,
		'post_status'  => $status,
		'post_title'   => $title,
		'post_type'    => 'page',
	);
}
function wp_insert_post( array $post ): int {
	$id                      = 200 + count( Run_World::$pages );
	Run_World::$pages[ $id ] = (object) ( $post + array(
		'ID'        => $id,
		'post_name' => 'catalogue',
	) );
	return $id;
}
function update_post_meta( int $id, string $key, string $value ): bool {
	Run_World::$meta[ $id ][ $key ] = $value;
	return true;
}

const RUN_ROLES = array(
	'administrator' => array( 'name' => 'Administrator' ),
	'editor'        => array( 'name' => 'Editor' ),
	'contributor'   => array( 'name' => 'Contributor' ),
	'subscriber'    => array( 'name' => 'Subscriber' ),
	// WordPress takes this name, the stage that gives the roles their part does not.
	'custom.role'   => array( 'name' => 'Custom' ),
);
function wp_roles(): object {
	$meanwhile            = Run_World::$meanwhile;
	Run_World::$meanwhile = null;
	if ( $meanwhile ) {
		$meanwhile();
	}
	return new class() {
		/** @var array<string,array{name:string}> */
		public array $roles = RUN_ROLES;
		public function is_role( string $role ): bool {
			return isset( $this->roles[ $role ] );
		}
	};
}
function get_role( string $slug ): ?object {
	if ( ! isset( RUN_ROLES[ $slug ] ) ) {
		return null;
	}
	return new class( $slug ) {
		/** @var array<string,bool> */
		public array $capabilities;
		public function __construct( private string $slug ) {
			$this->capabilities = Run_World::$caps[ $slug ] ?? array();
		}
		public function add_cap( string $capability, bool $grant = true ): void {
			Run_World::$caps[ $this->slug ][ $capability ] = $grant;
			$this->capabilities[ $capability ]             = $grant;
		}
		public function remove_cap( string $capability ): void {
			unset( Run_World::$caps[ $this->slug ][ $capability ], $this->capabilities[ $capability ] );
		}
	};
}

global $wpdb;
$wpdb = new Run_WPDB();

foreach ( array( 'setup-state', 'public-presentation', 'installation-context', 'installation-lifecycle', 'capability-contract', 'preset-contract', 'exposure-preview', 'setup-adoption-role-capability', 'setup-adoption-page', 'setup-adoption-plan-contract', 'setup-adoption-journal', 'setup-adoption-visibility', 'setup-adoption-service', 'setup-run' ) as $file ) {
	require_once dirname( __DIR__ ) . "/free-library/includes/core/class-free-library-{$file}.php";
}

function run_assert( mixed $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}
function run_refused( mixed $result, string $code, string $message, ?string $field = null ): void {
	$got = $result instanceof WP_Error ? $result->get_error_code() . ' ' . ( $result->get_error_data()['field'] ?? '' ) . ' ' . $result->get_error_message() : var_export( $result, true );
	run_assert( $result instanceof WP_Error && 'free_library_setup_' . $code === $result->get_error_code() && ( null === $field || $field === ( $result->get_error_data()['field'] ?? null ) ), "{$message} ({$got})" );
}

/** A newly installed site. */
function run_reset( bool $marker = true ): void {
	global $wpdb;
	$wpdb             = new Run_WPDB();
	Run_World::$user  = 1;
	Run_World::$pages = array();
	Run_World::$meta  = array();
	Run_World::$caps  = array();
	Run_World::$actions     = array();
	Run_World::$multisite   = false;
	Run_World::$may_publish = true;
	if ( $marker ) {
		$wpdb->rows['free_library_installation_lifecycle'] = serialize(
			array(
				'schema_version'   => 1,
				'origin'           => 'fresh_post_p2_06b',
				'bootstrap_status' => 'ready',
			)
		);
	}
}
/** The setup state as the first stage writes it. */
function run_configure( string $profile = 'neutral' ): void {
	global $wpdb;
	$wpdb->rows['free_library_installation_context'] = serialize(
		array(
			'schema_version'        => 1,
			'revision'              => 1,
			'setup_status'          => 'configured',
			'compatibility_profile' => $profile,
			'identity'              => array(
				'kind' => 'personal',
				'name' => 'Shelf',
				'slug' => '',
			),
		)
	);
}
function run_status(): string {
	$status = Free_Library_Setup_Run::status();
	run_assert( ! is_wp_error( $status ), 'The standing is readable: ' . ( $status instanceof WP_Error ? $status->get_error_message() : '' ) );
	return $status['status'];
}

$vault = array(
	'type' => 'personal_vault',
	'name' => 'My books',
);
$org   = array(
	'type'     => 'organization_library',
	'name'     => 'The Library',
	'summary'  => 'What we have.',
	'audience' => 'readers_sign_in',
);

// Open: what can be answered.
run_reset();
run_page( 10, 'Books', '[free_library]' );
$open = Free_Library_Setup_Run::status();
run_assert( 'open' === $open['status'] && null === $open['type'] && null === $open['name'] && null === $open['audience'] && null === $open['page'], 'A new site is open and nothing is set.' );
run_assert( array( 'types', 'page', 'pages', 'roles' ) === array_keys( $open['choices'] ) && array( array( 'id' => 10, 'title' => 'Books' ) ) === $open['choices']['pages'], 'The pages that show the catalogue are offered.' );
run_assert( array( 'type' => 'personal_vault', 'audience_fixed' => true, 'audience' => 'members' ) === $open['choices']['types'][0] && false === $open['choices']['types'][1]['audience_fixed'], 'The types say whether the audience is fixed.' );
run_assert( array( 'personal_vault', 'private_circle', 'family_library', 'personal_publisher', 'organization_library' ) === array_column( $open['choices']['types'], 'type' ), 'The family kind is listed after the private circle.' );
run_assert( array( 'type' => 'family_library', 'audience_fixed' => true, 'audience' => 'members' ) === $open['choices']['types'][2] && array( 'owner', 'members' ) === array_column( $open['choices']['roles']['family_library'], 'assignment' ), 'A family fixes who sees it and has the roles of a private circle.' );
run_assert( array( 'administrators', 'managers', 'members' ) === array_column( $open['choices']['roles']['organization_library'], 'assignment' ) && 'editor' === $open['choices']['roles']['organization_library'][1]['suggested'], 'The roles of each type, with the suggested one.' );

// The dry run completes the answers and writes nothing.
$before = $wpdb->rows;
$checked = Free_Library_Setup_Run::check( $vault, 1 );
run_assert( array( 'type' => 'personal_vault', 'name' => 'My books', 'summary' => 'A private library.', 'audience' => 'members', 'page' => 10, 'roles' => array( 'owner' => 'administrator' ) ) === $checked, 'Every answer is completed: ' . var_export( $checked, true ) );
Run_World::$pages = array();
run_assert( 'new' === Free_Library_Setup_Run::check( $vault, 1 )['page'], 'With no such page a new one is made.' );
run_page( 10, 'Books', '[free_library]' );
run_page( 11, 'Plain', 'No catalogue.' );
$wpdb->rows['free_library_page_id'] = '11';
run_assert( 10 === Free_Library_Setup_Run::check( $vault, 1 )['page'], 'A catalogue page that shows no catalogue is passed over.' );
unset( $wpdb->rows['free_library_page_id'] );
run_page( 12, 'Catalogue', '[free_library]' );
$wpdb->rows['free_library_page_id'] = '12';
run_assert( 12 === Free_Library_Setup_Run::check( $vault, 1 )['page'], 'The page that is the catalogue now comes first.' );
unset( $wpdb->rows['free_library_page_id'] );

// Every refusal, before anything is written.
$refusals = array(
	array( array( 'name' => 'x' ), 'type' ),
	array( array( 'type' => 'iarf_organization', 'name' => 'x' ), 'type' ),
	array( array( 'type' => 'personal_vault' ), 'name' ),
	array( array( 'type' => 'personal_vault', 'name' => '  ' ), 'name' ),
	array( array( 'type' => 'personal_vault', 'name' => 'see www.example.org' ), 'name' ),
	array( array( 'type' => 'personal_vault', 'name' => str_repeat( 'é', 100 ) ), 'name' ),
	array( array( 'type' => 'personal_vault', 'name' => 'x', 'summary' => '<b>' ), 'summary' ),
	array( array( 'type' => 'personal_publisher', 'name' => 'x' ), 'summary' ),
	array( array( 'type' => 'private_circle', 'name' => 'x' ), 'audience' ),
	array( array( 'type' => 'private_circle', 'name' => 'x', 'audience' => 'friends' ), 'audience' ),
	array( $vault + array( 'audience' => 'everyone' ), 'audience' ),
	array( $vault + array( 'page' => 11 ), 'page' ),
	array( $vault + array( 'page' => '10' ), 'page' ),
	array( $vault + array( 'page' => 99 ), 'page' ),
	array( $vault + array( 'roles' => array( 'owner' => 'nobody' ) ), 'roles' ),
	array( $vault + array( 'roles' => array( 'managers' => 'editor' ) ), 'roles' ),
	array( $org + array( 'roles' => array( 'managers' => 'administrator' ) ), 'roles' ),
	array( $vault + array( 'roles' => 'owner' ), 'roles' ),
	array( $org + array( 'roles' => array( 'managers' => 'custom.role' ) ), 'roles' ),
	array( $vault + array( 'sources' => 'folder' ), 'sources' ),
);
$before = $wpdb->rows;
foreach ( $refusals as list( $answers, $field ) ) {
	run_refused( Free_Library_Setup_Run::check( $answers, 1 ), 'invalid_answer', "check refuses {$field}", $field );
	run_refused( Free_Library_Setup_Run::run( $answers, 1 ), 'invalid_answer', "run refuses {$field}", $field );
}
Run_World::$may_publish = false;
run_refused( Free_Library_Setup_Run::run( $vault + array( 'page' => 'new' ), 1 ), 'invalid_answer', 'A new page needs the right to publish one', 'page' );
Run_World::$may_publish = true;
run_refused( Free_Library_Setup_Run::run( $vault, 2 ), 'forbidden', 'Another user than the current one' );
Run_World::$user = 2;
run_refused( Free_Library_Setup_Run::run( $vault, 2 ), 'forbidden', 'Somebody who does not manage the site' );
run_refused( Free_Library_Setup_Run::status(), 'forbidden', 'Nor may they read the standing' );
Run_World::$user = 0;
run_refused( Free_Library_Setup_Run::run( $vault, 0 ), 'forbidden', 'A visitor' );
Run_World::$user = 1;
run_assert( $before === $wpdb->rows && 0 === $wpdb->writes && 3 === count( Run_World::$pages ), 'No refusal wrote anything.' );

// One run sets up a library for one person.
$done = Free_Library_Setup_Run::run( $vault, 1 );
run_assert( ! is_wp_error( $done ), 'The vault is set up: ' . ( $done instanceof WP_Error ? $done->get_error_code() . ' ' . $done->get_error_message() : '' ) );
run_assert( array( 'status' => 'finished', 'type' => 'personal_vault', 'name' => 'My books', 'audience' => 'members', 'page' => array( 'id' => 10, 'title' => 'Books', 'url' => 'https://library.invalid/page-10/' ) ) === $done, 'It answers as the standing does: ' . var_export( $done, true ) );
run_assert( 'off' === $wpdb->rows['free_library_comments'] && '10' === $wpdb->rows['free_library_page_id'] && in_array( 'iarf_site_text_changed', Run_World::$actions, true ), 'Comments are off, the page is chosen and the site text is announced.' );
run_assert( ! empty( Run_World::$caps['administrator'] ), 'The owner role gained its part.' );
$before = $wpdb->rows;
run_refused( Free_Library_Setup_Run::run( $vault, 1 ), 'finished', 'A second run' );
run_refused( Free_Library_Setup_Run::check( $vault, 1 ), 'finished', 'A second dry run' );
run_assert( $before === $wpdb->rows, 'and it changes nothing.' );

// A family: no audience is asked, the summary may be left out, and books of one's own and invitations are switched on.
if ( ! class_exists( 'Free_Library_Invitations', false ) ) {
	/** Invitations that can exist; the real rules have their own test. */
	class Free_Library_Invitations {
		public static bool $available = true;
		public static function available(): bool {
			return self::$available;
		}
	}
}
run_reset();
run_page( 10, 'Books', '[free_library]' );
$family = array(
	'type' => 'family_library',
	'name' => 'Our home',
);
run_assert( array( 'type' => 'family_library', 'name' => 'Our home', 'summary' => 'A private library.', 'audience' => 'members', 'page' => 10, 'roles' => array( 'owner' => 'administrator', 'members' => 'subscriber' ) ) === Free_Library_Setup_Run::check( $family, 1 ), 'A family completes without a summary or an audience.' );
$done = Free_Library_Setup_Run::run( $family, 1 );
run_assert( ! is_wp_error( $done ) && 'finished' === $done['status'] && 'family_library' === $done['type'] && 'members' === $done['audience'], 'A family is set up: ' . var_export( $done, true ) );
run_assert( 'members_only' === $wpdb->rows['free_library_catalogue_visibility'] && 'members_only' === $wpdb->rows['free_library_access_visibility'] && 'on' === $wpdb->rows['free_library_own_works'] && '1' === $wpdb->rows['free_library_invitations_enabled'] && ! isset( $wpdb->rows['free_library_comments'] ), 'A family fixes members-only exposure and switches on books of one\'s own and invitations.' );
run_reset();
run_page( 10, 'Books', '[free_library]' );
Free_Library_Invitations::$available = false;
$done = Free_Library_Setup_Run::run( $family, 1 );
run_assert( ! is_wp_error( $done ) && 'on' === $wpdb->rows['free_library_own_works'] && ! isset( $wpdb->rows['free_library_invitations_enabled'] ), 'Without invitations a family still switches on books of one\'s own.' );
Free_Library_Invitations::$available = true;

// An organisation, with a chosen page and roles.
run_reset();
run_page( 10, 'First', '[free_library]' );
run_page( 20, 'Second', '[free_library]' );
$done = Free_Library_Setup_Run::run( $org + array( 'page' => 20, 'roles' => array( 'managers' => 'contributor', 'members' => 'subscriber' ) ), 1 );
run_assert( ! is_wp_error( $done ) && 'finished' === $done['status'] && 'readers_sign_in' === $done['audience'] && 20 === $done['page']['id'], 'An organisation is set up: ' . var_export( $done, true ) );
run_assert( ! empty( Run_World::$caps['contributor'] ) && empty( Run_World::$caps['editor'] ), 'The roles that were chosen gained their part.' );

// Where there is no setup.
run_reset();
Run_World::$multisite = true;
run_assert( 'unavailable' === run_status(), 'A network of sites' );
run_refused( Free_Library_Setup_Run::run( $vault, 1 ), 'unavailable', 'is refused' );
run_reset();
run_configure( 'iarf' );
run_assert( 'unavailable' === run_status(), 'The host-managed profile' );
run_reset( false );
run_assert( 'unavailable' === run_status(), 'An older site that never had the setup' );
run_refused( Free_Library_Setup_Run::run( $vault, 1 ), 'unavailable', 'is refused' );

// Broken off between the details and the preview: nothing in the journal, and yet not finished.
run_reset();
run_configure();
run_assert( 'begun' === run_status(), 'A new site that is configured and holds no finished setup is begun.' );
run_assert( isset( Free_Library_Setup_Run::status()['choices'] ), 'and offers its choices.' );
$done = Free_Library_Setup_Run::run( $vault, 1 );
run_assert( ! is_wp_error( $done ) && 'finished' === $done['status'] && 'My books' === $done['name'], 'It goes on: ' . var_export( $done, true ) );

// The same without the marker: set up before there was a journal, or by hand.
run_reset( false );
run_configure();
run_assert( 'finished' === run_status(), 'Without the marker it counts as finished.' );
run_refused( Free_Library_Setup_Run::run( $vault, 1 ), 'finished', 'and is never set up again' );

// A full journal may have dropped the record of the finished setup.
run_reset();
run_configure();
for ( $count = 1; $count <= Free_Library_Setup_Adoption_Journal::MAX_TERMINAL_SUMMARIES; $count++ ) {
	$state     = Free_Library_Setup_State::read();
	$operation = Free_Library_Setup_Adoption_Service::preview(
		array(
			'command'                 => 'installation_adoption.preview',
			'command_version'         => 1,
			'expected_setup_revision' => $state['revision'],
			'preset_id'               => 'personal_vault',
			'exposure_choices'        => array(),
		)
	);
	run_assert( ! is_wp_error( $operation ), 'preview' );
	Free_Library_Setup_Adoption_Service::abandon(
		array(
			'command'                     => 'installation_adoption.abandon',
			'command_version'             => 1,
			'expected_journal_revision'   => $operation['journal_revision'],
			'expected_operation_revision' => $operation['operation_revision'],
			'operation_id'                => $operation['operation_id'],
			'plan_fingerprint'            => $operation['plan_fingerprint'],
		)
	);
	run_assert( ( $count < Free_Library_Setup_Adoption_Journal::MAX_TERMINAL_SUMMARIES ? 'begun' : 'finished' ) === run_status(), "After {$count} abandoned operations: " . run_status() );
}

/**
 * Break a run off after each write in turn and ask for it again. It either goes
 * on to the end or says that it is stuck, and then changes nothing.
 *
 * @return array{finished:list<int>,stuck:list<int>}
 */
function run_break_everywhere( array $answers ): array {
	global $wpdb;
	$outcomes = array(
		'finished' => array(),
		'stuck'    => array(),
	);
	for ( $writes = 0; ; $writes++ ) {
		run_reset();
		$wpdb->dies_after = $writes;
		try {
			$first = Free_Library_Setup_Run::run( $answers, 1 );
		} catch ( RuntimeException ) {
			$first = null;
		}
		if ( is_array( $first ) ) {
			return $outcomes;
		}
		run_assert( $writes < 200, 'The run ends.' );
		$wpdb->dies_after = null;
		$status           = run_status();
		if ( 'stuck' === $status ) {
			$before = $wpdb->rows;
			run_refused( Free_Library_Setup_Run::run( $answers, 1 ), 'stuck', "Broken off after {$writes} writes" );
			run_assert( $before === $wpdb->rows, "and after {$writes} writes a refused run writes nothing." );
			$outcomes['stuck'][] = $writes;
			continue;
		}
		if ( 'finished' !== $status ) {
			$again = Free_Library_Setup_Run::run( $answers, 1 );
			run_assert( ! is_wp_error( $again ) && 'finished' === $again['status'], "Broken off after {$writes} writes ({$status}), the second run completes: " . ( $again instanceof WP_Error ? $again->get_error_code() . ' ' . $again->get_error_message() : var_export( $again, true ) ) );
		}
		run_assert( 1 === count( Run_World::$pages ), "after {$writes} writes there is one page." );
		$outcomes['finished'][] = $writes;
	}
}
$outcomes = run_break_everywhere( $org );
run_assert( count( $outcomes['finished'] ) > 8, 'Each stage can be broken off after and gone on from: ' . json_encode( $outcomes ) );

// What was applied stays: another answer for it is refused.
run_reset();
$writes = 0;
do {
	run_reset();
	$wpdb->dies_after = ++$writes;
	try {
		Free_Library_Setup_Run::run( $org, 1 );
	} catch ( RuntimeException ) {
		$wpdb->dies_after = null;
	}
	$wpdb->dies_after = null;
	$journal          = Free_Library_Setup_Adoption_Service::status();
} while ( 'awaiting_next_step' !== ( $journal['active_operation']['status'] ?? null ) );
$before = $wpdb->rows;
run_refused( Free_Library_Setup_Run::run( array( 'audience' => 'members' ) + $org, 1 ), 'invalid_answer', 'Another audience', 'audience' );
run_refused( Free_Library_Setup_Run::run( array( 'name' => 'Other' ) + $org, 1 ), 'invalid_answer', 'Another name', 'name' );
run_refused( Free_Library_Setup_Run::run( array( 'summary' => 'Other.' ) + $org, 1 ), 'invalid_answer', 'Another summary', 'summary' );
run_refused( Free_Library_Setup_Run::run( array( 'type' => 'private_circle' ) + $org, 1 ), 'stuck', 'Another type' );
run_assert( $before === $wpdb->rows, 'None of them wrote.' );
$short = $org;
unset( $short['audience'], $short['summary'] );
$done = Free_Library_Setup_Run::run( $short, 1 );
run_assert( ! is_wp_error( $done ) && 'readers_sign_in' === $done['audience'], 'What is recorded need not be said again.' );

// The page that is taken without an answer is the one that is named: the present one before the first in the list.
run_reset();
run_assert( null === Free_Library_Setup_Run::status()['choices']['page'], 'without a page there is none to name' );
run_page( 10, 'Books', '[free_library]' );
run_page( 20, 'Reading room', '[free_library]' );
$wpdb->rows['free_library_page_id'] = '20';
run_assert( array( 'id' => 20, 'title' => 'Reading room' ) === Free_Library_Setup_Run::status()['choices']['page'] && 20 === Free_Library_Setup_Run::check( $vault, 1 )['page'], 'the present page is named and taken' );
$wpdb->rows['free_library_page_id'] = '0';
run_assert( 10 === Free_Library_Setup_Run::status()['choices']['page']['id'] && 10 === Free_Library_Setup_Run::check( $vault, 1 )['page'], 'else the first that shows the catalogue' );

// Two at once: while one runs, also between its first two records, another one is turned away and changes nothing.
run_reset();
$second               = null;
Run_World::$meanwhile = static function () use ( $org, &$second ): void {
	$before = $GLOBALS['wpdb']->rows;
	$second = Free_Library_Setup_Run::run( $org, 1 );
	run_assert( $before === $GLOBALS['wpdb']->rows, 'the second writes nothing' );
};
$first = Free_Library_Setup_Run::run( $vault, 1 );
run_refused( $second, 'busy', 'the second is told that another one is under way' );
run_assert( ! is_wp_error( $first ) && 'finished' === $first['status'] && 'My books' === $first['name'] && 'personal_vault' === $first['type'], 'the first finishes with its own answers' );
run_refused( Free_Library_Setup_Run::run( $org, 1 ), 'finished', 'and lets the next one in, which finds the library finished' );

// The advanced screen does not wait for this routine: what it saved in the meantime stays.
run_reset();
Run_World::$meanwhile = static function (): void {
	run_configure();
	$GLOBALS['saved'] = $GLOBALS['wpdb']->rows;
};
run_assert( is_wp_error( Free_Library_Setup_Run::run( $vault, 1 ) ) && $GLOBALS['saved'] === $wpdb->rows, 'what somebody saved while the answers were checked is not written over' );

// A setup that broke off before its first stage is a begun one, although nothing stands in the journal.
run_reset();
run_assert( ! Free_Library_Setup_Run::is_begun(), 'an open setup is not a begun one' );
run_configure();
run_assert( Free_Library_Setup_Run::is_begun(), 'a name without a stage is a begun setup' );
run_reset( false );
run_configure();
run_assert( ! Free_Library_Setup_Run::is_begun(), 'an older site with a name of its own has begun nothing' );

// The tool names the same kinds and audiences without loading the routine.
require_once dirname( __DIR__ ) . '/free-library/includes/mcp/class-free-library-mcp-setup-tools.php';
$offered = Free_Library_MCP_Setup_Tools::definition( array() )['inputSchema']['properties'];
run_assert( Free_Library_Setup_Run::TYPES === $offered['type']['enum'] && array_keys( Free_Library_Setup_Run::AUDIENCES ) === $offered['audience']['enum'], 'The tool offers what the routine takes.' );

fwrite( STDOUT, 'Setup run tests passed (broken off and completed after ' . count( $outcomes['finished'] ) . ' points, stuck after ' . count( $outcomes['stuck'] ) . ").\n" );
