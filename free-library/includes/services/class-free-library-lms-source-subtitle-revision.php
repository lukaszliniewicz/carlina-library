<?php
/**
 * Fork an exactly authorized LMS source subtitle without changing its predecessor.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own the narrow successor/audit transaction and retain staged copies on uncertainty.
 *
 * Row/audit idempotency does not deduplicate provider creation by simultaneous races.
 * Physical cleanup of retained copies is a separate operation.
 *
 * @phpstan-import-type FLMediaRevisionReceipt from Free_Library_Media_Service
 * @phpstan-type FLMediaRevisionUpload array{
 *     canonical_vtt:string,
 *     original_bytes:string,
 *     original_sha256:string,
 *     original_filename:string,
 *     declared_mime:string,
 *     source_hash:string
 * }
 * @phpstan-type NativeRow array<string,string|null>
 * @phpstan-type NativeDriver object{errno:int,error:string,affected_rows:int}&object
 */
final class Free_Library_LMS_Source_Subtitle_Revision {
	private const BYTE_LIMIT      = 2097152;
	private const VERSION_FIELDS  = array( 'id', 'item_id', 'author_id', 'file_type', 'source_type', 'source_value', 'is_encrypted', 'original_filename', 'is_primary', 'language_code', 'variant_label', 'version_role', 'date_created', 'timeline_group', 'source_version_id', 'source_metadata', 'readiness_status', 'playback_compatible', 'provider_managed', 'source_hash' );
	private const AUDIT_FIELDS    = array( 'id', 'item_id', 'predecessor_version_id', 'successor_version_id', 'expected_source_hash', 'new_source_hash', 'language_code', 'timeline_group', 'revision_key', 'request_hash', 'actor_user_id', 'actor_context', 'date_created' );
	private const STABLE_OPTIONS  = array( 'free_library_google_oauth_client_id', 'free_library_google_oauth_client_secret', 'free_library_google_drive_client_id', 'free_library_google_drive_client_secret', 'free_library_youtube_client_id', 'free_library_youtube_client_secret', 'free_library_google_drive_token_client_id', 'free_library_google_drive_folder_id' );
	private const ARCHIVE_OPTIONS = array( 'free_library_subtitle_archive_folder_id', 'free_library_subtitle_archive_folder_initializing', 'free_library_resource_archive_folder_id' );
	/**
	 * Captured WordPress-compatible database port.
	 *
	 * @var object
	 */
	private object $database;
	/**
	 * Captured explicit principal.
	 *
	 * @var int
	 */
	private int $principal;
	/**
	 * Existing media owner.
	 *
	 * @var Free_Library_Media_Service
	 */
	private Free_Library_Media_Service $media;
	/**
	 * Existing storage owner.
	 *
	 * @var Free_Library_Local_Storage
	 */
	private Free_Library_Local_Storage $storage;
	/**
	 * Captured physical driver.
	 *
	 * @var NativeDriver|null
	 */
	private ?object $driver = null;
	/**
	 * Bound original native query method.
	 *
	 * @var Closure|null
	 */
	private ?Closure $native_query = null;
	/**
	 * Original table namespace.
	 *
	 * @var string
	 */
	private string $prefix = '';
	/**
	 * Original options table.
	 *
	 * @var string
	 */
	private string $options = '';
	/**
	 * Registry-owned versions table.
	 *
	 * @var string
	 */
	private string $versions = '';
	/**
	 * Registry-owned audit table.
	 *
	 * @var string
	 */
	private string $audits = '';
	/**
	 * Original stable provider configuration.
	 *
	 * @var list<NativeRow>
	 */
	private array $stable_config = array();
	/**
	 * Frozen complete provider/archive configuration.
	 *
	 * @var list<NativeRow>|null
	 */
	private ?array $config = null;
	/**
	 * Resolved credentials, never exported.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $credentials = null;
	/**
	 * Original Drive owner when configured.
	 *
	 * @var object|null
	 */
	private ?object $drive = null;
	/**
	 * Original SDK client when configured.
	 *
	 * @var object|null
	 */
	private ?object $client = null;
	/**
	 * Exact current gateway identity.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $authority_identity = null;
	/**
	 * Normalized request identity.
	 *
	 * @var array<string,mixed>
	 */
	private array $identity = array();
	/**
	 * Current validated canonical hash used to verify existing audit fields.
	 *
	 * @var string
	 */
	private string $new_hash = '';
	/**
	 * Held staged target.
	 *
	 * @var resource|null
	 */
	private $target_handle = null;
	/**
	 * Held target pathname, never returned.
	 *
	 * @var string
	 */
	private string $target_path = '';
	/**
	 * Held target identity.
	 *
	 * @var array<string,int>
	 */
	private array $target_identity = array();
	/**
	 * Whether native ownership was attempted.
	 *
	 * @var bool
	 */
	private bool $ownership_attempted = false;
	/**
	 * Whether START was proved.
	 *
	 * @var bool
	 */
	private bool $ownership_proved = false;
	/**
	 * Whether completion was proved.
	 *
	 * @var bool
	 */
	private bool $finished = false;
	/**
	 * Whether COMMIT was attempted.
	 *
	 * @var bool
	 */
	private bool $commit_attempted = false;
	/**
	 * Whether original context continuity was lost.
	 *
	 * @var bool
	 */
	private bool $context_uncertain = false;
	/**
	 * Whether transaction state became uncertain.
	 *
	 * @var bool
	 */
	private bool $transaction_uncertain = false;
	/**
	 * Whether rollback was proved.
	 *
	 * @var bool
	 */
	private bool $rollback_proved = false;
	/**
	 * Whether any Library insertion was attempted.
	 *
	 * @var bool
	 */
	private bool $library_write_attempted = false;
	/**
	 * Whether the last prepared-authority proof failed.
	 *
	 * @var bool
	 */
	private bool $authority_refused = false;
	/**
	 * Whether managed copy staging has started.
	 *
	 * @var bool
	 */
	private bool $managed_staging_started = false;
	/**
	 * Finite operation error.
	 *
	 * @var WP_Error|null
	 */
	private ?WP_Error $failure = null;

	/**
	 * Capture dependencies without database, filesystem, or provider effects.
	 *
	 * @param object                     $database Existing database port.
	 * @param int                        $principal_id Explicit native principal.
	 * @param Free_Library_Media_Service $media Existing media owner.
	 * @param Free_Library_Local_Storage $storage Existing local owner.
	 */
	public function __construct( object $database, int $principal_id, Free_Library_Media_Service $media, Free_Library_Local_Storage $storage ) {
		$this->database  = $database;
		$this->principal = $principal_id;
		$this->media     = $media;
		$this->storage   = $storage;
	}

	/**
	 * Fork one exact current binding, or replay the same durable receipt.
	 *
	 * @param array<array-key,mixed> $input Server-owned request fields.
	 * @return FLMediaRevisionReceipt|WP_Error
	 */
	public function replace( array $input ): array|WP_Error {
		$this->reset();
		$previous   = null;
		$suppressed = false;
		$result     = $this->error();
		try {
			$this->initialize();
			$suppress = array( $this->database, 'suppress_errors' );
			$this->demand( is_callable( $suppress ) );
			$previous   = $suppress( true );
			$suppressed = true;
			$this->state( false );
			$this->stable_config = $this->read_options( self::STABLE_OPTIONS, false );
			if ( class_exists( 'Free_Library_Google_OAuth_Credentials' ) ) {
				$this->credentials = $this->effect( false, static fn() => Free_Library_Google_OAuth_Credentials::get_client_credentials( 'drive' ) );
			}
			$this->identity = $this->normalize( $input );
			$this->schema();
			$upload         = $this->upload( $input );
			$this->new_hash = $upload['source_hash'];
			$fingerprint    = hash(
				'sha256',
				$this->json(
					array(
						'item_id'                  => $this->identity['item_id'],
						'expected_version_id'      => $this->identity['expected_version_id'],
						'expected_source_hash'     => $this->identity['expected_source_hash'],
						'canonical_language_code'  => $this->identity['language_code'],
						'canonical_timeline_group' => $this->identity['timeline_group'],
						'actor_user_id'            => $this->identity['actor_user_id'],
						'actor_context'            => $this->identity['actor_context'],
						'new_source_hash'          => $upload['source_hash'],
					)
				)
			);
			$audit          = $this->audit( false );
			if ( null !== $audit ) {
				$result = $this->replay( $audit, $fingerprint );
			} else {
				$this->demand( $this->identity['prepared_revision_id'] > 0 );
				$this->authorize( false );
				$predecessor = $this->version( $this->identity['expected_version_id'], false );
				$this->predecessor( $predecessor );
				$staged = $this->stage( $upload );
				$result = $this->persist( $upload, $staged, $predecessor, $fingerprint );
			}
		} catch ( Throwable $error ) {
			$this->cleanup();
			$result = ( $this->commit_attempted || $this->context_uncertain || $this->transaction_uncertain || ( $this->ownership_attempted && ( ! $this->ownership_proved || ! $this->rollback_proved ) ) ) ? $this->error() : ( $this->failure ?? $this->error() );
			if ( $this->authority_refused && ! $this->library_write_attempted && ( $this->rollback_proved || ( ! $this->ownership_attempted && ! $this->managed_staging_started ) ) && ! $this->context_uncertain && ! $this->transaction_uncertain && ! $this->commit_attempted && isset( $fingerprint ) ) {
				try {
					$this->guard( false );
					$winner = $this->audit( false );
					if ( null !== $winner ) {
						$result = $this->replay( $winner, $fingerprint );
					}
				} catch ( Throwable $replay_error ) {
					$result = $this->context_uncertain || $this->transaction_uncertain ? $this->error() : ( $this->failure ?? $this->error() );
				}
			}
		} finally {
			if ( is_resource( $this->target_handle ) ) {
				try {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release only this operation's held target; retained file is never removed.
					fclose( $this->target_handle );
				} catch ( Throwable $close_error ) {
					$result = $this->error();
				}
			}
			$this->target_handle = null;
			if ( $suppressed ) {
				try {
					$suppress = array( $this->database, 'suppress_errors' );
					$this->demand( is_callable( $suppress ) );
					$suppress( (bool) $previous );
					$this->context();
				} catch ( Throwable $error ) {
					$result = $this->error();
				}
			}
		}
		return $result;
	}

	/** Reset per-attempt evidence without performing any cleanup or other effect. */
	private function reset(): void {
		$this->driver                  = null;
		$this->native_query            = null;
		$this->stable_config           = array();
		$this->config                  = null;
		$this->credentials             = null;
		$this->drive                   = null;
		$this->client                  = null;
		$this->authority_identity      = null;
		$this->identity                = array();
		$this->target_handle           = null;
		$this->target_path             = '';
		$this->target_identity         = array();
		$this->ownership_attempted     = false;
		$this->ownership_proved        = false;
		$this->finished                = false;
		$this->commit_attempted        = false;
		$this->context_uncertain       = false;
		$this->transaction_uncertain   = false;
		$this->rollback_proved         = false;
		$this->library_write_attempted = false;
		$this->authority_refused       = false;
		$this->failure                 = null;
		$this->managed_staging_started = false;
		$this->new_hash                = '';
	}

	/** Capture only a genuine callable on the original native driver. */
	private function initialize(): void {
		$this->demand( $this->principal > 0, 'lms_source_subtitle_revision_actor_required', 422 );
		$this->demand( get_current_user_id() === $this->principal, 'lms_source_subtitle_revision_actor_mismatch', 403 );
		$this->demand( ( $GLOBALS['wpdb'] ?? null ) === $this->database );
		$driver = $this->database->dbh ?? null;
		$this->demand( is_object( $driver ) && is_callable( array( $driver, 'query' ) ) );
		$this->demand( is_int( $driver->errno ) && is_string( $driver->error ) && is_int( $driver->affected_rows ) );
		$this->driver       = $driver;
		$this->native_query = Closure::fromCallable( array( $driver, 'query' ) );
		$this->demand( is_string( $this->database->prefix ?? null ) && is_string( $this->database->options ?? null ) );
		$this->prefix  = $this->database->prefix;
		$this->options = $this->database->options;
		$this->context();
	}

	/**
	 * Fail without exporting an exception message or private context.
	 *
	 * @param bool   $condition Exact invariant.
	 * @param string $code Finite error code.
	 * @param int    $status HTTP-compatible status.
	 * @throws RuntimeException When a finite invariant fails.
	 * @phpstan-assert true $condition
	 */
	private function demand( bool $condition, string $code = 'lms_source_subtitle_revision_authority_unavailable', int $status = 503 ): void {
		if ( ! $condition ) {
			$this->failure = $this->error( $code, $status );
			throw new RuntimeException( 'source_revision_refused' );
		}
	}

	/**
	 * Refuse an operation without pretending an always-false assertion may continue.
	 *
	 * @param string $code Finite error code.
	 * @param int    $status HTTP-compatible status.
	 * @throws RuntimeException Always, after preserving the finite error.
	 */
	private function refuse( string $code = 'lms_source_subtitle_revision_authority_unavailable', int $status = 503 ): never {
		$this->failure = $this->error( $code, $status );
		throw new RuntimeException( 'source_revision_refused' );
	}

	/** Reprove original principal, namespace and physical connection. */
	private function context(): void {
		if ( ( $GLOBALS['wpdb'] ?? null ) !== $this->database || ( $this->database->dbh ?? null ) !== $this->driver || get_current_user_id() !== $this->principal || $this->principal < 1 || ( $this->database->prefix ?? null ) !== $this->prefix || ( $this->database->options ?? null ) !== $this->options ) {
			$this->context_uncertain = true;
			$this->refuse();
		}
	}

	/**
	 * Reprove the expected native transaction state.
	 *
	 * @param bool $active Expected native transaction state.
	 */
	private function state( bool $active ): void {
		$this->context();
		$observed = Free_Library_Transaction_State::is_active( $this->database );
		$this->context();
		if ( $observed !== $active && $this->ownership_attempted ) {
			$this->transaction_uncertain = true;
		}
		$this->demand( $observed === $active );
	}

	/**
	 * Fence an existing operation without allowing a replacement connection.
	 *
	 * @param bool     $active Expected transaction state.
	 * @param callable $effect Existing operation.
	 * @return mixed Operation result.
	 */
	private function effect( bool $active, callable $effect ): mixed {
		$this->state( $active );
		try {
			return $effect();
		} finally {
			$this->state( $active );
		}
	}

	/**
	 * Prepare only the fixed statements used by this owner.
	 *
	 * @param string $sql Fixed prepared template.
	 * @param mixed  ...$arguments Bound identifiers and values.
	 * @return string Prepared SQL.
	 */
	private function prepare( string $sql, mixed ...$arguments ): string {
		$this->context();
		$prepare = array( $this->database, 'prepare' );
		$this->demand( is_callable( $prepare ) );
		$result = $prepare( $sql, ...$arguments );
		$this->context();
		$this->demand( is_string( $result ) && '' !== $result );
		return $result;
	}

	/**
	 * Capture every native business result before any observer can overwrite it.
	 *
	 * @param string $sql Prepared SQL.
	 * @param bool   $active Expected state.
	 * @return array{count:int,rows:list<NativeRow>,insert_id:mixed}
	 */
	private function query( string $sql, bool $active ): array {
		$this->state( $active );
		$query = array( $this->database, 'query' );
		$this->demand( is_callable( $query ) );
		$this->database->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All private callers provide this owner's prepared statements.
		$count     = $query( $sql );
		$error     = $this->database->last_error ?? null;
		$native    = $this->database->last_result ?? null;
		$insert_id = $this->database->insert_id ?? null;
		$rows      = array();
		$valid     = is_array( $native ) && array_is_list( $native );
		if ( $valid ) {
			foreach ( $native as $object ) {
				if ( ! $object instanceof stdClass || stdClass::class !== get_class( $object ) || ! $this->row( get_object_vars( $object ) ) ) {
					$valid = false;
					break;
				}
				$rows[] = get_object_vars( $object );
			}
		}
		$this->state( $active );
		$this->demand( is_int( $count ) && $count >= 0 && '' === $error && $valid );
		$this->demand( ( array() === $rows || count( $rows ) === $count ) );
		return array(
			'count'     => $count,
			'rows'      => $rows,
			'insert_id' => $insert_id,
		);
	}

	/**
	 * Admit native string/NULL cells without converting failed acknowledgments.
	 *
	 * @param mixed $row Observed row.
	 */
	private function row( mixed $row ): bool {
		if ( ! is_array( $row ) || array_is_list( $row ) ) {
			return false;
		}
		foreach ( $row as $key => $value ) {
			if ( ! is_string( $key ) || ( ! is_string( $value ) && null !== $value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Execute fixed controls directly on the captured native query callable.
	 *
	 * @param string $kind Finite control name.
	 * @phpstan-param 'start'|'commit'|'rollback' $kind
	 */
	private function control( string $kind ): void {
		$sql = match ( $kind ) {
			'start' => 'START TRANSACTION',
			'commit' => 'COMMIT AND NO CHAIN NO RELEASE',
			'rollback' => 'ROLLBACK AND NO CHAIN NO RELEASE',
		};
		$this->state( 'start' !== $kind );
		if ( 'start' === $kind ) {
			$this->ownership_attempted = true;
		} elseif ( 'commit' === $kind ) {
			$this->commit_attempted = true;
		}
		$this->demand( $this->native_query instanceof Closure && null !== $this->driver );
		$native   = ( $this->native_query )( $sql );
		$number   = $this->driver->errno;
		$error    = $this->driver->error;
		$affected = $this->driver->affected_rows;
		$this->context();
		$this->state( 'start' === $kind );
		$this->demand( true === $native && 0 === $number && '' === $error && 0 === $affected );
	}

	/** Roll back only an owned uncommitted unit on its captured original driver. */
	private function cleanup(): void {
		if ( ! $this->ownership_attempted || $this->finished || $this->commit_attempted || ! $this->native_query instanceof Closure || null === $this->driver ) {
			return;
		}
		try {
			$this->state( true );
		} catch ( Throwable $error ) {
			$this->transaction_uncertain = true;
		}
		try {
			$native   = ( $this->native_query )( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$number   = $this->driver->errno;
			$message  = $this->driver->error;
			$affected = $this->driver->affected_rows;
			if ( true !== $native || 0 !== $number || '' !== $message || 0 !== $affected ) {
				return;
			}
			$this->state( false );
			$this->finished        = true;
			$this->rollback_proved = ! $this->context_uncertain && ! $this->transaction_uncertain;
		} catch ( Throwable $error ) {
			$this->transaction_uncertain = true;
		}
	}

	/**
	 * Read only admitted option names, with current locks during SQL ownership.
	 *
	 * @param string[] $names Fixed option names.
	 * @phpstan-param list<string> $names
	 * @param bool     $active Expected state.
	 * @return list<NativeRow>
	 */
	private function read_options( array $names, bool $active ): array {
		$placeholders = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		$parameters   = array_merge( array( $this->options ), $names );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated placeholders and a fixed lock suffix enter the template; values and identifiers are bound.
		$sql    = $this->prepare( "SELECT option_name,option_value FROM %i WHERE option_name IN ($placeholders) ORDER BY option_name LIMIT 12" . ( $active ? ' FOR UPDATE' : '' ), ...$parameters );
		$result = $this->query( $sql, $active );
		$this->demand( count( $result['rows'] ) === $result['count'] && $result['count'] <= count( $names ) );
		$seen = array();
		foreach ( $result['rows'] as $row ) {
			$this->demand( array_keys( $row ) === array( 'option_name', 'option_value' ) && is_string( $row['option_name'] ) && is_string( $row['option_value'] ) && in_array( $row['option_name'], $names, true ) && ! in_array( $row['option_name'], $seen, true ) );
			$seen[] = $row['option_name'];
		}
		return $result['rows'];
	}

	/**
	 * Match the frozen current configuration.
	 *
	 * @param bool $active Expected transaction state.
	 */
	private function configuration( bool $active ): void {
		$this->demand( $this->read_options( self::STABLE_OPTIONS, $active ) === $this->stable_config );
		if ( null !== $this->config ) {
			$this->demand( $this->read_options( array_merge( self::STABLE_OPTIONS, self::ARCHIVE_OPTIONS ), $active ) === $this->config );
		}
		if ( null !== $this->credentials ) {
			$this->demand( $this->effect( $active, static fn() => Free_Library_Google_OAuth_Credentials::get_client_credentials( 'drive' ) ) === $this->credentials );
		}
	}

	/** Reprove the held staged copy without reading its body during SQL. */
	private function target(): void {
		if ( null === $this->target_handle ) {
			return;
		}
		clearstatcache( true, $this->target_path );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing held target is a finite failure, never a disclosed private pathname.
		$named = @lstat( $this->target_path );
		$held  = fstat( $this->target_handle );
		$this->demand( is_array( $named ) && is_array( $held ) && realpath( $this->target_path ) === $this->target_path && array_intersect_key( $named, $this->target_identity ) === $this->target_identity && array_intersect_key( $held, $this->target_identity ) === $this->target_identity );
	}

	/**
	 * Fence finite callbacks with current physical context and frozen configuration.
	 *
	 * @param bool $active Expected state.
	 * @param bool $authority Whether prepared host authority must still be current.
	 */
	private function guard( bool $active, bool $authority = false ): void {
		$this->state( $active );
		$this->configuration( $active );
		$this->target();
		if ( $authority ) {
			$this->authorize( $active );
		}
		$this->configuration( $active );
		$this->target();
		$this->state( $active );
	}

	/**
	 * Provider effects may refresh authorization only outside SQL ownership.
	 *
	 * @param callable $effect Existing owner operation.
	 * @return mixed Existing result.
	 */
	private function idle_effect( callable $effect ): mixed {
		$this->guard( false );
		if ( null !== $this->client ) {
			$this->provider_client();
		}
		try {
			return $this->effect( false, $effect );
		} finally {
			$this->guard( false );
			if ( null !== $this->client ) {
				$this->provider_client();
				$this->guard( false );
			}
		}
	}

	/** Reprove the actual original Drive owner/client without entering SQL. */
	private function provider_client(): void {
		$this->demand( null !== $this->drive && null !== $this->client );
		$this->demand( $this->effect( false, static fn() => Free_Library_Google_Drive_API::instance() ) === $this->drive );
		$getter   = array( $this->drive, 'get_client' );
		$deferred = array( $this->client, 'shouldDefer' );
		$this->demand( is_callable( $getter ) && is_callable( $deferred ) );
		$this->demand( $this->effect( false, $getter ) === $this->client && $this->effect( false, $deferred ) === false );
	}

	/** Prove installed registry tables, columns, native engines and unique audit key. */
	private function schema(): void {
		$registry       = $this->effect( false, static fn() => Free_Library_Database::instance() );
		$this->versions = $this->effect( false, static fn() => $registry->get_table_name( 'item_versions' ) );
		$this->audits   = $this->effect( false, static fn() => $registry->get_table_name( 'lms_subtitle_revisions' ) );
		$this->demand( $this->versions === $this->prefix . 'free_library_item_versions' && $this->audits === $this->prefix . 'free_library_lms_subtitle_revisions', 'lms_source_subtitle_revision_schema_unavailable' );
		$tables = array( $this->versions, $this->audits, $this->options );
		sort( $tables );
		$result = $this->query( $this->prepare( 'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s,%s) ORDER BY BINARY TABLE_NAME LIMIT 4', ...$tables ), false );
		$this->demand( 3 === $result['count'] && 3 === count( $result['rows'] ), 'lms_source_subtitle_revision_schema_unavailable' );
		foreach ( $result['rows'] as $index => $row ) {
			$this->demand( array_keys( $row ) === array( 'TABLE_NAME', 'ENGINE' ) && $row['TABLE_NAME'] === $tables[ $index ] && 'InnoDB' === $row['ENGINE'], 'lms_source_subtitle_revision_schema_unavailable' );
		}
		$this->query( $this->prepare( 'SELECT id,item_id,author_id,file_type,source_type,source_value,is_encrypted,original_filename,is_primary,language_code,variant_label,version_role,date_created,timeline_group,source_version_id,source_metadata,readiness_status,playback_compatible,provider_managed,source_hash FROM %i LIMIT 0', $this->versions ), false );
		$this->query( $this->prepare( 'SELECT id,item_id,predecessor_version_id,successor_version_id,expected_source_hash,new_source_hash,language_code,timeline_group,revision_key,request_hash,actor_user_id,actor_context,date_created FROM %i LIMIT 0', $this->audits ), false );
		$indexes = $this->query( $this->prepare( "SELECT INDEX_NAME,COLUMN_NAME,SEQ_IN_INDEX,NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s AND INDEX_NAME IN ('PRIMARY','revision_key') ORDER BY BINARY INDEX_NAME,SEQ_IN_INDEX LIMIT 3", $this->audits ), false );
		$this->demand(
			2 === $indexes['count'] && array(
				array(
					'INDEX_NAME'   => 'PRIMARY',
					'COLUMN_NAME'  => 'id',
					'SEQ_IN_INDEX' => '1',
					'NON_UNIQUE'   => '0',
				),
				array(
					'INDEX_NAME'   => 'revision_key',
					'COLUMN_NAME'  => 'revision_key',
					'SEQ_IN_INDEX' => '1',
					'NON_UNIQUE'   => '0',
				),
			) === $indexes['rows'],
			'lms_source_subtitle_revision_schema_unavailable'
		);
	}

	/**
	 * Consume only the exact current prepared-source gateway allow.
	 *
	 * @param bool $active Expected transaction state.
	 */
	private function authorize( bool $active ): void {
		$this->authority_refused = true;
		$this->demand( $this->identity['prepared_revision_id'] > 0 && class_exists( 'Free_Library_LMS_Authoring_Adapter' ) );
		$decision = $this->effect( $active, fn() => Free_Library_LMS_Authoring_Adapter::authorize_source_subtitle_revision( $this->identity['prepared_revision_id'], $this->identity['revision_key'], $this->principal ) );
		$this->demand( is_array( $decision ) );
		$keys = array_keys( $decision );
		sort( $keys );
		$this->demand( array( 'contract_version', 'decision', 'identity', 'prepared_revision_id', 'reason', 'source' ) === $keys && 1 === $decision['contract_version'] && $decision['prepared_revision_id'] === $this->identity['prepared_revision_id'] && in_array( $decision['source'], array( 'gateway', 'none' ), true ) );
		if ( 'deny' === $decision['decision'] ) {
			$this->demand( null === $decision['identity'] && in_array( $decision['reason'], array( 'invalid_request', 'actor_mismatch', 'revision_not_found', 'revision_not_prepared', 'context_changed', 'policy_denied' ), true ) );
			$stale = in_array( $decision['reason'], array( 'context_changed', 'revision_not_prepared' ), true );
			$this->refuse( $stale ? 'lms_source_subtitle_revision_conflict' : 'lms_source_subtitle_revision_forbidden', $stale ? 409 : 403 );
		}
		$this->demand( 'allow' === $decision['decision'] && 'prepared_source_authorized' === $decision['reason'] && 'gateway' === $decision['source'] && is_array( $decision['identity'] ) );
		$identity = $decision['identity'];
		$keys     = array_keys( $identity );
		sort( $keys );
		$expected = array( 'course_id', 'track_id', 'media_source_id', 'library_item_id', 'predecessor_version_id', 'expected_source_hash', 'source_language_code', 'target_language_code', 'timeline_group', 'expected_content_revision', 'entity_type', 'entity_id' );
		sort( $expected );
		$this->demand( $keys === $expected );
		foreach ( array( 'course_id', 'track_id', 'media_source_id', 'predecessor_version_id', 'expected_content_revision', 'entity_id' ) as $field ) {
			$this->demand( is_int( $identity[ $field ] ) && $identity[ $field ] > 0 );
		}
		$this->demand( is_int( $identity['library_item_id'] ) && $identity['library_item_id'] >= 0 && is_string( $identity['expected_source_hash'] ) && preg_match( '/^[a-f0-9]{64}$/D', $identity['expected_source_hash'] ) === 1 && in_array( $identity['entity_type'], array( 'course', 'syllabus', 'attachment' ), true ) );
		$this->demand( 'course' !== $identity['entity_type'] || $identity['entity_id'] === $identity['course_id'] );
		foreach ( array( 'source_language_code', 'target_language_code' ) as $field ) {
			$this->demand( is_string( $identity[ $field ] ) && '' !== $identity[ $field ] && free_library_normalize_language_code( $identity[ $field ], '' ) === $identity[ $field ] );
		}
		$this->demand( is_string( $identity['timeline_group'] ) && '' !== $identity['timeline_group'] && strlen( $identity['timeline_group'] ) <= 64 && sanitize_key( $identity['timeline_group'] ) === $identity['timeline_group'] );
		$this->demand( $identity['library_item_id'] === $this->identity['item_id'] && $identity['predecessor_version_id'] === $this->identity['expected_version_id'] && $identity['expected_source_hash'] === $this->identity['expected_source_hash'] && $identity['source_language_code'] === $this->identity['language_code'] && $identity['timeline_group'] === $this->identity['timeline_group'], 'lms_source_subtitle_revision_conflict', 409 );
		if ( null !== $this->authority_identity ) {
			$original = $this->authority_identity;
			ksort( $original );
			$current = $identity;
			ksort( $current );
			$this->demand( $current === $original, 'lms_source_subtitle_revision_conflict', 409 );
		}
		$this->authority_identity = $identity;
		$this->authority_refused  = false;
	}

	/**
	 * Read one full native version without translating any cells.
	 *
	 * @param int  $id Exact version identifier.
	 * @param bool $active Locking posture.
	 * @return NativeRow|null
	 */
	private function version( int $id, bool $active ): ?array {
		$result = $this->query( $this->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 2' . ( $active ? ' FOR UPDATE' : '' ), $this->versions, $id ), $active );
		$this->demand( count( $result['rows'] ) === $result['count'] && $result['count'] <= 1 );
		$row = $result['rows'][0] ?? null;
		if ( null !== $row ) {
			foreach ( self::VERSION_FIELDS as $field ) {
				$this->demand( array_key_exists( $field, $row ) );
			}
		}
		return $row;
	}

	/**
	 * Read only the admitted unique request key.
	 *
	 * @param bool $active Locking posture.
	 * @return NativeRow|null
	 */
	private function audit( bool $active ): ?array {
		$result = $this->query( $this->prepare( 'SELECT * FROM %i WHERE revision_key=%s LIMIT 2' . ( $active ? ' FOR UPDATE' : '' ), $this->audits, $this->identity['revision_key'] ), $active );
		$this->demand( count( $result['rows'] ) === $result['count'] && $result['count'] <= 1, 'lms_source_subtitle_revision_audit_unavailable' );
		$row = $result['rows'][0] ?? null;
		if ( null !== $row ) {
			foreach ( self::AUDIT_FIELDS as $field ) {
				$this->demand( array_key_exists( $field, $row ) );
			}
		}
		return $row;
	}

	/**
	 * A current binding may be item-less, nonprimary, or a reference copy.
	 *
	 * @param NativeRow|null $version Exact observed predecessor.
	 */
	private function predecessor( ?array $version ): void {
		$this->demand( null !== $version, 'lms_source_subtitle_revision_not_found', 404 );
		$this->demand( ( $version['id'] ?? null ) === (string) $this->identity['expected_version_id'] && ( $version['item_id'] ?? null ) === (string) $this->identity['item_id'], 'lms_source_subtitle_revision_item_mismatch', 409 );
		$this->demand( ( $version['readiness_status'] ?? null ) === 'ready' && ( $version['source_hash'] ?? null ) === $this->identity['expected_source_hash'], 'lms_source_subtitle_revision_conflict', 409 );
		$this->demand( ( $version['version_role'] ?? null ) === 'subtitle' && ( $version['source_type'] ?? null ) === 'local_file' && ( $version['file_type'] ?? null ) === 'text/vtt' && is_string( $version['original_filename'] ?? null ) && preg_match( '/\.vtt$/iD', $version['original_filename'] ) === 1 && is_string( $version['source_value'] ?? null ) && Free_Library_Local_Storage::is_protected_reference( $version['source_value'] ) && ! str_contains( $version['source_value'], '..' ) && ( $version['is_encrypted'] ?? null ) === '0' && ( $version['playback_compatible'] ?? null ) === '1' && in_array( $version['is_primary'] ?? null, array( '0', '1' ), true ) && in_array( $version['provider_managed'] ?? null, array( '0', '1' ), true ), 'lms_source_subtitle_revision_not_canonical', 409 );
		$this->demand( ( $version['language_code'] ?? null ) === $this->identity['language_code'] && ( $version['timeline_group'] ?? null ) === $this->identity['timeline_group'], 'lms_source_subtitle_revision_identity_mismatch', 409 );
		$this->demand( array_key_exists( 'source_version_id', $version ) && ( null === $version['source_version_id'] || $this->identifier( $version['source_version_id'] ) >= 0 ), 'lms_source_subtitle_revision_not_canonical', 409 );
	}

	/**
	 * Encode the unchanged legacy request contract or new server metadata.
	 *
	 * @param array<array-key,mixed> $value Trusted fields.
	 */
	private function json( array $value ): string {
		$json = wp_json_encode( $value );
		$this->demand( is_string( $json ) );
		return $json;
	}

	/**
	 * Stage only new owned bytes, before acquiring any SQL ownership.
	 *
	 * @param array<string,mixed> $upload Validated supplied bytes.
	 * @phpstan-param FLMediaRevisionUpload $upload
	 * @return array{reference:string,filename:string,archive:array<string,mixed>|null}
	 */
	private function stage( array $upload ): array {
		$this->guard( false, true );
		$this->managed_staging_started = true;
		$archive                       = null;
		$folder_option                 = $this->idle_effect( static fn() => get_option( 'free_library_google_drive_folder_id' ) );
		$this->demand( is_string( $folder_option ) || false === $folder_option || null === $folder_option );
		$configured    = is_string( $folder_option ) && '' !== trim( $folder_option );
		$archive_state = $this->idle_effect( static fn() => Free_Library_Media_Service::subtitle_drive_archive_state() );
		$this->demand( $configured ? 'ready' === $archive_state : 'absent' === $archive_state );
		if ( 'ready' === $archive_state ) {
			$this->drive = $this->idle_effect( static fn() => Free_Library_Google_Drive_API::instance() );
			$getter      = array( $this->drive, 'get_client' );
			$this->demand( is_callable( $getter ) );
			$client = $this->idle_effect( $getter );
			$this->demand( is_object( $client ) && is_callable( array( $client, 'shouldDefer' ) ) );
			$this->client = $client;
			$this->provider_client();
			$ensure = array( $this->drive, 'ensure_subtitle_archive_folder' );
			$this->demand( is_callable( $ensure ) );
			$folder        = $this->idle_effect( $ensure );
			$stored_folder = $this->effect( false, static fn() => get_option( 'free_library_subtitle_archive_folder_id' ) );
			$initializing  = $this->effect( false, static fn() => get_option( 'free_library_subtitle_archive_folder_initializing' ) );
			$this->demand( is_string( $folder ) && preg_match( '/^[A-Za-z0-9_-]{3,255}$/D', $folder ) === 1 && $folder === $stored_folder && in_array( $initializing, array( false, '', null ), true ) );
		}
		$this->configuration( false );
		$this->config = $this->read_options( array_merge( self::STABLE_OPTIONS, self::ARCHIVE_OPTIONS ), false );
		$this->guard( false );
		if ( 'ready' === $archive_state ) {
			$archived = $this->idle_effect( fn() => $this->media->archive_subtitle_bytes_to_drive( $upload['original_bytes'], $upload['canonical_vtt'], pathinfo( $upload['original_filename'], PATHINFO_FILENAME ), true ) );
			$this->demand( is_array( $archived ) && is_string( $archived['original_drive_id'] ?? null ) && is_string( $archived['canonical_drive_id'] ?? null ) );
			$envelope = $this->idle_effect( fn() => Free_Library_Media_Service::build_subtitle_archive_envelope( $archived['original_drive_id'], $archived['canonical_drive_id'], $upload['original_sha256'], $upload['source_hash'], strlen( $upload['original_bytes'] ), strlen( $upload['canonical_vtt'] ), $this->media->count_canonical_subtitle_cues( $upload['canonical_vtt'] ) ) );
			$this->demand( is_array( $envelope ) );
			$archive = $envelope;
		}
		$authority = $this->authority_identity;
		$this->demand( is_array( $authority ) );
		$name   = sprintf( 'lms-source-%d-%d-%d-%s.vtt', $authority['course_id'], $authority['track_id'], $authority['media_source_id'], substr( $upload['source_hash'], 0, 16 ) );
		$folder = sprintf( 'lms/source-revisions/course_%d/track_%d/', $authority['course_id'], $authority['track_id'] );
		$tmp    = $this->temporary( $upload['canonical_vtt'], 'lms-source-subtitle-canonical.vtt' );
		try {
			$this->guard( false );
			$reference = $this->idle_effect(
				fn() => $this->storage->upload_file(
					array(
						'name'     => $name,
						'tmp_name' => $tmp,
						'type'     => 'text/vtt',
					),
					$folder,
					$name,
					'private'
				)
			);
			$this->demand( is_string( $reference ) && Free_Library_Local_Storage::is_protected_reference( $reference ) && ! str_contains( $reference, '..' ), 'lms_source_subtitle_revision_file_write_failed', 500 );
			$reference_prefix = Free_Library_Local_Storage::PROTECTED_SCHEME . $folder;
			$this->demand( str_starts_with( $reference, $reference_prefix ), 'lms_source_subtitle_revision_file_write_failed', 500 );
			$basename = substr( $reference, strlen( $reference_prefix ) );
			$this->demand( '' !== $basename && ! str_contains( $basename, '/' ) && ! str_contains( $basename, '\\' ) && preg_match( '/\.vtt$/D', $basename ) === 1, 'lms_source_subtitle_revision_file_write_failed', 500 );
		} finally {
			$this->remove_temporary( $tmp );
		}
		$path = $this->idle_effect( fn() => $this->storage->get_path( $reference ) );
		$this->demand( is_string( $path ) && '' !== $path && realpath( $path ) === $path, 'lms_source_subtitle_revision_file_write_failed', 500 );
		$this->target_path = $path;
		clearstatcache( true, $path );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Suppress private target path warnings before finite admission.
		$stat = @lstat( $path );
		$this->demand( is_array( $stat ) && ( $stat['mode'] & 0170000 ) === 0100000 && 1 === $stat['nlink'] && strlen( $upload['canonical_vtt'] ) === $stat['size'] );
		$this->target_identity = array_intersect_key( $stat, array_flip( array( 'dev', 'ino', 'uid', 'gid', 'mode', 'nlink', 'size', 'mtime', 'ctime' ) ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.PHP.NoSilencedErrors.Discouraged -- The native descriptor is held through transaction completion for exact identity proof.
		$handle = @fopen( $path, 'rb' );
		$this->demand( is_resource( $handle ), 'lms_source_subtitle_revision_file_write_failed', 500 );
		$this->target_handle = $handle;
		$this->target();
		$this->guard( false );
		$bytes = stream_get_contents( $handle, self::BYTE_LIMIT + 1 );
		$this->demand( is_string( $bytes ) && strlen( $bytes ) === strlen( $upload['canonical_vtt'] ) && strlen( $bytes ) <= self::BYTE_LIMIT && feof( $handle ) && hash_equals( $upload['source_hash'], hash( 'sha256', $bytes ) ) );
		$this->demand( $this->idle_effect( fn() => $this->media->count_canonical_subtitle_cues( $bytes ) ) === $this->idle_effect( fn() => $this->media->count_canonical_subtitle_cues( $upload['canonical_vtt'] ) ) );
		unset( $bytes );
		$this->guard( false );
		return array(
			'reference' => $reference,
			'filename'  => $name,
			'archive'   => $archive,
		);
	}

	/**
	 * Create only an operation-owned temporary input with an exact byte count.
	 *
	 * @param string $bytes Bounded input.
	 * @param string $name Fixed temporary label.
	 * @throws Throwable When temporary staging or cleanup fails.
	 */
	private function temporary( string $bytes, string $name ): string {
		$this->guard( false );
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$path = $this->effect( false, static fn() => wp_tempnam( $name ) );
		$this->demand( is_string( $path ) && '' !== $path, 'lms_source_subtitle_revision_file_write_failed', 500 );
		try {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Exact native count is required for this operation-owned temporary file.
			$count = @file_put_contents( $path, $bytes );
			$this->demand( is_int( $count ) && strlen( $bytes ) === $count, 'lms_source_subtitle_revision_file_write_failed', 500 );
			$this->guard( false );
		} catch ( Throwable $error ) {
			$this->remove_temporary( $path );
			throw $error;
		}
		return $path;
	}

	/**
	 * Remove only an operation-created temporary input.
	 *
	 * @param string $path Only an operation-created temporary path.
	 */
	private function remove_temporary( string $path ): void {
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		$this->demand( ! file_exists( $path ), 'lms_source_subtitle_revision_file_write_failed', 500 );
	}

	/**
	 * Insert one row and capture its native acknowledgment before any observer.
	 *
	 * @param string                        $table Registry-owned table.
	 * @param array<string,int|string|null> $data Finite server-derived fields.
	 */
	private function insert( string $table, array $data ): int {
		$this->guard( true, true );
		$columns    = array();
		$values     = array();
		$parameters = array( $table );
		foreach ( $data as $column => $value ) {
			$columns[]    = '%i';
			$parameters[] = $column;
		}
		foreach ( $data as $value ) {
			$values[] = null === $value ? 'NULL' : '%s';
			if ( null !== $value ) {
				$parameters[] = $value;
			}
		}
		$column_sql = implode( ',', $columns );
		$value_sql  = implode( ',', $values );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated placeholders/NULL enter SQL; fixed fields, identifiers and values are prepared.
		$sql                           = $this->prepare( "INSERT INTO %i ($column_sql) VALUES ($value_sql)", ...$parameters );
		$this->library_write_attempted = true;
		$result                        = $this->query( $sql, true );
		$this->demand( 1 === $result['count'] && array() === $result['rows'] && is_int( $result['insert_id'] ) && $result['insert_id'] > 0, 'lms_source_subtitle_revision_save_failed', 500 );
		return $result['insert_id'];
	}

	/**
	 * Prove every inserted field while capturing all native database defaults too.
	 *
	 * @param NativeRow|null                $row Full observed row.
	 * @param array<string,int|string|null> $data Inserted fields.
	 * @param int                           $id Native inserted identity.
	 */
	private function inserted_row( ?array $row, array $data, int $id ): void {
		$this->demand( null !== $row && ( $row['id'] ?? null ) === (string) $id );
		foreach ( $data as $field => $value ) {
			$expected = null === $value ? null : (string) $value;
			$this->demand( array_key_exists( $field, $row ) && $row[ $field ] === $expected );
		}
	}

	/**
	 * Own host-first locking, successor/audit insertion and native completion.
	 *
	 * @param array<string,mixed>                                                      $upload Validated byte facts.
	 * @phpstan-param FLMediaRevisionUpload $upload
	 * @param array{reference:string,filename:string,archive:array<string,mixed>|null} $staged Retained new copies.
	 * @param NativeRow|null                                                           $preview Full pre-stage predecessor.
	 * @param string                                                                   $fingerprint Unchanged legacy request hash.
	 * @return FLMediaRevisionReceipt
	 */
	private function persist( array $upload, array $staged, ?array $preview, string $fingerprint ): array {
		$this->guard( false );
		$this->control( 'start' );
		$this->ownership_proved = true;
		// host audit/course/source locks always precede Library audit/version locks.
		$this->authorize( true );
		$audit = $this->audit( true );
		if ( null !== $audit ) {
			$this->control( 'rollback' );
			$this->rollback_proved = true;
			$this->finished        = true;
			$this->guard( false );
			return $this->replay( $audit, $fingerprint );
		}
		$predecessor = $this->version( $this->identity['expected_version_id'], true );
		$this->predecessor( $predecessor );
		$this->demand( $predecessor === $preview, 'lms_source_subtitle_revision_conflict', 409 );
		$authority = $this->authority_identity;
		$this->demand( is_array( $authority ) && is_array( $predecessor ) );
		$metadata = array(
			'lms_upload_claim'             => array(
				'course_id'          => $authority['course_id'],
				'entity_type'        => $authority['entity_type'],
				'entity_id'          => $authority['entity_id'],
				'role'               => 'subtitle',
				'language_code'      => $authority['source_language_code'],
				'timeline_group'     => $authority['timeline_group'],
				'source_version_id'  => 0,
				'expected_revision'  => $authority['expected_content_revision'],
				'claimed_by_user_id' => $this->principal,
				'claimed_at_gmt'     => $this->effect( true, static fn() => current_time( 'mysql', true ) ),
			),
			'lms_source_subtitle_revision' => array(
				'predecessor_version_id'  => $this->identity['expected_version_id'],
				'predecessor_source_hash' => $this->identity['expected_source_hash'],
				'revision_key'            => $this->identity['revision_key'],
				'actor_user_id'           => $this->principal,
				'actor_context'           => $this->identity['actor_context'],
				'original_filename'       => $upload['original_filename'],
				'original_mime_type'      => $upload['declared_mime'],
				'original_sha256'         => $upload['original_sha256'],
				'canonical_format'        => 'text/vtt',
				'canonical_source_hash'   => $upload['source_hash'],
			),
		);
		if ( null !== $staged['archive'] ) {
			$metadata['subtitle_archive'] = $staged['archive'];
			$metadata['subtitle_lineage'] = array(
				'predecessor_version_id'       => $this->identity['expected_version_id'],
				'predecessor_source_hash'      => $this->identity['expected_source_hash'],
				'predecessor_subtitle_archive' => Free_Library_Media_Service::extract_subtitle_archive( $predecessor['source_metadata'] ?? '' ),
			);
		}
		$data         = array(
			'item_id'             => 0,
			'author_id'           => $this->principal,
			'file_type'           => 'text/vtt',
			'source_type'         => 'local_file',
			'source_value'        => $staged['reference'],
			'is_encrypted'        => 0,
			'original_filename'   => $staged['filename'],
			'language_code'       => $this->identity['language_code'],
			'variant_label'       => $predecessor['variant_label'] ?? '',
			'version_role'        => 'subtitle',
			'is_primary'          => 0,
			'timeline_group'      => $this->identity['timeline_group'],
			'source_version_id'   => null,
			'source_metadata'     => $this->json( $metadata ),
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 1,
			'source_hash'         => $upload['source_hash'],
			'date_created'        => $this->effect( true, static fn() => current_time( 'mysql' ) ),
		);
		$successor_id = $this->insert( $this->versions, $data );
		$successor    = $this->version( $successor_id, true );
		$this->inserted_row( $successor, $data, $successor_id );
		$audit_data = array(
			'item_id'                => $this->identity['item_id'],
			'predecessor_version_id' => $this->identity['expected_version_id'],
			'successor_version_id'   => $successor_id,
			'expected_source_hash'   => $this->identity['expected_source_hash'],
			'new_source_hash'        => $upload['source_hash'],
			'language_code'          => $this->identity['language_code'],
			'timeline_group'         => $this->identity['timeline_group'],
			'revision_key'           => $this->identity['revision_key'],
			'request_hash'           => $fingerprint,
			'actor_user_id'          => $this->principal,
			'actor_context'          => $this->identity['actor_context'],
			'date_created'           => $this->effect( true, static fn() => current_time( 'mysql' ) ),
		);
		$audit_id   = $this->insert( $this->audits, $audit_data );
		$audit      = $this->audit( true );
		$this->inserted_row( $audit, $audit_data, $audit_id );
		$this->demand( $this->version( $this->identity['expected_version_id'], true ) === $predecessor );
		$this->guard( true, true );
		$this->demand( $this->audit( true ) === $audit && $this->version( $successor_id, true ) === $successor && $this->version( $this->identity['expected_version_id'], true ) === $predecessor );
		$this->guard( true, true );
		$this->control( 'commit' );
		$this->finished = true;
		// The host may now finalize its audit. Only physical/configuration/postimage proofs continue.
		$this->guard( false );
		$this->demand( $this->audit( false ) === $audit && $this->version( $successor_id, false ) === $successor && $this->version( $this->identity['expected_version_id'], false ) === $predecessor );
		$this->guard( false );
		$this->demand( is_array( $audit ) );
		return $this->receipt( $audit, false );
	}

	/**
	 * Witness an already authorized persisted commit without staging or new grants.
	 *
	 * @param array<string,string|null> $audit Observed receipt row.
	 * @phpstan-param NativeRow $audit
	 * @param string                    $fingerprint Exact legacy request hash.
	 * @return FLMediaRevisionReceipt
	 */
	private function replay( array $audit, string $fingerprint ): array {
		$this->guard( false );
		$this->demand( is_string( $audit['request_hash'] ?? null ) && preg_match( '/^[a-f0-9]{64}$/D', $audit['request_hash'] ) === 1, 'lms_source_subtitle_revision_audit_unavailable' );
		$this->demand( hash_equals( $audit['request_hash'], $fingerprint ), 'lms_source_subtitle_revision_key_conflict', 409 );
		$expected = array(
			'item_id'                => (string) $this->identity['item_id'],
			'predecessor_version_id' => (string) $this->identity['expected_version_id'],
			'expected_source_hash'   => $this->identity['expected_source_hash'],
			'new_source_hash'        => $this->new_hash,
			'language_code'          => $this->identity['language_code'],
			'timeline_group'         => $this->identity['timeline_group'],
			'revision_key'           => $this->identity['revision_key'],
			'actor_user_id'          => (string) $this->principal,
			'actor_context'          => $this->identity['actor_context'],
		);
		foreach ( $expected as $field => $value ) {
			$this->demand( ( $audit[ $field ] ?? null ) === $value );
		}
		$id = $audit['successor_version_id'] ?? null;
		$this->demand( is_string( $id ) && preg_match( '/^[1-9][0-9]*$/D', $id ) === 1 && (string) (int) $id === $id );
		$successor   = $this->version( (int) $id, false );
		$predecessor = $this->version( $this->identity['expected_version_id'], false );
		$this->demand( null !== $successor && null !== $predecessor && ( $successor['source_hash'] ?? null ) === $audit['new_source_hash'] && ( $predecessor['source_hash'] ?? null ) === ( $audit['expected_source_hash'] ?? null ) );
		$this->demand( $this->audit( false ) === $audit && $this->version( (int) $id, false ) === $successor && $this->version( $this->identity['expected_version_id'], false ) === $predecessor );
		$this->guard( false );
		return $this->receipt( $audit, true );
	}

	/**
	 * Project exactly the established receipt, never locators or authority material.
	 *
	 * @param array<string,string|null> $record Persisted audit row.
	 * @phpstan-param NativeRow $record
	 * @param bool                      $replayed Whether an existing request won.
	 * @return FLMediaRevisionReceipt
	 */
	private function receipt( array $record, bool $replayed ): array {
		return array(
			'new_version_id'         => (int) $record['successor_version_id'],
			'predecessor_version_id' => (int) $record['predecessor_version_id'],
			'old_source_hash'        => (string) $record['expected_source_hash'],
			'new_source_hash'        => (string) $record['new_source_hash'],
			'language_code'          => (string) $record['language_code'],
			'timeline_group'         => (string) $record['timeline_group'],
			'revision_key'           => (string) $record['revision_key'],
			'idempotent_replay'      => $replayed,
		);
	}
	/**
	 * Normalize the existing request identity without requiring a Library item.
	 *
	 * @param array<array-key,mixed> $input Raw request.
	 * @return array<string,mixed>
	 */
	private function normalize( array $input ): array {
		$item           = $this->identifier( $input['item_id'] ?? 0 );
		$version        = $this->identifier( $input['expected_version_id'] ?? 0 );
		$actor          = $this->identifier( $input['actor_user_id'] ?? 0 );
		$hash           = is_string( $input['expected_source_hash'] ?? null ) ? strtolower( trim( $input['expected_source_hash'] ) ) : '';
		$language_input = is_string( $input['canonical_language_code'] ?? null ) ? $input['canonical_language_code'] : '';
		$language       = free_library_normalize_language_code( $language_input, '' );
		$timeline_input = is_string( $input['canonical_timeline_group'] ?? null ) ? $input['canonical_timeline_group'] : '';
		$timeline       = sanitize_key( $timeline_input );
		$context        = is_string( $input['actor_context'] ?? null ) ? sanitize_text_field( $input['actor_context'] ) : '';
		$key            = is_string( $input['revision_key'] ?? null ) ? trim( $input['revision_key'] ) : '';
		$this->demand( $item >= 0 && $version > 0 && preg_match( '/^[a-f0-9]{64}$/D', $hash ) === 1, 'lms_source_subtitle_revision_identity_required', 422 );
		$this->demand( '' !== $language && $language === $language_input && strlen( $language ) <= 35 && '' !== $timeline && $timeline === $timeline_input && strlen( $timeline ) <= 64, 'lms_source_subtitle_revision_identity_invalid', 422 );
		$this->demand( $actor > 0 && '' !== $context && strlen( $context ) <= 500, 'lms_source_subtitle_revision_actor_required', 422 );
		$this->demand( $actor === $this->principal && get_current_user_id() === $actor, 'lms_source_subtitle_revision_actor_mismatch', 403 );
		$this->demand( preg_match( '/^[A-Za-z0-9][A-Za-z0-9:_-]{15,190}$/D', $key ) === 1, 'lms_source_subtitle_revision_key_invalid', 422 );
		return array(
			'item_id'              => $item,
			'expected_version_id'  => $version,
			'expected_source_hash' => $hash,
			'language_code'        => $language,
			'timeline_group'       => $timeline,
			'actor_user_id'        => $actor,
			'actor_context'        => $context,
			'revision_key'         => $key,
			'prepared_revision_id' => max( 0, $this->identifier( $input['prepared_revision_id'] ?? 0 ) ),
		);
	}

	/**
	 * Admit exact native/nonnegative decimal identities; never guess a positive item.
	 *
	 * @param mixed $value Raw identity.
	 */
	private function identifier( mixed $value ): int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) === 1 && (string) (int) $value === $value ) {
			return (int) $value;
		}
		return -1;
	}

	/**
	 * Preserve finite upload validation with a bounded complete native read.
	 *
	 * @param array<array-key,mixed> $input Raw upload fields.
	 * @return FLMediaRevisionUpload
	 * @throws RuntimeException When upload validation fails.
	 */
	private function upload( array $input ): array {
		$this->guard( false );
		$file      = isset( $input['file'] ) && is_array( $input['file'] ) ? $input['file'] : null;
		$has_bytes = array_key_exists( 'subtitle_bytes', $input );
		$this->demand( ( null !== $file ) !== $has_bytes, 'lms_source_subtitle_revision_file_required', 422 );
		// The filter can only lower the hard ceiling; a larger value is clamped.
		$maximum   = $this->effect( false, static fn() => max( 1, (int) apply_filters( 'free_library_max_lms_source_subtitle_bytes', self::BYTE_LIMIT ) ) );
		$maximum   = min( self::BYTE_LIMIT, $maximum );
		$temporary = '';
		try {
			if ( $has_bytes ) {
				$this->demand( is_string( $input['subtitle_bytes'] ), 'lms_source_subtitle_revision_file_invalid', 422 );
				$this->upload_size( strlen( $input['subtitle_bytes'] ), $maximum );
				$temporary = $this->temporary( $input['subtitle_bytes'], 'lms-source-subtitle.vtt' );
				$file      = array(
					'name'     => is_string( $input['filename'] ?? null ) ? $input['filename'] : 'source-subtitle.vtt',
					'tmp_name' => $temporary,
					'type'     => is_string( $input['mime_type'] ?? null ) ? $input['mime_type'] : '',
				);
			}
			$this->demand( is_array( $file ), 'lms_source_subtitle_revision_file_required', 422 );
			$path      = is_string( $file['tmp_name'] ?? null ) ? $file['tmp_name'] : '';
			$name      = is_string( $file['name'] ?? null ) ? sanitize_file_name( $file['name'] ) : '';
			$mime      = is_string( $file['type'] ?? null ) ? strtolower( trim( $file['type'] ) ) : '';
			$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			$allowed   = array(
				'vtt' => array( 'text/vtt', 'text/plain' ),
				'srt' => array( 'application/x-subrip', 'text/plain', 'text/srt' ),
			);
			$this->demand( isset( $allowed[ $extension ] ) && in_array( $mime, $allowed[ $extension ], true ), 'lms_source_subtitle_revision_mime_invalid', 415 );
			$this->demand( '' !== $path && is_file( $path ) && is_readable( $path ), 'lms_source_subtitle_revision_file_unreadable', 422 );
			clearstatcache( true, $path );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Suppress private caller-upload path warnings on a raced disappearance.
			$size = @filesize( $path );
			$this->demand( is_int( $size ), 'lms_source_subtitle_revision_size_invalid', 413 );
			$this->upload_size( $size, $maximum );
			$this->guard( false );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- MIME admission returns a finite error without private caller-upload path warnings.
			$detected = function_exists( 'mime_content_type' ) ? strtolower( trim( (string) @mime_content_type( $path ) ) ) : '';
			$this->demand( '' === $detected || in_array( $detected, array( 'text/vtt', 'text/plain', 'application/x-subrip', 'text/srt' ), true ), 'lms_source_subtitle_revision_mime_spoofed', 415 );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- Bounded local-upload read; suppress private path warnings and return finite errors.
			$content = @file_get_contents( $path, false, null, 0, $maximum + 1 );
			$this->guard( false );
			$this->demand( is_string( $content ), 'lms_source_subtitle_revision_file_unreadable', 422 );
			$this->upload_size( strlen( $content ), $maximum );
			clearstatcache( true, $path );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Final exact native size proof must not disclose the upload pathname.
			$this->demand( strlen( $content ) === $size && @filesize( $path ) === $size, 'lms_source_subtitle_revision_file_unreadable', 422 );
			$this->demand( ! str_contains( $content, "\0" ) && preg_match( '//u', $content ) === 1, 'lms_source_subtitle_revision_encoding_invalid', 422 );
			$canonical = $this->effect( false, fn() => $this->media->convert_timed_text_to_vtt( $content ) );
			if ( is_wp_error( $canonical ) ) {
				$this->failure = $canonical;
				throw new RuntimeException( 'source_revision_refused' );
			}
			$this->demand( is_string( $canonical ), 'lms_source_subtitle_revision_malformed', 422 );
			$this->upload_size( strlen( $canonical ), $maximum );
			$cues = $this->effect( false, fn() => $this->media->count_canonical_subtitle_cues( $canonical ) );
			$this->demand( is_int( $cues ) && $cues > 0, 'lms_source_subtitle_revision_malformed', 422 );
			$this->guard( false );
			return array(
				'canonical_vtt'     => $canonical,
				'original_bytes'    => $content,
				'original_sha256'   => hash( 'sha256', $content ),
				'original_filename' => $name,
				'declared_mime'     => $mime,
				'source_hash'       => hash( 'sha256', $canonical ),
			);
		} finally {
			if ( '' !== $temporary ) {
				$this->remove_temporary( $temporary );
			}
		}
	}

	/**
	 * Keep the established 413 vocabulary and expose the effective byte ceiling.
	 *
	 * @param int $size Actual observed bytes.
	 * @param int $maximum Effective admitted ceiling.
	 * @throws RuntimeException When the bounded input is invalid.
	 */
	private function upload_size( int $size, int $maximum ): void {
		if ( $size < 1 || $size > $maximum ) {
			$this->failure = $this->error( 'lms_source_subtitle_revision_size_invalid', 413, array( 'maximum_bytes' => $maximum ) );
			throw new RuntimeException( 'source_revision_refused' );
		}
	}

	/**
	 * Return only finite existing errors and approved authority messages.
	 *
	 * @param string              $code Finite operation code.
	 * @param int                 $status HTTP-compatible status.
	 * @param array<string,mixed> $data Finite public data.
	 */
	private function error( string $code = 'lms_source_subtitle_revision_authority_unavailable', int $status = 503, array $data = array() ): WP_Error {
		$message = match ( $code ) {
			'lms_source_subtitle_revision_schema_unavailable' => __( 'The LMS subtitle revision schema is not available yet.', 'free-library' ),
			'lms_source_subtitle_revision_transaction_unavailable' => __( 'The subtitle revision transaction could not be started.', 'free-library' ),
			'lms_source_subtitle_revision_file_write_failed' => __( 'The subtitle bytes could not be staged.', 'free-library' ),
			'lms_source_subtitle_revision_save_failed' => __( 'The replacement subtitle version could not be saved.', 'free-library' ),
			'lms_source_subtitle_revision_conflict' => __( 'The source subtitle changed before it could be replaced.', 'free-library' ),
			'lms_source_subtitle_revision_audit_failed' => __( 'The subtitle revision audit record could not be saved.', 'free-library' ),
			'lms_source_subtitle_revision_commit_failed' => __( 'The subtitle revision could not be committed.', 'free-library' ),
			'lms_source_subtitle_revision_identity_required' => __( 'An exact version and current source hash are required.', 'free-library' ),
			'lms_source_subtitle_revision_identity_invalid' => __( 'The canonical source language and timeline identity must be exact.', 'free-library' ),
			'lms_source_subtitle_revision_actor_required' => __( 'A bounded actor audit context is required.', 'free-library' ),
			'lms_source_subtitle_revision_actor_mismatch' => __( 'The supplied actor does not match the current user.', 'free-library' ),
			'lms_source_subtitle_revision_key_invalid' => __( 'A stable revision key is required.', 'free-library' ),
			'lms_source_subtitle_revision_file_required' => __( 'Provide exactly one subtitle upload or subtitle byte payload.', 'free-library' ),
			'lms_source_subtitle_revision_file_invalid' => __( 'Subtitle bytes must be a string.', 'free-library' ),
			'lms_source_subtitle_revision_mime_invalid' => __( 'Only SRT or WebVTT subtitle uploads with a matching MIME type are accepted.', 'free-library' ),
			'lms_source_subtitle_revision_file_unreadable' => __( 'The subtitle upload could not be read.', 'free-library' ),
			'lms_source_subtitle_revision_size_invalid' => __( 'The subtitle upload exceeds the permitted size.', 'free-library' ),
			'lms_source_subtitle_revision_mime_spoofed' => __( 'The subtitle content does not match a timed-text MIME type.', 'free-library' ),
			'lms_source_subtitle_revision_encoding_invalid' => __( 'Source subtitles must be valid UTF-8 text.', 'free-library' ),
			'lms_source_subtitle_revision_malformed' => __( 'The subtitle file does not contain valid timed-text cues.', 'free-library' ),
			'lms_source_subtitle_revision_not_found' => __( 'The exact source subtitle version was not found.', 'free-library' ),
			'lms_source_subtitle_revision_item_mismatch' => __( 'The source subtitle version belongs to a different item.', 'free-library' ),
			'lms_source_subtitle_revision_not_canonical' => __( 'Only an existing canonical LMS source subtitle can be replaced.', 'free-library' ),
			'lms_source_subtitle_revision_not_lms_source' => __( 'Only an LMS-claimed canonical source subtitle can be replaced.', 'free-library' ),
			'lms_source_subtitle_revision_identity_mismatch' => __( 'The source subtitle language or timeline no longer matches.', 'free-library' ),
			'lms_source_subtitle_revision_audit_unavailable' => __( 'The subtitle revision audit record could not be read.', 'free-library' ),
			'lms_source_subtitle_revision_key_conflict' => __( 'This revision key was already used for different subtitle content or source identity.', 'free-library' ),
			'lms_source_subtitle_revision_history_retained' => __( 'LMS source subtitle revision history is retained and cannot be deleted.', 'free-library' ),
			'lms_source_subtitle_revision_forbidden' => __( 'You are not authorized to revise this source subtitle.', 'free-library' ),
			default => __( 'The source subtitle revision could not be confirmed. Retry the exact same request.', 'free-library' ),
		};
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $data ) );
	}
}
