<?php
/**
 * WP-CLI commands for server-folder sources and their scans.
 *
 * `wp free-library sources add-folder|list|scan|status|cancel|confirm-absent` composes protected
 * source services lazily and refuses every operation until schema 13 is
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

/**
 * Server-folder sources: register a folder, scan it and watch the scan and the
 * analysis of its files that follows.
 */
final class Free_Library_Sources_CLI {
	/**
	 * The rules the commands call.
	 *
	 * @var Free_Library_Source_Service
	 */
	private $service;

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
	 */
	public function __construct( ?Free_Library_Source_Roots_Reader $roots_reader = null, ?object $source_registry = null, ?object $scan_store = null, ?object $job_store = null, ?callable $clock = null, ?callable $sleeper = null, ?callable $wake = null, ?object $analysis_store = null, ?callable $lock = null, ?object $proposal_store = null, ?object $reconciliation_store = null ) {
		$this->service = new Free_Library_Source_Service( compact( 'roots_reader', 'source_registry', 'scan_store', 'job_store', 'clock', 'sleeper', 'wake', 'analysis_store', 'lock', 'proposal_store', 'reconciliation_store' ) );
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
		if ( array() !== $args || ! array_key_exists( 'alias', $assoc_args ) || ! array_key_exists( 'label', $assoc_args ) || array() !== array_diff( array_keys( $assoc_args ), array( 'alias', 'folder', 'label' ) ) || ! is_string( $assoc_args['alias'] ) || ! is_string( $assoc_args['label'] ) || ( array_key_exists( 'folder', $assoc_args ) && ! is_string( $assoc_args['folder'] ) ) ) {
			WP_CLI::error( 'Usage: wp free-library sources add-folder --alias=<alias> [--folder=<path>] --label=<label>.' );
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
		$result = $this->service->add( $actor, $alias, $folder, $label );
		if ( 'ok' !== $result['state'] ) {
			$this->report( $result, $alias );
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
		WP_CLI::line( $result['scan_ref'] );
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
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
			)
		);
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
			'busy'                       => 'Another source is being added or scanned. Run the command again.',
			'root_refused'               => 'Root alias ' . $alias . ' is refused (' . $reason . ').',
			'roots_not_configured'       => 'No source roots are configured. Define CARLINA_LIBRARY_SOURCE_ROOTS in wp-config.php first.',
			'root_unknown'               => 'Root alias ' . $alias . ' is not configured in CARLINA_LIBRARY_SOURCE_ROOTS.',
			'folder_unresolved'          => 'The folder could not be resolved (' . $reason . ').',
			'nextcloud_data'             => 'The folder is inside a Nextcloud data directory (nextcloud_data_directory). Its files can only be read through Nextcloud.',
			'sources_unreadable'         => 'The registered sources could not all be read, so an overlap cannot be ruled out.',
			'overlap'                    => 'The folder overlaps the source ' . (string) ( $result['source_id'] ?? '' ) . '. A file can belong to one source only.',
			'create_failed'              => 'The source could not be created (' . $reason . ').',
			'list_unreadable'            => 'The source list could not be read (' . $reason . ').',
			'not_found'                  => 'The source could not be read (' . $reason . ').',
			'source_unreadable'          => 'The source could not be read (' . $reason . ').',
			'unsupported_type'           => 'Only local_mount sources can be scanned by this command.',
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
			'scanning'                   => 'This source is being scanned. Wait for the scan to finish.',
			'scan_changed'               => 'The source has been scanned since. Run the command again.',
		);
		WP_CLI::error( $sentences[ $result['code'] ] ?? 'The command failed (' . $result['code'] . ').' );
	}

	/**
	 * Check the source schema readiness gate.
	 *
	 * @return bool
	 */
	private function require_schema(): bool {
		if ( ! Free_Library_Durable_Job_Runner_Trigger::source_schema_ready() ) {
			WP_CLI::error( 'The source schema is not ready at version 13. Apply it with wp free-library source-schema apply --yes before using source commands.' );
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
			WP_CLI::error( 'Only an administrator with manage_options may add a server-folder source.' );
			return null;
		}
		return $actor;
	}
}
