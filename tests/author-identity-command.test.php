<?php
/**
 * Isolated contract fixture for host author identity persistence.
 *
 * @package Free_Library
 */

declare(strict_types=1);

$tmp            = sys_get_temp_dir() . '/free-library-author-identity-' . bin2hex( random_bytes( 4 ) );
$wordpress_path = $tmp . '/wordpress';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only this test's unique temporary WordPress directory.
mkdir( $wordpress_path, 0700, true );
register_shutdown_function(
	static function () use ( $tmp, $wordpress_path ): void {
		foreach ( array( $wordpress_path, $tmp ) as $directory ) {
			if ( is_dir( $directory ) && ! is_link( $directory ) ) {
				$entries = scandir( $directory );
				if ( is_array( $entries ) && array( '.', '..' ) === $entries ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only this test's unique empty scratch directory.
					rmdir( $directory );
				}
			}
		}
	}
);
define( 'ABSPATH', $wordpress_path . '/' );

final class WP_Error {
	private string $code;
	private string $message;
	private array $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = is_array( $data ) ? $data : array();
	}

	public function get_error_code(): string {
		return $this->code; }
	public function get_error_message(): string {
		return $this->message; }
	public function get_error_data(): array {
		return $this->data; }
}

function is_wp_error( $value ): bool {
	return $value instanceof WP_Error; }
function __( $text, $domain = null ): string {
	unset( $domain );
	if ( ! empty( $GLOBALS['author_identity_throw_warning_translation'] ) && 'Same-name custom author profiles remain separate; review them manually before any merge.' === $text ) {
		throw new RuntimeException( 'Synthetic warning translation failure.' );
	}
	if ( isset( $GLOBALS['author_identity_translation_hook'] ) && is_callable( $GLOBALS['author_identity_translation_hook'] ) ) {
		return (string) ( $GLOBALS['author_identity_translation_hook'] )( (string) $text );
	}
	return (string) $text;
}
function sanitize_text_field( $value ): string {
	if ( ( $GLOBALS['author_identity_throw_warning_value'] ?? null ) === $value ) {
		throw new RuntimeException( 'Synthetic warning sanitization failure.' );
	}
	return trim( (string) $value );
}
function sanitize_title( $value ): string {
	return trim( (string) preg_replace( '/[^a-z0-9]+/i', '-', strtolower( (string) $value ) ), '-' ); }
function current_time( $type ): string {
	unset( $type );
	return '2026-09-12 00:00:00'; }

$GLOBALS['author_identity_users'] = array(
	17 => (object) array(
		'ID'           => 17,
		'display_name' => '',
		'user_login'   => 'ada',
	),
	18 => (object) array(
		'ID'           => 18,
		'display_name' => 'Grace Hopper',
		'user_login'   => 'grace',
	),
);
function get_userdata( $id ) {
	return $GLOBALS['author_identity_users'][ (int) $id ] ?? false;
}

final class Free_Library_Database {
	public static function instance(): self {
		return new self(); }
	public function get_table_name( $name ): string {
		return array(
			'authors'        => 'wp_free_library_authors',
			'author_aliases' => 'wp_free_library_author_aliases',
		)[ $name ];
	}
}

final class Free_Library_Transaction_State {
	public static function is_active( $wpdb ): ?bool {
		return ! empty( $wpdb->in_transaction ); }
}

final class Author_Identity_WPDB {
	public string $last_error   = '';
	public string $users        = 'wp_users';
	public string $prefix       = 'wp_';
	public bool $in_transaction = false;
	public int $insert_id       = 0;
	public int $next_id         = 100;
	public array $authors       = array();
	public array $queries       = array();
	public array $writes        = array();
	public ?string $failure     = null;
	public bool $fail_commit    = false;
	/**
	 * Controlled lifecycle callbacks.
	 *
	 * @var array<string,callable>
	 */
	public array $hooks = array();
	/**
	 * SQL fragment selecting a preparation refusal.
	 *
	 * @var string|null
	 */
	public ?string $prepare_failure = null;
	/**
	 * Whether the selected preparation throws.
	 *
	 * @var bool
	 */
	public bool $throw_on_prepare_failure = false;
	/**
	 * Whether the selected preparation returns only whitespace.
	 *
	 * @var bool
	 */
	public bool $whitespace_prepare_failure = false;
	/**
	 * Current fake native error-suppression mode.
	 *
	 * @var bool
	 */
	public bool $errors_suppressed = false;
	/**
	 * Recorded native suppression changes.
	 *
	 * @var list<bool>
	 */
	public array $suppression_changes = array();
	private array $snapshot           = array();

	/**
	 * Get or set fake database error suppression using wpdb's native contract.
	 *
	 * @param bool $setting Requested suppression value.
	 * @return bool Previous suppression value.
	 */
	public function suppress_errors( $setting = true ): bool {
		$previous                    = $this->errors_suppressed;
		$this->errors_suppressed     = (bool) $setting;
		$this->suppression_changes[] = $this->errors_suppressed;
		return $previous;
	}

	/**
	 * Invoke one controlled fake-database lifecycle callback.
	 *
	 * @param string $point Named callback point.
	 * @return void
	 */
	private function invoke_hook( string $point ): void {
		if ( isset( $this->hooks[ $point ] ) && is_callable( $this->hooks[ $point ] ) ) {
			( $this->hooks[ $point ] )( $this );
		}
	}

	public function prepare( $query, ...$args ): ?string {
		if ( false !== strpos( (string) $query, 'SELECT ID FROM wp_users' ) && isset( $this->hooks['during_user_lock_prepare'] ) ) {
			$this->invoke_hook( 'during_user_lock_prepare' );
		}
		if ( null !== $this->prepare_failure && false !== strpos( (string) $query, $this->prepare_failure ) ) {
			if ( $this->throw_on_prepare_failure ) {
				throw new RuntimeException( 'Synthetic prepare failure.' );
			}
			if ( $this->whitespace_prepare_failure ) {
				return '   ';
			}
			return null;
		}
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( array_values( $args ) as $argument ) {
			$query = (string) preg_replace_callback(
				'/%[ds]/',
				static function ( $match ) use ( $argument ): string {
					return 'd' === $match[0][1] ? (string) (int) $argument : "'" . addslashes( (string) $argument ) . "'";
				},
				(string) $query,
				1
			);
		}
		return (string) $query;
	}

	public function query( $query ) {
		$query            = trim( (string) preg_replace( '/\s+/', ' ', (string) $query ) );
		$this->queries[]  = $query;
		$this->last_error = '';
		if ( 'START TRANSACTION' === $query ) {
			if ( $this->in_transaction ) {
				$this->last_error = 'nested transaction';
				return false; }
			$this->snapshot       = $this->authors;
			$this->in_transaction = true;
			$this->invoke_hook( 'after_start' );
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->in_transaction ) {
				$this->authors = $this->snapshot;
			}
			$this->in_transaction = false;
			$this->invoke_hook( 'after_rollback' );
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_commit ) {
				$this->fail_commit = false;
				$this->last_error  = 'commit failed';
				return false;
			}
			$this->in_transaction = false;
			$this->snapshot       = array();
			$this->invoke_hook( 'after_commit' );
			return 0;
		}
		$this->last_error = 'unexpected query';
		return false;
	}

	public function get_var( $query ) {
		$query            = trim( (string) preg_replace( '/\s+/', ' ', (string) $query ) );
		$this->queries[]  = $query;
		$this->last_error = '';
		if ( false !== strpos( $query, 'SELECT ID FROM wp_users WHERE ID = ' ) ) {
			if ( $this->failure && false !== strpos( $query, $this->failure ) ) {
				$this->last_error = 'read failed';
				$this->invoke_hook( 'after_user_lock' );
				return false;
			}
			preg_match( '/ID = (\d+)/', $query, $match );
			$result = isset( $match[1] ) && isset( $GLOBALS['author_identity_users'][ (int) $match[1] ] ) ? (string) $match[1] : null;
			$this->invoke_hook( 'after_user_lock' );
			return $result;
		}
		if ( false !== strpos( $query, 'SELECT id FROM wp_free_library_authors WHERE slug = ' ) ) {
			if ( $this->failure && false !== strpos( $query, $this->failure ) ) {
				$this->last_error = 'read failed';
				return false;
			}
			preg_match( "/'([^']+)'/", $query, $match );
			foreach ( $this->authors as $author ) {
				if ( ( $author->slug ?? '' ) === ( $match[1] ?? '' ) ) {
					return (string) $author->id;
				}
			}
			return null;
		}
		$this->last_error = 'unexpected scalar query';
		return false;
	}

	public function get_results( $query, $output = null ) {
		unset( $output );
		$query            = trim( (string) preg_replace( '/\s+/', ' ', (string) $query ) );
		$this->queries[]  = $query;
		$this->last_error = '';
		if ( $this->failure && false !== strpos( $query, $this->failure ) ) {
			$this->last_error = 'read failed';
			return false;
		}
		if ( false !== strpos( $query, 'network_user_id = ' ) ) {
			preg_match( '/network_user_id = (\d+)/', $query, $match );
			$id = (int) ( $match[1] ?? 0 );
			return array_values( array_filter( $this->authors, static fn( $author ): bool => (int) ( $author->network_user_id ?? 0 ) === $id ) );
		}
		if ( false !== strpos( $query, "author_type = 'custom'" ) ) {
			preg_match( "/LOWER\(name\) = LOWER\('([^']*)'\)/", $query, $match );
			$name    = strtolower( (string) ( $match[1] ?? '' ) );
			$exclude = 0;
			preg_match( '/id <> (\d+)/', $query, $exclude_match );
			$exclude = (int) ( $exclude_match[1] ?? 0 );
			return array_values(
				array_map(
					static fn( $author ): array => array(
						'id'   => $author->id,
						'slug' => $author->slug,
						'name' => $author->name,
					),
					array_filter( $this->authors, static fn( $author ): bool => (int) $author->id !== $exclude && 'custom' === ( $author->author_type ?? '' ) && strtolower( (string) ( $author->name ?? '' ) ) === $name )
				)
			);
		}
		$this->last_error = 'unexpected result query';
		return false;
	}

	public function get_row( $query, $output = null ) {
		unset( $output );
		$query            = trim( (string) preg_replace( '/\s+/', ' ', (string) $query ) );
		$this->queries[]  = $query;
		$this->last_error = '';
		if ( $this->failure && false !== strpos( $query, $this->failure ) ) {
			$this->last_error = 'read failed';
			return null;
		}
		preg_match( '/WHERE id = (\d+)/', $query, $match );
		$id = (int) ( $match[1] ?? 0 );
		foreach ( $this->authors as $author ) {
			if ( (int) $author->id === $id ) {
				return clone $author;
			}
		}
		return null;
	}

	public function insert( $table, $data, $formats = null ): int {
		unset( $formats );
		$this->writes[] = array( 'insert', $table, $data );
		if ( $this->failure && 'insert' === $this->failure ) {
			$this->last_error = 'insert failed';
			return 0; }
		$this->insert_id = $this->next_id++;
		$author          = (object) array_merge( array( 'id' => $this->insert_id ), $data );
		$this->authors[] = $author;
		$this->invoke_hook( 'after_insert' );
		return 1;
	}

	public function update( $table, $data, $where, $formats = null, $where_formats = null ): int {
		unset( $formats, $where_formats );
		$this->writes[] = array( 'update', $table, $data, $where );
		foreach ( $this->authors as $author ) {
			if ( (int) $author->id === (int) ( $where['id'] ?? 0 ) ) {
				foreach ( $data as $key => $value ) {
								$author->{$key} = $value;
				}
			}
		}
		return 1;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-network-author-service.php';

function author_identity_assert( $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Author identity command failed: {$message}\n" );
	exit( 1 );
}

$db              = new Author_Identity_WPDB();
$GLOBALS['wpdb'] = $db;
$service         = new Free_Library_Network_Author_Service();

$invalid_queries                   = $db->queries;
$invalid_translations              = array();
$invalid_translation_hook_was_set  = array_key_exists( 'author_identity_translation_hook', $GLOBALS );
$invalid_translation_hook_previous = $GLOBALS['author_identity_translation_hook'] ?? null;
try {
	$GLOBALS['author_identity_translation_hook'] = static function ( string $text ) use ( &$invalid_translations ): string {
		$invalid_translations[] = $text;
		return 'Translated: ' . $text;
	};

	$invalid = $service->ensure( 0 );
	author_identity_assert( is_wp_error( $invalid ) && 'rest_network_user_not_found' === $invalid->get_error_code() && 404 === $invalid->get_error_data()['status'] && 'Translated: Network user not found.' === $invalid->get_error_message(), 'Non-positive user IDs preserve the exact translated error envelope.' );
	author_identity_assert( array( 'Network user not found.' ) === $invalid_translations && $invalid_queries === $db->queries, 'Invalid user translation runs once before any SQL.' );
} finally {
	if ( $invalid_translation_hook_was_set ) {
		$GLOBALS['author_identity_translation_hook'] = $invalid_translation_hook_previous;
	} else {
		unset( $GLOBALS['author_identity_translation_hook'] );
	}
}

$user_lock_db                        = new Author_Identity_WPDB();
$user_lock_db->failure               = 'SELECT ID FROM wp_users WHERE ID = ';
$user_lock_translations              = array();
$user_lock_observations              = array();
$user_lock_translation_hook_was_set  = array_key_exists( 'author_identity_translation_hook', $GLOBALS );
$user_lock_translation_hook_previous = $GLOBALS['author_identity_translation_hook'] ?? null;
Author_Identity_Ownership_Cases::set_database( $user_lock_db );
try {
	$GLOBALS['author_identity_translation_hook'] = static function ( string $text ) use ( &$user_lock_translations, &$user_lock_observations, $user_lock_db ): string {
		$user_lock_translations[] = $text;
		$user_lock_observations[] = array(
			'in_transaction'    => $user_lock_db->in_transaction,
			'errors_suppressed' => $user_lock_db->errors_suppressed,
			'rollback_count'    => count( array_filter( $user_lock_db->queries, static fn( string $query ): bool => 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) ),
			'current_driver'    => ( $GLOBALS['wpdb'] ?? null ) === $user_lock_db,
		);
		return 'Localized user-lock failure.';
	};

	$user_lock_result = ( new Free_Library_Network_Author_Service() )->ensure( 18 );
	author_identity_assert( is_wp_error( $user_lock_result ) && 'rest_network_author_lookup_failed' === $user_lock_result->get_error_code() && 503 === $user_lock_result->get_error_data()['status'] && 'Localized user-lock failure.' === $user_lock_result->get_error_message(), 'User-lock failure keeps its exact outward translated error envelope.' );
	author_identity_assert(
		array( 'The Network user could not be locked.' ) === $user_lock_translations && array(
			array(
				'in_transaction'    => false,
				'errors_suppressed' => false,
				'rollback_count'    => 1,
				'current_driver'    => true,
			),
		) === $user_lock_observations,
		'User-lock failure translates once after owned rollback and suppression restoration on the original driver.'
	);
	author_identity_assert( array() === $user_lock_db->writes && ! $user_lock_db->in_transaction && false === $user_lock_db->errors_suppressed, 'User-lock read failure leaves the original driver idle with no author write.' );
} finally {
	if ( $user_lock_translation_hook_was_set ) {
		$GLOBALS['author_identity_translation_hook'] = $user_lock_translation_hook_previous;
	} else {
		unset( $GLOBALS['author_identity_translation_hook'] );
	}
	Author_Identity_Ownership_Cases::set_database( $db );
}

$slug_db                        = new Author_Identity_WPDB();
$slug_db->failure               = 'SELECT id FROM wp_free_library_authors WHERE slug = ';
$slug_translations              = array();
$slug_observations              = array();
$slug_translation_hook_was_set  = array_key_exists( 'author_identity_translation_hook', $GLOBALS );
$slug_translation_hook_previous = $GLOBALS['author_identity_translation_hook'] ?? null;
Author_Identity_Ownership_Cases::set_database( $slug_db );
try {
	$GLOBALS['author_identity_translation_hook'] = static function ( string $text ) use ( &$slug_translations, &$slug_observations, $slug_db ): string {
		$slug_translations[] = $text;
		$slug_observations[] = array(
			'in_transaction' => $slug_db->in_transaction,
			'rollback_count' => count( array_filter( $slug_db->queries, static fn( string $query ): bool => 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) ),
		);
		return 'Localized slug-read failure.';
	};

	$slug_result = ( new Free_Library_Network_Author_Service() )->ensure( 18 );
	author_identity_assert( is_wp_error( $slug_result ) && 'rest_network_author_lookup_failed' === $slug_result->get_error_code() && 503 === $slug_result->get_error_data()['status'] && 'Localized slug-read failure.' === $slug_result->get_error_message(), 'Unique-slug read failure forwards its existing localized error envelope.' );
	author_identity_assert(
		array( 'The author slug could not be checked.' ) === $slug_translations && array(
			array(
				'in_transaction' => true,
				'rollback_count' => 0,
			),
		) === $slug_observations,
		'Unique-slug error translates once at its original active-transaction construction point.'
	);
	author_identity_assert( 1 === count( array_filter( $slug_db->queries, static fn( string $query ): bool => 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) ) && ! $slug_db->in_transaction && false === $slug_db->errors_suppressed && array() === $slug_db->writes, 'Forwarded slug error retains one confirmed rollback and no write.' );
} finally {
	if ( $slug_translation_hook_was_set ) {
		$GLOBALS['author_identity_translation_hook'] = $slug_translation_hook_previous;
	} else {
		unset( $GLOBALS['author_identity_translation_hook'] );
	}
	Author_Identity_Ownership_Cases::set_database( $db );
}

$missing = $service->ensure( 99 );
author_identity_assert( is_wp_error( $missing ) && 'rest_network_user_not_found' === $missing->get_error_code(), 'missing WordPress users never become authors.' );

$db->authors[] = (object) array(
	'id'              => 11,
	'slug'            => 'ada',
	'name'            => 'ada',
	'author_type'     => 'custom',
	'network_user_id' => 0,
);
$created       = $service->ensure( 17 );
author_identity_assert( is_array( $created ) && true === $created['created'], 'first resolution creates one canonical identity.' );
author_identity_assert( 'ada' === $created['author']->name && 'ada-17' === $created['author']->slug, 'display_name fallback and stable user-bound slug are retained.' );
author_identity_assert( 'network' === $created['author']->author_type && 'person' === $created['author']->entity_type && 0 === (int) ( $created['author']->is_structured ?? -1 ), 'creation uses the minimal Network/person shape.' );
author_identity_assert( isset( $created['author']->photo_path, $created['author']->og_photo_path ) && '' === $created['author']->photo_path && '' === $created['author']->og_photo_path, 'creation initializes both author photo paths as empty strings.' );
author_identity_assert( isset( $created['warnings'][0]['candidates'][0]['id'] ) && 11 === $created['warnings'][0]['candidates'][0]['id'], 'same-name custom rows remain readonly warning candidates.' );
author_identity_assert( 1 === count( $db->writes ) && 1 === count( array_filter( $db->queries, static fn( $query ): bool => 'START TRANSACTION' === $query ) ), 'creation performs one primary insert in one owned transaction.' );
$created_id = (int) $created['author']->id;

$replay = $service->ensure( 17 );
author_identity_assert( is_array( $replay ) && false === $replay['created'] && $created_id === (int) $replay['author']->id, 'an exact existing Network row replays without another insert.' );
author_identity_assert( 1 === count( $db->writes ), 'replay performs no write.' );

$db->authors[]   = (object) array(
	'id'              => 44,
	'slug'            => 'custom-17',
	'name'            => 'Grace Hopper',
	'author_type'     => 'custom',
	'network_user_id' => 18,
);
$custom_conflict = $service->ensure( 18 );
author_identity_assert( is_wp_error( $custom_conflict ) && 'rest_network_author_identity_conflict' === $custom_conflict->get_error_code() && 409 === $custom_conflict->get_error_data()['status'], 'custom rows carrying a user ID conflict rather than retype.' );

$db->authors[]      = (object) array(
	'id'              => 45,
	'slug'            => 'network-18',
	'name'            => 'Grace Hopper',
	'author_type'     => 'network',
	'network_user_id' => 18,
);
$db->authors[]      = (object) array(
	'id'              => 46,
	'slug'            => 'network-18-2',
	'name'            => 'Grace Hopper 2',
	'author_type'     => 'network',
	'network_user_id' => 18,
);
$duplicate_conflict = $service->ensure( 18 );
author_identity_assert( is_wp_error( $duplicate_conflict ) && 'rest_network_author_identity_conflict' === $duplicate_conflict->get_error_code(), 'multiple mappings conflict without merging.' );

$db->in_transaction = true;
$active             = $service->ensure( 17 );
$db->in_transaction = false;
author_identity_assert( is_wp_error( $active ) && 'rest_network_author_transaction_active' === $active->get_error_code(), 'resolver refuses nested transactions.' );

$before      = count( $db->authors );
$db->failure = 'network_user_id';
$failed_read = $service->ensure( 18 );
$db->failure = null;
author_identity_assert( is_wp_error( $failed_read ) && count( $db->authors ) === $before && ! $db->in_transaction, 'author lookup failure rolls back and does not create.' );

$db->failure                          = 'insert';
$GLOBALS['author_identity_users'][20] = (object) array(
	'ID'           => 20,
	'display_name' => 'Insert Failure',
	'user_login'   => 'insert-failure',
);
$failed_insert                        = $service->ensure( 20 );
$db->failure                          = null;
author_identity_assert( is_wp_error( $failed_insert ) && ! $db->in_transaction, 'persistence failure leaves no owned transaction open.' );

$GLOBALS['author_identity_users'][19] = (object) array(
	'ID'           => 19,
	'display_name' => 'Katherine Johnson',
	'user_login'   => 'katherine',
);
$db->fail_commit                      = true;
$failed_commit                        = $service->ensure( 19 );
author_identity_assert( is_wp_error( $failed_commit ) && 'rest_network_author_commit_failed' === $failed_commit->get_error_code() && ! $db->in_transaction, 'commit failure returns a finite error and releases ownership.' );
author_identity_assert( 0 === count( array_filter( $db->authors, static fn( $author ): bool => 19 === (int) ( $author->network_user_id ?? 0 ) ) ), 'commit failure does not report a durable new mapping.' );

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The isolated fixture keeps its test-only database stubs and finite assertions together.
/** Fixed ownership cases share only fake-driver setup and assertions. */
final class Author_Identity_Ownership_Cases {
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
	/**
	 * Switch the fake WordPress global to the supplied database object.
	 *
	 * @param Author_Identity_WPDB $db Replacement fake database object.
	 * @return void
	 */
	public static function set_database( Author_Identity_WPDB $db ): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Model the requested runtime replacement of the WordPress database global.
		$GLOBALS['wpdb'] = $db;
	}

	/**
	 * Create a replacement fake with unrelated uncommitted data.
	 *
	 * @return Author_Identity_WPDB
	 */
	public static function pending_database(): Author_Identity_WPDB {
		$db = new Author_Identity_WPDB();
		$db->query( 'START TRANSACTION' );
		$db->insert(
			'wp_free_library_authors',
			array(
				'name'            => 'Unrelated pending marker',
				'slug'            => 'unrelated-pending-marker',
				'author_type'     => 'custom',
				'entity_type'     => 'person',
				'is_structured'   => 0,
				'network_user_id' => 0,
				'date_created'    => '2026-09-12 00:00:00',
				'date_modified'   => '2026-09-12 00:00:00',
			)
		);
		return $db;
	}

	/**
	 * Count exact fake database query records.
	 *
	 * @param Author_Identity_WPDB $db Fake database object to inspect.
	 * @param string               $sql Exact query text to count.
	 * @return int
	 */
	public static function count_query( Author_Identity_WPDB $db, string $sql ): int {
		return count( array_filter( $db->queries, static fn( string $query ): bool => $sql === $query ) );
	}

	/**
	 * Verify one precommit global replacement case against two fake drivers.
	 *
	 * @param string $hook_name Lifecycle callback to replace the global at.
	 * @return void
	 */
	public static function assert_original_cleanup_case( string $hook_name ): void {
		$original                             = new Author_Identity_WPDB();
		$replacement                          = self::pending_database();
		$replacement_queries                  = $replacement->queries;
		$replacement_writes                   = $replacement->writes;
		$replacement_authors                  = array_map( static fn( object $author ): array => get_object_vars( $author ), $replacement->authors );
		$GLOBALS['author_identity_users'][21] = (object) array(
			'ID'           => 21,
			'display_name' => 'Controlled Driver',
			'user_login'   => 'controlled-driver',
		);
		$original->hooks[ $hook_name ]        = static function () use ( $replacement ): void {
			self::set_database( $replacement );
		};
		self::set_database( $original );

		$result = ( new Free_Library_Network_Author_Service() )->ensure( 21 );

		author_identity_assert( is_wp_error( $result ) && 'rest_network_author_transaction_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'], "{$hook_name} driver loss returns the checked transaction 503." );
		author_identity_assert( 1 === self::count_query( $original, 'ROLLBACK AND NO CHAIN NO RELEASE' ) && ! $original->in_transaction, "{$hook_name} cleans the captured transaction exactly once." );
		author_identity_assert( array() === $original->authors, "{$hook_name} leaves no durable author on the original driver." );
		author_identity_assert( $replacement_queries === $replacement->queries && $replacement_writes === $replacement->writes && array_map( static fn( object $author ): array => get_object_vars( $author ), $replacement->authors ) === $replacement_authors, "{$hook_name} performs no service SQL or writes on the replacement driver." );
		author_identity_assert( $replacement->in_transaction && 1 === count( $replacement->authors ) && 'unrelated-pending-marker' === $replacement->authors[0]->slug, "{$hook_name} preserves the replacement driver's unrelated transaction and pending marker." );
		author_identity_assert( false === $replacement->errors_suppressed, "{$hook_name} never changes replacement error suppression." );
	}
}

Author_Identity_Ownership_Cases::assert_original_cleanup_case( 'after_start' );
Author_Identity_Ownership_Cases::assert_original_cleanup_case( 'after_user_lock' );
Author_Identity_Ownership_Cases::assert_original_cleanup_case( 'during_user_lock_prepare' );
Author_Identity_Ownership_Cases::assert_original_cleanup_case( 'after_insert' );

foreach ( array( 'null', 'throw', 'whitespace' ) as $prepare_mode ) {
	$prepare_db                             = new Author_Identity_WPDB();
	$prepare_db->prepare_failure            = 'SELECT ID FROM wp_users';
	$prepare_db->throw_on_prepare_failure   = 'throw' === $prepare_mode;
	$prepare_db->whitespace_prepare_failure = 'whitespace' === $prepare_mode;
	Author_Identity_Ownership_Cases::set_database( $prepare_db );
	$prepare_result = ( new Free_Library_Network_Author_Service() )->ensure( 21 );
	author_identity_assert( is_wp_error( $prepare_result ) && 'rest_network_author_lookup_failed' === $prepare_result->get_error_code() && 503 === $prepare_result->get_error_data()['status'], 'Null, blank and throwing user-lock preparation retain the finite lookup 503.' );
	author_identity_assert( 0 === Author_Identity_Ownership_Cases::count_query( $prepare_db, 'SELECT ID FROM wp_users WHERE ID = 21 FOR UPDATE' ) && 1 === Author_Identity_Ownership_Cases::count_query( $prepare_db, 'ROLLBACK AND NO CHAIN NO RELEASE' ) && ! $prepare_db->in_transaction, 'Failed preparation executes no user read and cleans the original transaction once.' );
	author_identity_assert( array() === $prepare_db->writes, 'Failed user-lock preparation never writes an author.' );
}

$suppression_db                          = new Author_Identity_WPDB();
$suppression_db->failure                 = 'network_user_id';
$suppression_db->hooks['after_rollback'] = static function ( Author_Identity_WPDB $driver ): void {
	$driver->suppress_errors( false );
};
Author_Identity_Ownership_Cases::set_database( $suppression_db );
$suppression_result = ( new Free_Library_Network_Author_Service() )->ensure( 21 );
author_identity_assert( is_wp_error( $suppression_result ) && 'rest_network_author_lookup_failed' === $suppression_result->get_error_code() && 503 === $suppression_result->get_error_data()['status'], 'A boolean previous-suppression result confirms restoration without changing the original lookup error.' );
author_identity_assert( 1 === Author_Identity_Ownership_Cases::count_query( $suppression_db, 'ROLLBACK AND NO CHAIN NO RELEASE' ) && ! $suppression_db->in_transaction && false === $suppression_db->errors_suppressed, 'Rollback runs once and restores disabled suppression even when the rollback callback already disabled it.' );

$GLOBALS['author_identity_users'][22] = (object) array(
	'ID'           => 22,
	'display_name' => 'Warning Hook User',
	'user_login'   => 'warning-hook-user',
);
foreach ( array( 'sanitize', 'translate' ) as $warning_failure ) {
	$warning_db                                     = new Author_Identity_WPDB();
	$warning_db->authors[]                          = (object) array(
		'id'              => 41,
		'slug'            => 'warning-sentinel-slug',
		'name'            => 'Warning Hook User',
		'author_type'     => 'custom',
		'network_user_id' => 0,
	);
	$GLOBALS['author_identity_throw_warning_value'] = 'sanitize' === $warning_failure ? 'warning-sentinel-slug' : null;
	$GLOBALS['author_identity_throw_warning_translation'] = 'translate' === $warning_failure;
	Author_Identity_Ownership_Cases::set_database( $warning_db );
	try {
		$warning_result = ( new Free_Library_Network_Author_Service() )->ensure( 22 );
		author_identity_assert( is_wp_error( $warning_result ) && 'rest_network_author_warning_lookup_failed' === $warning_result->get_error_code() && 503 === $warning_result->get_error_data()['status'], 'Warning sanitizer and translation exceptions retain the finite warning lookup error.' );
		author_identity_assert( 1 === count( array_filter( $warning_db->authors, static fn( $author ): bool => 22 === (int) ( $author->network_user_id ?? 0 ) ) ) && ! $warning_db->in_transaction, 'A warning exception preserves the already committed author.' );
		author_identity_assert( 1 === Author_Identity_Ownership_Cases::count_query( $warning_db, 'COMMIT AND NO CHAIN NO RELEASE' ) && 0 === Author_Identity_Ownership_Cases::count_query( $warning_db, 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'A warning exception after commit never reclaims transaction ownership.' );
	} finally {
		unset( $GLOBALS['author_identity_throw_warning_value'], $GLOBALS['author_identity_throw_warning_translation'] );
	}
}

$commit_original                        = new Author_Identity_WPDB();
$commit_replacement                     = Author_Identity_Ownership_Cases::pending_database();
$commit_replacement_queries             = $commit_replacement->queries;
$commit_replacement_writes              = $commit_replacement->writes;
$commit_replacement_authors             = array_map( static fn( object $author ): array => get_object_vars( $author ), $commit_replacement->authors );
$commit_original->hooks['after_commit'] = static function () use ( $commit_replacement ): void {
	Author_Identity_Ownership_Cases::set_database( $commit_replacement );
	$commit_replacement->last_error = 'unrelated replacement diagnostic';
};
Author_Identity_Ownership_Cases::set_database( $commit_original );
$commit_result = ( new Free_Library_Network_Author_Service() )->ensure( 21 );
author_identity_assert( is_wp_error( $commit_result ) && 'rest_network_author_commit_failed' === $commit_result->get_error_code() && 503 === $commit_result->get_error_data()['status'], 'Clean original commit followed by replacement returns the finite commit failure.' );
author_identity_assert( 1 === count( array_filter( $commit_original->authors, static fn( $author ): bool => 21 === (int) ( $author->network_user_id ?? 0 ) ) ) && ! $commit_original->in_transaction, 'Acknowledged commit keeps its new author durable.' );
author_identity_assert( 0 === Author_Identity_Ownership_Cases::count_query( $commit_original, 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Acknowledged commit never rolls back after replacement.' );
author_identity_assert( $commit_replacement_queries === $commit_replacement->queries && $commit_replacement_writes === $commit_replacement->writes && array_map( static fn( object $author ): array => get_object_vars( $author ), $commit_replacement->authors ) === $commit_replacement_authors, 'Postcommit replacement receives no service SQL or writes despite its dirty diagnostic.' );
author_identity_assert( $commit_replacement->in_transaction && false === $commit_replacement->errors_suppressed, 'Postcommit replacement retains its unrelated active transaction and suppression state.' );

$postcommit_original                        = new Author_Identity_WPDB();
$postcommit_original->hooks['after_commit'] = static function ( Author_Identity_WPDB $driver ): void {
	$driver->query( 'START TRANSACTION' );
	$driver->insert(
		'wp_free_library_authors',
		array(
			'name'            => 'Postcommit pending marker',
			'slug'            => 'postcommit-pending-marker',
			'author_type'     => 'custom',
			'entity_type'     => 'person',
			'is_structured'   => 0,
			'network_user_id' => 0,
			'date_created'    => '2026-09-12 00:00:00',
			'date_modified'   => '2026-09-12 00:00:00',
		)
	);
};
Author_Identity_Ownership_Cases::set_database( $postcommit_original );
$postcommit_result = ( new Free_Library_Network_Author_Service() )->ensure( 21 );
author_identity_assert( is_wp_error( $postcommit_result ) && 'rest_network_author_commit_failed' === $postcommit_result->get_error_code() && 503 === $postcommit_result->get_error_data()['status'], 'Clean commit followed by a new original-driver transaction returns the finite commit failure.' );
author_identity_assert( 1 === count( array_filter( $postcommit_original->authors, static fn( $author ): bool => 21 === (int) ( $author->network_user_id ?? 0 ) ) ) && $postcommit_original->in_transaction, 'The committed author and newly active transaction remain intact.' );
author_identity_assert( 0 === Author_Identity_Ownership_Cases::count_query( $postcommit_original, 'ROLLBACK AND NO CHAIN NO RELEASE' ) && 1 === count( array_filter( $postcommit_original->authors, static fn( $author ): bool => 'postcommit-pending-marker' === ( $author->slug ?? '' ) ) ), 'No rollback disturbs the unrelated marker added after commit.' );

fwrite( STDOUT, "Author identity command passed.\n" );
