<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * Exercise the translation review CLI's holder listing.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Holder entries the contract double returns. */
$GLOBALS['cli_holders'] = array();

/** get_users() calls the command made. */
$GLOBALS['cli_get_users_calls'] = array();

/** Minimal WordPress error double. */
final class WP_Error {
	/** @var string */
	private string $code;

	/**
	 * @param string $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
	 */
	public function __construct( string $code, string $message = '', $data = null ) {
		unset( $message, $data );
		$this->code = $code;
	}

	/** @return string */
	public function get_error_code(): string {
		return $this->code;
	}
}

/**
 * @param mixed $value Candidate.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * @param string $text   Text.
 * @param string $domain Domain.
 */
function __( $text, $domain = '' ): string {
	unset( $domain );
	return $text;
}

/** @return int */
function get_current_user_id(): int {
	return 7;
}

/**
 * @param int $user_id User.
 */
function free_library_is_editor_or_admin( $user_id = 0 ): bool {
	unset( $user_id );
	return (bool) ( $GLOBALS['cli_staff'] ?? true );
}

/** @return bool */
function free_library_localization_feature_enabled(): bool {
	return true;
}

/**
 * @param int            $revision Contract revision.
 * @param array<int,string> $methods Required methods.
 */
function iarf_translation_review_ready_v1( $revision, $methods ): bool {
	unset( $revision, $methods );
	return true;
}

/**
 * @param array<string,mixed> $args Query arguments.
 * @return array<int,object>
 */
function get_users( $args = array() ) {
	$GLOBALS['cli_get_users_calls'][] = $args;
	return array();
}

/**
 * @param mixed $value  Value.
 * @param int   $flags  Flags.
 * @param int   $depth  Depth.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ) {
	return json_encode( $value, $flags, $depth );
}

/** The WP-CLI output surface the command uses. */
final class WP_CLI {
	/** @var list<string> */
	public static array $lines = array();

	/**
	 * @param string $value Line.
	 */
	public static function line( $value ): void {
		self::$lines[] = (string) $value;
	}

	/**
	 * @param string $message Error.
	 */
	public static function error( $message ): void {
		throw new RuntimeException( (string) $message );
	}
}

/** The review contract surface the holders command reads. */
final class IARF_Translation_Review_V1 {
	/** Roles the contract admits. */
	public const ROLES = array( 'reviewer', 'editor' );

	/** @var list<array<string,mixed>> */
	public static array $grants_rows = array();

	/** @var list<array<string,mixed>> */
	public static array $can_give_entries = array();

	/** @var list<array{int,string}> */
	public static array $withdraw_calls = array();

	/**
	 * @param string $tag Language tag.
	 */
	public static function normalize_language( string $tag ): ?string {
		return 'pl' === $tag ? 'pl' : null;
	}

	/**
	 * @param int    $user     User.
	 * @param string $language Language.
	 * @param string $owner    Owner.
	 */
	public static function role( int $user, string $language, string $owner ): string {
		unset( $user, $language, $owner );
		return 'reviewer';
	}

	/**
	 * @param string      $language Language.
	 * @param string|null $role     Role filter.
	 * @return list<array<string,mixed>>
	 */
	public static function holders( string $language, ?string $role = null ): array {
		unset( $language, $role );
		return $GLOBALS['cli_holders'];
	}

	/**
	 * @param int $user User.
	 * @return list<array<string,mixed>>
	 */
	public static function grants( int $user ): array {
		unset( $user );
		return self::$grants_rows;
	}

	/**
	 * @param int                 $actor  Actor.
	 * @param array<string,mixed> $entry  Entry.
	 * @param bool                $within Within flag.
	 */
	public static function can_give( int $actor, array $entry, bool $within ): bool {
		unset( $actor, $within );
		self::$can_give_entries[] = $entry;
		return 'reviewer' === ( $entry['role'] ?? null );
	}

	/**
	 * @param int    $user User.
	 * @param string $id   Grant id.
	 * @return true
	 */
	public static function withdraw( int $user, string $id ) {
		self::$withdraw_calls[] = array( $user, $id );
		return true;
	}
}

/**
 * @param string $field Field.
 * @param mixed  $value Value.
 * @return object|false
 */
function get_user_by( $field, $value ) {
	unset( $field );
	return (object) array( 'ID' => (int) $value, 'display_name' => 'Holder' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-translation-review-provider.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-translation-review-cli.php';

/**
 * @param bool   $condition Condition.
 * @param string $label     Label.
 */
function cli_assert( bool $condition, string $label ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
	$GLOBALS['cli_assertions'] = (int) ( $GLOBALS['cli_assertions'] ?? 0 ) + 1;
}

$command = new Free_Library_Translation_Review_CLI();

$GLOBALS['cli_holders']         = array();
$GLOBALS['cli_get_users_calls'] = array();
$command->holders( array(), array( 'language' => 'pl' ) );
cli_assert( array() === $GLOBALS['cli_get_users_calls'], 'an empty holder list reads no user rows' );
cli_assert( array( 'holders' => array() ) === json_decode( (string) WP_CLI::$lines[0], true ), 'an empty holder list answers an empty holders list' );

$GLOBALS['cli_holders'] = array(
	array(
		'user_id' => 12,
		'entries' => array( array( 'id' => 'grant-1', 'role' => 'reviewer' ) ),
	),
);
WP_CLI::$lines = array();
$command->holders( array(), array( 'language' => 'pl' ) );
cli_assert( 1 === count( $GLOBALS['cli_get_users_calls'] ) && array( 12 ) === $GLOBALS['cli_get_users_calls'][0]['include'], 'holders with people read exactly their ids' );

// An unknown role is refused before it can print an empty list (LIB-R-387).
$role_refused = false;
try {
	$command->holders( array(), array( 'language' => 'pl', 'role' => 'reviewr' ) );
} catch ( RuntimeException $error ) {
	$role_refused = str_contains( $error->getMessage(), '--role must be' );
}
cli_assert( $role_refused, 'an unknown --role is refused' );

// Another owner's entries are not listed as this Library's holders (LIB-R-385).
$GLOBALS['cli_holders'] = array(
	array(
		'user_id' => 12,
		'entries' => array(
			array( 'id' => 'grant-1', 'role' => 'reviewer', 'scope' => array( 'owner' => 'library' ) ),
			array( 'id' => 'grant-2', 'role' => 'reviewer', 'scope' => array( 'owner' => 'platform' ) ),
		),
	),
);
WP_CLI::$lines = array();
$command->holders( array(), array( 'language' => 'pl' ) );
$holder_out = json_decode( (string) WP_CLI::$lines[0], true );
cli_assert( 1 === count( $holder_out['holders'][0]['entries'] ?? array() ) && 'grant-1' === ( $holder_out['holders'][0]['entries'][0]['id'] ?? null ), 'holders list only this owner\'s entries' );

// A non-staff reviewer withdraws their own reviewer grant: can_give() gets
// only the caller fields, not the stored id/granted_by/granted_at/granted_via (LIB-R-384).
$GLOBALS['cli_staff'] = false;
IARF_Translation_Review_V1::$grants_rows = array(
	array(
		'id'          => 'grant-1',
		'language'    => 'pl',
		'role'        => 'reviewer',
		'scope'       => array( 'owner' => 'library' ),
		'expires_at'  => null,
		'assignment'  => null,
		'note'        => '',
		'granted_by'  => 7,
		'granted_at'  => '2026-12-01T10:00:00Z',
		'granted_via' => 'agent',
	),
);
IARF_Translation_Review_V1::$can_give_entries = array();
IARF_Translation_Review_V1::$withdraw_calls   = array();
$command->withdraw( array( '12', 'grant-1' ), array() );
cli_assert( array( array( 12, 'grant-1' ) ) === IARF_Translation_Review_V1::$withdraw_calls, 'a non-staff reviewer withdraws a reviewer grant' );
$given = IARF_Translation_Review_V1::$can_give_entries[0] ?? array();
cli_assert( array( 'language', 'role', 'scope', 'expires_at', 'assignment', 'note' ) === array_keys( $given ), 'can_give receives only the caller fields' );

// A non-staff read of another person lists only entries they could give (round 3).
IARF_Translation_Review_V1::$grants_rows = array(
	array( 'id' => 'grant-1', 'language' => 'pl', 'role' => 'reviewer', 'scope' => array( 'owner' => 'library' ) ),
	array( 'id' => 'grant-3', 'language' => 'pl', 'role' => 'editor', 'scope' => array( 'owner' => 'library' ) ),
);
IARF_Translation_Review_V1::$can_give_entries = array();
WP_CLI::$lines = array();
$command->grants( array( '12' ), array() );
$grant_out = json_decode( (string) WP_CLI::$lines[0], true );
cli_assert( array( 'grant-1' ) === array_column( $grant_out['grants'] ?? array(), 'id' ), 'a non-staff read lists only the entries they could give' );

// Another owner's grant is never withdrawn from here (LIB-R-385).
$GLOBALS['cli_staff'] = true;
IARF_Translation_Review_V1::$grants_rows = array(
	array( 'id' => 'grant-2', 'language' => 'pl', 'role' => 'reviewer', 'scope' => array( 'owner' => 'platform' ) ),
);
IARF_Translation_Review_V1::$withdraw_calls = array();
$owner_refused = false;
try {
	$command->withdraw( array( '12', 'grant-2' ), array() );
} catch ( RuntimeException $error ) {
	$owner_refused = str_contains( $error->getMessage(), 'another review owner' );
}
cli_assert( $owner_refused && array() === IARF_Translation_Review_V1::$withdraw_calls, 'another owner\'s grant is not withdrawn' );
$GLOBALS['cli_staff'] = true;

echo 'Translation review CLI: ' . (int) ( $GLOBALS['cli_assertions'] ?? 0 ) . " checks, 0 failures.\n";
