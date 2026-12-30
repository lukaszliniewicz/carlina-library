<?php
/**
 * WP-CLI commands for sources and their scans.
 *
 * `wp free-library sources add-folder|add-webdav|add-bucket|add-drive|list|scan|status|cancel|confirm-absent|lookups|owner|schedule|remove` composes protected
 * source services lazily and refuses every operation until schema 14 is
 * installed and verified.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Service', false ) ) {
	require_once __DIR__ . '/services/class-free-library-source-service.php';
}
require_once __DIR__ . '/services/class-free-library-source-connections.php';

/**
 * Sources: register a folder, of this server, of a Nextcloud or WebDAV server, of a bucket or of Google Drive,
 * scan it and watch the scan and the analysis of its files that follows.
 */
final class Free_Library_Sources_CLI {
	/**
	 * The rules the commands call.
	 *
	 * @var Free_Library_Source_Service
	 */
	private $service;

	/**
	 * Connections to other servers that are being made.
	 *
	 * @var Free_Library_Source_Connections
	 */
	private $connections;

	/**
	 * Capture optional precomposed command ports.
	 *
	 * @param Free_Library_Source_Roots_Reader|null $roots_reader    Roots reader override.
	 * @param object|null                           $source_registry Source registry override.
	 * @param object|null                           $scan_store      Scan store override.
	 * @param object|null                           $job_store       Durable job store override.
	 * @param callable|null                         $clock           Unix-seconds clock override.
	 * @param callable|null                         $sleeper         Sleeper override.
	 * @param callable|null                         $wake            Wake callback override.
	 * @param object|null                           $analysis_store  Object analysis store override.
	 * @param callable|null                         $lock            Sources lock override.
	 * @param object|null                           $proposal_store  Proposal store override.
	 * @param object|null                           $reconciliation_store Reconciliation store override.
	 * @param Free_Library_Source_Connections|null  $connections     Connections override.
	 * @param object|null                           $lookup_store    Lookup store override.
	 * @param object|null                           $removal_store   Removal store override.
	 * @param object|null                           $copying         Copying override.
	 */
	public function __construct( ?Free_Library_Source_Roots_Reader $roots_reader = null, ?object $source_registry = null, ?object $scan_store = null, ?object $job_store = null, ?callable $clock = null, ?callable $sleeper = null, ?callable $wake = null, ?object $analysis_store = null, ?callable $lock = null, ?object $proposal_store = null, ?object $reconciliation_store = null, ?Free_Library_Source_Connections $connections = null, ?object $lookup_store = null, ?object $removal_store = null, ?object $copying = null ) {
		$this->connections = $connections ?? new Free_Library_Source_Connections();
		$connections       = $this->connections;
		$this->service     = new Free_Library_Source_Service( compact( 'roots_reader', 'source_registry', 'scan_store', 'job_store', 'clock', 'sleeper', 'wake', 'analysis_store', 'lock', 'proposal_store', 'reconciliation_store', 'connections', 'lookup_store', 'removal_store', 'copying' ) );
	}

	/**
	 * Add one server-folder source under a configured root alias.
	 *
	 * ## OPTIONS
	 *
	 * --alias=<alias>
	 * : Configured root alias.
	 *
	 * [--folder=<path>]
	 * : Optional folder locator beneath the root; omit for the whole root.
	 *
	 * --label=<label>
	 * : Display label for the source.
	 *
	 * [--owner=<user>]
	 * : Account whose books the folder holds, by id, login or email; omit for everybody's.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources add-folder --alias=books --folder=library --label="Library"
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 * @subcommand add-folder
	 */
	public function add_folder( $args, $assoc_args ): void {
		if ( array() !== $args || ! array_key_exists( 'alias', $assoc_args ) || ! array_key_exists( 'label', $assoc_args ) || array() !== array_diff( array_keys( $assoc_args ), array( 'alias', 'folder', 'label', 'owner' ) ) || ! is_string( $assoc_args['alias'] ) || ! is_string( $assoc_args['label'] ) || ( array_key_exists( 'folder', $assoc_args ) && ! is_string( $assoc_args['folder'] ) ) || ( array_key_exists( 'owner', $assoc_args ) && ! is_string( $assoc_args['owner'] ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources add-folder --alias=<alias> [--folder=<path>] --label=<label> [--owner=<user>].' );
			return;
		}
		$alias  = $assoc_args['alias'];
		$label  = $assoc_args['label'];
		$folder = array_key_exists( 'folder', $assoc_args ) ? $assoc_args['folder'] : null;
		if ( ! Free_Library_Source_Roots_Reader::valid_alias( $alias ) || '' === trim( $label ) || trim( $label ) !== $label || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) ) {
			WP_CLI::error( 'The source alias, label or folder is invalid.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$owner  = array_key_exists( 'owner', $assoc_args ) ? self::owner_id( $assoc_args['owner'] ) : 0;
		$result = $this->service->add( $actor, $alias, $folder, $label, $owner );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result, $alias );
			return;
		}
		WP_CLI::line( $result['source_id'] );
	}

	/**
	 * Add a folder of a Nextcloud or another WebDAV server as a source, with an app password.
	 *
	 * ## OPTIONS
	 *
	 * --address=<address>
	 * : Address of the Nextcloud, or the WebDAV address of another server.
	 *
	 * --login=<login>
	 * : Login name.
	 *
	 * --password-file=<file>
	 * : File that holds the app password, or - to read it from standard input. It is never taken as an argument.
	 *
	 * [--folder=<path>]
	 * : Folder on the server; omit for everything the account sees.
	 *
	 * --label=<label>
	 * : Display label for the source.
	 *
	 * [--owner=<user>]
	 * : Account whose books the folder holds, by id, login or email; omit for everybody's.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources add-webdav --address=https://cloud.example.org --login=ann --password-file=- --label="Cloud"
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 * @subcommand add-webdav
	 */
	public function add_webdav( $args, $assoc_args ): void {
		$required = array( 'address', 'login', 'password-file', 'label' );
		if ( array() !== $args || array() !== array_diff( $required, array_keys( $assoc_args ) ) || array() !== array_diff( array_keys( $assoc_args ), $required, array( 'folder', 'owner' ) ) || array() !== array_filter( $assoc_args, static fn( $value ): bool => ! is_string( $value ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources add-webdav --address=<address> --login=<login> --password-file=<file|-> [--folder=<path>] --label=<label> [--owner=<user>].' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$password = self::read_secret( $assoc_args['password-file'] );
		if ( '' === $password ) {
			WP_CLI::error( 'No password could be read. Put the app password in the file, or pipe it in with --password-file=-.' );
			return;
		}
		$owner     = array_key_exists( 'owner', $assoc_args ) ? self::owner_id( $assoc_args['owner'] ) : 0;
		$connected = $this->connections->connect( $actor, $assoc_args['address'], $assoc_args['login'], $password );
		$this->add_connection( $actor, $connected, $assoc_args, $owner );
	}

	/**
	 * Add a bucket of S3-compatible storage, or a folder of it, as a source.
	 *
	 * ## OPTIONS
	 *
	 * --address=<address>
	 * : Address of the storage, as the provider names it.
	 *
	 * --bucket=<bucket>
	 * : Name of the bucket.
	 *
	 * --access-key=<key>
	 * : Access key id.
	 *
	 * --secret-file=<file>
	 * : File that holds the secret access key, or - to read it from standard input. It is never taken as an argument.
	 *
	 * [--region=<region>]
	 * : Region; omit to have it found.
	 *
	 * [--folder=<path>]
	 * : Folder in the bucket; omit for the whole bucket.
	 *
	 * --label=<label>
	 * : Display label for the source.
	 *
	 * [--owner=<user>]
	 * : Account whose books the folder holds, by id, login or email; omit for everybody's.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources add-bucket --address=https://s3.eu-central-1.amazonaws.com --bucket=books --access-key=AKIAEXAMPLE --secret-file=- --label="Bucket"
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 * @subcommand add-bucket
	 */
	public function add_bucket( $args, $assoc_args ): void {
		$required = array( 'address', 'bucket', 'access-key', 'secret-file', 'label' );
		if ( array() !== $args || array() !== array_diff( $required, array_keys( $assoc_args ) ) || array() !== array_diff( array_keys( $assoc_args ), $required, array( 'region', 'folder', 'owner' ) ) || array() !== array_filter( $assoc_args, static fn( $value ): bool => ! is_string( $value ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources add-bucket --address=<address> --bucket=<bucket> --access-key=<key> --secret-file=<file|-> [--region=<region>] [--folder=<path>] --label=<label> [--owner=<user>].' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$secret = self::read_secret( $assoc_args['secret-file'] );
		if ( '' === $secret ) {
			WP_CLI::error( 'No secret could be read. Put the secret access key in the file, or pipe it in with --secret-file=-.' );
			return;
		}
		$owner     = array_key_exists( 'owner', $assoc_args ) ? self::owner_id( $assoc_args['owner'] ) : 0;
		$connected = $this->connections->connect_bucket( $actor, $assoc_args['address'], $assoc_args['bucket'], $assoc_args['access-key'], $secret, $assoc_args['region'] ?? '' );
		$this->add_connection( $actor, $connected, $assoc_args, $owner );
	}

	/**
	 * Add a folder of the Google Drive that the library is connected to as a source.
	 *
	 * ## OPTIONS
	 *
	 * --folder=<path>
	 * : Folder in "My Drive".
	 *
	 * --label=<label>
	 * : Display label for the source.
	 *
	 * [--owner=<user>]
	 * : Account whose books the folder holds, by id, login or email; omit for everybody's.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources add-drive --folder="Books/To read" --label="Drive"
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments.
	 * @return void
	 * @subcommand add-drive
	 */
	public function add_drive( $args, $assoc_args ): void {
		$required = array( 'folder', 'label' );
		if ( array() !== $args || array() !== array_diff( $required, array_keys( $assoc_args ) ) || array() !== array_diff( array_keys( $assoc_args ), $required, array( 'owner' ) ) || array() !== array_filter( $assoc_args, static fn( $value ): bool => ! is_string( $value ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources add-drive --folder=<path> --label=<label> [--owner=<user>].' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$owner = array_key_exists( 'owner', $assoc_args ) ? self::owner_id( $assoc_args['owner'] ) : 0;
		$this->add_connection( $actor, $this->connections->connect_drive( $actor ), $assoc_args, $owner );
	}

	/**
	 * A password or secret from a file or standard input, without its line end.
	 *
	 * @param string $file File, or - for standard input.
	 * @return string Empty when nothing could be read.
	 */
	private static function read_secret( string $file ): string {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file or standard input; the caller reports the failure.
		$secret = @file_get_contents( '-' === $file ? 'php://stdin' : $file, false, null, 0, 4096 );
		return false === $secret ? '' : rtrim( $secret, "\r\n" );
	}

	/**
	 * Add the folder of a connection as a source, and print its id.
	 *
	 * @param int                  $actor      Acting user.
	 * @param array<string,mixed>  $connected  Answer of the connection.
	 * @param array<string,string> $assoc_args Named arguments with `label` and maybe `folder`.
	 * @param int                  $owner      Account whose books the folder holds, or 0 for everybody's.
	 */
	private function add_connection( int $actor, array $connected, array $assoc_args, int $owner = 0 ): void {
		if ( 'ok' !== $connected['state'] ) {
			$this->report( $connected );
			return;
		}
		$id     = $connected['connection']['id'];
		$result = $this->service->add_connected( $actor, $id, $assoc_args['folder'] ?? null, $assoc_args['label'], $owner );
		if ( 'ok' !== $result['state'] ) {
			$this->connections->discard( $actor, $id );
			$this->report( $result );
			return;
		}
		WP_CLI::line( $result['source_id'] );
	}

	/**
	 * List configured roots and registered sources.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library sources list
	 *
	 * @param array<int,string>   $args       Positional arguments, which must be empty.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function list( $args, $assoc_args ): void {
		if ( array() !== $args || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources list' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$result = $this->service->listing();
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		WP_CLI::line(
			(string) wp_json_encode(
				array(
					'schema_version' => 1,
					'roots'          => $result['roots'],
					'sources'        => $result['sources'],
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
	}

	/**
	 * Start a discovery scan for one source, or join the one in progress. An open
	 * scan whose background job is gone is ended first, and a new one starts.
	 * A completed scan is followed by the analysis of the files it found.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources scan 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function scan( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources scan <source-id>.' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( false );
		if ( null === $actor ) {
			return;
		}
		$result = $this->service->scan( $actor, $source_uuid );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		// An imported catalogue file has no scan.
		WP_CLI::line( $result['scan_ref'] ?? 'A list of books is not scanned. What was unfinished of its import goes on.' );
	}

	/**
	 * Cancel every open scan of one source, so a new one can start.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources cancel 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function cancel( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources cancel <source-id>.' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( false );
		if ( null === $actor ) {
			return;
		}
		$result = $this->service->cancel( $actor, $source_uuid );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		WP_CLI::line( array() === $result['ended'] ? 'No open scan.' : implode( "\n", $result['ended'] ) );
	}

	/**
	 * Say that the files the last scan did not find are gone. Each is looked
	 * for once more and marked missing if it is not there.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * [--yes]
	 * : Do not ask first.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources confirm-absent 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @subcommand confirm-absent
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments: yes.
	 * @return void
	 */
	public function confirm_absent( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== array_diff_key( $assoc_args, array( 'yes' => true ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources confirm-absent <source-id> [--yes].' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( false );
		if ( null === $actor ) {
			return;
		}
		$entry = $this->service->source( $source_uuid );
		if ( 'ok' !== $entry['state'] ) {
			$this->report( $entry );
			return;
		}
		$unseen = $entry['source']['links']['unseen'];
		if ( 0 === $unseen ) {
			WP_CLI::line( 'No files are waiting to be confirmed.' );
			return;
		}
		WP_CLI::confirm( sprintf( 'The last scan did not find %d files of this source. Mark those that are still not there as gone?', $unseen ), $assoc_args );
		$result = $this->service->confirm_absent( $actor, $source_uuid, (string) ( $entry['source']['last_scan']['scan_ref'] ?? '' ) );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		WP_CLI::line( 'Queued. The background worker marks the files.' );
	}

	/**
	 * Print the latest sessions of one source and how far its analysis is.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * ## EXAMPLES
	 *
	 *     wp free-library sources status 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function status( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources status <source-id>.' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$result = $this->service->status( $source_uuid );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		WP_CLI::line(
			(string) wp_json_encode(
				array(
					'schema_version' => 1,
					'source_id'      => $source_uuid,
					'sessions'       => $result['sessions'],
					'analysis'       => $result['analysis'],
					'proposals'      => $result['proposals'],
					'links'          => $result['links'],
					'every'          => $result['every'],
					'next_scan'      => $result['next_scan'],
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
	}

	/**
	 * Turn the online lookups of one source on or off. With them on, the DOI or
	 * ISBN of a work that waits for review is sent to doi.org or Open Library to
	 * fill in missing details. Nothing else is sent.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * <state>
	 * : on or off.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources lookups 123e4567-e89b-42d3-a456-426614174000 on
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function lookups( $args, $assoc_args ): void {
		if ( 2 !== count( $args ) || array() !== $assoc_args || ! in_array( $args[1], array( 'on', 'off' ), true ) ) {
			WP_CLI::error( 'Usage: wp free-library sources lookups <source-id> <on|off>.' );
			return;
		}
		list( $source_uuid, $state ) = $args;
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( false );
		if ( null === $actor ) {
			return;
		}
		$result = $this->service->set_lookups( $actor, $source_uuid, 'on' === $state );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		WP_CLI::line( 'on' === $state ? 'Lookups are on.' : 'Lookups are off.' );
	}

	/**
	 * Say whose books a source holds: an account, or nobody.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * <user|nobody>
	 * : Account by id, login or email, or nobody for everybody's.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources owner 123e4567-e89b-42d3-a456-426614174000 nobody
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function owner( $args, $assoc_args ): void {
		if ( 2 !== count( $args ) || array() !== $assoc_args ) {
			WP_CLI::error( 'Usage: wp free-library sources owner <source-id> <user|nobody>.' );
			return;
		}
		list( $source_uuid, $who ) = $args;
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$owner  = self::owner_id( $who );
		$result = $this->service->set_owner( $actor, $source_uuid, $owner );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		WP_CLI::line( 0 === $owner ? 'The source is everybody\'s.' : 'The source belongs to account ' . $owner . '.' );
	}

	/**
	 * An account from an id, a login or an email; nobody is 0.
	 *
	 * @param string $who Identifier or nobody.
	 */
	private static function owner_id( string $who ): int {
		if ( 'nobody' === $who ) {
			return 0;
		}
		$user = ctype_digit( $who ) ? get_user_by( 'id', (int) $who ) : ( str_contains( $who, '@' ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who ) );
		if ( ! $user ) {
			WP_CLI::error( 'There is no such user.' );
			return 0;
		}
		return (int) $user->ID;
	}

	/**
	 * Say how often one source is scanned by itself. The first scan is one day or
	 * one week from now, and WP-Cron has to run for it. A paused source is
	 * scanned once it is resumed.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * <every>
	 * : off, daily or weekly.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources schedule 123e4567-e89b-42d3-a456-426614174000 daily
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments, which must be empty.
	 * @return void
	 */
	public function schedule( $args, $assoc_args ): void {
		if ( 2 !== count( $args ) || array() !== $assoc_args || ! in_array( $args[1], array( 'off', 'daily', 'weekly' ), true ) ) {
			WP_CLI::error( 'Usage: wp free-library sources schedule <source-id> <off|daily|weekly>.' );
			return;
		}
		list( $source_uuid, $every ) = $args;
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( false );
		if ( null === $actor ) {
			return;
		}
		$result = $this->service->set_schedule( $actor, $source_uuid, $every );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		WP_CLI::line( 'off' === $every ? 'Timed scans are off.' : 'This source is scanned ' . $every . '.' );
	}

	/**
	 * Remove one source. Its files stay where they are, and so do the items that
	 * are published, private or edited; their files read as gone. Drafts nobody
	 * has edited go, except those of an imported catalogue file, which all stay.
	 * The work is done in the background.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * [--yes]
	 * : Do not ask first.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources remove 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments: yes.
	 * @return void
	 */
	public function remove( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== array_diff_key( $assoc_args, array( 'yes' => true ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources remove <source-id> [--yes].' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$counts = $this->service->removal( $actor, $source_uuid );
		$stay   = null;
		if ( 'ok' === $counts['state'] ) {
			WP_CLI::line( sprintf( 'Works waiting in the review: %d', $counts['waiting'] ) );
			WP_CLI::line( sprintf( 'Unedited drafts that go: %d', $counts['drafts'] ) );
			WP_CLI::line( sprintf( 'Published items that stay: %d', $counts['published'] ) );
			WP_CLI::line( sprintf( 'Other items that stay: %d', $counts['others'] ) );
			WP_CLI::confirm( 'Remove this source? Files at the source are not touched.', $assoc_args );
			$stay = $counts['published'] + $counts['others'];
		} elseif ( 'being_removed' !== $counts['code'] ) {
			$this->report( $counts );
			return;
		}
		$result = $this->service->remove( $actor, $source_uuid, $stay );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		if ( 'left' === $result['app_password'] ) {
			WP_CLI::warning( 'The Nextcloud did not confirm that the app password is withdrawn. Delete it in the security settings of the account.' );
		} elseif ( 'withdrawn' === $result['app_password'] ) {
			WP_CLI::line( 'The app password on the Nextcloud is withdrawn.' );
		}
		if ( 'failed' === $result['source']['activity']['state'] ) {
			WP_CLI::error( 'The source is marked, but its removal could not be started. Run the command again.' );
		}
		WP_CLI::line( 'The source is being removed in the background.' );
	}

	/**
	 * Copy the files of one source into the Library, so that its items no longer
	 * read from it. The work is done in the background; drafts nobody has edited
	 * are left out.
	 *
	 * ## OPTIONS
	 *
	 * <source-id>
	 * : Source UUID.
	 *
	 * [--stop]
	 * : Stop a run.
	 *
	 * ## EXAMPLES
	 *
	 *     wp --user=admin free-library sources copy-files 123e4567-e89b-42d3-a456-426614174000
	 *
	 * @subcommand copy-files
	 *
	 * @param array<int,string>   $args       Positional arguments.
	 * @param array<string,mixed> $assoc_args Named arguments: stop.
	 * @return void
	 */
	public function copy_files( $args, $assoc_args ): void {
		if ( 1 !== count( $args ) || array() !== array_diff_key( $assoc_args, array( 'stop' => true ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources copy-files <source-id> [--stop].' );
			return;
		}
		$source_uuid = $args[0];
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $source_uuid ) ) {
			WP_CLI::error( 'The source id must be a lowercase source UUID.' );
			return;
		}
		if ( ! $this->require_schema() ) {
			return;
		}
		$actor = $this->require_user( true );
		if ( null === $actor ) {
			return;
		}
		$stop   = isset( $assoc_args['stop'] );
		$result = $stop ? $this->service->stop_copying( $actor, $source_uuid ) : $this->service->copy_files( $actor, $source_uuid );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result );
			return;
		}
		$copying = $result['copying'];
		WP_CLI::line( sprintf( 'Files still to copy: %d (%d bytes)', $copying['files'], $copying['bytes'] ) );
		WP_CLI::line( sprintf( 'Files copied: %d', $copying['copied'] ) );
		WP_CLI::line( sprintf( 'Files waiting for review: %d', $copying['waiting'] ) );
		WP_CLI::line( sprintf( 'Unedited drafts left out: %d', $copying['left_out'] ) );
		foreach ( $copying['failed'] as $failure ) {
			WP_CLI::line( sprintf( 'Not copied: %d. %s', $failure['files'], $failure['reason'] ) );
		}
		if ( $stop ) {
			WP_CLI::line( 'No run goes on.' );
		} elseif ( 'copying' === $copying['state'] ) {
			WP_CLI::line( 'The files are being copied in the background.' );
		} else {
			WP_CLI::line( $copying['reason'] ?? 'There is nothing to copy.' );
		}
	}

	/**
	 * Print the sentence for a service error and stop the command.
	 *
	 * @param array<string,mixed> $result Service error.
	 * @param string              $alias  Root alias the command named.
	 * @return void
	 */
	private function report( array $result, string $alias = '' ): void {
		$reason    = (string) ( $result['reason'] ?? '' );
		$sentences = array(
			'forbidden'                  => 'This account may not manage sources.',
			'owner'                      => 'Only an account that may keep books of its own can own a source.',
			'owner_fixed'                => 'This source already has works, so its owner cannot be changed.',
			'busy'                       => 'Another source is being added or scanned. Run the command again.',
			'root_refused'               => 'Root alias ' . $alias . ' is refused (' . $reason . ').',
			'roots_not_configured'       => 'No source roots are configured. Define CARLINA_LIBRARY_SOURCE_ROOTS in wp-config.php first.',
			'root_unknown'               => 'Root alias ' . $alias . ' is not configured in CARLINA_LIBRARY_SOURCE_ROOTS.',
			'folder_unresolved'          => 'The folder could not be resolved (' . $reason . ').',
			'nextcloud_data'             => 'The folder is inside a Nextcloud data directory (nextcloud_data_directory). Its files can only be read through Nextcloud.',
			'sources_unreadable'         => 'The registered sources could not all be read, so an overlap cannot be ruled out.',
			'overlap'                    => 'The folder overlaps the source ' . (string) ( $result['source_id'] ?? '' ) . '. A file can belong to one source only.',
			'holds_uploads'              => 'The library keeps its own uploads in this folder, and would find them a second time.',
			'whole_drive'                => 'Name a folder of the Drive.',
			'create_failed'              => 'The source could not be created (' . $reason . ').',
			'list_unreadable'            => 'The source list could not be read (' . $reason . ').',
			'not_found'                  => 'The source could not be read (' . $reason . ').',
			'source_unreadable'          => 'The source could not be read (' . $reason . ').',
			'unsupported_type'           => 'Sources of this type cannot do that.',
			'upload_gone'                => 'The file of this import is no longer there. Upload it again.',
			'invalid_request'            => 'The folder or label is invalid.',
			'disabled'                   => 'The source is disabled.',
			'invalid_configuration'      => 'The source configuration is invalid.',
			'scan_store_unavailable'     => 'The scan store could not be composed.',
			'open_scans_unreadable'      => 'The open scans could not be read (' . $reason . ').',
			'job_store_unavailable'      => 'The durable job store could not be composed.',
			'jobs_unreadable'            => 'The background jobs could not be read.',
			'still_scanning'             => 'A scan is still open. Run the command again.',
			'history_unreadable'         => 'The scan history could not be read (' . $reason . ').',
			'session_failed'             => 'The scan session could not be created (' . $reason . ').',
			'command_failed'             => 'The first scan slice command could not be built.',
			'enqueue_failed'             => 'The first scan slice could not be enqueued (' . $reason . ').',
			'status_unreadable'          => 'The scan status could not be read (' . $reason . ').',
			'analysis_store_unavailable' => 'The analysis store could not be composed.',
			'analysis_unreadable'        => 'The analysis counts could not be read (' . $reason . ').',
			'proposal_store_unavailable' => 'The proposal store could not be composed.',
			'proposals_unreadable'       => 'The proposal counts could not be read (' . $reason . ').',
			'link_store_unavailable'     => 'The link store could not be composed.',
			'links_unreadable'           => 'The counts of lost and changed files could not be read (' . $reason . ').',
			'update_failed'              => 'The source could not be changed (' . $reason . ').',
			'scanning'                   => 'This source is being scanned. Wait for the scan to finish.',
			'scan_changed'               => 'The source has been scanned since. Run the command again.',
			'removal_changed'            => 'What this source holds has changed. Run the command again.',
			'being_removed'              => 'This source is being removed.',
			'copy_no_space'              => 'There is not enough free space on the disk for these files.',
		);
		WP_CLI::error( $sentences[ $result['code'] ] ?? Free_Library_Source_Connections::explain( $result['code'] )['message'] ?? 'The command failed (' . $result['code'] . ').' );
	}

	/**
	 * Check the source schema readiness gate.
	 *
	 * @return bool
	 */
	private function require_schema(): bool {
		if ( ! Free_Library_Durable_Job_Runner_Trigger::source_schema_ready() ) {
			WP_CLI::error( 'The source schema is not ready at version 14. Apply it with wp free-library source-schema apply --yes before using source commands.' );
			return false;
		}
		return true;
	}

	/**
	 * Require a current WP-CLI user, optionally with administrator authority.
	 *
	 * @param bool $manage_options Whether manage_options is required.
	 * @return int|null Acting user ID, or null after reporting an error.
	 */
	private function require_user( bool $manage_options ): ?int {
		$actor = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		if ( $actor < 1 ) {
			WP_CLI::error( 'Pass --user naming the acting account.' );
			return null;
		}
		if ( $manage_options && ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) ) {
			WP_CLI::error( 'Only an administrator with manage_options may add a source.' );
			return null;
		}
		return $actor;
	}
}
